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
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\FrameworkMapping;
use GlpiPlugin\Grcmanager\Services\Control\CisoAssistantLibrary;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkMappingCsv;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalDocumentReader;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalMappingImport;
use Html;
use Session;

/**
 * Issue #1448 : tables de correspondance entre deux référentiels quelconques, sans passer par
 * l'Annexe A. Import d'un fichier CSV ou, depuis le lot 3, d'une table publiée au format OSCAL
 * (OscalMappingImport) (référentiels source et cible, source publiée et licence de la
 * table), analyse avec les lignes rejetées et un aperçu, puis import confirmé ; rien n'est
 * enregistré avant la confirmation. Liste des tables et suppression ; la recherche des
 * correspondances d'une exigence et le détail d'une table sont dans la rubrique « Réglementations »
 * (front/frameworkmapping.php), la configuration ne garde que les réglages. Droits de la rubrique
 * « Réglementations » : lecture pour voir, création pour importer, suppression définitive pour
 * supprimer. Issue #1811 : une table de correspondance CISO Assistant (YAML) est aussi acceptée
 * (CisoAssistantLibrary::parseMapping), sa licence reprise si le champ est laissé vide.
 */
final class FrameworkMappingBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-framework-mapping';

    private const SESSION_KEY = 'grcmanager_framework_mapping_import';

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

    /** Adresse du bloc dans la page de configuration. */
    public static function url(): string
    {
        return ConfigTabs::url(FrameworksTab::key()) . '#' . self::ANCHOR;
    }

    public static function data(): array
    {
        $pending = $_SESSION[self::SESSION_KEY] ?? null;

        return ['framework_mapping' => [
            'frameworks'    => FrameworkMapping::availableFrameworks(),
            'analysis'      => is_array($pending) && is_array($pending['view'] ?? null) ? $pending['view'] : null,
            'tables'        => FrameworkMapping::tableRows(),
            'relationships' => FrameworkMapping::relationshipLabels(),
            'can_create'    => (bool) Session::haveRight(FrameworkMapping::RIGHTNAME, CREATE),
            'can_purge'     => (bool) Session::haveRight(FrameworkMapping::RIGHTNAME, PURGE),
            'max_rows'      => FrameworkMappingCsv::MAX_ROWS,
            'preview_rows'  => FrameworkMapping::PREVIEW_ROWS,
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
        // Issue #1811 : jusqu'à 5 Mo pour une table CISO Assistant, 2 Mo pour les autres formats.
        $uploaded = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && is_uploaded_file((string) $file['tmp_name']) && (int) $file['size'] <= CisoAssistantLibrary::MAX_SIZE;
        $content = $uploaded && $error === '' ? (string) file_get_contents((string) $file['tmp_name']) : '';
        $ciso = $content !== '' && CisoAssistantLibrary::looksLikeLibrary($content);
        if ($error === '' && (!$uploaded || (!$ciso && strlen($content) > 2 * 1024 * 1024))) {
            $error = __(
                'Choose a CSV, OSCAL or CISO Assistant file of 2 MB at most (5 MB for CISO Assistant).',
                'grcmanager'
            );
        }
        if ($error !== '') {
            Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
            Html::redirect(self::url());
        }
        $filename = (string) ($file['name'] ?? '');
        $sourceReference = mb_substr(trim((string) ($_POST['source_reference'] ?? '')), 0, 255);
        $licence = mb_substr(trim((string) ($_POST['licence'] ?? '')), 0, 255);
        $oscal = !$ciso && OscalDocumentReader::detect($content, $filename) !== '';
        if ($ciso) {
            // Issue #1811 : table CISO Assistant ; exigences reconnues par leur urn ou sa fin.
            $parsed = CisoAssistantLibrary::parseMapping(
                $content,
                FrameworkCodes::codes($source),
                FrameworkCodes::codes($target),
                FrameworkCodes::oscalIds($source),
                FrameworkCodes::oscalIds($target)
            );
            $sourceReference = $sourceReference !== '' ? $sourceReference : $parsed['title'];
            $licence = $licence !== '' ? $licence : mb_substr($parsed['copyright'], 0, 255);
        } elseif ($oscal) {
            // Lot 3 : table publiée au format OSCAL (JSON, XML ou YAML), validée contre le schéma officiel.
            $parsed = OscalMappingImport::parse(
                $content,
                $filename,
                FrameworkCodes::codes($source),
                FrameworkCodes::codes($target),
                FrameworkCodes::oscalIds($source),
                FrameworkCodes::oscalIds($target)
            );
            $sourceReference = $sourceReference !== '' ? $sourceReference : $parsed['title'];
        } else {
            if (!mb_check_encoding($content, 'UTF-8')) {
                // Fichier enregistré par un tableur en Windows-1252 (Excel en français).
                $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
            }
            $parsed = FrameworkMappingCsv::parse(
                $content,
                FrameworkCodes::codes($source),
                FrameworkCodes::codes($target)
            );
        }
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
            'source_reference' => $sourceReference,
            'licence'          => $licence,
            'comment'          => trim((string) ($_POST['comment'] ?? '')),
        ];
        $_SESSION[self::SESSION_KEY] = [
            'token'    => $token,
            'meta'     => $meta,
            'rows'     => $parsed['rows'],
            'rejected' => count($parsed['errors']),
            'view'     => [
                'token'            => $token,
                'oscal'            => $oscal,
                'ciso'             => $ciso,
                'name'             => $name,
                'source'           => $available[$source],
                'target'           => $available[$target],
                'source_verified'  => FrameworkMapping::hasKnownCodes($source),
                'target_verified'  => FrameworkMapping::hasKnownCodes($target),
                'source_reference' => $meta['source_reference'],
                'licence'          => $meta['licence'],
                'valid'            => count($parsed['rows']),
                'errors'           => $errors,
                'rows'             => FrameworkMapping::describe(
                    array_slice($parsed['rows'], 0, FrameworkMapping::PREVIEW_ROWS),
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
        Html::redirect(self::url());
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
            // Issue #1811 : table CISO Assistant (motifs de lecture communs à l'import de référentiel).
            CisoAssistantLibrary::ERROR_TOO_LARGE, CisoAssistantLibrary::ERROR_INVALID_YAML,
            CisoAssistantLibrary::ERROR_TOO_DEEP, CisoAssistantLibrary::ERROR_NOT_LIBRARY,
            CisoAssistantLibrary::ERROR_NO_MAPPING => CustomFramework::errorLabel($reason, $detail),
            CisoAssistantLibrary::ERROR_NOT_RELATED => __(
                'Relationship "not_related": the file says there is no link.',
                'grcmanager'
            ),
            CisoAssistantLibrary::ERROR_UNKNOWN_RELATIONSHIP => sprintf(
                __('Unknown relationship: %s (expected: equal, subset, superset or intersect).', 'grcmanager'),
                $detail
            ),
            // Lot 3 : table OSCAL.
            OscalMappingImport::ERROR_NOT_MAPPING           => __(
                'The file is not an OSCAL correspondence table: the "mapping-collection" object is missing.',
                'grcmanager'
            ),
            OscalMappingImport::ERROR_SCHEMA                => sprintf(
                __('Not compliant with the OSCAL %1$s mapping schema: %2$s', 'grcmanager'),
                OscalBuilder::OSCAL_VERSION,
                $detail
            ),
            OscalMappingImport::ERROR_NO_RELATIONSHIP       => __(
                'The table states that these requirements are not related (no-relationship): not imported.',
                'grcmanager'
            ),
            OscalMappingImport::ERROR_UNKNOWN_RELATIONSHIP  => sprintf(
                __(
                    'Unknown OSCAL relationship: %s (expected: equal-to, equivalent-to, subset-of, superset-of'
                    . ' or intersects-with).',
                    'grcmanager'
                ),
                $detail
            ),
            OscalMappingImport::ERROR_NOT_CONTROL           => sprintf(
                __(
                    'Only whole controls can be linked, not parts of their text: %s',
                    'grcmanager'
                ),
                $detail
            ),
            // Lecture du fichier OSCAL (JSON, XML, YAML) : mêmes messages que l'import d'un catalogue.
            default                                         => CustomFramework::errorLabel($reason, $detail),
        };
    }
}
