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

namespace GlpiPlugin\Grcmanager\Services\Retention;

use Config;
use Document;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Compat\ReAuthentication;
use GlpiPlugin\Grcmanager\Install\RetentionTables;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Privacy\CitationScan;
use GlpiPlugin\Grcmanager\Services\Privacy\CitationsUnavailableException;
use GlpiPlugin\Grcmanager\Services\Privacy\PersonalDataEraser;
use GlpiPlugin\Grcmanager\Services\Privacy\RetentionDisposalRules as Rules;
use GlpiPlugin\Grcmanager\Services\Privacy\RetentionPeriod;
use Html;
use Profile_User;
use RuntimeException;
use Session;
use Throwable;
use User;

/**
 * Issue #1907, lot 2 : effacement des données GLPI arrivées à échéance, toujours lancé par une personne.
 *
 * - Désactivé par défaut ; droit dédié, accordé à personne à l'installation ; ligne validée par l'organisme.
 * - prepare() enregistre un aperçu : la liste exacte, l'échéance de chaque élément et ce qui est écarté.
 * - execute() ne traite que cette liste, une seule fois, après avoir tout revérifié élément par élément. Un
 *   élément modifié, protégé par une exception, cité comme preuve ou utilisé par un autre plugin est écarté
 *   avec la raison. Si les citations ne peuvent pas être lues, rien n'est effacé.
 * - Une opération interrompue ne reprend jamais : son procès-verbal liste ce qui n'a pas été traité.
 * - Documents : corbeille de GLPI (Document::delete()), jamais de suppression définitive. Comptes désactivés :
 *   moteur d'anonymisation de #1824, les tickets et leurs statistiques restent.
 * - L'opération exécutée est le procès-verbal : identifiants techniques et résultats, jamais de nom.
 */
final class RetentionDisposal
{
    public const RIGHT = 'plugin_grcmanager_gdpr_disposal';

    /** Droit d'effacer : la colonne « Supprimer définitivement » de la matrice des profils. */
    public const EXECUTE = PURGE;

    public const CONFIG_CONTEXT = 'plugin:grcmanager';

    public const ENABLED_KEY = 'retention_disposal_enabled';

    public const PREVIEW = 'preview';

    public const RUNNING = 'running';

    public const DONE = 'done';

    /** Résultat provisoire, écrit juste avant l'effacement : il ne reste que si l'opération est interrompue. */
    public const STARTED = 'started';

    private const DISPOSAL_FK = 'plugin_grcmanager_retentiondisposals_id';

    /** Champs dont dépend l'effacement d'un élément : tout changement depuis l'aperçu l'écarte. */
    private const STATE_FIELDS = [
        'Document' => [
            'name', 'filename', 'filepath', 'sha1sum', 'link', 'entities_id', 'is_recursive',
            'documentcategories_id', 'is_deleted', 'date_creation', 'date_mod',
        ],
        'User'     => [
            'name', 'authtype', 'auths_id', 'user_dn', 'is_deleted_ldap', 'is_active', 'is_deleted', 'date_mod',
        ],
    ];

    // ------------------------------------------------------------------ Réglage et droits.

