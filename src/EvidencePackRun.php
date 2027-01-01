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

use CronTask;
use Document;
use Document_Item;
use Dropdown;
use Glpi\Error\ErrorHandler;
use GlpiPlugin\Grcmanager\Compat\Base\EvidencePackRunBase;
use GlpiPlugin\Grcmanager\Install\EvidencePackScheduleTables as Tables;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidencePackScheduleRules as Rules;
use Html;
use NotificationEvent;
use Session;

/**
 * Issue #2013 : génération planifiée du dossier de preuves (#868), désactivée par défaut. Un objet est un
 * passage de l'action automatique : une période, un périmètre, un résultat.
 *
 * - Droits : l'action automatique de GLPI a tous les droits. Le dossier est donc produit dans la session
 *   de la personne responsable (UserSessionScope), avec un seul de ses profils, par la même méthode que
 *   le bouton de la page : mêmes pièces, même auteur, mêmes lecteurs (EvidencePack::canRead()). Un compte
 *   désactivé, ou qui ne peut plus générer ce dossier, donne un échec, jamais un dossier plus large.
 * - En ligne de commande seulement (cron du système) : lancée depuis une page, l'identité prêtée le temps
 *   de la génération pourrait rester dans la session du navigateur si le traitement était interrompu.
 * - Un dossier par période : la ligne de la période est réservée avant de commencer, et un passage
 *   interrompu après l'archivage est clos sans rien régénérer.
 * - Conservation : les dossiers planifiés les plus anciens sont retirés, jamais un dossier généré à la
 *   main ni un dossier rattaché à une fiche.
 *
 * Issue #2021 : plusieurs périmètres, chacun avec sa planification ; ils se suivent dans un même passage de
 * l'action automatique, et l'échec de l'un n'empêche pas les autres. Une notification, désactivée au départ,
 * annonce un dossier prêt à qui peut le lire.
 *
 * @phpstan-type Schedule array{id: int, is_active: bool, entities_id: int, users_id: int, frequency: string,
 *     keep_count: int, users_id_author: int, date_mod: string}
 */
class EvidencePackRun extends EvidencePackRunBase
{
    /** Même droit que le dossier de preuves (repris par EvidencePackRunBase). */
    public const RIGHTNAME = EvidencePack::RIGHTNAME;

    public const EVENT_FAILED = 'evidence_pack_failed';
    public const EVENT_READY = 'evidence_pack_ready';
    public const CRON_NAME = 'evidencepack';

    public const NOTHING_TO_DO = 'nothing';
    public const COMMAND_LINE_ONLY = 'command_line_only';
    public const GENERATED = 'generated';
    public const FAILED = 'failed';

    /** Durée de conservation des passages (jours). */
    private const KEPT_DAYS = 1100;

    /** Le passage précédent de la période s'est arrêté sans donner de résultat (serveur arrêté, mémoire). */
    private bool $interrupted = false;

    /** Pour les tests : force ou refuse la ligne de commande (null = détection réelle). */
    public static ?bool $forceCommandLine = null;

    public static function getTable($classname = null)
    {
        return Tables::RUNS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Scheduled evidence pack', 'Scheduled evidence packs', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return EvidencePack::getIcon();
    }

