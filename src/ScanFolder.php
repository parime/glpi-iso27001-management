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

use CommonDBTM;
use Config;
use CronTask;
use GlpiPlugin\Grcmanager\Config\Block\ScanFolderBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\ScanFolderTables as Tables;
use GlpiPlugin\Grcmanager\Install\ScannerImportTables;
use GlpiPlugin\Grcmanager\Services\Scanner\BurpReport;
use GlpiPlugin\Grcmanager\Services\Scanner\NmapReport;
use GlpiPlugin\Grcmanager\Services\Scanner\NucleiReport;
use GlpiPlugin\Grcmanager\Services\Scanner\ScanFolderAccess;
use GlpiPlugin\Grcmanager\Services\Scanner\ScanFolderException;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports as Reports;
use GlpiPlugin\Grcmanager\Services\Scanner\ZapReport;
use Html;
use NotificationEvent;
use Session;

/**
 * Issue #2017 : dossier du serveur dont les rapports ZAP, Nuclei, Nmap et Burp Suite sont lus par l'action
 * automatique « scanfolder » (mode CLI seulement, désactivée tant qu'aucun dossier n'est actif), avec les
 * lecteurs de l'import à la main (ScannerImport).
 *
 * - Racines permises : fixées par qui administre le serveur dans config/local_define.php, jamais dans
 *   l'interface ; aucune par défaut. Les contrôles du chemin sont refaits à chaque lecture (ScanFolderAccess).
 * - Entité et test d'intrusion (événement du calendrier de conformité) : ceux du réglage, rien n'est deviné.
 * - Le fichier lu reste en place, ou est rangé dans « imported » ou « rejected » si le réglage le demande. Rien
 *   n'est jamais supprimé. Un contenu déjà importé n'est pas importé deux fois.
 * - Chaque fichier est noté au journal avant d'être lu : s'il arrête la tâche (mémoire, durée), il est refusé au
 *   passage suivant et les autres sont lus.
 * - Un dossier inaccessible est signalé une fois, jusqu'à ce qu'il se lise de nouveau ; un fichier refusé l'est
 *   une fois.
 */
class ScanFolder extends CommonDBTM
{
    public const EVENT = 'scanfolder_failure';
    public const CRON_NAME = 'scanfolder';

    /** Constante PHP du serveur : liste des racines permises. */
    public const ROOTS_CONSTANT = 'PLUGIN_GRCMANAGER_SCAN_DIRS';

    /** Outils lus dans un dossier surveillé. */
    public const SCANNERS = [ZapReport::SCANNER, NucleiReport::SCANNER, NmapReport::SCANNER, BurpReport::SCANNER];

    public const KEEP = 'keep';
    public const MOVE = 'move';

    public const READING = 'reading';
    public const IMPORTED = 'imported';
    public const SAME = 'same';
    public const REFUSED = 'refused';

    /** Motifs de refus d'un fichier, en plus de ceux de ScannerReports et de ScanFolderException. */
    public const REASON_TOOL = 'other_tool';
    public const REASON_INCOMPLETE = 'incomplete';
    public const REASON_CRASHED = 'crashed';
    public const REASON_IMPORT = 'import';

    /** Fichiers lus au plus par dossier et par passage. */
    public const MAX_FILES = 50;

    /** Fichiers nommés au plus dans une notification. */
    public const MAX_LISTED = 20;

    /** Lectures montrées au plus. */
    private const MAX_JOURNAL = 50;

    /** Pour les tests : racines permises (null = constante du serveur). @var list<string>|null */
    public static ?array $forcedRoots = null;

    /** @var list<array{file: string, reason: string}> fichiers refusés à signaler (notification) */
    private array $problems = [];

    public static function getTable($classname = null)
    {
        return Tables::FOLDERS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n(
            'Watched folder of security test reports',
            'Watched folders of security test reports',
            $nb,
            'grcmanager'
        );
    }

    // ------------------------------------------------------------------ Réglage.

