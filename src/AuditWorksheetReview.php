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

use Config;
use GlpiPlugin\Grcmanager\Install\AuditWorksheetTables as Tables;
use GlpiPlugin\Grcmanager\Services\Audit\ChecklistRules;
use GlpiPlugin\Grcmanager\Services\Audit\ProgrammeRules;
use GlpiPlugin\Grcmanager\Services\Audit\WorksheetReviewRules as Rules;
use Html;
use Log;
use Session;

/**
 * Issue #1905 : relecture des feuilles de travail d'un audit, sur les lignes de sa grille
 * (AuditChecklist). Un membre de l'équipe qui n'a pas renseigné la feuille la valide ; elle est alors
 * figée. La rouvrir demande un motif, inscrit au journal d'audit et dans l'historique de l'audit.
 *
 * Le préparateur, le relecteur et la date ne viennent jamais d'un formulaire : ils sont déduits de la
 * session par recordContribution(), review() et reopen(), seules méthodes à les écrire.
 */
final class AuditWorksheetReview
{
    /** Option : un audit interne ne se termine que si toutes ses feuilles sont validées. */
    public const CONFIG_KEY = 'audit_closure_needs_review';

    public const ACTION_REVIEW = 'worksheet_review';
    public const ACTION_REOPEN = 'worksheet_reopen';

    private const LOCK = 'grc_audit_line_';

    // ---------------------------------------------------------------------------------------------
    // Réglage
    // ---------------------------------------------------------------------------------------------

