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

namespace GlpiPlugin\Grcmanager;

use CommonDBTM;
use CronTask;
use GlpiPlugin\Grcmanager\Config\Block\EvidenceSourceBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Config\EvidenceSourceSettings as Settings;
use GlpiPlugin\Grcmanager\Install\EvidenceSourceTables;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceSourceFolder;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceSourceRules as Rules;
use GlpiPlugin\Grcmanager\Services\Evidence\SharePointLibraryReader;
use Html;
use Session;
use Toolbox;

/**
 * Issue #1449 : source surveillée d'une preuve, saisie depuis l'onglet « Validités des preuves »
 * (issue #145) et soumise aux mêmes droits : modifier l'élément porteur et lire le document.
 *
 * La source est un sous-dossier du dossier des preuves (sous le dossier des fichiers de GLPI) ou un
 * dossier d'une bibliothèque SharePoint autorisée par l'administrateur, lue par Graph en GET. Quand
 * la vérification (sur clic, ou par la tâche automatique « evidencesourcewatch », désactivée par
 * défaut) trouve un fichier plus récent, elle PROPOSE une nouvelle date de validité : la preuve ne
 * change que sur clic, et l'acceptation est journalisée (maîtrise des informations documentées).
 * Rien n'est écrit dans le dossier ni dans SharePoint, aucun fichier n'est ouvert.
 */
class EvidenceSource extends CommonDBTM
{
    public const RIGHTNAME = SectionRights::CONTROL;

    /** Action du journal d'audit : renouvellement accepté ou écarté. */
    public const AUDIT_ACTION = 'evidence_renewal';

    /** Erreurs propres à la source (les autres sont celles du client Graph). */
    public const ERROR_NOT_CONFIGURED = 'not_configured';
    public const ERROR_FOLDER = 'folder_not_found';
    public const ERROR_LIBRARY_DENIED = 'library_not_allowed';
    public const ERROR_GRAPH = 'graph_not_configured';

    /** Sources vérifiées au plus par passage de la tâche automatique. */
    public const MAX_PER_RUN = 500;

    public static function getTable($classname = null)
    {
        return EvidenceSourceTables::SOURCES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Evidence source', 'Evidence sources', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-folder-search';
    }

    /**
     * La validité désignée, si la personne peut la modifier (élément porteur modifiable, document
     * rattaché et lisible) ; null sinon.
     */
    public static function editableEvidence(string $itemtype, int $itemsId, int $documentsId): ?Evidence
    {
        if (!(bool) Session::haveRight(self::RIGHTNAME, UPDATE)) {
            return null;
        }
        $parent = Evidence::loadParent($itemtype, $itemsId);
        if (
            $parent === null || !$parent->can($itemsId, UPDATE)
            || !Evidence::isDocumentLinked($itemtype, $itemsId, $documentsId)
            || !Evidence::canReadDocument($documentsId)
        ) {
            return null;
        }
        $evidence = new Evidence();
        if (
            !$evidence->getFromDBByCrit([
                'itemtype'     => $itemtype,
                'items_id'     => $itemsId,
                'documents_id' => $documentsId,
            ])
        ) {
            return null;
        }

        return $evidence;
    }