    /**
     * Critères de l'onglet « Filtre » de la notification : la table n'a pas de colonne « name », que GLPI
     * propose par défaut.
     *
     * @return list<array<string, mixed>>
     */
    public function rawSearchOptions()
    {
        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            [
                'id'            => 2,
                'table'         => self::getTable(),
                'field'         => 'id',
                'name'          => __('ID'),
                'datatype'      => 'number',
                'massiveaction' => false,
            ],
        ];
    }

    // ------------------------------------------------------------------ Réglage.

    /**
     * Planifications, une par périmètre (issue #2021).
     *
     * @return list<Schedule>
     */
    public static function schedules(): array
    {
        global $DB;

        $schedules = [];
        if ($DB->tableExists(Tables::SCHEDULES)) {
            foreach ($DB->request(['FROM' => Tables::SCHEDULES, 'ORDER' => 'id']) as $row) {
                $schedules[] = [
                    'id'              => (int) $row['id'],
                    'is_active'       => !empty($row['is_active']),
                    'entities_id'     => (int) $row['entities_id'],
                    'users_id'        => (int) $row['users_id'],
                    'frequency'       => Rules::normalizeFrequency($row['frequency']),
                    'keep_count'      => Rules::normalizeKeep($row['keep_count']),
                    'users_id_author' => (int) $row['users_id_author'],
                    'date_mod'        => (string) ($row['date_mod'] ?? ''),
                ];
            }
        }

        return $schedules;
    }

    /**
     * Planifications des périmètres accessibles dans la session : les seules montrées et modifiables.
     *
     * @return list<Schedule>
     */
    public static function reachableSchedules(): array
    {
        return array_values(array_filter(
            self::schedules(),
            static fn (array $schedule): bool => EvidencePack::isPerimeterAllowed($schedule['entities_id'])
        ));
    }

    /** @return Schedule|null */
    public static function reachableSchedule(int $id): ?array
    {
        return array_column(self::reachableSchedules(), null, 'id')[$id] ?? null;
    }

    /** @return Schedule|null */
    public static function scheduleOf(int $entityId): ?array
    {
        return array_column(self::schedules(), null, 'entities_id')[$entityId] ?? null;
    }

    /**
     * Ajoute une planification ($id = 0) ou la modifie ; l'action automatique suit. La personne désignée
     * doit pouvoir générer elle-même le dossier du périmètre, et la personne qui règle avoir accès à ce
     * périmètre, et à l'ancien s'il change. Un périmètre n'a qu'une planification.
     *
     * @param array<string, mixed> $input
     * @return string '' ou une erreur (voir errorMessages())
     */
    public static function saveSchedule(array $input, int $id = 0): string
    {
        global $DB;

        $entityId = (int) ($input['entities_id'] ?? -1);
        $usersId = (int) ($input['users_id'] ?? 0);
        $active = !empty($input['is_active']);
        if (
            !EvidencePack::canGenerate() || !EvidencePack::isPerimeterAllowed($entityId)
            || ($id !== 0 && self::reachableSchedule($id) === null)
        ) {
            return 'perimeter';
        }
        if ((self::scheduleOf($entityId)['id'] ?? $id) !== $id) {
            return 'duplicate';
        }
        if ($active) {
            $error = self::accountError($usersId, $entityId);
            if ($error !== '') {
                return $error;
            }
        }
        $values = [
            'is_active'       => (int) $active,
            'entities_id'     => $entityId,
            'users_id'        => max(0, $usersId),
            'frequency'       => Rules::normalizeFrequency($input['frequency'] ?? null),
            'keep_count'      => Rules::normalizeKeep($input['keep_count'] ?? null),
            'users_id_author' => (int) Session::getLoginUserID(),
            'date_mod'        => Session::getCurrentTime() ?: date('Y-m-d H:i:s'),
        ];
        if ($id === 0) {
            $DB->insert(Tables::SCHEDULES, $values);
        } else {
            $DB->update(Tables::SCHEDULES, $values, ['id' => $id]);
        }
        self::syncCronTask();

        return '';
    }

    /** Retire une planification ; les dossiers déjà générés restent. */
    public static function deleteSchedule(int $id): bool
    {
        global $DB;

        if (!EvidencePack::canGenerate() || self::reachableSchedule($id) === null) {
            return false;
        }
        $DB->delete(Tables::SCHEDULES, ['id' => $id]);
        self::syncCronTask();

        return true;
    }

    /** L'action automatique est activée tant qu'un périmètre, visible ou non dans la session, est planifié. */
    private static function syncCronTask(): void
    {
        $active = in_array(true, array_column(self::schedules(), 'is_active'), true);
        $task = self::cronTask();
        if ($task !== null && ((int) $task->fields['state'] === CronTask::STATE_DISABLE) === $active) {
            $task->update([
                'id'    => $task->getID(),
                'state' => $active ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE,
            ]);
        }
    }

    /** '' si la personne peut générer elle-même le dossier du périmètre. */
    private static function accountError(int $usersId, int $entityId): string
    {
        if (!UserSessionScope::isUsable($usersId)) {
            return Rules::ERROR_ACCOUNT;
        }
        $able = UserSessionScope::firstProfile(
            $usersId,
            static fn (): bool => self::canGenerateFor($entityId),
            static fn (): bool => true
        );

        return $able === true ? '' : Rules::ERROR_RIGHTS;
    }

    /** Contrôles de la génération à la main, dans la session en cours. */
    private static function canGenerateFor(int $entityId): bool
    {
        return EvidencePack::canGenerate() && EvidencePack::isPerimeterAllowed($entityId);
    }

    public static function cronTask(): ?CronTask
    {
        $task = new CronTask();

        return $task->getFromDBByCrit(['itemtype' => self::class, 'name' => self::CRON_NAME]) ? $task : null;
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    public static function getFrequencies(): array
    {
        return [
            Rules::FREQUENCY_WEEKLY    => __('Every week', 'grcmanager'),
            Rules::FREQUENCY_MONTHLY   => __('Every month', 'grcmanager'),
            Rules::FREQUENCY_QUARTERLY => __('Every quarter', 'grcmanager'),
            Rules::FREQUENCY_YEARLY    => __('Every year', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function errorMessages(): array
    {
        return [
            'duplicate'             => __(
                'This perimeter already has a scheduled generation: change the existing one.',
                'grcmanager'
            ),
            'perimeter'             => __('This perimeter is not among your active entities.', 'grcmanager'),
            Rules::ERROR_ACCOUNT    => __(
                'The responsible person has no usable GLPI account (missing, disabled or expired). Choose another '
                    . 'person.',
                'grcmanager'
            ),
            Rules::ERROR_RIGHTS     => __(
                'The responsible person cannot generate the evidence pack of this perimeter: they need the right to '
                    . 'update the controls, in this entity. Change their profile or choose another person.',
                'grcmanager'
            ),
            Rules::ERROR_ZIP        => __('The PHP zip extension is missing on the server.', 'grcmanager'),
            Rules::ERROR_ARCHIVE    => __(
                'The archive could not be created: check the free space and the permissions of the temporary folder '
                    . 'of GLPI.',
                'grcmanager'
            ),
            Rules::ERROR_STORAGE    => __(
                'The archive could not be stored as a document: check that ZIP files are allowed in the document '
                    . 'types of GLPI, and the free space.',
                'grcmanager'
            ),
            Rules::ERROR_INTERRUPTED => __(
                'The previous generation stopped before the end (server stopped, not enough memory). It is tried '
                    . 'again at the next run.',
                'grcmanager'
            ),
            Rules::ERROR_UNEXPECTED => __(
                'Unexpected error: the details are in the php-errors log of GLPI.',
                'grcmanager'
            ),
        ];
    }

    public static function errorMessage(string $error): string
    {
        return $error === '' ? '' : (self::errorMessages()[$error] ?? self::errorMessages()[Rules::ERROR_UNEXPECTED]);
    }

    // ------------------------------------------------------------------ Action automatique.

    /**
     * @return array{description: string}|array{}
     */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? ['description' => __('Generates the scheduled evidence pack', 'grcmanager')]
            : [];
    }

    public static function cronEvidencepack(CronTask $task): int
    {
        $outcomes = self::runAll();
        if (in_array(self::COMMAND_LINE_ONLY, $outcomes, true)) {
            $task->log(__(
                'The evidence pack is only generated by the system scheduler (CLI mode), not from a page.',
                'grcmanager'
            ));
        }
        foreach (array_keys($outcomes, self::FAILED, true) as $entityId) {
            $task->log(sprintf(
                __('%1$s: %2$s'),
                (string) Dropdown::getDropdownName('glpi_entities', $entityId),
                self::errorMessage((string) (self::last($entityId)['error'] ?? '') ?: Rules::ERROR_UNEXPECTED)
            ));
        }
        $generated = count(array_keys($outcomes, self::GENERATED, true));
        $task->addVolume($generated);

        return $generated > 0 ? 1 : 0;
    }

    /**
     * Génère, périmètre par périmètre, le dossier de la période en cours s'il manque.
     *
     * @return array<int, string> périmètre => résultat
     */
    public static function runAll(?string $now = null): array
    {
        $now ??= Session::getCurrentTime() ?: date('Y-m-d H:i:s');
        $schedules = array_filter(self::schedules(), static fn (array $s): bool => $s['is_active']);
        if (!(self::$forceCommandLine ?? isCommandLine())) {
            return array_fill_keys(array_column($schedules, 'entities_id'), self::COMMAND_LINE_ONLY);
        }
        // Périmètres déjà essayés dans la période en dernier : un dossier qui arrête le serveur à chaque essai
        // (mémoire) ne prive pas les autres du leur.
        $attempts = array_map(static fn (array $schedule): int => self::attempts($schedule, $now), $schedules);
        array_multisort($attempts, array_column($schedules, 'id'), $schedules);
        $outcomes = [];
        foreach ($schedules as $schedule) {
            try {
                $outcomes[$schedule['entities_id']] = self::runSchedule($schedule, $now);
            } catch (\Throwable $e) {
                ErrorHandler::logCaughtException($e);
                $outcomes[$schedule['entities_id']] = self::FAILED;
            }
        }

        return $outcomes;
    }

    /** @param Schedule $schedule */
    private static function attempts(array $schedule, string $now): int
    {
        $run = new self();

        return $run->getFromDBByCrit([
            'entities_id'  => $schedule['entities_id'],
            'period_start' => Rules::periodStart($schedule['frequency'], $now),
        ]) ? (int) $run->fields['attempts'] : 0;
    }

    /** @param Schedule $schedule */
    private static function runSchedule(array $schedule, string $now): string
    {
        global $DB;

        $run = self::claim($schedule, $now);
        if ($run === null) {
            return self::NOTHING_TO_DO;
        }
        // Passage précédent interrompu juste après l'archivage : le dossier existe déjà.
        $error = '';
        $packId = self::archivedPack($run->getID());
        if ($packId === 0) {
            if ($run->interrupted) {
                $run->signal(Rules::ERROR_INTERRUPTED);
            }
            [$packId, $error] = self::generate($schedule, $run->getID());
        }
        $run->finish($packId, $error);
        if ($error !== '') {
            return self::FAILED;
        }
        self::applyRetention($schedule['entities_id'], $schedule['keep_count']);
        $limit = date('Y-m-d H:i:s', (int) strtotime($now) - self::KEPT_DAYS * DAY_TIMESTAMP);
        $DB->delete(self::getTable(), ['date_creation' => ['<', $limit]]);

        return self::GENERATED;
    }

    /**
     * Réserve la période en cours : nouveau passage, ou reprise d'un passage échoué ou interrompu. Null si
     * le dossier de la période existe déjà ou est en cours de génération.
     *
     * @param array{entities_id: int, users_id: int, frequency: string} $schedule
     */
    private static function claim(array $schedule, string $now): ?self
    {
        global $DB;

        $period = Rules::periodStart($schedule['frequency'], $now);
        $done = countElementsInTable(self::getTable(), [
            'entities_id'  => $schedule['entities_id'],
            'status'       => Rules::STATUS_DONE,
            // Fréquence changée en cours de période : le dossier déjà généré compte.
            'period_start' => ['>=', $period],
        ]);
        if ($done > 0) {
            return null;
        }
        $run = new self();
        $values = [
            'users_id' => $schedule['users_id'],
            'status'   => Rules::STATUS_RUNNING,
            'date_mod' => $now,
        ];
        $key = ['entities_id' => $schedule['entities_id'], 'period_start' => $period];
        if ($run->getFromDBByCrit($key)) {
            $before = ['status' => $run->fields['status'], 'date_mod' => $run->fields['date_mod']];
            if (!Rules::canRetry((string) $before['status'], $before['date_mod'], $now)) {
                return null;
            }
            // La condition sur l'état lu écarte un autre passage qui aurait repris la même ligne.
            $DB->update(
                self::getTable(),
                $values + ['attempts' => (int) $run->fields['attempts'] + 1],
                ['id' => $run->getID()] + $before
            );
            if ($DB->affectedRows() !== 1) {
                return null;
            }

            $run->interrupted = $before['status'] === Rules::STATUS_RUNNING;

            return $run->getFromDB($run->getID()) ? $run : null;
        }
        // Clé unique (périmètre, période) : un seul passage peut créer la ligne.
        $id = (int) $run->add($key + $values + ['attempts' => 1, 'date_creation' => $now]);

        return $id > 0 && $run->getFromDB($id) ? $run : null;
    }

    /** Dossier déjà archivé par ce passage (0 si aucun) ; une ligne sans document est un reste d'interruption. */
    private static function archivedPack(int $runId): int
    {
        global $DB;

        $packId = 0;
        foreach (
            $DB->request([
                'SELECT' => ['id', 'documents_id'],
                'FROM'   => EvidencePack::TABLE,
                'WHERE'  => [Tables::RUN_FK => $runId],
            ]) as $row
        ) {
            if ((int) $row['documents_id'] > 0) {
                $packId = (int) $row['id'];
            } else {
                $DB->delete(EvidencePack::TABLE, ['id' => (int) $row['id']]);
            }
        }

        return $packId;
    }

    /**
     * Génération dans la session de la personne responsable, par la méthode du bouton de la page.
     *
     * @param array{entities_id: int, users_id: int} $schedule
     * @return array{0: int, 1: string} dossier, erreur
     */
    private static function generate(array $schedule, int $runId): array
    {
        $error = self::accountError($schedule['users_id'], $schedule['entities_id']);
        if ($error !== '') {
            return [0, $error];
        }
        try {
            $result = UserSessionScope::firstProfile(
                $schedule['users_id'],
                static fn (): bool => self::canGenerateFor($schedule['entities_id']),
                static fn (): array => EvidencePack::generate($schedule['entities_id'], $runId)
            );
        } catch (\Throwable $e) {
            ErrorHandler::logCaughtException($e);
            // Ligne réservée avant l'archivage, sans document : retirée.
            self::archivedPack($runId);

            return [0, Rules::ERROR_UNEXPECTED];
        }
        if ($result === null) {
            return [0, Rules::ERROR_RIGHTS];
        }

        return $result['id'] > 0 ? [$result['id'], ''] : [0, $result['code'] ?: Rules::ERROR_UNEXPECTED];
    }

    private function finish(int $packId, string $error): void
    {
        global $DB;

        $DB->update(self::getTable(), [
            'status'                             => $error === '' ? Rules::STATUS_DONE : Rules::STATUS_FAILED,
            'plugin_grcmanager_evidencepacks_id' => $packId,
        ], ['id' => $this->getID()]);
        $this->signal($error);
        if ($error === '') {
            NotificationEvent::raiseEvent(self::EVENT_READY, $this);
        }
    }

    /** Note la cause d'un échec. Un même échec n'est notifié qu'une fois par période ; il reste affiché. */
    private function signal(string $error): void
    {
        global $DB;

        $known = $error === (string) ($this->fields['error'] ?? '');
        $DB->update(self::getTable(), ['error' => $error], ['id' => $this->getID()]);
        $this->getFromDB($this->getID());
        if ($error !== '' && !$known) {
            NotificationEvent::raiseEvent(self::EVENT_FAILED, $this);
        }
    }

    /**
     * Retire les dossiers planifiés du périmètre au-delà des $keep plus récents, avec leur document.
     *
     * @return int nombre de dossiers retirés
     */
    public static function applyRetention(int $entityId, int $keep): int
    {
        global $DB;

        $documents = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'documents_id'],
                'FROM'   => EvidencePack::TABLE,
                'WHERE'  => ['entities_id' => $entityId, Tables::RUN_FK => ['>', 0]],
                'ORDER'  => 'id DESC',
            ]) as $row
        ) {
            $documents[(int) $row['id']] = (int) $row['documents_id'];
        }
        $attached = array_keys(array_filter(
            $documents,
            static fn (int $id): bool => $id > 0
                && countElementsInTable(Document_Item::getTable(), ['documents_id' => $id]) > 0
        ));
        $removed = 0;
        foreach (Rules::toRemove(array_keys($documents), $attached, $keep) as $packId) {
            $document = new Document();
            if ($document->getFromDB($documents[$packId]) && !$document->delete(['id' => $document->getID()], true)) {
                continue;
            }
            $DB->delete(EvidencePack::TABLE, ['id' => $packId]);
            AuditLog::record('purge', EvidencePack::class, $packId, 0, 'success', [
                'entities_id' => $entityId,
                'retention'   => $keep,
            ]);
            $removed++;
        }

        return $removed;
    }

    // ------------------------------------------------------------------ Affichage.

    /** @return array<string, mixed>|null dernier passage du périmètre */
    public static function last(int $entityId): ?array
    {
        global $DB;

        return $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['entities_id' => $entityId],
            'ORDER' => ['date_mod DESC', 'id DESC'],
            'LIMIT' => 1,
        ])->current();
    }

    /**
     * État des planifications actives accessibles, pour la page des dossiers.
     *
     * @return list<array<string, mixed>>
     */
    public static function statuses(?string $now = null): array
    {
        return array_values(array_map(
            static fn (array $schedule): array => self::status($schedule, $now),
            array_filter(self::reachableSchedules(), static fn (array $s): bool => $s['is_active'])
        ));
    }

    /**
     * État d'une planification, pour la page des dossiers et la configuration.
     *
     * @param Schedule $schedule
     * @return array<string, mixed>
     */
    public static function status(array $schedule, ?string $now = null): array
    {
        $now ??= Session::getCurrentTime() ?: date('Y-m-d H:i:s');
        $last = $schedule['is_active'] ? self::last($schedule['entities_id']) : null;
        $task = self::cronTask();
        $lastRun = $task !== null ? ($task->fields['lastrun'] ?? null) : null;
        $status = (string) ($last['status'] ?? '');
        $error = $status === Rules::STATUS_FAILED ? (string) $last['error'] : '';
        if ($status === Rules::STATUS_RUNNING && Rules::canRetry($status, $last['date_mod'], $now)) {
            $status = Rules::STATUS_FAILED;
            $error = Rules::ERROR_INTERRUPTED;
        }
        $covered = $last !== null && $status === Rules::STATUS_DONE
            && $last['period_start'] >= Rules::periodStart($schedule['frequency'], $now);

        return [
            'active'      => $schedule['is_active'],
            'task_label'  => self::cronInfo(self::CRON_NAME)['description'] ?? '',
            'perimeter'   => (string) Dropdown::getDropdownName('glpi_entities', $schedule['entities_id']),
            'responsible' => $schedule['users_id'] > 0 ? (string) getUserName($schedule['users_id']) : '',
            'frequency'   => self::getFrequencies()[$schedule['frequency']],
            'keep'        => $schedule['keep_count'],
            'last_status' => $status,
            'last_date'   => (string) Html::convDateTime($last['date_mod'] ?? null),
            'last_error'  => self::errorMessage($error),
            'next'        => $covered
                ? (string) Html::convDate(Rules::nextPeriodStart($schedule['frequency'], $now))
                : '',
            'late'        => $schedule['is_active'] && Rules::isLate($lastRun, $schedule['date_mod'], $now),
            'not_cli'     => $schedule['is_active'] && $task !== null
                && (int) $task->fields['mode'] !== CronTask::MODE_EXTERNAL,
            'cron_url'    => $task !== null && (bool) Session::haveRight('config', READ)
                ? CronTask::getFormURLWithID($task->getID())
                : '',
        ];
    }
}
