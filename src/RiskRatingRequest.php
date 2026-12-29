<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager;

use CommonGLPI;
use Dropdown;
use GlpiPlugin\Grcmanager\Compat\Csrf;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\RiskRatingRequestBase;
use GlpiPlugin\Grcmanager\Install\RiskRatingApprovalTables as Tables;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationRules;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalSettings;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use Html;
use NotificationEvent;
use Session;

/**
 * Issue #885 : validation en plusieurs étapes d'une modification de cotation d'un risque (clauses
 * 6.1.2 et 8.2). Réglée dans la page de configuration du plugin, onglet « Risques »
 * (RiskRatingApprovalBlock), désactivée par défaut : rien ne change tant qu'elle ne l'est pas.
 *
 * Active, une modification de la probabilité ou de l'impact (initial ou résiduel) n'est pas
 * appliquée : Risk::prepareInputForUpdate() la retire de la saisie (intercept()) et, si le reste de
 * l'enregistrement est accepté, en fait une demande (submit()). C'est le passage obligé de TOUTE
 * modification d'un risque existant : fiche, modification en masse, import du registre (CSV), API
 * de GLPI. Seule la création d'un risque fixe sa première cotation sans validation.
 *
 * La demande est validée étape par étape par un membre du groupe de chaque étape (jamais son
 * auteur, jamais deux fois la même personne), ou refusée avec un motif ; à la dernière validation la
 * cotation est appliquée par Risk::update() (niveau, appétence et historique de GLPI comme une saisie
 * ordinaire). Onglet « Validation de la cotation » sur la fiche du risque (demande en cours et
 * historique), file des valideurs dans « Mon espace GRC ». Même journal d'audit (approval_request,
 * approval_decision) et même mécanisme de notification que l'approbation des politiques
 * (PolicyVersion), sur l'objet Risk (NotificationTargetRisk).
 *
 * Issue #1361 : pendant l'absence d'un valideur, son suppléant tranche l'étape pour son compte. Même
 * mécanisme que les autres décisions délégables (#618, Delegation) : suppléants et période
 * d'absence déclarés dans GLPI, type « Validation de la cotation des risques » coché dans l'onglet
 * « Personnes » de la configuration. La décision garde le titulaire (users_id) et le suppléant
 * (users_id_substitute) : historique « X pour le compte de Y », journal des décisions déléguées et
 * journal d'audit. Jamais l'auteur de la demande, ni comme suppléant ni comme titulaire.
 */
class RiskRatingRequest extends RiskRatingRequestBase
{
    // Même droit que le registre des risques (registre sensible).
    public const RIGHTNAME = Risk::RIGHTNAME;

    public const REQUEST_EVENT = 'rating_approval_request';
    public const DECISION_EVENT = 'rating_approval_decision';

    /** Vrai pendant l'application d'une cotation validée : intercept() la laisse passer. */
    private static bool $applying = false;

    public static function getTable($classname = null)
    {
        return Tables::REQUESTS;
    }

