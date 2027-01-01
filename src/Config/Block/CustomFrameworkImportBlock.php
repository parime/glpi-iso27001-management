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
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Config\Tab\FrameworksTab;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\CustomRequirement;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\ImportJournal;
use GlpiPlugin\Grcmanager\ImportRecorder;
use GlpiPlugin\Grcmanager\Services\Control\CisoAssistantLibrary;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCsv;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Grundschutz\GrundschutzProperties;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalDocumentReader;
use Html;
use Session;
use Toolbox;

/**
 * Issue #1047 : création et import des référentiels personnalisés (issue #537), venus de
 * front/customframework.php : définir un référentiel est un réglage. Liste des référentiels
 * importés, modèle de fichier, analyse d'un fichier (lignes rejetées et aperçu des changements),
 * puis import confirmé. Rien n'est enregistré avant la confirmation ; l'analyse est gardée dans la
 * session le temps de confirmer. Issue #1369 : un catalogue OSCAL 1.2.3 (JSON, et XML ou YAML depuis
 * l'issue #1432) est accepté comme
 * second format, validé contre le schéma du NIST avant toute lecture (OscalCatalogImport). Droits
 * d'origine : lecture du plugin pour voir, création pour un nouveau référentiel, modification pour
 * une nouvelle version. Issue #1811 : une bibliothèque CISO Assistant (YAML) fournie par
 * l'utilisateur est un troisième format (CisoAssistantLibrary), avec sa licence affichée dans
 * l'aperçu et gardée sur le référentiel, et en option une table de correspondance de la même
 * bibliothèque vers ISO/IEC 27001:2022 pour relier les exigences à l'Annexe A.
 *
 * L'auto-évaluation des exigences (front/customframework.form.php) et l'évaluation par référentiel
 * restent dans la rubrique « Réglementations ».
 */