    public static function closureNeedsReview(): bool
    {
        $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::CONFIG_KEY]);

        return (string) ($values[self::CONFIG_KEY] ?? '0') === '1';
    }

    public static function setClosureNeedsReview(bool $needed): void
    {
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::CONFIG_KEY => $needed ? '1' : '0']);
    }

    // ---------------------------------------------------------------------------------------------
    // Équipe et contributeurs
    // ---------------------------------------------------------------------------------------------

    /**
     * Auditeur ou responsable de la fiche, ou auditeur ajouté à l'équipe. Une personne inscrite comme
     * audité ne relit aucune feuille de l'audit.
     */
    public static function isTeamAuditor(Audit $audit, int $usersId): bool
    {
        if ($usersId <= 0) {
            return false;
        }
        $roles = [];
        foreach (AuditTeam::getMembers($audit->getID()) as $member) {
            if ($member['users_id'] === $usersId) {
                $roles[] = $member['role'];
            }
        }
        if (in_array(AuditTeam::ROLE_AUDITEE, $roles, true)) {
            return false;
        }

        return in_array(AuditTeam::ROLE_AUDITOR, $roles, true)
            || in_array($usersId, [
                (int) ($audit->fields['users_id'] ?? 0),
                (int) ($audit->fields['users_id_responsible'] ?? 0),
            ], true);
    }

    /**
     * Événements des lignes, du plus ancien au plus récent.
     *
     * @param list<int> $lineIds
     * @return array<int, list<array<string, mixed>>>
     */
    private static function events(array $lineIds): array
    {
        global $DB;

        $events = [];
        if ($lineIds === []) {
            return $events;
        }
        foreach (
            $DB->request([
                'FROM'  => Tables::EVENTS,
                'WHERE' => ['plugin_grcmanager_auditchecklistitems_id' => $lineIds],
                'ORDER' => ['id'],
            ]) as $row
        ) {
            $events[(int) $row['plugin_grcmanager_auditchecklistitems_id']][] = $row;
        }

        return $events;
    }

    /**
     * Toutes les personnes qui ont renseigné la feuille, préparateur en tête. Une réouverture n'en
     * retire aucune.
     *
     * @param array<string, mixed>       $line
     * @param list<array<string, mixed>> $events
     * @return list<int>
     */
    private static function contributors(array $line, array $events): array
    {
        $ids = [(int) ($line['users_id_preparer'] ?? 0)];
        foreach ($events as $event) {
            if ((string) $event['event'] === Rules::EVENT_PREPARED) {
                $ids[] = (int) $event['users_id'];
            }
        }

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }

    // ---------------------------------------------------------------------------------------------
    // Écriture
    // ---------------------------------------------------------------------------------------------

    /**
     * Exécute une action seule sur la ligne : une feuille ne change pas pendant sa validation.
     *
     * @template T
     * @template B
     * @param callable(): T $action
     * @param B             $busy valeur renvoyée si la ligne est prise par quelqu'un d'autre
     * @return T|B
     */
    public static function locked(int $lineId, callable $action, mixed $busy): mixed
    {
        global $DB;

        $name = self::LOCK . $lineId;
        if (!$DB->getLock($name)) {
            return $busy;
        }
        try {
            return $action();
        } finally {
            $DB->releaseLock($name);
        }
    }

    /**
     * La personne connectée vient de renseigner la feuille. Le préparateur (premier contributeur) ne
     * change plus ensuite. Sous l'identité d'un autre, les deux comptes sont retenus.
     *
     * @param array<string, mixed> $line ligne avant l'enregistrement
     */
    public static function recordContribution(array $line): void
    {
        global $DB;

        $usersId = (int) Session::getLoginUserID();
        if ($usersId <= 0) {
            return;
        }
        $authors = [$usersId];
        if (Session::isImpersonateActive()) {
            $authors[] = (int) ($_SESSION['impersonator_id'] ?? 0);
        }
        foreach (array_unique(array_filter($authors)) as $author) {
            self::addEvent($line, Rules::EVENT_PREPARED, $author);
        }
        if ((int) ($line['users_id_preparer'] ?? 0) === 0) {
            $DB->update(AuditChecklist::TABLE, ['users_id_preparer' => $usersId], ['id' => (int) $line['id']]);
        }
    }

    /**
     * Valide la feuille au nom de la personne connectée. L'appelant a contrôlé le droit de modifier la
     * grille (AuditChecklist::canEditFor()) ; la séparation des rôles l'est ici.
     *
     * @return string message d'erreur, vide si la feuille est validée
     */
    public static function review(Audit $audit, int $lineId, string $fingerprint): string
    {
        return self::locked($lineId, static function () use ($audit, $lineId, $fingerprint): string {
            global $DB;

            $line = self::lineOf($audit, $lineId);
            if ($line === null) {
                return self::unknownMessage();
            }
            $usersId = (int) Session::getLoginUserID();
            $refusal = AuditChecklist::canEditFor($audit) ? Rules::refusal(
                $line,
                self::contributors($line, self::events([$lineId])[$lineId] ?? []),
                $usersId,
                self::isTeamAuditor($audit, $usersId),
                Session::isImpersonateActive()
            ) : Rules::REFUSED_TEAM;
            if ($refusal !== null) {
                if ($refusal !== Rules::REFUSED_ALREADY) {
                    self::log($audit, self::ACTION_REVIEW, $line, ['refusal' => $refusal], 'denied');
                }

                return self::refusalMessage($refusal);
            }
            $documents = AuditChecklist::lineDocuments([$lineId])[$lineId] ?? [];
            if (!hash_equals(Rules::fingerprint($line, $documents), $fingerprint)) {
                return self::refusalMessage(Rules::REFUSED_CHANGED);
            }
            if (!self::log($audit, self::ACTION_REVIEW, $line, [])) {
                return self::notLoggedMessage();
            }
            $DB->update(
                AuditChecklist::TABLE,
                ['users_id_reviewer' => $usersId, 'date_review' => self::now()],
                ['id' => $lineId]
            );
            self::addEvent($line, Rules::EVENT_REVIEWED, $usersId);
            self::history($audit, sprintf(
                __('Worksheet reviewed: %s', 'grcmanager'),
                AuditChecklist::lineTitle($line)
            ));
            MySpace::forgetCount();

            return '';
        }, self::busyMessage());
    }

    /**
     * Rouvre une feuille validée, avec un motif. Rien n'est rouvert si le journal d'audit ne peut pas
     * garder la trace.
     *
     * @return string message d'erreur, vide si la feuille est rouverte
     */
    public static function reopen(Audit $audit, int $lineId, mixed $reason): string
    {
        $reason = ProgrammeRules::cleanJustification($reason);

        return self::locked($lineId, static function () use ($audit, $lineId, $reason): string {
            global $DB;

            $line = self::lineOf($audit, $lineId);
            if ($line === null || !Rules::isReviewed($line)) {
                return self::unknownMessage();
            }
            $usersId = (int) Session::getLoginUserID();
            if (!AuditChecklist::canEditFor($audit) || !self::isTeamAuditor($audit, $usersId)) {
                return __('Only an auditor or the owner of this audit can reopen a worksheet.', 'grcmanager');
            }
            if (!ProgrammeRules::isValidJustification($reason)) {
                return sprintf(
                    __('Give the reason for reopening the worksheet (at least %d characters).', 'grcmanager'),
                    ProgrammeRules::MIN_JUSTIFICATION_LENGTH
                );
            }
            $trace = ['reason' => $reason, 'date_review' => (string) $line['date_review']];
            if (!self::log($audit, self::ACTION_REOPEN, $line, $trace)) {
                return self::notLoggedMessage();
            }
            $DB->update(
                AuditChecklist::TABLE,
                ['users_id_reviewer' => 0, 'date_review' => null],
                ['id' => $lineId]
            );
            self::addEvent($line, Rules::EVENT_REOPENED, $usersId, $reason);
            self::history($audit, sprintf(
                __('Worksheet reopened: %1$s (%2$s)', 'grcmanager'),
                AuditChecklist::lineTitle($line),
                $reason
            ));
            MySpace::forgetCount();

            return '';
        }, self::busyMessage());
    }

    /** Constat purgé alors qu'une feuille validée le citait : seul le lien disparaît, avec une trace. */
    public static function logRemovedFinding(int $findingId): void
    {
        global $DB;

        foreach (
            $DB->request([
                'FROM'  => AuditChecklist::TABLE,
                'WHERE' => ['plugin_grcmanager_nonconformities_id' => $findingId],
            ]) as $line
        ) {
            $audit = Rules::isReviewed($line)
                ? AuditChecklist::loadAudit((int) $line['plugin_grcmanager_audits_id']) : null;
            if ($audit !== null) {
                self::log($audit, 'remove_link', $line, ['nonconformity' => $findingId]);
            }
        }
    }

    /**
     * Ligne supprimée ou audit purgé : son historique part avec elle, le journal d'audit reste.
     *
     * @param list<int> $lineIds
     */
    public static function forgetLines(array $lineIds): void
    {
        global $DB;

        if ($lineIds !== []) {
            $DB->delete(Tables::EVENTS, ['plugin_grcmanager_auditchecklistitems_id' => $lineIds]);
        }
    }

    /**
     * Appelé avant la mise à jour d'un audit : si l'option est activée, un audit interne ne passe pas à
     * « Terminé » tant qu'une feuille de travail n'est pas validée.
     *
     * @param array<string, mixed> $input
     */
    public static function allowsUpdate(Audit $audit, array $input): bool
    {
        $oldStatus = (string) ($audit->fields['status'] ?? '');
        if (
            $audit->isNewItem()
            || !Rules::isClosure($oldStatus, (string) ($input['status'] ?? $oldStatus))
            || !AuditProgramme::isInternal($audit)
            || !self::closureNeedsReview()
        ) {
            return true;
        }
        $open = count(array_filter(
            AuditChecklist::getLines($audit->getID()),
            static fn (array $line): bool => !Rules::isReviewed($line)
        ));
        if ($open === 0) {
            return true;
        }
        Session::addMessageAfterRedirect(
            sprintf(
                _n(
                    'The audit cannot be completed: %d worksheet of its checklist is not reviewed yet.',
                    'The audit cannot be completed: %d worksheets of its checklist are not reviewed yet.',
                    $open,
                    'grcmanager'
                ),
                $open
            ),
            false,
            ERROR
        );

        return false;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function lineOf(Audit $audit, int $lineId): ?array
    {
        $line = AuditChecklist::getLine($lineId);

        return $line !== null && (int) $line['plugin_grcmanager_audits_id'] === $audit->getID() ? $line : null;
    }

    /**
     * @param array<string, mixed> $line
     */
    private static function addEvent(array $line, string $event, int $usersId, string $reason = ''): void
    {
        global $DB;

        $DB->insert(Tables::EVENTS, [
            'plugin_grcmanager_audits_id'              => (int) $line['plugin_grcmanager_audits_id'],
            'plugin_grcmanager_auditchecklistitems_id' => (int) $line['id'],
            'event'                                    => $event,
            'users_id'                                 => $usersId,
            'reason'                                   => $reason,
            'date_creation'                            => self::now(),
        ]);
    }

    /**
     * @param array<string, mixed> $line
     * @param array<string, mixed> $details
     */
    private static function log(
        Audit $audit,
        string $action,
        array $line,
        array $details,
        string $result = 'success'
    ): bool {
        return AuditLog::record($action, Audit::class, $audit->getID(), 0, $result, [
            'worksheet' => (int) $line['id'],
            'title'     => AuditChecklist::lineTitle($line),
            'preparer'  => (int) ($line['users_id_preparer'] ?? 0),
            'reviewer'  => (int) ($line['users_id_reviewer'] ?? 0),
        ] + $details);
    }

    private static function history(Audit $audit, string $message): void
    {
        Log::history(
            $audit->getID(),
            Audit::class,
            [0, '', mb_substr($message, 0, 255)],
            '',
            Log::HISTORY_LOG_SIMPLE_MESSAGE
        );
    }

    private static function now(): string
    {
        return (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
    }

    // ---------------------------------------------------------------------------------------------
    // Messages
    // ---------------------------------------------------------------------------------------------

    public static function frozenMessage(): string
    {
        return __(
            'This worksheet is reviewed and can no longer be changed: reopen it first, with a reason.',
            'grcmanager'
        );
    }

    private static function busyMessage(): string
    {
        return __('Someone else is changing this worksheet: try again.', 'grcmanager');
    }

    private static function unknownMessage(): string
    {
        return __('This worksheet no longer exists or its state has changed.', 'grcmanager');
    }

    private static function notLoggedMessage(): string
    {
        return __('The security audit log could not be written: nothing was changed.', 'grcmanager');
    }

    private static function refusalMessage(string $refusal): string
    {
        return match ($refusal) {
            Rules::REFUSED_ALREADY       => __('This worksheet is already reviewed.', 'grcmanager'),
            Rules::REFUSED_EMPTY         => __(
                'Nothing to review yet: give a result, or a comment that says why the item was not audited.',
                'grcmanager'
            ),
            Rules::REFUSED_NO_PREPARER   => __(
                'The person who prepared this worksheet is not known: an auditor must complete it first.',
                'grcmanager'
            ),
            Rules::REFUSED_IMPERSONATION => __(
                'A worksheet cannot be reviewed while impersonating another user.',
                'grcmanager'
            ),
            Rules::REFUSED_PREPARER      => __(
                'You filled in this worksheet: another auditor of the team must review it.',
                'grcmanager'
            ),
            Rules::REFUSED_AUDITEE       => __(
                'You were interviewed for this worksheet: another auditor of the team must review it.',
                'grcmanager'
            ),
            Rules::REFUSED_CHANGED       => __(
                'The worksheet has changed since you opened the page: read it again, then review it.',
                'grcmanager'
            ),
            default                      => __(
                'Only an auditor or the owner of this audit can review a worksheet.',
                'grcmanager'
            ),
        };
    }

    // ---------------------------------------------------------------------------------------------
    // Affichage
    // ---------------------------------------------------------------------------------------------

    /**
     * @return array<string, array{label: string, class: string, icon: string}>
     */
    public static function getStates(): array
    {
        return [
            Rules::STATE_TODO      => [
                'label' => __('To fill in', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis',
                'icon'  => 'ti-circle-dashed',
            ],
            Rules::STATE_TO_REVIEW => [
                'label' => __('Worksheet to review', 'grcmanager'),
                'class' => 'bg-yellow-subtle text-yellow-emphasis',
                'icon'  => 'ti-eye-check',
            ],
            Rules::STATE_REVIEWED  => [
                'label' => __('Worksheet reviewed', 'grcmanager'),
                'class' => 'bg-green-subtle text-green-emphasis',
                'icon'  => 'ti-lock-check',
            ],
        ];
    }

    /**
     * État de relecture de chaque ligne, pour l'onglet et le rapport PDF.
     *
     * @param list<array<string, mixed>> $lines
     * @param array<int, list<int>>      $documents documents par ligne (AuditChecklist::lineDocuments())
     * @return array<int, array<string, mixed>>
     */
    public static function present(?Audit $audit, array $lines, array $documents): array
    {
        $usersId = (int) Session::getLoginUserID();
        $canEdit = $audit !== null && AuditChecklist::canEditFor($audit);
        $inTeam = $audit !== null && self::isTeamAuditor($audit, $usersId);
        $events = self::events(array_map(static fn (array $line): int => (int) $line['id'], $lines));
        $states = self::getStates();
        $eventLabels = [
            Rules::EVENT_PREPARED => __('Filled in', 'grcmanager'),
            Rules::EVENT_REVIEWED => __('Worksheet reviewed', 'grcmanager'),
            Rules::EVENT_REOPENED => __('Reopened', 'grcmanager'),
        ];
        $names = [];
        $name = static function (int $id) use (&$names): string {
            return $names[$id] ??= $id > 0 ? (string) getUserName($id) : '';
        };
        $rows = [];
        foreach ($lines as $line) {
            $id = (int) $line['id'];
            $contributors = self::contributors($line, $events[$id] ?? []);
            $preparer = (int) $line['users_id_preparer'];
            $state = Rules::state($line);
            $refusal = Rules::refusal($line, $contributors, $usersId, $inTeam, Session::isImpersonateActive());
            $rows[$id] = [
                'reviewed'    => $state === Rules::STATE_REVIEWED,
                'state'       => $state,
                'badge'       => $states[$state],
                'preparer'    => $name($preparer),
                'others'      => array_map($name, array_values(array_diff($contributors, [$preparer]))),
                'reviewer'    => $name((int) $line['users_id_reviewer']),
                'date'        => (string) Html::convDateTime($line['date_review']),
                'can_review'  => $canEdit && $refusal === null,
                // Pourquoi le bouton manque, seulement quand il reste une relecture à faire.
                'why_not'     => $canEdit && $refusal !== null && $state === Rules::STATE_TO_REVIEW
                    ? self::refusalMessage($refusal) : '',
                'can_reopen'  => $canEdit && $inTeam && $state === Rules::STATE_REVIEWED,
                'fingerprint' => Rules::fingerprint($line, $documents[$id] ?? []),
                'history'     => array_map(static fn (array $event): array => [
                    'label'  => $eventLabels[(string) $event['event']] ?? (string) $event['event'],
                    'user'   => $name((int) $event['users_id']),
                    'date'   => (string) Html::convDateTime($event['date_creation']),
                    'reason' => (string) $event['reason'],
                ], $events[$id] ?? []),
            ];
        }

        return $rows;
    }

    /**
     * Audits non clos où des feuilles attendent la relecture de cette personne (Mon espace GRC).
     *
     * @return array<int, int> audit => nombre de feuilles
     */
    public static function awaiting(int $usersId): array
    {
        global $DB;

        $lines = [];
        foreach (
            $DB->request([
                'SELECT'     => [AuditChecklist::TABLE . '.*'],
                'FROM'       => AuditChecklist::TABLE,
                'INNER JOIN' => [
                    Audit::getTable() => ['FKEY' => [
                        AuditChecklist::TABLE => 'plugin_grcmanager_audits_id',
                        Audit::getTable()     => 'id',
                    ]],
                ],
                'WHERE'      => [
                    AuditChecklist::TABLE . '.date_review'       => null,
                    AuditChecklist::TABLE . '.users_id_preparer' => ['>', 0],
                    'NOT' => [Audit::getTable() . '.status' => ChecklistRules::CLOSED_AUDIT_STATUSES],
                ],
            ]) as $line
        ) {
            $lines[(int) $line['plugin_grcmanager_audits_id']][] = $line;
        }
        $counts = [];
        foreach ($lines as $auditId => $auditLines) {
            $audit = AuditChecklist::loadAudit($auditId);
            if ($audit === null || !self::isTeamAuditor($audit, $usersId)) {
                continue;
            }
            $events = self::events(array_map(static fn (array $line): int => (int) $line['id'], $auditLines));
            foreach ($auditLines as $line) {
                $contributors = self::contributors($line, $events[(int) $line['id']] ?? []);
                if (Rules::refusal($line, $contributors, $usersId, true, false) === null) {
                    $counts[$auditId] = ($counts[$auditId] ?? 0) + 1;
                }
            }
        }

        return $counts;
    }
}