    public static function isEnabled(): bool
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::ENABLED_KEY]);

        return (string) ($values[self::ENABLED_KEY] ?? '') === '1';
    }

    /** L'appelant a vérifié le droit de régler le plugin et le registre RGPD. */
    public static function setEnabled(bool $enabled): void
    {
        if ($enabled === self::isEnabled()) {
            return;
        }
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::ENABLED_KEY => $enabled ? '1' : '0']);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', [
            'changes' => [self::ENABLED_KEY => $enabled ? 1 : 0],
        ]);
    }

    public static function canExecute(): bool
    {
        return RetentionRule::canView() && (bool) Session::haveRight(self::RIGHT, self::EXECUTE);
    }

    /** Opération prévue par la ligne, vide si le plugin ne sait pas la faire. */
    public static function actionOf(RetentionRule $rule): string
    {
        return Rules::actionFor((string) $rule->fields['source'], (string) $rule->fields['final_action']);
    }

    /** Raison pour laquelle aucune opération n'est possible sur cette ligne, vide si elle l'est. */
    public static function refusal(RetentionRule $rule): string
    {
        return match (true) {
            !self::isEnabled() => __(
                'The disposal of due data is disabled. It is enabled in the plugin configuration.',
                'grcmanager'
            ),
            !self::canExecute() => __(
                'Your profile does not have the right to dispose of due data.',
                'grcmanager'
            ),
            (string) $rule->fields['source'] === 'ticket' => __(
                'Tickets are only listed: GLPI has no clean way to anonymize them without losing their statistics. '
                    . 'Anonymize the disabled account of the requester instead: the ticket keeps its links.',
                'grcmanager'
            ),
            self::actionOf($rule) === '' => __(
                'Only two final actions are available: "Deletion" for documents (moved to the trash) and '
                    . '"Anonymization" for disabled accounts.',
                'grcmanager'
            ),
            $rule->fields['last_review_date'] === null => __(
                'Your organisation must validate this period first (validation date of the line).',
                'grcmanager'
            ),
            default => RetentionDueItems::unavailable($rule, RetentionDueItems::VIEW_DUE) === ''
                ? '' : __('The due data of this line are not available to you.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Aperçu.

    /**
     * Enregistre l'aperçu de la page de la liste qui commence à $start. Aucune donnée GLPI n'est modifiée.
     *
     * @param CitationScan|null $scan recherche des citations, remplacée seulement par les tests
     * @return array{id: int, error: string}
     */
    public static function prepare(RetentionRule $rule, int $start, ?CitationScan $scan = null): array
    {
        global $DB;

        $error = self::refusal($rule);
        if ($error !== '') {
            return ['id' => 0, 'error' => $error];
        }
        $action = self::actionOf($rule);
        $itemtype = RetentionPeriod::SOURCES[(string) $rule->fields['source']];
        if (self::isPasswordNeeded($itemtype)) {
            return ['id' => 0, 'error' => self::passwordMessage()];
        }
        $ids = array_column(RetentionDueItems::page($rule, RetentionDueItems::VIEW_DUE, $start)['rows'], 'id');
        $scan ??= RetentionCitations::scan();
        try {
            $cited = $scan->reasons($itemtype, $ids);
            $context = $scan->context($itemtype, $ids);
        } catch (CitationsUnavailableException) {
            return ['id' => 0, 'error' => self::unverifiedMessage()];
        }
        $items = [];
        $left = Rules::LIMITS[$action];
        foreach ($ids as $id) {
            $startDate = RetentionDueItems::startOf($rule, $id);
            $reason = self::obstacle($itemtype, $id, $cited[$id] ?? '', $startDate);
            if ($reason === '' && $left-- <= 0) {
                continue;
            }
            $items[] = [
                'itemtype'    => $itemtype,
                'items_id'    => $id,
                'start_date'  => $startDate,
                'due_date'    => $startDate === null ? null : self::dueDate($rule, $startDate),
                'state_hash'  => $reason === '' ? self::stateOf($itemtype, $id, $context[$id] ?? []) : '',
                'fingerprint' => $reason === '' && $action === Rules::ANONYMIZE
                    ? PersonalDataEraser::plan($id)['fingerprint'] : '',
                'result'      => $reason,
            ];
        }
        if ($items === []) {
            return ['id' => 0, 'error' => __('No item to dispose of on this page of the list.', 'grcmanager')];
        }
        self::discardPreviews();
        $DB->insert(RetentionTables::DISPOSALS, [
            'plugin_grcmanager_retentionrules_id' => (int) $rule->getID(),
            'entities_id'   => Session::getActiveEntity(),
            'action'        => $action,
            'status'        => self::PREVIEW,
            'rule_hash'     => Rules::ruleHash($rule->fields),
            'rule_snapshot' => (string) json_encode(array_intersect_key($rule->fields, [
                'name' => 1, 'reference' => 1, 'start_point' => 1, 'duration_value' => 1, 'duration_unit' => 1,
                'final_action' => 1, 'last_review_date' => 1,
            ]), JSON_UNESCAPED_UNICODE),
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => date('Y-m-d H:i:s'),
        ]);
        $id = (int) $DB->insertId();
        foreach ($items as $item) {
            $DB->insert(RetentionTables::DISPOSAL_ITEMS, [self::DISPOSAL_FK => $id] + $item);
        }

        return ['id' => $id, 'error' => ''];
    }

    /** Aperçus jamais confirmés de la personne connectée, et ceux de plus d'un jour : rien n'a été fait. */
    private static function discardPreviews(): void
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => RetentionTables::DISPOSALS,
                'WHERE'  => [
                    'status' => self::PREVIEW,
                    'OR'     => [
                        ['users_id' => (int) Session::getLoginUserID()],
                        ['date_creation' => ['<', date('Y-m-d H:i:s', time() - DAY_TIMESTAMP)]],
                    ],
                ],
            ]) as $row
        ) {
            $ids[] = (int) $row['id'];
        }
        if ($ids !== []) {
            $DB->delete(RetentionTables::DISPOSAL_ITEMS, [self::DISPOSAL_FK => $ids]);
            $DB->delete(RetentionTables::DISPOSALS, ['id' => $ids, 'status' => self::PREVIEW]);
        }
    }

    // ------------------------------------------------------------------ Exécution.

    /**
     * Exécute l'aperçu confirmé. L'appelant a vérifié le jeton CSRF et la confirmation explicite ; les
     * droits, l'auteur, l'âge de l'aperçu et chaque élément sont revérifiés ici.
     *
     * @param CitationScan|null $scan recherche des citations, remplacée seulement par les tests
     * @return string raison du refus ou de l'interruption, vide si l'opération a eu lieu en entier
     */
    public static function execute(int $id, ?CitationScan $scan = null): string
    {
        global $DB;

        $operation = self::readable($id);
        if (
            $operation === null || $operation['status'] !== self::PREVIEW
            || (int) $operation['users_id'] !== (int) Session::getLoginUserID()
            || !Rules::isPreviewValid((string) $operation['date_creation'], date('Y-m-d H:i:s'))
        ) {
            return __('This preview can no longer be confirmed: prepare a new one.', 'grcmanager');
        }
        // GLPI 12 : sans mot de passe ressaisi, chaque compte paraîtrait introuvable et l'aperçu serait perdu.
        if ($operation['action'] === Rules::ANONYMIZE && self::isPasswordNeeded('User')) {
            return self::passwordMessage();
        }
        $ruleId = (int) $operation['plugin_grcmanager_retentionrules_id'];
        $rule = new RetentionRule();
        $sameRule = $rule->can($ruleId, READ)
            && hash_equals((string) $operation['rule_hash'], Rules::ruleHash($rule->fields));
        $error = $sameRule ? self::refusal($rule) : (self::isEnabled() && self::canExecute() ? '' : __(
            'The disposal is disabled, or your profile does not have the right.',
            'grcmanager'
        ));
        if ($error !== '') {
            AuditLog::record('retention_disposal', RetentionRule::class, $ruleId, 0, 'denied', ['operation' => $id]);

            return $error;
        }
        $pending = array_values(array_filter(
            self::items($id),
            static fn (array $item): bool => (string) $item['result'] === ''
        ));
        $scan ??= RetentionCitations::scan();
        if ($sameRule && $pending !== []) {
            try {
                // Avant de commencer : si les citations sont illisibles, l'aperçu reste confirmable.
                $scan->reasons(
                    (string) $pending[0]['itemtype'],
                    array_map('intval', array_column($pending, 'items_id'))
                );
            } catch (CitationsUnavailableException) {
                return self::unverifiedMessage();
            }
        }
        // Verrou tenu par la connexion : s'il est libre alors que l'opération est « en cours », elle a été
        // interrompue. Une seule exécution, même si le formulaire est envoyé deux fois.
        $lock = self::lockName($id);
        if (!$DB->getLock($lock)) {
            return __('This preview can no longer be confirmed: prepare a new one.', 'grcmanager');
        }
        try {
            return self::run($operation, $sameRule ? $rule : null, $pending, $scan);
        } finally {
            $DB->releaseLock($lock);
        }
    }

    /**
     * Passe l'aperçu en exécution, une seule fois, puis traite ses éléments.
     *
     * @param array<string, mixed> $operation
     * @param RetentionRule|null $rule null si la ligne du référentiel a changé : tout est écarté
     * @param list<array<string, mixed>> $pending
     */
    private static function run(array $operation, ?RetentionRule $rule, array $pending, CitationScan $scan): string
    {
        global $DB;

        $id = (int) $operation['id'];
        $DB->update(
            RetentionTables::DISPOSALS,
            ['status' => self::RUNNING, 'date_execution' => date('Y-m-d H:i:s')],
            ['id' => $id, 'status' => self::PREVIEW]
        );
        if ($DB->affectedRows() !== 1) {
            return __('This preview can no longer be confirmed: prepare a new one.', 'grcmanager');
        }
        // Première ligne du journal : elle reste même si l'opération est coupée avant la fin.
        $ruleId = (int) $operation['plugin_grcmanager_retentionrules_id'];
        $details = ['operation' => $id, 'action' => (string) $operation['action']];
        AuditLog::record('retention_disposal', RetentionRule::class, $ruleId, 0, 'success', $details + [
            'state' => 'started', 'items' => count($pending),
        ]);
        $done = [];
        $handled = 0;
        $error = '';
        $cause = '';
        try {
            foreach ($pending as $item) {
                $result = $rule === null ? 'rule_changed' : self::dispose($rule, $item, $scan);
                self::record($item, $result);
                $handled++;
                if ($result === self::DONE) {
                    $done[] = (int) $item['items_id'];
                }
            }
            $DB->update(RetentionTables::DISPOSALS, ['status' => self::DONE], ['id' => $id]);
        } catch (Throwable $e) {
            $cause = $e::class;
            // L'opération reste « en cours » sans verrou : son procès-verbal la dit interrompue.
            $error = __(
                'The operation was interrupted: its report lists the items that were not handled.',
                'grcmanager'
            );
        }
        AuditLog::record('retention_disposal', RetentionRule::class, $ruleId, 0, 'success', $details + [
            'state'   => $error === '' ? 'finished' : 'interrupted', 'done' => $done,
            'skipped' => $handled - count($done), 'not_handled' => count($pending) - $handled,
            'interrupted_by' => $cause,
        ]);

        return $error;
    }

    /** @param array<string, mixed> $item */
    private static function record(array $item, string $result): void
    {
        global $DB;

        if (!$DB->update(RetentionTables::DISPOSAL_ITEMS, ['result' => $result], ['id' => (int) $item['id']])) {
            throw new RuntimeException('result');
        }
    }

    private static function lockName(int $id): string
    {
        return 'grcmanager_disposal_' . $id;
    }

    /**
     * Opération restée « en cours » alors que plus aucune connexion n'y travaille (erreur, délai dépassé,
     * arrêt du serveur). Elle ne reprend jamais : execute() n'accepte qu'un aperçu.
     *
     * @param array<string, mixed> $operation
     */
    private static function isInterrupted(array $operation): bool
    {
        global $DB;

        $lock = self::lockName((int) $operation['id']);
        if ($operation['status'] !== self::RUNNING || !$DB->getLock($lock)) {
            return false;
        }
        // Relu sous le verrou : l'opération a pu se terminer depuis la lecture de $operation.
        $status = $DB->request([
            'SELECT' => ['status'], 'FROM' => RetentionTables::DISPOSALS, 'WHERE' => ['id' => (int) $operation['id']],
        ])->current()['status'] ?? '';
        $DB->releaseLock($lock);

        return $status === self::RUNNING;
    }

    private static function isPasswordNeeded(string $itemtype): bool
    {
        return $itemtype === 'User' && User::canView() && ReAuthentication::isNeeded(User::class);
    }

    private static function passwordMessage(): string
    {
        return __(
            'GLPI asks for your password again before reading accounts. Nothing was done; an existing preview is '
                . 'kept. Open the list again and enter your password.',
            'grcmanager'
        );
    }

    private static function unverifiedMessage(): string
    {
        return __(
            'Nothing was erased: GRC Manager could not check everything that uses these items (list of tables, '
                . 'columns or query unavailable). Try again later, or ask your administrator to check the database.',
            'grcmanager'
        );
    }

    /**
     * Traite un élément de l'aperçu, revérifié juste avant.
     *
     * @param array<string, mixed> $item
     * @return string DONE, ou la raison pour laquelle il est écarté
     */
    private static function dispose(RetentionRule $rule, array $item, CitationScan $scan): string
    {
        $itemtype = (string) $item['itemtype'];
        $id = (int) $item['items_id'];
        $startDate = RetentionDueItems::startOf($rule, $id);
        try {
            $cited = $scan->reasons($itemtype, [$id])[$id] ?? '';
            $context = $scan->context($itemtype, [$id])[$id] ?? [];
        } catch (CitationsUnavailableException) {
            return 'unverified';
        }
        $reason = self::obstacle($itemtype, $id, $cited, $startDate);
        if ($reason !== '') {
            return $reason;
        }
        if (
            $startDate !== (string) $item['start_date']
            || !hash_equals((string) $item['state_hash'], self::stateOf($itemtype, $id, $context))
        ) {
            return 'changed';
        }
        self::record($item, self::STARTED);
        if ($itemtype === 'User') {
            $result = PersonalDataEraser::execute($id, (string) $item['fingerprint']);

            return $result['done'] ? self::DONE : ($result['reason'] === 'changed' ? 'changed' : 'error');
        }

        // Corbeille de GLPI : le document et son fichier restent récupérables.
        return (new Document())->delete(['id' => $id], false) ? self::DONE : 'error';
    }

    /**
     * Raison qui empêche d'effacer un élément à l'instant présent, vide sinon.
     *
     * @param string $cited raison de CitationScan::reasons(), vide si rien ne cite l'élément
     * @param string|null $startDate point de départ relu, null si l'élément n'est plus à échéance
     */
    private static function obstacle(string $itemtype, int $id, string $cited, ?string $startDate): string
    {
        $item = RetentionExceptions::readable($itemtype, $id);

        return match (true) {
            $item === null                                => 'not_found',
            RetentionExceptions::isActive($itemtype, $id) => 'exception',
            $cited !== ''                                 => $cited,
            $item instanceof User                         => self::accountObstacle($item),
            !$item->can($id, DELETE)                      => 'no_right',
            default                                       => '',
        } ?: ($startDate === null ? 'changed' : '');
    }

    /** Un compte se modifie dans toutes ses entités à la fois : il faut avoir accès à chacune. */
    private static function accountObstacle(User $account): string
    {
        global $CFG_GLPI;

        $id = (int) $account->getID();
        if ($id === (int) Session::getLoginUserID() || $id === (int) ($CFG_GLPI['system_user'] ?? 0)) {
            return 'protected';
        }
        if (
            !$account->can($id, UPDATE)
            || !Session::haveAccessToAllOfEntities(Profile_User::getUserEntities($id, false))
        ) {
            return 'no_right';
        }
        // Encore présent dans l'annuaire : la synchronisation recréerait la personne.
        if (!empty($account->fields['user_dn']) && (int) ($account->fields['is_deleted_ldap'] ?? 0) !== 1) {
            return 'directory';
        }

        return '';
    }

    /** @param array<string, int> $context ce qui mentionne l'élément : un lien ajouté depuis l'aperçu l'écarte */
    private static function stateOf(string $itemtype, int $id, array $context): string
    {
        $item = RetentionExceptions::readable($itemtype, $id);

        return $item === null ? '' : Rules::stateHash(
            ['_context' => (string) json_encode($context)] + $item->fields,
            [...self::STATE_FIELDS[$itemtype], '_context']
        );
    }

    private static function dueDate(RetentionRule $rule, string $startDate): ?string
    {
        return RetentionPeriod::dueDate(
            $startDate,
            (int) $rule->fields['duration_value'],
            (string) $rule->fields['duration_unit']
        );
    }

    // ------------------------------------------------------------------ Lecture (aperçu et procès-verbal).

    /**
     * Opération que la personne peut lire : la sienne, ou celle d'une de ses entités une fois exécutée.
     *
     * @return array<string, mixed>|null
     */
    public static function readable(int $id): ?array
    {
        global $DB;

        if ($id <= 0 || !RetentionRule::canView()) {
            return null;
        }
        $row = $DB->request(['FROM' => RetentionTables::DISPOSALS, 'WHERE' => ['id' => $id]])->current();
        if (!is_array($row)) {
            return null;
        }
        $own = (int) $row['users_id'] === (int) Session::getLoginUserID();
        $shared = $row['status'] !== self::PREVIEW && Session::haveAccessToEntity((int) $row['entities_id']);

        return $own || $shared ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function items(int $id): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => RetentionTables::DISPOSAL_ITEMS,
            'WHERE' => [self::DISPOSAL_FK => $id],
            'ORDER' => ['due_date', 'id'],
        ]), false));
    }

    /**
     * Opération prête à afficher. Les noms ne sont lus que pour un aperçu, jamais enregistrés.
     *
     * @param array<string, mixed> $operation
     * @param CitationScan|null $scan recherche des citations, remplacée seulement par les tests
     * @return array<string, mixed>
     */
    public static function view(array $operation, ?CitationScan $scan = null): array
    {
        $preview = $operation['status'] === self::PREVIEW;
        $interrupted = self::isInterrupted($operation);
        $items = self::items((int) $operation['id']);
        $context = [];
        $warning = '';
        if ($preview && $items !== []) {
            try {
                $context = ($scan ?? RetentionCitations::scan())->context(
                    (string) $items[0]['itemtype'],
                    array_map('intval', array_column($items, 'items_id'))
                );
            } catch (CitationsUnavailableException) {
                $warning = self::unverifiedMessage();
            }
        }
        $rule = json_decode((string) $operation['rule_snapshot'], true);
        $rule = is_array($rule) ? $rule : [];
        $reasons = self::results();
        $rows = [];
        $counts = ['pending' => 0, 'done' => 0, 'skipped' => 0];
        foreach ($items as $item) {
            $result = (string) $item['result'];
            $result = $result === self::STARTED && !$interrupted ? '' : $result;
            $counts[match ($result) {
                '', self::STARTED => 'pending',
                self::DONE        => 'done',
                default           => 'skipped',
            }]++;
            $object = $preview
                ? RetentionExceptions::readable((string) $item['itemtype'], (int) $item['items_id']) : null;
            $rows[] = [
                'id'     => (int) $item['items_id'],
                'name'   => $object === null ? '' : RetentionDueItems::nameOf($object),
                'url'    => $object === null ? '' : $object::getFormURLWithID((int) $item['items_id']),
                'start'  => (string) Html::convDate($item['start_date']),
                'due'    => (string) Html::convDate($item['due_date']),
                'result' => $result,
                'label'  => $reasons[$result] ?? '',
                'used'   => RetentionCitations::label(
                    (string) $item['itemtype'],
                    $context[(int) $item['items_id']] ?? []
                ),
                'acknowledged' => $context[(int) $item['items_id']][CitationScan::OWN_PLUGIN] ?? 0,
            ];
        }

        return [
            'id'         => (int) $operation['id'],
            'status'     => (string) $operation['status'],
            'is_preview' => $preview,
            'interrupted' => $interrupted,
            'warning'    => $warning,
            'confirm'    => $preview && $warning === '' && $counts['pending'] > 0
                && Rules::isPreviewValid((string) $operation['date_creation'], date('Y-m-d H:i:s')),
            'action'     => (string) $operation['action'],
            'rule_id'    => (int) $operation['plugin_grcmanager_retentionrules_id'],
            'rule_name'  => (string) ($rule['name'] ?? ''),
            'reference'  => (string) ($rule['reference'] ?? ''),
            // Procès-verbal ancien ou incomplet : la durée appliquée est inconnue, elle n'est pas devinée.
            'period'     => isset($rule['duration_value'], $rule['duration_unit'])
                ? RetentionRule::periodLabel($rule) : NOT_AVAILABLE,
            'author'     => (string) getUserName((int) $operation['users_id']),
            'date'       => (string) Html::convDateTime($operation['date_execution'] ?? $operation['date_creation']),
            'type'       => (string) ($operation['action'] === Rules::ANONYMIZE
                ? User::getTypeName(Session::getPluralNumber()) : Document::getTypeName(Session::getPluralNumber())),
            'rows'       => $rows,
            'counts'     => $counts,
        ];
    }

    /**
     * Procès-verbaux des entités de la session, les plus récents d'abord.
     *
     * @return list<array{id: int, date: string, rule: string, action: string, author: string, interrupted: bool}>
     */
    public static function reports(int $limit = 20): array
    {
        global $DB;

        if (!RetentionRule::canView()) {
            return [];
        }
        $table = RetentionTables::DISPOSALS;
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => $table,
                'WHERE' => ['NOT' => ['status' => self::PREVIEW]] + getEntitiesRestrictCriteria($table),
                'ORDER' => 'id DESC',
                'LIMIT' => $limit,
            ]) as $row
        ) {
            $rule = json_decode((string) $row['rule_snapshot'], true);
            $rows[] = [
                'id'     => (int) $row['id'],
                'date'   => (string) Html::convDateTime($row['date_execution']),
                'rule'   => (string) (is_array($rule) ? $rule['name'] ?? '' : ''),
                'action' => (string) $row['action'],
                'author' => (string) getUserName((int) $row['users_id']),
                'interrupted' => self::isInterrupted($row),
            ];
        }

        return $rows;
    }

    /**
     * Échéances traitées depuis un an, et celles traitées dans les 90 jours (preuve A.5.34).
     *
     * @return array{handled: int, on_time: int}
     */
    public static function evidence(): array
    {
        global $DB;

        $items = RetentionTables::DISPOSAL_ITEMS;
        $operations = RetentionTables::DISPOSALS;
        $handled = 0;
        $onTime = 0;
        foreach (
            $DB->request([
                'SELECT'     => ["$items.due_date", "$operations.date_execution"],
                'FROM'       => $items,
                'INNER JOIN' => [$operations => ['ON' => [$items => self::DISPOSAL_FK, $operations => 'id']]],
                'WHERE'      => [
                    "$items.result"              => self::DONE,
                    "$operations.date_execution" => ['>=', date('Y-m-d', time() - 365 * DAY_TIMESTAMP)],
                ] + getEntitiesRestrictCriteria($operations),
            ]) as $row
        ) {
            $handled++;
            $limit = RetentionPeriod::dueDate((string) $row['due_date'], Rules::ON_TIME_DAYS, RetentionPeriod::DAY);
            $onTime += $limit !== null && substr((string) $row['date_execution'], 0, 10) <= $limit ? 1 : 0;
        }

        return ['handled' => $handled, 'on_time' => $onTime];
    }

    /**
     * @return array<string, string>
     */
    public static function results(): array
    {
        return [
            self::DONE     => __('Done', 'grcmanager'),
            'exception'    => __('Kept: a retention exception is in progress', 'grcmanager'),
            CitationScan::EVIDENCE     => __(
                'Kept: cited by a register, an approval, an incident or a data breach',
                'grcmanager'
            ),
            CitationScan::OTHER_PLUGIN => __('Kept: used by another plugin', 'grcmanager'),
            CitationScan::OPEN_ITIL    => __(
                'Kept: attached to a ticket, a problem or a change that is not closed',
                'grcmanager'
            ),
            'unverified'   => __('Kept: what uses this item could not be checked', 'grcmanager'),
            self::STARTED  => __('Interrupted while being handled: check this item yourself', 'grcmanager'),
            'no_right'     => __('Kept: your profile or your entities do not allow this change', 'grcmanager'),
            'protected'    => __('Kept: your own account, or an account GLPI needs', 'grcmanager'),
            'directory'    => __('Kept: the account is still in the directory (LDAP)', 'grcmanager'),
            'changed'      => __('Kept: changed since the preview, or no longer due', 'grcmanager'),
            'rule_changed' => __('Kept: the line of the schedule changed since the preview', 'grcmanager'),
            'not_found'    => __('Kept: item not found, or you can no longer read it', 'grcmanager'),
            'error'        => __('Kept: GLPI refused the operation', 'grcmanager'),
        ];
    }
}