final class CustomFrameworkImportBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-custom-framework-import';

    /** Taille maximale d'un CSV. */
    private const MAX_CSV_SIZE = 2 * 1024 * 1024;

    private const SESSION_KEY = 'grcmanager_customframework_import';

    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function after(): string
    {
        return 'FrameworksCustom';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_custom_framework_import.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(CustomFramework::RIGHTNAME, READ);
    }

    /** Adresse du bloc ; $target : référentiel dont on importe une nouvelle version. */
    public static function url(int $target = 0): string
    {
        return ConfigTabs::url(FrameworksTab::key()) . ($target > 0 ? '&cf_target=' . $target : '')
            . '#' . self::ANCHOR;
    }

    public static function data(): array
    {
        $target = (int) ($_GET['cf_target'] ?? 0);
        $targetItem = new CustomFramework();
        if ($target > 0 && !$targetItem->getFromDB($target)) {
            $target = 0;
        }
        $pending = $_SESSION[self::SESSION_KEY] ?? null;
        $analysis = is_array($pending) && is_array($pending['view'] ?? null) ? $pending['view'] : null;

        $frameworks = [];
        foreach (CustomFramework::getList() as $row) {
            $frameworks[] = [
                'id'       => (int) $row['id'],
                'name'     => (string) $row['name'],
                'version'  => (string) $row['version'],
                'active'   => (int) $row['active'],
                'removed'  => (int) $row['removed'],
                'enabled'  => (bool) $row['enabled'],
                'imported' => $row['date_import'] !== null ? Html::convDateTime((string) $row['date_import']) : '',
                'new_version_url' => self::url((int) $row['id']),
            ];
        }

        return ['custom_import' => [
            'frameworks'   => $frameworks,
            'analysis'     => $analysis,
            // La liste des imports et leur annulation sont de l'exploitation : page des référentiels.
            'undo_page'    => $analysis === null && ImportJournal::latest(CustomFramework::class)['runs'] !== []
                ? FrameworkAssessment::getTypeName() : '',
            'target'       => $target,
            'target_name'  => $target > 0 ? (string) $targetItem->fields['name'] : '',
            'block_url'    => self::url(),
            'form_url'     => CustomFramework::getFormURL(),
            'template_url' => CustomFramework::getSearchURL() . '?template=1',
            'can_create'   => (bool) Session::haveRight(CustomFramework::RIGHTNAME, CREATE),
            'can_update'   => (bool) Session::haveRight(CustomFramework::RIGHTNAME, UPDATE),
            'max_rows'     => CustomFrameworkCsv::MAX_ROWS,
            'oscal_version' => OscalBuilder::OSCAL_VERSION,
            'ciso_max_mb'  => intdiv(CisoAssistantLibrary::MAX_SIZE, 1024 * 1024),
            // Issue #1873 : limites d'un catalogue OSCAL, et celle du serveur si elle est plus basse.
            'oscal_max_mb' => intdiv(OscalDocumentReader::MAX_SIZE, 1024 * 1024),
            'oscal_max_yaml_mb' => intdiv(OscalDocumentReader::MAX_YAML_SIZE, 1024 * 1024),
            'server_max'   => Toolbox::getPhpUploadSizeLimit() < OscalDocumentReader::MAX_SIZE
                ? Toolbox::getSize(Toolbox::getPhpUploadSizeLimit()) : '',
        ]];
    }

    public static function handle(): bool
    {
        if (isset($_POST['analyse_custom_framework'])) {
            self::analyse();
        }
        if (isset($_POST['confirm_custom_framework'])) {
            self::confirm();
        }
        if (isset($_POST['cancel_custom_framework'])) {
            unset($_SESSION[self::SESSION_KEY]);
            Html::redirect(self::url());
        }

        return false;
    }

    /**
     * Ancien envoi de front/customframework.php (accepté pendant une version) : même traitement,
     * puis le bloc de la configuration, avec un message qui indique le nouvel emplacement.
     */
    public static function handleLegacy(): void
    {
        if (!isset($_POST['analyse']) && !isset($_POST['confirm_import'])) {
            return;
        }
        MovedSettings::notice(FrameworksTab::label());
        if (isset($_POST['analyse'])) {
            self::analyse();
        }
        self::confirm();
    }

    /** Analyse d'un fichier : rien n'est enregistré, le résultat attend la confirmation en session. */
    private static function analyse(): void
    {
        $target = (int) ($_POST['target'] ?? 0);
        $targetItem = new CustomFramework();
        if ($target > 0 && !$targetItem->getFromDB($target)) {
            $target = 0;
        }
        Session::checkRight(CustomFramework::RIGHTNAME, $target > 0 ? UPDATE : CREATE);
        unset($_SESSION[self::SESSION_KEY]);
        $file = $_FILES['csv_file'] ?? null;
        if (is_array($file) && ($file['error'] ?? null) === UPLOAD_ERR_INI_SIZE) {
            // Issue #1873 : refusé par PHP avant d'arriver ici ; seul l'administrateur du serveur peut agir.
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __(
                    'This server refuses files larger than %s (upload_max_filesize and post_max_size in PHP).',
                    'grcmanager'
                ),
                Toolbox::getSize(Toolbox::getPhpUploadSizeLimit())
            )), false, ERROR);
            Html::redirect(self::url($target));
        }
        // Issue #1811 : jusqu'à 5 Mo pour une bibliothèque CISO Assistant ; issue #1873 : 16 Mo pour un
        // catalogue OSCAL (8 Mo en YAML, contrôlé par OscalDocumentReader) ; 2 Mo pour un CSV.
        $uploaded = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && is_uploaded_file((string) $file['tmp_name']) && (int) $file['size'] <= OscalDocumentReader::MAX_SIZE;
        $content = $uploaded ? (string) file_get_contents((string) $file['tmp_name']) : '';
        $size = strlen($content);
        $fileName = (string) ($file['name'] ?? '');
        $ciso = $uploaded && $size <= CisoAssistantLibrary::MAX_SIZE
            && CisoAssistantLibrary::looksLikeLibrary($content);
        // Issue #1432 : catalogue OSCAL en JSON, XML ou YAML, reconnu au contenu puis à l'extension.
        $oscal = $uploaded && !$ciso && OscalCatalogImport::looksLikeOscal($content, $fileName);
        $name = trim((string) ($_POST['name'] ?? ''));
        if (!$uploaded || (!$ciso && !$oscal && $size > self::MAX_CSV_SIZE)) {
            $message = sprintf(
                __(
                    'Choose a CSV (%1$d MB at most), OSCAL (%2$d MB) or CISO Assistant (%3$d MB) file.',
                    'grcmanager'
                ),
                intdiv(self::MAX_CSV_SIZE, 1024 * 1024),
                intdiv(OscalDocumentReader::MAX_SIZE, 1024 * 1024),
                intdiv(CisoAssistantLibrary::MAX_SIZE, 1024 * 1024)
            );
            Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
            Html::redirect(self::url($target));
        }
        $version = trim((string) ($_POST['version'] ?? ''));
        $library = null;
        if ($ciso) {
            // Issue #1811 : bibliothèque CISO Assistant, et en option sa table vers ISO 27001:2022.
            [$parsed, $library] = self::parseLibrary($content);
            $name = $name !== '' ? $name : $parsed['title'];
            $version = $version !== '' ? $version : $parsed['version'];
        } elseif ($oscal) {
            // Catalogue OSCAL : validé contre le schéma du NIST, puis lu ; invalide = aucune ligne.
            $parsed = OscalCatalogImport::parse($content, CustomFramework::annexACodes(), $fileName);
            $name = $name !== '' ? $name : $parsed['title'];
            $version = $version !== '' ? $version : $parsed['version'];
        } else {
            if (!mb_check_encoding($content, 'UTF-8')) {
                // Fichier enregistré par un tableur en Windows-1252 (Excel en français).
                $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
            }
            $parsed = CustomFrameworkCsv::parse($content, CustomFramework::annexACodes());
        }
        unset($content);
        // Sans nom, un fichier lisible est refusé ; un fichier illisible montre quand même ses rejets.
        if ($target === 0 && $name === '' && $parsed['rows'] !== []) {
            Session::addMessageAfterRedirect(htmlescape(__('Give the framework a name.', 'grcmanager')), false, ERROR);
            Html::redirect(self::url());
        }
        // Fichier illisible (aucune ligne valide) : pas de plan, sinon une nouvelle version vide
        // proposerait de retirer toutes les exigences existantes.
        $plan = $parsed['rows'] === [] ? [] : CustomFrameworkSync::plan(
            $target > 0 ? CustomFramework::getExistingForSync($target) : [],
            $parsed['rows']
        );
        $token = bin2hex(random_bytes(16));
        $errors = [];
        foreach ($parsed['errors'] as $error) {
            $errors[] = $error + ['message' => CustomFramework::errorLabel($error['reason'], $error['detail'])];
        }
        $source = trim((string) ($_POST['source'] ?? ''));
        if ($source === '' && $library !== null) {
            $source = $library['provider'];
        }
        // Issue #1873 : le catalogue du BSI ne porte pas sa licence ; elle est dans le dépôt qui le publie.
        $isGrundschutz = $oscal && GrundschutzProperties::areIn($parsed['rows']);
        if ($source === '' && $isGrundschutz) {
            $source = GrundschutzProperties::LIBRARY_URL;
        }
        $_SESSION[self::SESSION_KEY] = [
            'token'    => $token,
            'target'   => $target,
            'file'     => mb_substr(basename($fileName), 0, 255),
            'name'     => mb_substr($name, 0, 255),
            'version'  => mb_substr($version, 0, 255),
            'format'   => $ciso ? 'ciso_assistant' : ($oscal ? 'oscal' : 'csv'),
            'source'   => mb_substr($source, 0, 255),
            'copyright' => $library['copyright'] ?? ($isGrundschutz ? GrundschutzProperties::LIBRARY : ''),
            'rows'     => $parsed['rows'],
            'rejected' => count($parsed['errors']),
            'view'     => [
                'token'   => $token,
                'name'    => $target > 0 ? (string) $targetItem->fields['name']
                    : ($name !== '' ? $name : basename((string) ($file['name'] ?? ''))),
                'target'  => $target,
                'valid'   => count($parsed['rows']),
                'errors'  => $errors,
                'steps'   => self::steps($plan),
                'summary' => CustomFrameworkSync::summary($plan),
                'library' => $library,
                'grundschutz' => $isGrundschutz ? [
                    'library'     => GrundschutzProperties::LIBRARY,
                    'library_url' => GrundschutzProperties::LIBRARY_URL,
                    'licence_url' => GrundschutzProperties::LICENCE_URL,
                ] : null,
            ],
        ];
        Html::redirect(self::url($target));
    }

    /** Import confirmé : création d'un référentiel ou nouvelle version d'un existant. */
    private static function confirm(): void
    {
        // Droit vérifié avant tout : création d'un référentiel ou nouvelle version d'un existant.
        Session::checkRightsOr(CustomFramework::RIGHTNAME, [CREATE, UPDATE]);
        $token = (string) ($_POST['import_token'] ?? '');
        $pending = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);
        if (!is_array($pending) || !hash_equals((string) ($pending['token'] ?? ''), $token)) {
            Session::addMessageAfterRedirect(
                htmlescape(__('This analysis has expired: choose the file again.', 'grcmanager')),
                false,
                ERROR
            );
            Html::redirect(self::url());
        }
        $frameworkId = (int) $pending['target'];
        $framework = new CustomFramework();
        $info = [
            'version'     => (string) $pending['version'],
            'source'      => (string) $pending['source'],
            // Issue #1811 : licence de la bibliothèque CISO Assistant ou du BSI ; vide pour un autre fichier
            // (une nouvelle version garde alors la licence déjà enregistrée).
            'copyright'   => (string) ($pending['copyright'] ?? ''),
            'users_id'    => Session::getLoginUserID(),
            'date_import' => $_SESSION['glpi_currenttime'],
        ];
        if ($frameworkId > 0) {
            Session::checkRight(CustomFramework::RIGHTNAME, UPDATE);
            if (!$framework->getFromDB($frameworkId)) {
                Html::redirect(self::url());
            }
            // Version et source vides : celles déjà enregistrées restent.
            $info = array_filter($info, static fn ($value): bool => $value !== '');
        } else {
            Session::checkRight(CustomFramework::RIGHTNAME, CREATE);
            $info = ['name' => (string) $pending['name']] + $info;
        }
        // Référentiel créé : ses exigences partent avec lui. Nouvelle version : chaque exigence est suivie.
        $isNew = $frameworkId <= 0;
        $requirements = static fn (int $id): array => array_map(
            static fn (array $row): int => (int) $row['id'],
            CustomFramework::getRequirements($id)
        );
        $recorder = new ImportRecorder(CustomFramework::class);
        if (!$isNew) {
            $recorder->watch(CustomFramework::class, [$frameworkId]);
            $recorder->watch(CustomRequirement::class, $requirements($frameworkId));
        }
        ['id' => $frameworkId, 'summary' => $summary] = CustomFramework::import($frameworkId, $info, $pending['rows']);
        if ($frameworkId <= 0) {
            Html::redirect(self::url());
        }
        $recorder->collect(CustomFramework::class, [$frameworkId]);
        if (!$isNew) {
            $recorder->collect(CustomRequirement::class, $requirements($frameworkId));
        }
        $recorder->save((string) ($pending['file'] ?? ''));
        AuditLog::record(
            'custom_framework_import',
            CustomFramework::class,
            $frameworkId,
            0,
            'success',
            [
                'summary'  => $summary,
                'rejected' => (int) $pending['rejected'],
                'format'   => (string) ($pending['format'] ?? 'csv'),
            ]
        );
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __(
                'Import finished: %1$d requirements added, %2$d updated, %3$d restored, %4$d marked as removed.',
                'grcmanager'
            ),
            $summary[CustomFrameworkSync::CREATE],
            $summary[CustomFrameworkSync::UPDATE],
            $summary[CustomFrameworkSync::RESTORE],
            $summary[CustomFrameworkSync::REMOVE]
        )));
        Html::redirect(CustomFramework::getFormURL() . '?id=' . $frameworkId);
    }

    /**
     * Issue #1811 : lecture d'une bibliothèque CISO Assistant et, si elle est fournie, de sa table de
     * correspondance vers ISO/IEC 27001:2022 (liens vers l'Annexe A). Rien n'est enregistré.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} lignes lues, puis en-tête de la
     *     bibliothèque pour l'aperçu (licence, éléments ignorés, correspondance)
     */
    private static function parseLibrary(string $content): array
    {
        $language = substr((string) ($_SESSION['glpilanguage'] ?? ''), 0, 2);
        $annexA = null;
        $mapping = $_FILES['mapping_file'] ?? null;
        if (
            is_array($mapping) && ($mapping['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && is_uploaded_file((string) $mapping['tmp_name'])
            && (int) $mapping['size'] <= CisoAssistantLibrary::MAX_SIZE
        ) {
            // Premier passage pour connaître l'urn du référentiel, puis lecture de la table.
            $framework = CisoAssistantLibrary::parseFramework($content, [], $language);
            $annexA = CisoAssistantLibrary::annexALinks(
                (string) file_get_contents((string) $mapping['tmp_name']),
                $framework['framework_urn'],
                CustomFramework::annexACodes()
            );
        }
        $parsed = CisoAssistantLibrary::parseFramework(
            $content,
            CustomFramework::annexACodes(),
            $language,
            $annexA['links'] ?? []
        );
        $skipped = [];
        foreach ($parsed['skipped'] as $kind => $count) {
            $skipped[] = ['label' => self::skippedLabel((string) $kind), 'count' => (int) $count];
        }
        $linked = 0;
        foreach ($parsed['rows'] as $row) {
            $linked += $row['annex_a'] !== [] ? 1 : 0;
        }
        $library = $parsed['library'] + [
            'urn'      => $parsed['urn'],
            'sections' => $parsed['sections'],
            'skipped'  => $skipped,
            'mapping'  => $annexA === null ? null : [
                'title'     => $annexA['title'],
                'copyright' => $annexA['copyright'],
                'pairs'     => $annexA['pairs'],
                'linked'    => $linked,
                'error'     => $annexA['error'] !== '' ? CustomFramework::errorLabel($annexA['error'], '') : '',
            ],
        ];

        return [$parsed, $library];
    }

    /** Nature d'un élément de bibliothèque ignoré, dans la langue de l'utilisateur. */
    private static function skippedLabel(string $kind): string
    {
        return match ($kind) {
            CisoAssistantLibrary::SKIPPED_RISK_MATRICES         => __('Risk matrices', 'grcmanager'),
            CisoAssistantLibrary::SKIPPED_THREATS               => __('Threats', 'grcmanager'),
            CisoAssistantLibrary::SKIPPED_REFERENCE_CONTROLS    => __('Reference controls', 'grcmanager'),
            CisoAssistantLibrary::SKIPPED_IMPLEMENTATION_GROUPS => __('Implementation groups', 'grcmanager'),
            CisoAssistantLibrary::SKIPPED_QUESTIONS             => __('Questions', 'grcmanager'),
            CisoAssistantLibrary::SKIPPED_SCORES                => __('Score scales', 'grcmanager'),
            CisoAssistantLibrary::SKIPPED_FRAMEWORKS            => __(
                'Other frameworks of the library (only the first one is imported)',
                'grcmanager'
            ),
            default                                             => __('Other objects', 'grcmanager'),
        };
    }

    /**
     * Lignes de l'aperçu : action, badge et champs modifiés.
     *
     * @param list<array<string, mixed>> $plan
     * @return list<array<string, mixed>>
     */
    private static function steps(array $plan): array
    {
        $actions = [
            CustomFrameworkSync::CREATE    => [
                'bg-green-subtle text-green-emphasis',
                'ti ti-plus',
                __('Added', 'grcmanager'),
            ],
            CustomFrameworkSync::UPDATE    => [
                'bg-blue-subtle text-blue-emphasis',
                'ti ti-pencil',
                __('Changed', 'grcmanager'),
            ],
            CustomFrameworkSync::RESTORE   => [
                'bg-teal-subtle text-teal-emphasis',
                'ti ti-arrow-back-up',
                __('Restored', 'grcmanager'),
            ],
            CustomFrameworkSync::UNCHANGED => [
                'bg-secondary-subtle text-secondary-emphasis',
                'ti ti-equal',
                __('Unchanged', 'grcmanager'),
            ],
            CustomFrameworkSync::REMOVE    => [
                'bg-orange-subtle text-orange-emphasis',
                'ti ti-archive',
                __('Removed (kept with its status)', 'grcmanager'),
            ],
        ];
        $fieldLabels = [
            'theme'       => __('Theme', 'grcmanager'),
            'title'       => _x('label', 'Title', 'grcmanager'),
            'description' => __('Description'),
            'annex_a'     => __('Annex A', 'grcmanager'),
            'code'        => __('Code'),
            // Issue #1382 : identifiants gardés pour appliquer un profil OSCAL.
            // Issue #1811 : la même colonne garde l'urn d'une exigence CISO Assistant.
            'oscal_id'     => __('Source identifier', 'grcmanager'),
            'oscal_parent' => __('OSCAL identifier', 'grcmanager'),
            'oscal_params' => __('OSCAL parameters', 'grcmanager'),
            // Issue #1509 : niveaux auxquels s'applique l'exigence (colonne facultative).
            'levels'       => __('Levels', 'grcmanager'),
            // Issue #1873 : propriétés d'un catalogue du BSI.
            'module'            => __('Module', 'grcmanager'),
            'obligation'        => __('Obligation', 'grcmanager'),
            'security_level'    => __('Security level', 'grcmanager'),
            'target_categories' => __('Categories', 'grcmanager'),
        ];
        $steps = [];
        foreach ($plan as $step) {
            $steps[] = [
                'line'    => $step['line'],
                'code'    => $step['code'],
                'title'   => $step['title'],
                'annex_a' => isset($step['fields']['annex_a'])
                    ? CustomFrameworkSync::decodeAnnexA((string) $step['fields']['annex_a']) : [],
                'class'   => $actions[$step['action']][0],
                'icon'    => $actions[$step['action']][1],
                'label'   => $actions[$step['action']][2],
                'changed' => implode(', ', array_unique(array_map(
                    static fn (string $field): string => $fieldLabels[$field] ?? $field,
                    $step['changed']
                ))),
            ];
        }

        return $steps;
    }
}