    public static function getTypeName($nb = 0)
    {
        return __('Rating validation', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-scale';
    }

    // Les demandes ne se créent, ne se modifient et ne se suppriment que par les méthodes de cette
    // classe (aucun formulaire GLPI générique).
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canUpdate(): bool
    {
        return false;
    }

    public static function canDelete(): bool
    {
        return false;
    }

    public static function canPurge(): bool
    {
        return false;
    }

    /** Adresse de l'onglet de la fiche du risque. */
    public static function tabURL(int $riskId): string
    {
        return Risk::getFormURLWithID($riskId) . '&forcetab=' . rawurlencode(self::class . '$1');
    }

    /** Page qui reçoit les décisions et les retraits. */
    public static function getActionURL(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/riskratingrequest.form.php';
    }

    // ------------------------------------------------------------------------------------------
    // Interception des modifications de cotation (Risk::prepareInputForUpdate()).
    // ------------------------------------------------------------------------------------------

    /**
     * Retire de la saisie les modifications de cotation quand la validation est active. Renvoie la
     * saisie restante et la demande à créer si l'enregistrement aboutit (null : aucune).
     *
     * @param array<string, mixed> $input
     * @return array{0: array<string, mixed>, 1: array{changes: array<string, array{before: string,
     *     after: string}>, comment: string}|null}
     */
    public static function intercept(Risk $risk, array $input): array
    {
        $comment = trim((string) ($input['_rating_change_reason'] ?? ''));
        unset($input['_rating_change_reason']);
        $riskId = (int) ($risk->fields['id'] ?? 0);
        if (self::$applying || $riskId <= 0 || !RatingApprovalSettings::isEnabled()) {
            return [$input, null];
        }
        $changes = Rules::changes($risk->fields, $input, Risk::getProbabilities(), Risk::getImpacts());
        if ($changes === []) {
            return [$input, null];
        }
        foreach (array_keys($changes) as $field) {
            unset($input[$field]);
        }
        if (self::pendingForRisk($riskId) !== null) {
            Session::addMessageAfterRedirect(
                htmlescape(sprintf(
                    __(
                        'The rating of the risk "%s" was not changed: a rating change is already awaiting validation. '
                            . 'It must be approved, rejected or withdrawn first (tab "Rating validation").',
                        'grcmanager'
                    ),
                    (string) ($risk->fields['title'] ?? '')
                )),
                false,
                ERROR
            );
            AuditLog::record('approval_request', Risk::class, $riskId, 0, 'denied', [
                'reason' => 'already_pending', 'changes' => $changes,
            ]);

            return [$input, null];
        }

        return [$input, ['changes' => $changes, 'comment' => $comment]];
    }

    /**
     * Crée la demande d'une modification retirée par intercept(), une fois le reste de
     * l'enregistrement accepté. Journal d'audit et notification aux valideurs de la première étape.
     *
     * @param array{changes: array<string, array{before: string, after: string}>, comment: string} $pending
     */
    public static function submit(Risk $risk, array $pending): int
    {
        $riskId = (int) $risk->fields['id'];
        $groups = RatingApprovalSettings::groups();
        $request = new self();
        $id = (int) $request->add([
            'plugin_grcmanager_risks_id' => $riskId,
            'entities_id'                => (int) ($risk->fields['entities_id'] ?? 0),
            'users_id'                   => (int) Session::getLoginUserID(),
            'status'                     => Rules::STATUS_PENDING,
            'current_step'               => 1,
            'total_steps'                => count($groups),
            'step_groups'                => (string) json_encode($groups),
            'changes'                    => (string) json_encode($pending['changes']),
            'levels'                     => (string) json_encode(self::levels($risk->fields, $pending['changes'])),
            'comment'                    => mb_substr($pending['comment'], 0, 2000),
        ]);
        if ($id <= 0) {
            return 0;
        }
        AuditLog::record('approval_request', Risk::class, $riskId, 0, 'success', [
            'request' => $id, 'changes' => $pending['changes'], 'steps' => count($groups),
        ]);
        NotificationEvent::raiseEvent(self::REQUEST_EVENT, $risk, [
            'entities_id' => (int) ($risk->fields['entities_id'] ?? 0),
            'rating_request_id' => $id,
        ]);
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            _n(
                'The rating change of the risk "%1$s" was sent for validation (%2$d step). The current rating stays '
                    . 'in force until it is approved.',
                'The rating change of the risk "%1$s" was sent for validation (%2$d steps). The current rating stays '
                    . 'in force until it is approved.',
                count($groups),
                'grcmanager'
            ),
            (string) ($risk->fields['title'] ?? ''),
            count($groups)
        )), false, WARNING);

        return $id;
    }

    /**
     * Niveaux initial et résiduel avant la demande et après son application.
     *
     * @param array<string, mixed> $fields
     * @param array<string, array{before: string, after: string}> $changes
     * @return array{before: array{initial: string, residual: string}, after: array{initial: string, residual: string}}
     */
    private static function levels(array $fields, array $changes): array
    {
        $after = [];
        foreach (Rules::FIELDS as $field) {
            $after[$field] = $changes[$field]['after'] ?? (string) ($fields[$field] ?? '');
        }
        $scoring = RiskMatrixConfig::scoring();
        $level = static fn (string $p, string $i): string => $p !== '' && $i !== '' ? $scoring->level($p, $i) : '';

        return [
            'before' => [
                'initial'  => (string) ($fields['risk_level'] ?? ''),
                'residual' => (string) ($fields['residual_level'] ?? ''),
            ],
            'after'  => [
                'initial'  => $level($after['probability'], $after['impact']),
                'residual' => $level($after['residual_probability'], $after['residual_impact']),
            ],
        ];
    }

    // ------------------------------------------------------------------------------------------
    // Décisions.
    // ------------------------------------------------------------------------------------------

    /**
     * Validation ou refus de l'étape en cours par $usersId. À la dernière validation, la cotation
     * est appliquée ; si Risk::update() la refuse (règles d'appétence, par exemple), rien n'est
     * enregistré et la demande reste à cette étape.
     *
     * Issue #1361 : $substituteId > 0, la décision est prise par ce suppléant pour le compte du
     * titulaire absent $usersId (canDecideOnBehalf()).
     */
    public static function decide(
        int $requestId,
        int $usersId,
        bool $approve,
        string $comment,
        int $substituteId = 0
    ): bool {
        return SourceLock::run(
            Tables::REQUESTS,
            $requestId,
            static fn (): bool => self::decideLocked($requestId, $usersId, $approve, $comment, $substituteId)
        ) ?? false;
    }

    /** Corps de decide(), exécuté sous le verrou de l'élément source. */
    private static function decideLocked(
        int $requestId,
        int $usersId,
        bool $approve,
        string $comment,
        int $substituteId = 0
    ): bool {
        global $DB;

        $request = new self();
        if (!$request->getFromDB($requestId) || !Rules::isOpen((string) $request->fields['status'])) {
            return false;
        }
        $allowed = $substituteId > 0
            ? self::canDecideOnBehalf($request->fields, $usersId, $substituteId)
            : self::canDecide($request->fields, $usersId);
        if (!Rules::isCommentValid($approve, $comment) || !$allowed) {
            return false;
        }
        $risk = new Risk();
        if (!$risk->getFromDB((int) $request->fields['plugin_grcmanager_risks_id'])) {
            return false;
        }
        $step = (int) $request->fields['current_step'];
        $next = Rules::afterDecision($step, (int) $request->fields['total_steps'], $approve);
        if ($next['apply']) {
            $after = array_map(
                static fn (array $change): string => $change['after'],
                self::decodeChanges($request->fields)
            );
            if (!Rules::fitsScale($after, Risk::getProbabilities(), Risk::getImpacts())) {
                self::close($request, Rules::STATUS_CANCELLED);
                AuditLog::record('approval_decision', Risk::class, $risk->getID(), 0, 'denied', [
                    'request' => $requestId, 'reason' => 'scale_changed',
                ]);
                Session::addMessageAfterRedirect(htmlescape(__(
                    'The size of the risk matrix has changed since the request: it was cancelled. Change the rating '
                        . 'again on the risk.',
                    'grcmanager'
                )), false, ERROR);

                return false;
            }
            self::$applying = true;
            try {
                $applied = $risk->update(['id' => $risk->getID(), '_no_message' => true] + $after);
            } finally {
                self::$applying = false;
            }
            if (!$applied) {
                Session::addMessageAfterRedirect(htmlescape(__(
                    'The rating could not be applied: the request stays at this step.',
                    'grcmanager'
                )), false, ERROR);

                return false;
            }
        }
        $groups = self::decodeGroups($request->fields);
        $DB->insert(Tables::DECISIONS, [
            'plugin_grcmanager_riskratingrequests_id' => $requestId,
            'step'          => $step,
            'groups_id'     => $groups[$step - 1] ?? 0,
            'users_id'      => $usersId,
            'users_id_substitute' => max(0, $substituteId),
            'decision'      => $approve ? Rules::DECISION_APPROVED : Rules::DECISION_REJECTED,
            'comment'       => mb_substr(trim($comment), 0, 2000),
            'date_creation' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ]);
        if ($next['status'] === Rules::STATUS_PENDING) {
            $request->update(['id' => $requestId, 'current_step' => $next['step']]);
        } else {
            self::close($request, $next['status']);
        }
        AuditLog::record('approval_decision', Risk::class, $risk->getID(), 0, 'success', [
            'request' => $requestId, 'step' => $step, 'decision' => $approve ? 'approved' : 'rejected',
            'status'  => $next['status'],
        ] + ($substituteId > 0 ? ['substitute' => $substituteId] : []));
        if ($substituteId > 0) {
            // Issue #1361 : journal des décisions déléguées (#618), comme les approbations de politique.
            Delegation::record(
                DelegationRules::TYPE_RATING_APPROVAL,
                Risk::class,
                $risk->getID(),
                (int) ($risk->fields['entities_id'] ?? 0),
                sprintf(
                    __('%1$s: %2$s'),
                    (string) ($risk->fields['title'] ?? ''),
                    sprintf(__('Step %1$d of %2$d', 'grcmanager'), $step, (int) $request->fields['total_steps'])
                ),
                $approve ? Rules::DECISION_APPROVED : Rules::DECISION_REJECTED,
                $usersId,
                $substituteId
            );
        }
        $risk->getFromDB($risk->getID());
        $options = ['entities_id' => (int) ($risk->fields['entities_id'] ?? 0), 'rating_request_id' => $requestId];
        NotificationEvent::raiseEvent(
            $next['status'] === Rules::STATUS_PENDING ? self::REQUEST_EVENT : self::DECISION_EVENT,
            $risk,
            $options
        );

        return true;
    }

    /** Retrait par son auteur ou par une personne qui peut modifier le risque. */
    public static function withdraw(int $requestId, int $usersId): bool
    {
        return SourceLock::run(
            Tables::REQUESTS,
            $requestId,
            static fn (): bool => self::withdrawLocked($requestId, $usersId)
        ) ?? false;
    }

    /** Corps de withdraw(), exécuté sous le verrou de l'élément source. */
    private static function withdrawLocked(int $requestId, int $usersId): bool
    {
        $request = new self();
        if (!$request->getFromDB($requestId) || !Rules::isOpen((string) $request->fields['status'])) {
            return false;
        }
        $risk = new Risk();
        $riskId = (int) $request->fields['plugin_grcmanager_risks_id'];
        $isAuthor = (int) $request->fields['users_id'] === $usersId;
        if (!$isAuthor && !$risk->can($riskId, UPDATE)) {
            return false;
        }
        self::close($request, Rules::STATUS_WITHDRAWN);
        AuditLog::record('approval_decision', Risk::class, $riskId, 0, 'success', [
            'request' => $requestId, 'status' => Rules::STATUS_WITHDRAWN,
        ]);

        return true;
    }

    /**
     * Désactivation de la validation : les demandes en attente sont annulées (la cotation peut de
     * nouveau être modifiée directement, leur valeur « avant » ne vaudrait plus).
     */
    public static function cancelAllPending(): int
    {
        global $DB;

        $count = 0;
        foreach ($DB->request(['FROM' => Tables::REQUESTS, 'WHERE' => ['status' => Rules::STATUS_PENDING]]) as $row) {
            $request = new self();
            $request->fields = $row;
            self::close($request, Rules::STATUS_CANCELLED);
            AuditLog::record('approval_decision', Risk::class, (int) $row['plugin_grcmanager_risks_id'], 0, 'success', [
                'request' => (int) $row['id'], 'status' => Rules::STATUS_CANCELLED, 'reason' => 'disabled',
            ]);
            $count++;
        }

        return $count;
    }

    private static function close(self $request, string $status): void
    {
        $request->update([
            'id'            => (int) $request->fields['id'],
            'status'        => $status,
            'date_decision' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ]);
    }

    /** Suppression avec le risque (Risk::post_purgeItem()). */
    public static function forgetRisk(int $riskId): void
    {
        global $DB;

        $ids = [];
        $iterator = $DB->request(['SELECT' => ['id'], 'FROM' => Tables::REQUESTS, 'WHERE' => [
            'plugin_grcmanager_risks_id' => $riskId,
        ]]);
        foreach ($iterator as $row) {
            $ids[] = (int) $row['id'];
        }
        if ($ids !== []) {
            $DB->delete(Tables::DECISIONS, ['plugin_grcmanager_riskratingrequests_id' => $ids]);
            $DB->delete(Tables::REQUESTS, ['id' => $ids]);
        }
    }

    // ------------------------------------------------------------------------------------------
    // Lecture.
    // ------------------------------------------------------------------------------------------

    /** @return array<string, mixed>|null demande en attente du risque */
    public static function pendingForRisk(int $riskId): ?array
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => Tables::REQUESTS,
            'WHERE' => ['plugin_grcmanager_risks_id' => $riskId, 'status' => Rules::STATUS_PENDING],
            'ORDER' => 'id DESC',
            'LIMIT' => 1,
        ])->current();

        return is_array($row) ? $row : null;
    }

    /** @return list<array<string, mixed>> demandes du risque, les plus récentes d'abord */
    public static function forRisk(int $riskId): array
    {
        global $DB;

        $rows = [];
        $iterator = $DB->request([
            'FROM'  => Tables::REQUESTS,
            'WHERE' => ['plugin_grcmanager_risks_id' => $riskId],
            'ORDER' => 'id DESC',
        ]);
        foreach ($iterator as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> décisions d'une demande, dans l'ordre des étapes */
    public static function decisions(int $requestId): array
    {
        global $DB;

        $rows = [];
        $iterator = $DB->request([
            'FROM'  => Tables::DECISIONS,
            'WHERE' => ['plugin_grcmanager_riskratingrequests_id' => $requestId],
            'ORDER' => ['step ASC', 'id ASC'],
        ]);
        foreach ($iterator as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Demandes en attente que la personne peut trancher : membre du groupe de l'étape en cours, pas
     * l'auteur, pas déjà valideur d'une étape, et lecture du risque (droit et entité).
     *
     * @return list<array<string, mixed>> lignes de la demande, avec le titre du risque (risk_title)
     */
    public static function pendingForUser(int $usersId): array
    {
        global $DB;

        if ($usersId <= 0 || !Risk::canView()) {
            return [];
        }
        $groups = self::userGroups($usersId);
        if ($groups === []) {
            return [];
        }
        $list = [];
        foreach ($DB->request(['FROM' => Tables::REQUESTS, 'WHERE' => ['status' => Rules::STATUS_PENDING]]) as $row) {
            $stepGroup = self::decodeGroups($row)[(int) $row['current_step'] - 1] ?? 0;
            if (!in_array($stepGroup, $groups, true) || !self::canDecide($row, $usersId, $groups)) {
                continue;
            }
            $risk = new Risk();
            if (!$risk->can((int) $row['plugin_grcmanager_risks_id'], READ)) {
                continue;
            }
            $list[] = $row + ['risk_title' => (string) $risk->fields['title']];
        }

        return $list;
    }

    /**
     * Issue #1361 : demandes en attente d'un valideur absent que $substituteId remplace en ce moment
     * (type « Validation de la cotation des risques »), que le suppléant peut trancher pour son
     * compte et dont il peut lire le risque. Chaque ligne porte le titre du risque (risk_title) et le
     * titulaire (on_behalf_of, on_behalf_name, absent_until).
     *
     * @return list<array<string, mixed>>
     */
    public static function pendingOnBehalf(int $substituteId): array
    {
        global $DB;

        if ($substituteId <= 0 || !Risk::canView()) {
            return [];
        }
        $holders = Delegation::holdersFor($substituteId, DelegationRules::TYPE_RATING_APPROVAL);
        if ($holders === []) {
            return [];
        }
        $list = [];
        foreach ($DB->request(['FROM' => Tables::REQUESTS, 'WHERE' => ['status' => Rules::STATUS_PENDING]]) as $row) {
            // Déjà dans sa propre file (pendingForUser()) : il la tranche en son nom.
            if (self::canDecide($row, $substituteId)) {
                continue;
            }
            foreach ($holders as $holderId => $period) {
                if (!self::canDecideOnBehalf($row, $holderId, $substituteId)) {
                    continue;
                }
                $risk = new Risk();
                if (!$risk->can((int) $row['plugin_grcmanager_risks_id'], READ)) {
                    break;
                }
                $list[] = $row + [
                    'risk_title'     => (string) $risk->fields['title'],
                    'on_behalf_of'   => $holderId,
                    'on_behalf_name' => getUserName($holderId),
                    'absent_until'   => (string) Html::convDateTime($period['end']),
                ];
                // Une ligne par demande : le premier titulaire suffit pour la trancher.
                break;
            }
        }

        return $list;
    }

    /**
     * Personnes du groupe de l'étape en cours qui peuvent trancher (destinataires de la
     * notification de demande), et suppléants en cours de ses membres absents (issue #1361).
     *
     * @param array<string, mixed> $request
     * @return list<int>
     */
    public static function stepDeciders(array $request): array
    {
        global $DB;

        $group = self::decodeGroups($request)[(int) $request['current_step'] - 1] ?? 0;
        if ($group <= 0) {
            return [];
        }
        $users = [];
        $iterator = $DB->request(['SELECT' => ['users_id'], 'FROM' => 'glpi_groups_users', 'WHERE' => [
            'groups_id' => $group,
        ]]);
        foreach ($iterator as $row) {
            $usersId = (int) $row['users_id'];
            if (self::canDecide($request, $usersId, [$group])) {
                $users[] = $usersId;
            }
            // Issue #1361 : le suppléant d'un membre absent est prévenu comme lui.
            foreach (Delegation::substitutesOf($usersId, DelegationRules::TYPE_RATING_APPROVAL) as $substituteId) {
                if (self::canDecideOnBehalf($request, $usersId, $substituteId)) {
                    $users[] = $substituteId;
                }
            }
        }

        return array_values(array_unique($users));
    }

    /**
     * @param array<string, mixed> $request
     * @param list<int>|null $userGroups groupes de la personne, lus si absents
     */
    public static function canDecide(array $request, int $usersId, ?array $userGroups = null): bool
    {
        if (!Rules::isOpen((string) ($request['status'] ?? ''))) {
            return false;
        }
        $stepGroup = self::decodeGroups($request)[(int) ($request['current_step'] ?? 1) - 1] ?? 0;

        return Rules::canDecide(
            $usersId,
            (int) ($request['users_id'] ?? 0),
            $stepGroup > 0 && in_array($stepGroup, $userGroups ?? self::userGroups($usersId), true),
            self::previousDeciders($request)
        );
    }

    /**
     * Issue #1361 : $substituteId peut-il trancher l'étape en cours pour le compte du titulaire
     * absent $holderId ? Délégation en cours pour ce type (Delegation), titulaire membre du groupe
     * de l'étape, ni l'un ni l'autre auteur de la demande ni déjà décideur d'une étape.
     *
     * @param array<string, mixed> $request
     */
    public static function canDecideOnBehalf(array $request, int $holderId, int $substituteId): bool
    {
        if (
            !Rules::isOpen((string) ($request['status'] ?? ''))
            || !Delegation::isSubstituteOf($substituteId, $holderId, DelegationRules::TYPE_RATING_APPROVAL)
        ) {
            return false;
        }
        $stepGroup = self::decodeGroups($request)[(int) ($request['current_step'] ?? 1) - 1] ?? 0;

        return DelegationRules::canDecideRatingOnBehalf(
            $substituteId,
            $holderId,
            (int) ($request['users_id'] ?? 0),
            $stepGroup > 0 && in_array($stepGroup, self::userGroups($holderId), true),
            self::previousDeciders($request)
        );
    }

    /**
     * Personnes qui ont déjà tranché une étape de la demande : titulaires et suppléants (issue #1361 :
     * un suppléant qui a tranché une étape ne tranche pas la suivante, même en son nom).
     *
     * @param array<string, mixed> $request
     * @return list<int>
     */
    private static function previousDeciders(array $request): array
    {
        $users = [];
        foreach (self::decisions((int) ($request['id'] ?? 0)) as $decision) {
            $users[] = (int) $decision['users_id'];
            if ((int) ($decision['users_id_substitute'] ?? 0) > 0) {
                $users[] = (int) $decision['users_id_substitute'];
            }
        }

        return array_values(array_unique($users));
    }

    /**
     * Issue #1361 : titulaires absents pour le compte desquels $substituteId peut trancher l'étape en
     * cours de la demande (vide s'il la tranche en son nom ou ne peut pas la trancher).
     *
     * @param array<string, mixed> $request
     * @return list<array{id: int, name: string, until: string}>
     */
    public static function onBehalfChoices(array $request, int $substituteId): array
    {
        if (
            $substituteId <= 0
            || !Rules::isOpen((string) ($request['status'] ?? ''))
            || self::canDecide($request, $substituteId)
        ) {
            return [];
        }
        $choices = [];
        foreach (Delegation::holdersFor($substituteId, DelegationRules::TYPE_RATING_APPROVAL) as $holderId => $period) {
            if (self::canDecideOnBehalf($request, $holderId, $substituteId)) {
                $choices[] = [
                    'id'    => $holderId,
                    'name'  => getUserName($holderId),
                    'until' => (string) Html::convDateTime($period['end']),
                ];
            }
        }

        return $choices;
    }

    /** @return list<int> groupes dont la personne est membre */
    private static function userGroups(int $usersId): array
    {
        global $DB;

        $groups = [];
        $iterator = $DB->request(['SELECT' => ['groups_id'], 'FROM' => 'glpi_groups_users', 'WHERE' => [
            'users_id' => $usersId,
        ]]);
        foreach ($iterator as $row) {
            $groups[] = (int) $row['groups_id'];
        }

        return $groups;
    }

    /**
     * @param array<string, mixed> $request
     * @return list<int>
     */
    private static function decodeGroups(array $request): array
    {
        $decoded = json_decode((string) ($request['step_groups'] ?? ''), true);

        return array_values(array_map('intval', is_array($decoded) ? $decoded : []));
    }

    /**
     * @param array<string, mixed> $request
     * @return array<string, array{before: string, after: string}>
     */
    private static function decodeChanges(array $request): array
    {
        $decoded = json_decode((string) ($request['changes'] ?? ''), true);
        $changes = [];
        foreach (is_array($decoded) ? $decoded : [] as $field => $change) {
            if (in_array($field, Rules::FIELDS, true) && is_array($change)) {
                $changes[$field] = [
                    'before' => (string) ($change['before'] ?? ''),
                    'after'  => (string) ($change['after'] ?? ''),
                ];
            }
        }

        return $changes;
    }

    // ------------------------------------------------------------------------------------------
    // Affichage.
    // ------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: string}> libellé et classe de badge des statuts */
    public static function statusStyles(): array
    {
        $grey = 'bg-secondary-subtle text-secondary-emphasis';
        $orange = 'bg-warning-subtle text-warning-emphasis';
        $green = 'bg-success-subtle text-success-emphasis';

        return [
            Rules::STATUS_PENDING   => [__('Awaiting validation', 'grcmanager'), $orange],
            Rules::STATUS_APPROVED  => [__('Approved and applied', 'grcmanager'), $green],
            Rules::STATUS_REJECTED  => [__('Rejected', 'grcmanager'), 'bg-danger-subtle text-danger-emphasis'],
            Rules::STATUS_WITHDRAWN => [__('Withdrawn', 'grcmanager'), $grey],
            Rules::STATUS_CANCELLED => [__('Cancelled', 'grcmanager'), $grey],
        ];
    }

    /**
     * Demande prête pour le gabarit : modifications, niveaux, étapes et décisions.
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    public static function present(array $request, int $usersId): array
    {
        $labels = [
            'probability'          => __('Probability', 'grcmanager'),
            'impact'               => __('Impact', 'grcmanager'),
            'residual_probability' => __('Residual probability', 'grcmanager'),
            'residual_impact'      => __('Residual impact', 'grcmanager'),
        ];
        $notAssessed = __('To be assessed', 'grcmanager');
        $values = [
            'probability' => Risk::getProbabilities() + Risk::getProbabilities(5),
            'impact'      => Risk::getImpacts() + Risk::getImpacts(5),
        ];
        $valueLabel = static function (string $field, string $value) use ($values, $notAssessed): string {
            if ($value === '') {
                return $notAssessed;
            }
            $list = str_ends_with($field, 'probability') ? $values['probability'] : $values['impact'];

            return (string) ($list[$value] ?? $value);
        };
        $changes = [];
        foreach (self::decodeChanges($request) as $field => $change) {
            $changes[] = [
                'label'  => $labels[$field],
                'before' => $valueLabel($field, $change['before']),
                'after'  => $valueLabel($field, $change['after']),
            ];
        }
        $levels = json_decode((string) ($request['levels'] ?? ''), true);
        $badge = static fn (mixed $level): ?array => is_string($level) && $level !== ''
            ? Risk::riskLevelBadgeData($level) : null;
        $decisions = [];
        foreach (self::decisions((int) $request['id']) as $decision) {
            $decisions[(int) $decision['step']] = $decision;
        }
        $steps = [];
        $groups = self::decodeGroups($request);
        $status = (string) $request['status'];
        foreach ($groups as $index => $groupId) {
            $number = $index + 1;
            $decision = $decisions[$number] ?? null;
            $state = match (true) {
                $decision !== null => (string) $decision['decision'],
                $status === Rules::STATUS_PENDING && $number === (int) $request['current_step'] => 'current',
                $status === Rules::STATUS_PENDING => 'waiting',
                default => 'skipped',
            };
            $steps[] = [
                'number'  => $number,
                'group'   => Dropdown::getDropdownName('glpi_groups', $groupId),
                'state'   => $state,
                // Issue #1361 : « X pour le compte de Y » quand un suppléant a tranché.
                'user'    => match (true) {
                    $decision === null => '',
                    (int) ($decision['users_id_substitute'] ?? 0) > 0 => Delegation::onBehalfLabel(
                        (int) $decision['users_id_substitute'],
                        (int) $decision['users_id']
                    ),
                    default => getUserName((int) $decision['users_id']),
                },
                'delegated' => $decision !== null && (int) ($decision['users_id_substitute'] ?? 0) > 0,
                'date'    => $decision !== null ? (string) Html::convDateTime($decision['date_creation']) : '',
                'comment' => $decision !== null ? (string) $decision['comment'] : '',
            ];
        }
        $style = self::statusStyles()[$status] ?? [$status, 'bg-secondary-subtle text-secondary-emphasis'];

        return [
            'id'              => (int) $request['id'],
            'status'          => $status,
            'status_label'    => $style[0],
            'status_class'    => $style[1],
            'requester'       => getUserName((int) $request['users_id']),
            'requested_at'    => (string) Html::convDateTime($request['date_creation']),
            'closed_at'       => (string) Html::convDateTime($request['date_decision']),
            'comment'         => (string) ($request['comment'] ?? ''),
            'changes'         => $changes,
            'initial_before'  => $badge($levels['before']['initial'] ?? null),
            'initial_after'   => $badge($levels['after']['initial'] ?? null),
            'residual_before' => $badge($levels['before']['residual'] ?? null),
            'residual_after'  => $badge($levels['after']['residual'] ?? null),
            'current_step'    => (int) $request['current_step'],
            'total_steps'     => (int) $request['total_steps'],
            'steps'           => $steps,
            'can_decide'      => self::canDecide($request, $usersId),
            // Issue #1361 : titulaires absents pour le compte desquels la personne peut trancher.
            'on_behalf'       => self::onBehalfChoices($request, $usersId),
            'is_author'       => (int) $request['users_id'] === $usersId,
        ];
    }

    /**
     * Variables du gabarit de la fiche du risque (_risk_rating_approval_fields.html.twig).
     *
     * @return array{rating_approval: array{enabled: bool, pending: array<string, mixed>|null, tab_url: string}}
     */
    public static function formData(Risk $risk, bool $isNew): array
    {
        $enabled = !$isNew && RatingApprovalSettings::isEnabled();
        $pending = $enabled ? self::pendingForRisk($risk->getID()) : null;

        return ['rating_approval' => [
            'enabled' => $enabled,
            'pending' => $pending === null ? null : [
                'step'  => (int) $pending['current_step'],
                'total' => (int) $pending['total_steps'],
            ],
            'tab_url' => $isNew ? '' : self::tabURL($risk->getID()),
        ]];
    }

    // ------------------------------------------------------------------------------------------
    // Onglet « Validation de la cotation » de la fiche du risque.
    // ------------------------------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Risk || $item->isNewItem() || !Risk::canView()) {
            return '';
        }
        $requests = self::forRisk($item->getID());
        if (!RatingApprovalSettings::isEnabled() && $requests === []) {
            return '';
        }
        $pending = count(array_filter(
            $requests,
            static fn (array $row): bool => Rules::isOpen((string) $row['status'])
        ));

        return self::createTabEntry(self::getTypeName(1), $pending, $item::class, self::getIcon());
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Risk || $item->isNewItem() || !Risk::canView() || !$item->can($item->getID(), READ)) {
            return false;
        }
        $usersId = (int) Session::getLoginUserID();
        $pending = null;
        $history = [];
        foreach (self::forRisk($item->getID()) as $row) {
            if (Rules::isOpen((string) $row['status']) && $pending === null) {
                $pending = self::present($row, $usersId);
            } else {
                $history[] = self::present($row, $usersId);
            }
        }
        TemplateRenderer::getInstance()->display('@grcmanager/_risk_rating_approval_tab.html.twig', [
            'enabled'      => RatingApprovalSettings::isEnabled(),
            'pending'      => $pending,
            'history'      => $history,
            'can_withdraw' => $pending !== null && ($pending['is_author'] || $item->can($item->getID(), UPDATE)),
            'risk_id'      => $item->getID(),
            'action'       => self::getActionURL(),
            'csrf_token'   => Csrf::token(),
        ]);

        return true;
    }
}