    /** Voir le réglage : lecture du plugin et des rapports de scanners. */
    public static function canViewSettings(): bool
    {
        return (bool) Session::haveRight(Installer::RIGHT_NAME, READ) && ScannerImport::canView();
    }

    /** Régler un dossier du serveur : en plus, configuration de GLPI et import des rapports. */
    public static function canEditSettings(): bool
    {
        return self::canViewSettings() && ScannerImport::canManage()
            && (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)
            && (bool) Session::haveRight(Config::$rightname, UPDATE);
    }

    public static function access(): ScanFolderAccess
    {
        $roots = self::$forcedRoots ?? (defined(self::ROOTS_CONSTANT) ? constant(self::ROOTS_CONSTANT) : []);
        $forbidden = [];
        // Dossier web, fichiers et documents, configuration, journaux et plugins de GLPI.
        foreach (
            [
                'GLPI_ROOT', 'GLPI_VAR_DIR', 'GLPI_DOC_DIR', 'GLPI_CONFIG_DIR', 'GLPI_LOG_DIR', 'GLPI_TMP_DIR',
                'GLPI_PLUGIN_DOC_DIR', 'GLPI_MARKETPLACE_DIR',
            ] as $constant
        ) {
            if (defined($constant)) {
                $forbidden[] = (string) constant($constant);
            }
        }
        $roots = array_filter(is_array($roots) ? $roots : [$roots], 'is_string');

        return new ScanFolderAccess(array_values($roots), $forbidden);
    }

    /**
     * @return array<string, string>
     */
    public static function afterReadLabels(): array
    {
        return [
            self::KEEP => __('Leave the file where it is', 'grcmanager'),
            self::MOVE => __('Move it to the "imported" or "rejected" sub-folder', 'grcmanager'),
        ];
    }

