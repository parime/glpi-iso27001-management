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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Config\Tab\FrameworksTab;
use GlpiPlugin\Grcmanager\FrameworkMapping;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkMappingCsv;
use Html;
use Session;

/**
 * Issue #1448 : tables de correspondance entre deux référentiels quelconques, sans passer par
 * l'Annexe A. Import d'un fichier CSV (référentiels source et cible, source publiée et licence de la
 * table), analyse avec les lignes rejetées et un aperçu, puis import confirmé ; rien n'est
 * enregistré avant la confirmation. Liste des tables, couples d'une table, recherche des
 * correspondances d'une exigence dans les deux sens, suppression. Droits de la rubrique
 * « Réglementations » : lecture pour voir, création pour importer, suppression définitive pour
 * supprimer.
 */
final class FrameworkMappingBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-framework-mapping';

    private const SESSION_KEY = 'grcmanager_framework_mapping_import';

    /** Lignes montrées dans l'aperçu et dans le détail d'une table. */
    private const PREVIEW_ROWS = 200;

    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function after(): string
    {
        return 'CustomFrameworkImport';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_framework_mapping.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(FrameworkMapping::RIGHTNAME, READ);
    }

    /**
     * Adresse du bloc, avec ses paramètres (table ouverte, recherche).
     *
     * @param array<string, string|int> $params
     */
    public static function url(array $params = []): string
    {
        $query = $params === [] ? '' : '&' . http_build_query($params);

        return ConfigTabs::url(FrameworksTab::key()) . $query . '#' . self::ANCHOR;
    }

    public static function data(): array
    {
        $available = FrameworkMapping::availableFrameworks();
        $pending = $_SESSION[self::SESSION_KEY] ?? null;
        $analysis = is_array($pending) && is_array($pending['view'] ?? null) ? $pending['view'] : null;
        $relationships = FrameworkMapping::relationshipLabels();

        $tables = [];
        foreach (FrameworkMapping::getList() as $row) {
            $tables[] = [
                'id'               => (int) $row['id'],
                'name'             => (string) $row['name'],
                'source'           => FrameworkMapping::frameworkLabel((string) $row['source_framework']),
                'target'           => FrameworkMapping::frameworkLabel((string) $row['target_framework']),
                'source_reference' => (string) $row['source_reference'],
                'source_url'       => self::safeUrl((string) $row['source_reference']),
                'licence'          => (string) $row['licence'],
                'count'            => (int) $row['count'],
                'by_relationship'  => array_filter((array) $row['by_relationship']),
                'imported'         => $row['date_import'] !== null
                    ? Html::convDateTime((string) $row['date_import'])
                    : '',
                'view_url'         => self::url(['fm_view' => (int) $row['id']]),
            ];
        }

        return ['framework_mapping' => [
            'frameworks'    => $available,
            'analysis'      => $analysis,
            'tables'        => $tables,
            'opened'        => self::opened(),
            'lookup'        => self::lookup($available),
            'relationships' => $relationships,
            'block_url'     => self::url(),
            'can_create'    => (bool) Session::haveRight(FrameworkMapping::RIGHTNAME, CREATE),
            'can_purge'     => (bool) Session::haveRight(FrameworkMapping::RIGHTNAME, PURGE),
            'max_rows'      => FrameworkMappingCsv::MAX_ROWS,
            'preview_rows'  => self::PREVIEW_ROWS,
        ]];
    }

    public static function handle(): bool
    {
        if (isset($_POST['analyse_framework_mapping'])) {
            self::analyse();
        }
        if (isset($_POST['confirm_framework_mapping'])) {
            self::confirm();
        }
        if (isset($_POST['cancel_framework_mapping'])) {
            unset($_SESSION[self::SESSION_KEY]);
            Html::redirect(self::url());
        }
        if (isset($_POST['delete_framework_mapping'])) {
            self::delete();
        }

        return false;
    }

    /** Analyse d'un fichier : rien n'est enregistré, le résultat attend la confirmation en session. */
    private static function analyse(): void
    {
        Session::checkRight(FrameworkMapping::RIGHTNAME, CREATE);
        unset($_SESSION[self::SESSION_KEY]);
        $available = FrameworkMapping::availableFrameworks();
        $source = (string) ($_POST['source_framework'] ?? '');
        $target = (string) ($_POST['target_framework'] ?? '');
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 255);
        $error = match (true) {
            !isset($available[$source]), !isset($available[$target]) => __(
                'Choose the source framework and the target framework.',
                'grcmanager'
            ),
            $source === $target => __('The source and target frameworks must be different.', 'grcmanager'),
            $name === ''        => __('Give the correspondence table a name.', 'grcmanager'),
            default             => '',
        };
        $file = $_FILES['mapping_file'] ?? null;
        $uploaded = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && is_uploaded_file((string) $file['tmp_name']) && (int) $file['size'] <= 2 * 1024 * 1024;
        if ($error === '' && !$uploaded) {
            $error = __('Choose a CSV file of 2 MB at most.', 'grcmanager');
        }
        if ($error !== '') {
            Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
            Html::redirect(self::url());
        }
        $content = (string) file_get_contents((string) $file['tmp_name']);
        if (!mb_check_encoding($content, 'UTF-8')) {
            // Fichier enregistré par un tableur en Windows-1252 (Excel en français).
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $parsed = FrameworkMappingCsv::parse($content, FrameworkCodes::codes($source), FrameworkCodes::codes($target));
        unset($content);
        $errors = [];
        foreach ($parsed['errors'] as $rejected) {
            $errors[] = $rejected + ['message' => self::errorLabel($rejected['reason'], $rejected['detail'])];
        }
        $token = bin2hex(random_bytes(16));
        $meta = [
            'name'             => $name,
            'source_framework' => $source,
            'target_framework' => $target,
            'source_reference' => mb_substr(trim((string) ($_POST['source_reference'] ?? '')), 0, 255),
            'licence'          => mb_substr(trim((string) ($_POST['licence'] ?? '')), 0, 255),
            'comment'          => trim((string) ($_POST['comment'] ?? '')),
        ];
        $_SESSION[self::SESSION_KEY] = [
            'token'    => $token,
            'meta'     => $meta,
            'rows'     => $parsed['rows'],
            'rejected' => count($parsed['errors']),
            'view'     => [
                'token'            => $token,
                'name'             => $name,
                'source'           => $available[$source],
                'target'           => $available[$target],
                'source_verified'  => FrameworkMapping::hasKnownCodes($source),
                'target_verified'  => FrameworkMapping::hasKnownCodes($target),
                'source_reference' => $meta['source_reference'],
                'licence'          => $meta['licence'],
                'valid'            => count($parsed['rows']),
                'errors'           => $errors,
                'rows'             => self::describe(
                    array_slice($parsed['rows'], 0, self::PREVIEW_ROWS),
                    $source,
                    $target
                ),
            ],
        ];
        Html::redirect(self::url());
    }

    /** Import confirmé : la table et ses couples sont enregistrés. */
    private static function confirm(): void
    {
        Session::checkRight(FrameworkMapping::RIGHTNAME, CREATE);
        $token = (string) ($_POST['import_token'] ?? '');
        $pending = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);
        if (
            !is_array($pending)
            || !hash_equals((string) ($pending['token'] ?? ''), $token)
            || $pending['rows'] === []
        ) {
            Session::addMessageAfterRedirect(
                htmlescape(__('This analysis has expired: choose the file again.', 'grcmanager')),
                false,
                ERROR
            );
            Html::redirect(self::url());
        }
        $id = FrameworkMapping::create($pending['meta'], $pending['rows']);
        if ($id <= 0) {
            Html::redirect(self::url());
        }
        AuditLog::record('framework_mapping_import', FrameworkMapping::class, $id, 0, 'success', [
            'source'   => (string) $pending['meta']['source_framework'],
            'target'   => (string) $pending['meta']['target_framework'],
            'pairs'    => count($pending['rows']),
            'rejected' => (int) $pending['rejected'],
        ]);
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Correspondence table imported: %d pairs of requirements.', 'grcmanager'),
            count($pending['rows'])
        )));
        Html::redirect(self::url(['fm_view' => $id]));
    }

    private static function delete(): void
    {
        Session::checkRight(FrameworkMapping::RIGHTNAME, PURGE);
        $id = (int) ($_POST['mapping_id'] ?? 0);
        if (FrameworkMapping::delete($id)) {
            AuditLog::record('framework_mapping_delete', FrameworkMapping::class, $id);
            Session::addMessageAfterRedirect(htmlescape(__('Correspondence table deleted.', 'grcmanager')));
        }
        Html::redirect(self::url());
    }

    /**
     * Table ouverte (?fm_view=) : ses informations et ses premiers couples.
     *
     * @return array<string, mixed>|null
     */
    private static function opened(): ?array
    {
        $id = (int) ($_GET['fm_view'] ?? 0);
        $table = FrameworkMapping::get($id);
        if ($table === null) {
            return null;
        }
        $entries = FrameworkMapping::getEntries($id);

        return [
            'id'      => $id,
            'name'    => (string) $table['name'],
            'source'  => FrameworkMapping::frameworkLabel((string) $table['source_framework']),
            'target'  => FrameworkMapping::frameworkLabel((string) $table['target_framework']),
            'comment' => (string) ($table['comment'] ?? ''),
            'count'   => count($entries),
            'rows'    => self::describe(
                array_slice($entries, 0, self::PREVIEW_ROWS),
                (string) $table['source_framework'],
                (string) $table['target_framework']
            ),
        ];
    }

    /**
     * Recherche des correspondances d'une exigence (?fm_framework=&fm_code=).
     *
     * @param array<string, string> $available
     * @return array<string, mixed>
     */
    private static function lookup(array $available): array
    {
        $framework = (string) ($_GET['fm_framework'] ?? '');
        $code = mb_substr(trim((string) ($_GET['fm_code'] ?? '')), 0, FrameworkMappingCsv::MAX_CODE_LENGTH);
        if ($framework === '' || $code === '') {
            return ['framework' => $framework, 'code' => $code, 'searched' => false, 'results' => []];
        }
        $code    = FrameworkMappingCsv::canonicalCode($code, FrameworkCodes::codes($framework));
        $results = [];
        foreach (FrameworkMapping::correspondences($framework, $code) as $match) {
            $titles = FrameworkCodes::titles($match['framework']) ?? [];
            $results[] = $match + [
                'framework_label' => FrameworkMapping::frameworkLabel($match['framework']),
                'title'           => $titles[$match['code']] ?? '',
            ];
        }

        return [
            'framework' => isset($available[$framework]) ? $framework : '',
            'code'      => $code,
            'searched'  => true,
            'label'     => FrameworkMapping::frameworkLabel($framework),
            'results'   => $results,
        ];
    }

    /**
     * Couples avec l'intitulé de chaque exigence quand le catalogue le connaît.
     *
     * @param list<array{source_code: string, target_code: string, relationship: string, comment: string}> $rows
     * @return list<array<string, string>>
     */
    private static function describe(array $rows, string $source, string $target): array
    {
        $sourceTitles = FrameworkCodes::titles($source) ?? [];
        $targetTitles = FrameworkCodes::titles($target) ?? [];
        $described = [];
        foreach ($rows as $row) {
            $described[] = [
                'source_code'  => $row['source_code'],
                'source_title' => $sourceTitles[$row['source_code']] ?? '',
                'target_code'  => $row['target_code'],
                'target_title' => $targetTitles[$row['target_code']] ?? '',
                'relationship' => $row['relationship'],
                'comment'      => $row['comment'],
            ];
        }

        return $described;
    }

    /** Adresse affichée comme lien seulement si elle est en http(s). */
    private static function safeUrl(string $reference): string
    {
        return preg_match('#^https?://[^\s"<>]+$#i', $reference) === 1 ? $reference : '';
    }

    /** Raison d'un rejet de ligne, dans la langue de l'utilisateur. */
    public static function errorLabel(string $reason, string $detail): string
    {
        return match ($reason) {
            FrameworkMappingCsv::ERROR_EMPTY                => __('The file is empty.', 'grcmanager'),
            FrameworkMappingCsv::ERROR_MISSING_COLUMNS      => __(
                'Header line without the "source_code" and "target_code" columns.',
                'grcmanager'
            ),
            FrameworkMappingCsv::ERROR_MISSING_SOURCE       => __('Source requirement code missing.', 'grcmanager'),
            FrameworkMappingCsv::ERROR_MISSING_TARGET       => __('Target requirement code missing.', 'grcmanager'),
            FrameworkMappingCsv::ERROR_CODE_TOO_LONG        => sprintf(
                __('Code longer than %d characters.', 'grcmanager'),
                FrameworkMappingCsv::MAX_CODE_LENGTH
            ),
            FrameworkMappingCsv::ERROR_UNKNOWN_SOURCE       => sprintf(
                __('Requirement unknown in the source framework: %s', 'grcmanager'),
                $detail
            ),
            FrameworkMappingCsv::ERROR_UNKNOWN_TARGET       => sprintf(
                __('Requirement unknown in the target framework: %s', 'grcmanager'),
                $detail
            ),
            FrameworkMappingCsv::ERROR_UNKNOWN_RELATIONSHIP => sprintf(
                __(
                    'Unknown relationship: %s (expected: equivalent, subset, superset, partial or related).',
                    'grcmanager'
                ),
                $detail
            ),
            FrameworkMappingCsv::ERROR_DUPLICATE            => sprintf(
                __('Pair already given on line %s.', 'grcmanager'),
                $detail
            ),
            FrameworkMappingCsv::ERROR_TOO_MANY_ROWS        => sprintf(
                __('More than %s pairs: the following lines were not read.', 'grcmanager'),
                $detail
            ),
            default                                         => $reason,
        };
    }
}