    /**
     * Sources des validités données, par identifiant de validité.
     *
     * @param list<int> $evidenceIds
     * @return array<int, array<string, mixed>>
     */
    public static function forEvidences(array $evidenceIds): array
    {
        global $DB;

        $evidenceIds = array_values(array_filter($evidenceIds, static fn (int $id): bool => $id > 0));
        if ($evidenceIds === []) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['plugin_grcmanager_evidences_id' => $evidenceIds],
            ]) as $row
        ) {
            $rows[(int) $row['plugin_grcmanager_evidences_id']] = $row;
        }

        return $rows;
    }

    /**
     * Enregistre la source d'une validité, après contrôle du chemin ou de la bibliothèque. Sans type,
     * la source est retirée. Renvoie un code d'erreur, vide si c'est enregistré.
     *
     * @param array<string, mixed> $input source_type, folder, library_key, library_folder, validity_days
     */
    public static function saveFor(Evidence $evidence, array $input): string
    {
        if (!$evidence->can($evidence->getID(), UPDATE)) {
            return 'rights';
        }
        $evidencesId = $evidence->getID();
        $type = (string) ($input['source_type'] ?? '');
        $existing = new self();
        $exists = $existing->getFromDBByCrit(['plugin_grcmanager_evidences_id' => $evidencesId]);
        if (!Rules::isType($type)) {
            if ($exists) {
                $existing->delete(['id' => $existing->getID()], true);
                self::log($evidence, 'update', ['source' => 'removed']);
            }
            return '';
        }
        $values = [
            'source_type'    => $type,
            'folder'         => '',
            'site_url'       => '',
            'library'        => '',
            'library_folder' => '',
            'validity_days'  => Rules::normalizeValidityDays((int) ($input['validity_days'] ?? 0)),
        ];
        if ($type === Rules::TYPE_FOLDER) {
            $folder = EvidenceSourceFolder::normalize((string) ($input['folder'] ?? ''));
            if ($folder === null || $folder === '') {
                return 'path';
            }
            $base = Settings::directory();
            if ($base === null) {
                return self::ERROR_NOT_CONFIGURED;
            }
            if (EvidenceSourceFolder::ensure($base, $folder) === null) {
                return self::ERROR_FOLDER;
            }
            $values['folder'] = $folder;
        } else {
            $library = null;
            foreach (Settings::libraries() as $lib) {
                if ($lib['key'] === (string) ($input['library_key'] ?? '')) {
                    $library = $lib;
                }
            }
            if ($library === null) {
                return self::ERROR_LIBRARY_DENIED;
            }
            $subFolder = Rules::normalizeLibraryFolder((string) ($input['library_folder'] ?? ''));
            if ($subFolder === null) {
                return 'path';
            }
            $values['site_url'] = $library['site'];
            $values['library'] = $library['library'];
            $values['library_folder'] = $subFolder;
        }
        $changed = !$exists;
        foreach (['source_type', 'folder', 'site_url', 'library', 'library_folder'] as $key) {
            $changed = $changed || (string) $existing->fields[$key] !== $values[$key];
        }
        if ($changed) {
            // Autre source : l'ancien suivi et la proposition ne valent plus.
            $values += [
                'acknowledged_date' => 'NULL',
                'proposed_name'     => '',
                'proposed_size'     => 0,
                'proposed_date'     => 'NULL',
                'last_check'        => 'NULL',
                'last_error'        => '',
                'ignored_count'     => 0,
            ];
        }
        if ($exists) {
            $existing->update($values + ['id' => $existing->getID()]);
        } else {
            (new self())->add($values + ['plugin_grcmanager_evidences_id' => $evidencesId]);
        }
        if ($changed || (int) ($existing->fields['validity_days'] ?? 0) !== $values['validity_days']) {
            self::log($evidence, 'update', ['source' => array_intersect_key($values, array_flip([
                'source_type', 'folder', 'site_url', 'library', 'library_folder', 'validity_days',
            ]))]);
        }

        return '';
    }

    public static function purgeFor(int $evidencesId): void
    {
        (new self())->deleteByCriteria(['plugin_grcmanager_evidences_id' => $evidencesId], true);
    }

    /**
     * Fichiers retenus de la source (lecture seule).
     *
     * @param array<string, mixed> $row
     * @param (\Closure(): ?EntraGraphClient)|null $client client Graph (créé à la demande)
     * @return array{files: list<array{name: string, size: int, date: string}>, ignored: int, error: string}
     */
    public static function inspect(array $row, ?\Closure $client = null): array
    {
        $empty = ['files' => [], 'ignored' => 0];
        $type = (string) ($row['source_type'] ?? '');
        if ($type === Rules::TYPE_FOLDER) {
            $base = Settings::directory();
            if ($base === null) {
                return $empty + ['error' => self::ERROR_NOT_CONFIGURED];
            }
            $dir = EvidenceSourceFolder::resolve($base, (string) $row['folder']);
            if ($dir === null) {
                return $empty + ['error' => self::ERROR_FOLDER];
            }

            return EvidenceSourceFolder::scan($dir, Settings::maxBytes()) + ['error' => ''];
        }
        if ($type === Rules::TYPE_SHAREPOINT) {
            // La bibliothèque doit être encore autorisée par l'administrateur.
            if (Settings::library((string) $row['site_url'], (string) $row['library']) === null) {
                return $empty + ['error' => self::ERROR_LIBRARY_DENIED];
            }
            $graph = $client !== null ? $client() : self::graphClient();
            if ($graph === null) {
                return $empty + ['error' => self::ERROR_GRAPH];
            }

            return (new SharePointLibraryReader($graph))->read(
                (string) $row['site_url'],
                (string) $row['library'],
                (string) $row['library_folder'],
                Settings::maxBytes()
            );
        }

        return $empty + ['error' => self::ERROR_NOT_CONFIGURED];
    }

    /**
     * Vérifie une source et enregistre la proposition éventuelle (jamais la validité elle-même).
     * Renvoie true si un renouvellement est proposé.
     *
     * @param (\Closure(): ?EntraGraphClient)|null $client
     */
    public static function checkSource(int $sourceId, ?\Closure $client = null): bool
    {
        $source = new self();
        if (!$source->getFromDB($sourceId)) {
            return false;
        }
        $evidence = new Evidence();
        if (!$evidence->getFromDB((int) $source->fields['plugin_grcmanager_evidences_id'])) {
            return false;
        }
        $result = self::inspect($source->fields, $client);
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $update = [
            'id'            => $source->getID(),
            'last_check'    => $now,
            'last_error'    => mb_substr($result['error'], 0, 32),
            'ignored_count' => $result['ignored'],
        ];
        $newest = $result['error'] === '' ? Rules::newest($result['files']) : null;
        $acknowledged = $source->fields['acknowledged_date'] ?? null;
        $proposed = $newest !== null && Rules::shouldPropose(
            $newest['date'],
            is_string($acknowledged) ? $acknowledged : null,
            is_string($evidence->fields['valid_until'] ?? null) ? $evidence->fields['valid_until'] : null,
            (int) $source->fields['validity_days']
        );
        if ($proposed && $newest !== null) {
            $update += [
                'proposed_name' => $newest['name'],
                'proposed_size' => $newest['size'],
                'proposed_date' => $newest['date'],
            ];
        }
        $source->update($update);

        return $proposed || !empty($source->fields['proposed_date']);
    }

    /**
     * Accepte le renouvellement proposé : nouvelle date de validité, collecte du rythme récurrent
     * (#886) à la date du fichier, puis entrée du journal d'audit. Renvoie la nouvelle date, ou null
     * s'il n'y a rien à accepter.
     */
    public static function accept(Evidence $evidence): ?string
    {
        $source = new self();
        if (
            !$evidence->can($evidence->getID(), UPDATE)
            || !$source->getFromDBByCrit(['plugin_grcmanager_evidences_id' => $evidence->getID()])
        ) {
            return null;
        }
        $fileDate = (string) ($source->fields['proposed_date'] ?? '');
        $validUntil = Rules::proposedValidUntil($fileDate, (int) $source->fields['validity_days']);
        if ($validUntil === null) {
            return null;
        }
        $before = $evidence->fields['valid_until'] ?? null;
        $evidence->update(['id' => $evidence->getID(), 'valid_until' => $validUntil]);
        $rhythm = new EvidenceRecurrence();
        if ($rhythm->getFromDBByCrit(['plugin_grcmanager_evidences_id' => $evidence->getID()])) {
            $rhythm->update(['id' => $rhythm->getID(), 'last_collected' => substr($fileDate, 0, 10)]);
        }
        self::log($evidence, self::AUDIT_ACTION, [
            'decision'         => 'accepted',
            'file'             => (string) $source->fields['proposed_name'],
            'file_date'        => $fileDate,
            'valid_until_from' => $before,
            'valid_until_to'   => $validUntil,
        ]);
        self::acknowledge($source, $fileDate);

        return $validUntil;
    }

    /**
     * Écarte le fichier proposé (sans effet sur la preuve), journalisé.
     */
    public static function dismiss(Evidence $evidence): bool
    {
        $source = new self();
        if (
            !$evidence->can($evidence->getID(), UPDATE)
            || !$source->getFromDBByCrit(['plugin_grcmanager_evidences_id' => $evidence->getID()])
            || empty($source->fields['proposed_date'])
        ) {
            return false;
        }
        self::log($evidence, self::AUDIT_ACTION, [
            'decision'  => 'dismissed',
            'file'      => (string) $source->fields['proposed_name'],
            'file_date' => (string) $source->fields['proposed_date'],
        ]);
        self::acknowledge($source, (string) $source->fields['proposed_date']);

        return true;
    }

    private static function acknowledge(self $source, string $fileDate): void
    {
        $source->update([
            'id'                => $source->getID(),
            'acknowledged_date' => $fileDate,
            'proposed_name'     => '',
            'proposed_size'     => 0,
            'proposed_date'     => 'NULL',
        ]);
    }

    /**
     * @param array<string, mixed> $details
     */
    private static function log(Evidence $evidence, string $action, array $details): void
    {
        AuditLog::record($action, Evidence::class, $evidence->getID(), 0, 'success', $details + [
            'itemtype'     => (string) $evidence->fields['itemtype'],
            'items_id'     => (int) $evidence->fields['items_id'],
            'documents_id' => (int) $evidence->fields['documents_id'],
        ]);
    }

    private static function graphClient(): ?EntraGraphClient
    {
        return EntraGraphConfig::isConfigured() ? EntraGraphConfig::client() : null;
    }

    /**
     * Données d'affichage des sources d'un onglet : réglages, état de la dernière vérification et
     * renouvellement proposé.
     *
     * @param list<array{documents_id: int, name: string, evidence_id: int, valid_until: ?string}> $documents
     * @return array<string, mixed>
     */
    public static function tabData(array $documents): array
    {
        $rows = self::forEvidences(array_column($documents, 'evidence_id'));
        $sources = [];
        foreach ($documents as $doc) {
            if ($doc['evidence_id'] <= 0) {
                continue;
            }
            $row = $rows[$doc['evidence_id']] ?? null;
            $proposedDate = (string) ($row['proposed_date'] ?? '');
            $validityDays = (int) ($row['validity_days'] ?? Rules::DEFAULT_VALIDITY_DAYS);
            $sources[] = [
                'documents_id'   => $doc['documents_id'],
                'name'           => $doc['name'],
                'type'           => (string) ($row['source_type'] ?? ''),
                'folder'         => (string) ($row['folder'] ?? ''),
                'library_key'    => $row !== null && (string) $row['site_url'] !== ''
                    ? Rules::libraryKey((string) $row['site_url'], (string) $row['library']) : '',
                'site_url'       => (string) ($row['site_url'] ?? ''),
                'library'        => (string) ($row['library'] ?? ''),
                'library_folder' => (string) ($row['library_folder'] ?? ''),
                'validity_days'  => $validityDays,
                'last_check'     => !empty($row['last_check']) ? (string) Html::convDateTime($row['last_check']) : '',
                'error'          => self::errorMessage((string) ($row['last_error'] ?? '')),
                'ignored'        => (int) ($row['ignored_count'] ?? 0),
                'proposed'       => $proposedDate !== '' ? [
                    'name'        => (string) $row['proposed_name'],
                    'size'        => (string) Toolbox::getSize((int) $row['proposed_size']),
                    'date'        => (string) Html::convDateTime($proposedDate),
                    'valid_until' => (string) Rules::proposedValidUntil($proposedDate, $validityDays),
                ] : null,
                'acknowledged'   => !empty($row['acknowledged_date'])
                    ? (string) Html::convDateTime($row['acknowledged_date']) : '',
            ];
        }

        return [
            'sources'          => $sources,
            'has_sources'      => array_filter($sources, static fn (array $src): bool => $src['type'] !== '') !== [],
            'base_relative'    => Settings::relativeDir(),
            'folder_available' => Settings::directory() !== null,
            'libraries'        => Settings::libraries(),
            'max_mb'           => Settings::maxMb(),
            'extensions'       => implode(', ', array_map(
                static fn (string $e): string => '.' . $e,
                Rules::EXTENSIONS
            )),
            'max_validity'     => Rules::MAX_VALIDITY_DAYS,
            'auto_enabled'     => Settings::isEnabled(),
            'config_url'       => Settings::canEdit()
                ? ConfigTabs::anchorUrl(EvidenceSourceBlock::ANCHOR) : '',
            'action'           => self::formUrl(),
        ];
    }

    public static function formUrl(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/evidencesource.form.php';
    }

    /**
     * Message d'une erreur de vérification ou d'enregistrement ('' sans erreur).
     */
    public static function errorMessage(string $code): string
    {
        return match ($code) {
            ''                         => '',
            'path'                     => __(
                'Give a folder made of simple names (letters, digits, dot, dash, underscore) separated by /, '
                    . 'without "..".',
                'grcmanager'
            ),
            'rights'                   => __('You do not have the right to change this evidence.', 'grcmanager'),
            self::ERROR_NOT_CONFIGURED => __(
                'No evidence folder is set in the plugin configuration (Connectors tab).',
                'grcmanager'
            ),
            self::ERROR_FOLDER         => __(
                'The folder cannot be found or created inside the evidence folder.',
                'grcmanager'
            ),
            self::ERROR_LIBRARY_DENIED => __(
                'This SharePoint library is not among the libraries allowed in the plugin configuration.',
                'grcmanager'
            ),
            self::ERROR_GRAPH          => __(
                'The Microsoft Entra ID connection (Microsoft Graph) is not configured.',
                'grcmanager'
            ),
            SharePointLibraryReader::ERROR_LIBRARY => __(
                'The library or the folder cannot be found on this SharePoint site.',
                'grcmanager'
            ),
            EntraGraphClient::ERROR_FORBIDDEN, EntraGraphClient::ERROR_UNAUTHORIZED => __(
                'Microsoft Graph refused the reading: check the Sites.Read.All and Files.Read.All application '
                    . 'permissions.',
                'grcmanager'
            ),
            EntraGraphClient::ERROR_NOT_FOUND => __('The SharePoint site cannot be found.', 'grcmanager'),
            default                    => __('The source could not be read. Try again later.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Tâche automatique.

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === Settings::CRON_NAME
            ? ['description' => __(
                'Evidence: proposes to renew the validity when a new file is found in its watched source',
                'grcmanager'
            )]
            : [];
    }

    public static function cronEvidencesourcewatch(CronTask $task): int
    {
        if (!Settings::isEnabled()) {
            return 0;
        }
        $run = self::runAll();
        $task->addVolume($run['proposals']);
        if ($run['errors'] > 0) {
            // Nombre seulement : jamais un chemin ni un nom de fichier.
            $task->log(sprintf('Evidence sources: %d error(s)', $run['errors']));
        }

        return $run['sources'] > 0 ? 1 : 0;
    }

    /**
     * Vérifie toutes les sources (les moins récemment vérifiées d'abord) ; un seul client Graph.
     *
     * @param (\Closure(): ?EntraGraphClient)|null $client
     * @return array{date: string, sources: int, proposals: int, errors: int}
     */
    public static function runAll(?\Closure $client = null): array
    {
        global $DB;

        $graph = null;
        $made = false;
        $shared = $client ?? static function () use (&$graph, &$made): ?EntraGraphClient {
            if (!$made) {
                $made = true;
                $graph = self::graphClient()?->allowWaiting();
            }

            return $graph;
        };
        $run = [
            'date'      => Session::getCurrentTime() ?? date('Y-m-d H:i:s'),
            'sources'   => 0,
            'proposals' => 0,
            'errors'    => 0,
        ];
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => self::getTable(),
                'WHERE'  => ['NOT' => ['source_type' => '']],
                'ORDER'  => ['last_check ASC', 'id ASC'],
                'LIMIT'  => self::MAX_PER_RUN,
            ]) as $row
        ) {
            $run['sources']++;
            if (self::checkSource((int) $row['id'], $shared)) {
                $run['proposals']++;
            }
            $source = new self();
            if ($source->getFromDB((int) $row['id']) && (string) $source->fields['last_error'] !== '') {
                $run['errors']++;
            }
        }
        Settings::saveLastRun($run);

        return $run;
    }
}