    public function prepareInputForAdd($input)
    {
        return $this->validated($input);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->validated($input + $this->fields);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function validated(array $input): array|false
    {
        $name = Reports::text((string) ($input['name'] ?? ''));
        $entity = (int) ($input['entities_id'] ?? 0);
        $event = (int) ($input[ScannerImportTables::EVENT_FK] ?? 0);
        $clean = [
            'name'        => $name,
            'entities_id' => $entity,
            'folder'      => rtrim(trim((string) ($input['folder'] ?? '')), '/\\'),
            'after_read'  => ($input['after_read'] ?? '') === self::MOVE ? self::MOVE : self::KEEP,
            'is_active'   => empty($input['is_active']) ? 0 : 1,
            ScannerImportTables::EVENT_FK => $event,
        ];
        if (!$this->isNewItem()) {
            $clean['id'] = (int) $this->getID();
        }
        if ($name === '') {
            return self::refuse(__('Not saved: give the folder a name.', 'grcmanager'));
        }
        if (!Session::haveAccessToEntity($entity)) {
            return self::refuse(__('Not saved: choose an entity you have access to.', 'grcmanager'));
        }
        $changed = $this->isNewItem() || $event !== (int) ($this->fields[ScannerImportTables::EVENT_FK] ?? 0);
        if ($event > 0 && $changed && self::readableEvent($event) === null) {
            return self::refuse(__('Not saved: choose a penetration test you can view.', 'grcmanager'));
        }
        // Un dossier devenu inaccessible peut toujours être désactivé.
        $same = !$this->isNewItem() && $clean['folder'] === (string) $this->fields['folder'];
        if (!$same || $clean['is_active'] === 1) {
            try {
                self::access()->resolve($clean['folder']);
            } catch (ScanFolderException $e) {
                return self::refuse(sprintf(__('Not saved: %s', 'grcmanager'), self::reasonLabel($e->reason)));
            }
        }
        $other = ['folder' => $clean['folder']] + ($this->isNewItem() ? [] : ['id' => ['<>', $clean['id']]]);
        if (countElementsInTable(Tables::FOLDERS, $other) > 0) {
            return self::refuse(__('Not saved: this folder is already watched.', 'grcmanager'));
        }

        return $clean;
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    public function post_addItem()
    {
        self::syncCronState();
    }

    public function post_updateItem($history = true)
    {
        self::syncCronState();
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $DB->delete(Tables::FILES, [Tables::FK => (int) $this->getID()]);
    }

    public function post_purgeItem()
    {
        self::syncCronState();
    }

    /** L'action automatique est activée dès qu'un dossier est actif, désactivée sinon. */
    public static function syncCronState(): void
    {
        $task = new CronTask();
        if (!$task->getFromDBbyName(self::class, self::CRON_NAME)) {
            return;
        }
        $enabled = countElementsInTable(Tables::FOLDERS, ['is_active' => 1]) > 0;
        $disabled = (int) $task->fields['state'] === CronTask::STATE_DISABLE;
        if ($enabled === $disabled) {
            $task->update([
                'id'    => $task->getID(),
                'state' => $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE,
            ]);
        }
    }

    // ------------------------------------------------------------------ Test d'intrusion de rattachement.

    private static function readableEvent(int $id): ?ComplianceEvent
    {
        $event = new ComplianceEvent();

        return $id > 0 && $event->getFromDB($id) && $event->fields['event_type'] === 'pentest'
            && $event->can($id, READ) ? $event : null;
    }

    /**
     * Test d'intrusion d'un import ou d'un dossier, null si la personne ne peut pas le lire.
     *
     * @return array{name: string, url: string}|null
     */
    public static function eventLink(int $id): ?array
    {
        $event = self::readableEvent($id);

        return $event === null ? null : [
            'name' => (string) $event->fields['name'],
            'url'  => ComplianceEvent::getFormURLWithID($id),
        ];
    }

    /**
     * Tests d'intrusion du calendrier de conformité que la personne peut lire, les plus récents d'abord.
     *
     * @return array<int, string>
     */
    public static function eventChoices(): array
    {
        global $DB;

        $choices = [];
        if (!ComplianceEvent::canView()) {
            return $choices;
        }
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'date_begin'],
                'FROM'   => ComplianceEvent::getTable(),
                'WHERE'  => ['event_type' => 'pentest'],
                'ORDER'  => ['date_begin DESC', 'id DESC'],
                'LIMIT'  => 200,
            ]) as $row
        ) {
            if ((new ComplianceEvent())->can((int) $row['id'], READ)) {
                $choices[(int) $row['id']] = $row['name'] . ' (' . Html::convDate(
                    substr((string) $row['date_begin'], 0, 10)
                ) . ')';
            }
        }

        return $choices;
    }

    /**
     * Rapports rattachés à un test d'intrusion, pour sa fiche : seulement ceux que la personne peut lire.
     *
     * @return list<array{label: string, findings: int, url: string}>
     */
    public static function reportsOf(ComplianceEvent $event): array
    {
        if ($event->isNewItem()) {
            return [];
        }
        $lines = [];
        foreach (ScannerImport::imports([ScannerImportTables::EVENT_FK => (int) $event->getID()]) as $import) {
            $lines[] = [
                'label'    => ScannerImport::scannerLabel((string) $import['scanner']) . ', '
                    . Html::convDateTime((string) $import['scan_start']),
                'findings' => (int) $import['finding_count'],
                'url'      => ScannerImport::getSearchURL() . '#grc-scanner-history',
            ];
        }

        return $lines;
    }

    // ------------------------------------------------------------------ Action automatique.

    /**
     * @return array{description: string}|array{}
     */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? ['description' => __('Reads the security test reports dropped in the watched folders', 'grcmanager')]
            : [];
    }

    public static function cronScanfolder(CronTask $task): int
    {
        global $DB;

        if (!isCommandLine()) {
            return 0;
        }
        $done = 0;
        $remaining = 0;
        $rows = iterator_to_array($DB->request([
            'SELECT' => ['id'], 'FROM' => Tables::FOLDERS, 'WHERE' => ['is_active' => 1], 'ORDER' => ['id'],
        ]), false);
        foreach ($rows as $row) {
            $folder = new self();
            if (!$folder->getFromDB((int) $row['id'])) {
                continue;
            }
            $result = $folder->read();
            $done += $result['files'] + $result['refused'];
            $remaining += $result['remaining'];
            $task->log($folder->fields['name'] . ': ' . ($result['error'] !== ''
                ? self::reasonLabel($result['error'])
                : self::summary($result)));
            $task->addVolume($result['files']);
        }

        // Valeur négative : traitement partiel, le reste est lu au passage suivant.
        return $remaining > 0 ? -1 : ($done > 0 ? 1 : 0);
    }

    /**
     * @param array{files: int, refused: int, waiting: int, ...} $result
     */
    public static function summary(array $result): string
    {
        return sprintf(
            __('Reports imported: %1$d, refused: %2$d, still being copied: %3$d.', 'grcmanager'),
            $result['files'],
            $result['refused'],
            $result['waiting']
        );
    }

    /**
     * Lit les nouveaux rapports du dossier. Une seule lecture à la fois par dossier.
     *
     * @return array{error: string, files: int, refused: int, waiting: int, remaining: int}
     */
    public function read(?int $now = null, int $maxFiles = self::MAX_FILES): array
    {
        global $DB;

        $result = ['error' => '', 'files' => 0, 'refused' => 0, 'waiting' => 0, 'remaining' => 0];
        $id = (int) $this->getID();
        $lock = 'grcmanager_scanfolder_' . $id;
        if (!$DB->getLock($lock)) {
            return ['error' => ScanFolderException::BUSY] + $result;
        }
        $this->problems = [];
        try {
            $result['refused'] = $this->closeInterrupted();
            $access = self::access();
            $listing = $access->listing((string) $this->fields['folder'], $now);
            $result['waiting'] = $listing['waiting'];
            $unread = $this->unread($listing['files']);
            $result['remaining'] = count($unread);
            foreach (array_slice($unread, 0, $maxFiles) as $file) {
                $status = $this->readFile($access, $file);
                $result['files'] += $status === self::IMPORTED ? 1 : 0;
                $result['refused'] += $status === self::REFUSED ? 1 : 0;
                $result['waiting'] += $status === '' ? 1 : 0;
                $result['remaining']--;
            }
        } catch (ScanFolderException $e) {
            $result['error'] = $e->reason;
        } finally {
            $DB->releaseLock($lock);
        }
        $this->finish($result);

        return $result;
    }

    /**
     * Bilan de la lecture, et notification de ce qui n'a pas encore été signalé.
     *
     * @param array{error: string, files: int, refused: int, waiting: int, remaining: int} $result
     */
    private function finish(array $result): void
    {
        global $DB;

        $notified = (string) $this->fields['notified_error'];
        $newError = $result['error'] !== '' && $result['error'] !== $notified;
        $values = [
            'last_run'       => Session::getCurrentTime() ?? date('Y-m-d H:i:s'),
            'last_error'     => $result['error'],
            'last_files'     => $result['files'],
            'last_refused'   => $result['refused'],
            'last_waiting'   => $result['waiting'],
            'notified_error' => $result['error'],
        ];
        $DB->update(Tables::FOLDERS, $values, ['id' => (int) $this->getID()]);
        $this->fields = $values + $this->fields;
        if ($newError || $this->problems !== []) {
            NotificationEvent::raiseEvent(self::EVENT, $this);
        }
    }

    /**
     * Ce que la notification signale : fichiers refusés à cette lecture.
     *
     * @return list<array{file: string, reason: string}>
     */
    public function problems(): array
    {
        return $this->problems;
    }

    /** Fichiers dont la lecture a arrêté la tâche au passage précédent : refusés, jamais repris seuls. */
    private function closeInterrupted(): int
    {
        global $DB;

        $where = [Tables::FK => (int) $this->getID(), 'status' => self::READING];
        $rows = iterator_to_array($DB->request(['FROM' => Tables::FILES, 'WHERE' => $where]), false);
        foreach ($rows as $row) {
            $DB->update(Tables::FILES, [
                'status' => self::REFUSED, 'reason' => self::REASON_CRASHED,
            ], ['id' => (int) $row['id']]);
            $this->problems[] = ['file' => (string) $row['file_name'], 'reason' => self::REASON_CRASHED];
        }

        return count($rows);
    }

    /**
     * Fichiers jamais lus dans cet état, pour l'entité du réglage.
     *
     * @param list<array{name: string, size: int, modified: int, version: string}> $files
     * @return list<array{name: string, size: int, modified: int, version: string}>
     */
    private function unread(array $files): array
    {
        global $DB;

        $known = [];
        foreach (
            $DB->request([
                'SELECT' => ['file_name', 'version'],
                'FROM'   => Tables::FILES,
                'WHERE'  => $this->ownFiles(),
            ]) as $row
        ) {
            $known[$row['version'] . '/' . $row['file_name']] = true;
        }

        return array_values(array_filter(
            $files,
            static fn (array $file): bool => !isset($known[$file['version'] . '/' . self::fileName($file['name'])])
        ));
    }

    /**
     * @return array<string, int>
     */
    private function ownFiles(): array
    {
        return [Tables::FK => (int) $this->getID(), 'entities_id' => (int) $this->fields['entities_id']];
    }

    /** Nom affichable et enregistrable d'un fichier : un nom peut contenir des octets quelconques. */
    private static function fileName(string $name): string
    {
        return Reports::text(mb_scrub($name, 'UTF-8'));
    }

    /**
     * Lit un fichier et note son résultat ; '' s'il a changé pendant la copie (relu au passage suivant).
     *
     * @param array{name: string, size: int, modified: int, version: string} $file
     */
    private function readFile(ScanFolderAccess $access, array $file): string
    {
        $copy = GLPI_TMP_DIR . '/grc-scan-' . bin2hex(random_bytes(16));
        $folder = (string) $this->fields['folder'];
        $sha256 = '';
        try {
            if ($file['size'] > Reports::MAX_BYTES) {
                $outcome = ['reason' => Reports::ERROR_TOO_LARGE];
                $line = $this->record($file, $sha256);
            } else {
                try {
                    if (!$access->copy($folder, $file['name'], $file['version'], $copy)) {
                        return '';
                    }
                    $sha256 = (string) hash_file('sha256', $copy);
                    $line = $this->record($file, $sha256);
                    $outcome = $this->import($copy, $file, $sha256, $line);
                } catch (ScanFolderException $e) {
                    if ($e->reason !== ScanFolderException::FILE_UNREADABLE) {
                        throw $e;
                    }
                    $line = $this->record($file, $sha256);
                    $outcome = ['reason' => $e->reason];
                }
            }
        } finally {
            if (is_file($copy)) {
                unlink($copy); // nosemgrep: php.lang.security.unlink-use.unlink-use
            }
        }

        return $this->close($access, $file, $sha256, $line, $outcome);
    }

    /**
     * @param array{name: string, size: int, modified: int, version: string} $file
     */
    private function record(array $file, string $sha256): int
    {
        global $DB;

        $DB->insert(Tables::FILES, $this->ownFiles() + [
            'file_name'     => self::fileName($file['name']),
            'version'       => $file['version'],
            'file_sha256'   => $sha256,
            'status'        => self::READING,
            'date_creation' => Session::getCurrentTime() ?? date('Y-m-d H:i:s'),
        ]);

        return (int) $DB->insertId();
    }

    /**
     * Contrôle et importe la copie d'un fichier ; rend le motif de refus, ou les nombres de l'import.
     *
     * @param array{name: string, size: int, modified: int, version: string} $file
     * @return array<string, int|string>
     */
    private function import(string $copy, array $file, string $sha256, int $line): array
    {
        if ($this->alreadyImported($sha256)) {
            return ['status' => self::SAME];
        }
        $parsed = Reports::parseFile($copy);
        if ($parsed['scanner'] !== '' && !in_array($parsed['scanner'], self::SCANNERS, true)) {
            return ['reason' => self::REASON_TOOL];
        }
        if (
            in_array($parsed['error'], [Reports::ERROR_NONE, Reports::ERROR_INVALID], true)
            && ScanFolderAccess::isIncomplete($copy, pathinfo($file['name'], PATHINFO_EXTENSION))
        ) {
            return ['reason' => self::REASON_INCOMPLETE];
        }
        if ($parsed['error'] !== Reports::ERROR_NONE) {
            return ['reason' => $parsed['error']];
        }
        if ($parsed['findings'] === [] && $parsed['hosts'] === []) {
            return ['reason' => Reports::ERROR_INVALID];
        }
        $entity = (int) $this->fields['entities_id'];
        $uuid = (string) ($parsed['report']['uuid'] ?? '');
        try {
            $done = ScannerImport::importParsed($parsed, [
                'entity'    => $entity,
                'file_name' => self::fileName($file['name']),
                'sha256'    => $sha256,
                'uuid'      => $uuid !== '' ? $uuid : $sha256,
                'scope'     => array_values(array_map('intval', getSonsOf('glpi_entities', $entity))),
                'event'     => (int) $this->fields[ScannerImportTables::EVENT_FK],
                'users_id'  => 0,
            ]);
        } catch (\Throwable $e) {
            \Toolbox::logInFile('php-errors', 'GRC scan folder, file ' . $line . ': ' . $e->getMessage() . "\n");

            return ['reason' => self::REASON_IMPORT];
        }

        return [
            'status'                => self::IMPORTED,
            ScannerImportTables::FK => $done['id'],
            'finding_count'         => $done['findings'],
            'new_count'             => $done['new'],
            'resolved_count'        => $done['resolved'],
        ];
    }

    /** Contenu déjà importé depuis ce dossier, sauf si cet import a été supprimé depuis. */
    private function alreadyImported(string $sha256): bool
    {
        global $DB;

        $imports = array_column(iterator_to_array($DB->request([
            'SELECT' => [ScannerImportTables::FK],
            'FROM'   => Tables::FILES,
            'WHERE'  => $this->ownFiles() + ['file_sha256' => $sha256, 'status' => self::IMPORTED],
        ]), false), ScannerImportTables::FK);

        return $imports !== [] && countElementsInTable(ScannerImportTables::IMPORTS, ['id' => $imports]) > 0;
    }

    /**
     * Note le résultat d'un fichier, le range si le réglage le demande, et retient un refus à signaler.
     *
     * @param array{name: string, size: int, modified: int, version: string} $file
     * @param array<string, int|string>                                      $outcome
     */
    private function close(ScanFolderAccess $access, array $file, string $sha256, int $line, array $outcome): string
    {
        global $DB;

        $status = (string) ($outcome['status'] ?? self::REFUSED);
        if ($status === self::REFUSED) {
            // Même contenu refusé pour la même raison : déjà signalé.
            $before = $this->ownFiles() + [
                'status' => self::REFUSED, 'reason' => $outcome['reason'], 'file_sha256' => $sha256,
            ] + ($sha256 === '' ? ['file_name' => self::fileName($file['name'])] : []);
            if (countElementsInTable(Tables::FILES, $before) === 0) {
                $this->problems[] = [
                    'file' => self::fileName($file['name']), 'reason' => (string) $outcome['reason'],
                ];
            }
        }
        $moved = $this->fields['after_read'] === self::MOVE && $access->move(
            (string) $this->fields['folder'],
            $file['name'],
            $file['version'],
            $status === self::REFUSED ? ScanFolderAccess::REJECTED : ScanFolderAccess::IMPORTED,
            Session::getCurrentTime() ?? date('Y-m-d H:i:s')
        );
        $DB->update(
            Tables::FILES,
            $outcome + ['status' => $status, 'is_moved' => $moved ? 1 : 0],
            ['id' => $line]
        );

        return $status;
    }

    // ------------------------------------------------------------------ Affichage.

    public static function reasonLabel(string $reason): string
    {
        return match ($reason) {
            ScanFolderException::DENIED          => __(
                'this folder is not under a folder allowed on the server, or it belongs to GLPI.',
                'grcmanager'
            ),
            ScanFolderException::LINK            => __(
                'this path goes through a symbolic link: give the real path of the folder.',
                'grcmanager'
            ),
            ScanFolderException::MISSING         => __(
                'this folder does not exist on the server, or GLPI may not open it.',
                'grcmanager'
            ),
            ScanFolderException::UNREADABLE      => __(
                'GLPI may not read this folder: give read access to the account that runs the automatic actions.',
                'grcmanager'
            ),
            ScanFolderException::TOO_MANY        => sprintf(
                __('more than %d files in this folder: choose another one or empty it.', 'grcmanager'),
                ScanFolderAccess::MAX_ENTRIES
            ),
            ScanFolderException::BUSY            => __('this folder is already being read.', 'grcmanager'),
            ScanFolderException::FILE_UNREADABLE => __(
                'GLPI may not open this file: check its access rights, then drop it again.',
                'grcmanager'
            ),
            self::REASON_TOOL                    => __(
                'This is not a ZAP, Nuclei, Nmap or Burp Suite report: import it by hand on this page.',
                'grcmanager'
            ),
            self::REASON_INCOMPLETE              => __(
                'The file is incomplete: its copy or the scan stopped before the end. Drop it again.',
                'grcmanager'
            ),
            self::REASON_CRASHED                 => __(
                'Reading this file stopped the task (too heavy for the server). It will not be tried again: export '
                    . 'a smaller report.',
                'grcmanager'
            ),
            self::REASON_IMPORT                  => __(
                'GLPI could not save the findings: see the GLPI log, then drop the file again.',
                'grcmanager'
            ),
            default                              => ScannerImport::errorMessage($reason),
        };
    }

    /**
     * Dossiers des entités de la session, sans contrôle du dossier lui-même.
     *
     * @return list<array<string, mixed>>
     */
    public static function listing(): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::FOLDERS,
                'WHERE' => getEntitiesRestrictCriteria(Tables::FOLDERS, '', '', false),
                'ORDER' => ['name', 'id'],
            ]) as $row
        ) {
            $rows[] = ['id' => (int) $row['id'], 'event' => self::eventLink((int) $row[ScannerImportTables::EVENT_FK])]
                + $row + [
                    'last_label'  => (string) $row['last_run'] !== ''
                        ? (string) Html::convDateTime($row['last_run'])
                        : '',
                    'error_label' => $row['last_error'] !== '' ? self::reasonLabel((string) $row['last_error']) : '',
                    'summary'     => self::summary([
                        'files'   => (int) $row['last_files'],
                        'refused' => (int) $row['last_refused'],
                        'waiting' => (int) $row['last_waiting'],
                    ]),
                ];
        }

        return $rows;
    }

    /**
     * Carte « Rapports lus automatiquement » de la page des rapports de scanners, null si rien n'est réglé et
     * si la personne ne peut rien régler. Le chemin sur le serveur n'y figure pas.
     *
     * @return array<string, mixed>|null
     */
    public static function scannerCard(): ?array
    {
        global $DB;

        if (!ScannerImport::canView()) {
            return null;
        }
        $folders = [];
        foreach (self::listing() as $folder) {
            unset($folder['folder']);
            $folders[$folder['id']] = $folder;
        }
        $canEdit = self::canEditSettings();
        if ($folders === [] && !$canEdit) {
            return null;
        }
        $files = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::FILES,
                'WHERE' => getEntitiesRestrictCriteria(Tables::FILES, '', '', false),
                'ORDER' => ['date_creation DESC', 'id DESC'],
                'LIMIT' => self::MAX_JOURNAL,
            ]) as $row
        ) {
            $files[] = $row + [
                'folder_name'  => (string) ($folders[(int) $row[Tables::FK]]['name'] ?? ''),
                'date_label'   => (string) Html::convDateTime((string) $row['date_creation']),
                'reason_label' => $row['reason'] !== '' ? ucfirst(self::reasonLabel((string) $row['reason'])) : '',
            ];
        }

        return [
            'folders'      => array_values($folders),
            'files'        => $files,
            'can_settings' => $canEdit,
            'settings_url' => ConfigTabs::anchorUrl(ScanFolderBlock::ANCHOR),
        ];
    }
}
