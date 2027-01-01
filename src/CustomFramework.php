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

use GlpiPlugin\Grcmanager\Compat\Base\CustomFrameworkBase;
use GlpiPlugin\Grcmanager\Services\Control\CisoAssistantLibrary;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCsv;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalDocumentReader;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalProfileImport;
use Session;

/**
 * Issue #537 : référentiel personnalisé importé depuis un fichier CSV (exigence interne de groupe,
 * référentiel sectoriel ou contractuel, plan d'assurance sécurité d'un client). Activable comme les
 * référentiels intégrés (clé « custom_<id> », FrameworkConfig), mesuré par les mesures de l'Annexe A
 * que ses exigences citent, et réimportable sans perdre les statuts saisis (CustomFrameworkSync).
 *
 * Registre global ; l'auto-évaluation de ses exigences est tenue par entité (issue #1500,
 * CustomAssessment).
 */
class CustomFramework extends CustomFrameworkBase
{
    public const RIGHTNAME = SectionRights::REGULATION;

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_customframeworks';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Custom framework', 'Custom frameworks', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-file-spreadsheet';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/customframework.php';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/customframework.form.php';
    }

    public static function getMenuContent()
    {
        if (!Session::haveRight(self::RIGHTNAME, READ)) {
            return false;
        }

        return [
            'title' => self::getTypeName(Session::getPluralNumber()),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    public function prepareInputForAdd($input)
    {
        return $this->checkName($input);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->checkName($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkName(array $input): array|false
    {
        foreach (['name', 'version', 'source'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }
        // Issue #1811 : licence de la bibliothèque importée, texte borné.
        if (array_key_exists('copyright', $input)) {
            $input['copyright'] = mb_substr(
                trim((string) $input['copyright']),
                0,
                CisoAssistantLibrary::MAX_COPYRIGHT_LENGTH
            );
        }
        if (array_key_exists('name', $input) && $input['name'] === '') {
            Session::addMessageAfterRedirect(htmlescape(__('Give the framework a name.', 'grcmanager')), false, ERROR);

            return false;
        }

        return $input;
    }

    /** Issue #1873 : la vérification des objets cibles d'IT-Grundschutz serait perdue avec ses exigences. */
    public function pre_deleteItem()
    {
        if (!GrundschutzObject::isFrameworkUsed((int) $this->getID())) {
            return true;
        }
        Session::addMessageAfterRedirect(htmlescape(__(
            'Target objects are checked against this framework: delete them first, or only disable the framework.',
            'grcmanager'
        )), false, ERROR);

        return false;
    }

    public function cleanDBonPurge()
    {
        // Issue #1500 : évaluations par entité des exigences, puis les exigences.
        CustomAssessment::purgeRequirements(array_map(
            static fn (array $row): int => (int) $row['id'],
            self::getRequirements($this->getID())
        ));
        (new CustomRequirement())->deleteByCriteria(['plugin_grcmanager_customframeworks_id' => $this->getID()]);
    }

    public function post_purgeItem()
    {
        FrameworkConfig::reset();
        GrundschutzObject::resetFrameworks();
    }

    public function post_addItem()
    {
        FrameworkConfig::reset();
    }

    public function post_updateItem($history = true)
    {
        FrameworkConfig::reset();
    }

    public function getFrameworkKey(): string
    {
        return CustomFrameworkCatalog::key($this->getID());
    }

    /**
     * Référentiels et exigences non retirées, pour CustomFrameworkCatalog (une lecture par requête).
     *
     * @return list<array{id: int, name: string, version: string,
     *     requirements: list<array{code: string, theme: string, title: string, annex_a: list<string>}>}>
     */
    public static function catalogRows(): array
    {
        global $DB;

        if (!$DB->tableExists(self::getTable()) || !$DB->tableExists(CustomRequirement::getTable())) {
            return [];
        }
        $requirements = [];
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_customframeworks_id', 'code', 'theme', 'title', 'annex_a'],
                'FROM'   => CustomRequirement::getTable(),
                'WHERE'  => ['is_removed' => 0],
                'ORDER'  => ['rank', 'id'],
            ]) as $row
        ) {
            $requirements[(int) $row['plugin_grcmanager_customframeworks_id']][] = [
                'code'    => (string) $row['code'],
                'theme'   => (string) $row['theme'],
                'title'   => (string) $row['title'],
                'annex_a' => CustomFrameworkSync::decodeAnnexA((string) $row['annex_a']),
            ];
        }
        $rows = [];
        foreach ($DB->request(['FROM' => self::getTable(), 'ORDER' => ['id']]) as $row) {
            $rows[] = [
                'id'           => (int) $row['id'],
                'name'         => (string) $row['name'],
                'version'      => (string) $row['version'],
                'requirements' => $requirements[(int) $row['id']] ?? [],
            ];
        }

        return $rows;
    }

    /**
     * Exigences du référentiel, actives d'abord dans l'ordre du fichier, puis les retirées.
     *
     * @return list<array<string, mixed>>
     */
    public static function getRequirements(int $id): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => CustomRequirement::getTable(),
                'WHERE' => ['plugin_grcmanager_customframeworks_id' => $id],
                'ORDER' => ['is_removed', 'rank', 'id'],
            ]) as $row
        ) {
            $row['annex_a_list'] = CustomFrameworkSync::decodeAnnexA((string) $row['annex_a']);
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Exigences enregistrées, au format attendu par CustomFrameworkSync::plan().
     *
     * @return array<int, array{code: string, theme: string, title: string, description: string,
     *     annex_a: string, rank: int, is_removed: int, oscal_id: string, oscal_parent: string,
     *     oscal_params: string, levels: string, module: string, obligation: string, security_level: string,
     *     target_categories: string}>
     */
    public static function getExistingForSync(int $id): array
    {
        $existing = [];
        foreach (self::getRequirements($id) as $row) {
            $existing[(int) $row['id']] = [
                'code'        => (string) $row['code'],
                'theme'       => (string) $row['theme'],
                'title'       => (string) $row['title'],
                'description' => (string) ($row['description'] ?? ''),
                'annex_a'     => (string) $row['annex_a'],
                'rank'        => (int) $row['rank'],
                'is_removed'  => (int) $row['is_removed'],
                // Issue #1382 : identifiants OSCAL (vides pour un référentiel importé en CSV).
                'oscal_id'     => (string) ($row['oscal_id'] ?? ''),
                'oscal_parent' => (string) ($row['oscal_parent'] ?? ''),
                'oscal_params' => (string) ($row['oscal_params'] ?? ''),
                // Issue #1509 : niveaux auxquels s'applique l'exigence (colonne facultative).
                'levels'       => (string) ($row['levels'] ?? ''),
                // Issue #1873 : propriétés d'un catalogue du BSI (vides pour les autres).
                'module'            => (string) ($row['module'] ?? ''),
                'obligation'        => (string) ($row['obligation'] ?? ''),
                'security_level'    => (string) ($row['security_level'] ?? ''),
                'target_categories' => (string) ($row['target_categories'] ?? ''),
            ];
        }

        return $existing;
    }

    /**
     * Issue #1873 : import confirmé (référentiel créé ou mis à jour, puis ses exigences) dans une seule
     * transaction. Un grand catalogue ne coûte plus une écriture disque par exigence, et une erreur en
     * cours de route n'enregistre rien. L'erreur d'origine est toujours celle qui remonte : MySQL a pu
     * annuler lui-même la transaction (interblocage), et l'annulation échoue alors à son tour.
     *
     * @param int $frameworkId référentiel à mettre à jour, 0 pour en créer un
     * @param array<string, mixed> $info champs du référentiel
     * @param list<array{line: int, code: string, theme: string, title: string, description: string,
     *     annex_a: list<string>, oscal_id?: string, oscal_parent?: string, oscal_params?: string,
     *     levels?: string, module?: string, obligation?: string, security_level?: string,
     *     target_categories?: string}> $rows lignes valides du fichier
     * @return array{id: int, summary: array<string, int>} id 0 : référentiel refusé, rien d'enregistré
     */
    public static function import(int $frameworkId, array $info, array $rows): array
    {
        global $DB;

        $framework = new self();
        $DB->beginTransaction();
        try {
            if ($frameworkId > 0) {
                $framework->update(['id' => $frameworkId] + $info);
            } else {
                $frameworkId = (int) $framework->add($info);
            }
            // Plan recalculé sur l'état présent de la base (une autre saisie a pu passer entre-temps).
            $plan = $frameworkId > 0
                ? CustomFrameworkSync::plan(self::getExistingForSync($frameworkId), $rows) : [];
            self::applyPlan($frameworkId, $plan);
            $DB->commit();
        } catch (\Throwable $exception) {
            try {
                $DB->rollBack();
            } catch (\Throwable $rollback) {
                trigger_error('Import rollback failed: ' . $rollback->getMessage(), E_USER_WARNING);
            }
            FrameworkConfig::reset();

            throw $exception;
        }

        return ['id' => max(0, $frameworkId), 'summary' => CustomFrameworkSync::summary($plan)];
    }

    /**
     * Applique un plan de CustomFrameworkSync. Le statut et le commentaire ne sont jamais envoyés :
     * ce qui a été saisi reste.
     *
     * @param list<array{action: string, id: int, fields: array<string, string|int>}> $plan
     */
    public static function applyPlan(int $frameworkId, array $plan): void
    {
        $requirement = new CustomRequirement();
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        foreach ($plan as $step) {
            switch ($step['action']) {
                case CustomFrameworkSync::CREATE:
                    $requirement->add($step['fields'] + [
                        'plugin_grcmanager_customframeworks_id' => $frameworkId,
                        'is_removed'                            => 0,
                        'status'                                => CustomRequirement::STATUS_NONE,
                    ]);
                    break;
                case CustomFrameworkSync::UPDATE:
                case CustomFrameworkSync::UNCHANGED:
                case CustomFrameworkSync::RESTORE:
                    $requirement->update(['id' => $step['id'], 'is_removed' => 0, 'date_removed' => null]
                        + $step['fields']);
                    break;
                case CustomFrameworkSync::REMOVE:
                    $requirement->update(['id' => $step['id'], 'is_removed' => 1, 'date_removed' => $now]);
                    break;
            }
        }
        FrameworkConfig::reset();
        GrundschutzObject::resetFrameworks();
    }

    /**
     * Exigences actives du référentiel, au format de OscalProfileImport::plan().
     *
     * @return list<array{id: int, code: string, title: string, oscal_id: string, oscal_parent: string,
     *     oscal_params: string, status: string, comment: string, profile_selection: string,
     *     profile_values: string}>
     */
    public static function profileRequirements(int $frameworkId): array
    {
        $rows = [];
        foreach (self::getRequirements($frameworkId) as $row) {
            if ((int) $row['is_removed'] === 1) {
                continue;
            }
            $rows[] = [
                'id'                => (int) $row['id'],
                'code'              => (string) $row['code'],
                'title'             => (string) $row['title'],
                'oscal_id'          => (string) ($row['oscal_id'] ?? ''),
                'oscal_parent'      => (string) ($row['oscal_parent'] ?? ''),
                'oscal_params'      => (string) ($row['oscal_params'] ?? ''),
                'status'            => (string) $row['status'],
                'comment'           => (string) ($row['comment'] ?? ''),
                'profile_selection' => (string) ($row['profile_selection'] ?? ''),
                'profile_values'    => (string) ($row['profile_values'] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * Issue #1382 : application d'un profil OSCAL lu par OscalProfileImport::parse(), recalculée sur
     * l'état présent des exigences. Seuls la sélection, les paramètres et, selon les règles du plan,
     * le statut changent : le commentaire (la justification) n'est jamais envoyé. Aucune mesure du
     * profil dans le référentiel : rien n'est fait (null).
     *
     * @param array{title: string, imports: list<array<string, mixed>>,
     *     parameters: array<string, array{label: string, value: string}>} $profile
     * @return array<string, mixed>|null plan appliqué (OscalProfileImport::plan())
     */
    public static function applyProfile(int $frameworkId, array $profile): ?array
    {
        $framework = new self();
        if (!$framework->getFromDB($frameworkId)) {
            return null;
        }
        $plan = OscalProfileImport::plan(self::profileRequirements($frameworkId), $profile);
        if ($plan['summary']['selected'] === 0) {
            return null;
        }
        $requirement = new CustomRequirement();
        foreach ($plan['steps'] as $step) {
            if (!$step['changed']) {
                continue;
            }
            $input = [
                'id'                => $step['id'],
                'profile_selection' => $step['selection'],
                'profile_values'    => $step['values_json'],
            ];
            if ($step['status'] !== $step['status_before']) {
                $input['status'] = $step['status'];
            }
            $requirement->update($input);
        }
        $framework->update([
            'id'            => $frameworkId,
            'profile_title' => mb_substr($profile['title'], 0, 255),
            'date_profile'  => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ]);
        FrameworkConfig::reset();

        return $plan;
    }

    /**
     * Référentiels avec leur nombre d'exigences et d'exigences évaluées (évaluation que suit
     * l'entité active, issue #1500), pour la liste.
     *
     * @return list<array<string, mixed>>
     */
    public static function getList(): array
    {
        global $DB;

        $counts = [];
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_customframeworks_id', 'is_removed', 'status'],
                'FROM'   => CustomRequirement::getTable(),
            ]) as $row
        ) {
            $id = (int) $row['plugin_grcmanager_customframeworks_id'];
            $counts[$id] ??= ['active' => 0, 'removed' => 0, 'assessed' => 0];
            if ((int) $row['is_removed'] === 1) {
                $counts[$id]['removed']++;
                continue;
            }
            $counts[$id]['active']++;
            if ((string) $row['status'] !== CustomRequirement::STATUS_NONE) {
                $counts[$id]['assessed']++;
            }
        }
        $list = [];
        foreach ($DB->request(['FROM' => self::getTable(), 'ORDER' => ['name', 'id']]) as $row) {
            $id = (int) $row['id'];
            // Issue #1500 : exigences évaluées dans l'évaluation que suit l'entité active.
            $followed = CustomAssessment::followedEntity($id);
            if ($followed !== 0 && isset($counts[$id])) {
                $byStatus = CustomAssessment::counts($id, $followed);
                $counts[$id]['assessed'] = array_sum($byStatus) - $byStatus[CustomRequirement::STATUS_NONE];
            }
            $key = CustomFrameworkCatalog::key($id);
            $list[] = $row + ($counts[$id] ?? ['active' => 0, 'removed' => 0, 'assessed' => 0]) + [
                'key'     => $key,
                'enabled' => FrameworkConfig::isEnabled($key),
            ];
        }

        return $list;
    }

    /**
     * @return list<string>
     */
    public static function annexACodes(): array
    {
        return array_keys(ControlCatalogDefaults::CONTROLS);
    }

    /**
     * Raison d'un rejet de ligne, dans la langue de l'utilisateur.
     */
    public static function errorLabel(string $reason, string $detail): string
    {
        return match ($reason) {
            CustomFrameworkCsv::ERROR_EMPTY           => __('The file is empty.', 'grcmanager'),
            CustomFrameworkCsv::ERROR_MISSING_COLUMNS => __(
                'Header line without the "code" and "title" columns: start from the template.',
                'grcmanager'
            ),
            CustomFrameworkCsv::ERROR_MISSING_CODE    => __('Code missing.', 'grcmanager'),
            CustomFrameworkCsv::ERROR_MISSING_TITLE   => __('Title missing.', 'grcmanager'),
            CustomFrameworkCsv::ERROR_CODE_TOO_LONG   => sprintf(
                __('Code longer than %d characters.', 'grcmanager'),
                CustomFrameworkCsv::MAX_CODE_LENGTH
            ),
            CustomFrameworkCsv::ERROR_DUPLICATE_CODE  => sprintf(
                __('Code already used on line %s.', 'grcmanager'),
                $detail
            ),
            CustomFrameworkCsv::ERROR_UNKNOWN_ANNEX_A => sprintf(
                __('Unknown ISO 27001 Annex A control: %s (expected format: A.5.1).', 'grcmanager'),
                $detail
            ),
            CustomFrameworkCsv::ERROR_INVALID_LEVELS  => sprintf(
                __(
                    'Invalid levels: %s (expected letters or digits separated by spaces, for example: A B C).',
                    'grcmanager'
                ),
                $detail
            ),
            CustomFrameworkCsv::ERROR_TOO_MANY_ROWS   => sprintf(
                __('More than %s requirements: the following lines were not read.', 'grcmanager'),
                $detail
            ),
            OscalCatalogImport::ERROR_INVALID_JSON    => __('The file is not valid JSON.', 'grcmanager'),
            OscalCatalogImport::ERROR_NOT_CATALOG     => __(
                'The file is not an OSCAL catalog: the "catalog" object is missing.',
                'grcmanager'
            ),
            OscalCatalogImport::ERROR_SCHEMA          => sprintf(
                __('Not compliant with the OSCAL %1$s catalog schema: %2$s', 'grcmanager'),
                OscalBuilder::OSCAL_VERSION,
                $detail
            ),
            OscalCatalogImport::ERROR_TOO_DEEP        => __('The file is nested too deeply.', 'grcmanager'),
            // Issue #1382 : profil OSCAL.
            OscalCatalogImport::ERROR_IS_PROFILE      => __(
                'This is an OSCAL profile: import its catalog first, then use "Apply an OSCAL profile" below.',
                'grcmanager'
            ),
            OscalProfileImport::ERROR_NOT_PROFILE     => __(
                'The file is not an OSCAL profile: the "profile" object is missing.',
                'grcmanager'
            ),
            OscalProfileImport::ERROR_SCHEMA          => sprintf(
                __('Not compliant with the OSCAL %1$s profile schema: %2$s', 'grcmanager'),
                OscalBuilder::OSCAL_VERSION,
                $detail
            ),
            // Issue #1432 : formats XML et YAML, profils imbriqués.
            OscalDocumentReader::ERROR_INVALID_XML    => __('The file is not valid XML.', 'grcmanager'),
            OscalDocumentReader::ERROR_INVALID_YAML   => __('The file is not valid YAML.', 'grcmanager'),
            // Issue #1873 : taille et nombre d'éléments bornés.
            OscalDocumentReader::ERROR_TOO_LARGE      => sprintf(
                __('The OSCAL file is too large or too complex: %1$d MB at most, %2$d MB in YAML.', 'grcmanager'),
                intdiv(OscalDocumentReader::MAX_SIZE, 1024 * 1024),
                intdiv(OscalDocumentReader::MAX_YAML_SIZE, 1024 * 1024)
            ),
            OscalDocumentReader::ERROR_XML_DOCTYPE    => __(
                'XML files with a DOCTYPE or entity declaration are refused (protection against external entities).',
                'grcmanager'
            ),
            OscalProfileImport::ERROR_PROFILE_LOOP    => sprintf(
                __('The profile imports itself, directly or through another profile: %s', 'grcmanager'),
                $detail
            ),
            OscalProfileImport::ERROR_PROFILE_TOO_DEEP => sprintf(
                __('Profiles imported over more than %s levels.', 'grcmanager'),
                $detail
            ),
            OscalProfileImport::ERROR_SEVERAL_ROOTS   => sprintf(
                __(
                    'Several profiles are imported by no other one (%s): send only one profile and those it imports.',
                    'grcmanager'
                ),
                $detail
            ),
            // Issue #1811 : bibliothèque CISO Assistant.
            CisoAssistantLibrary::ERROR_TOO_LARGE      => sprintf(
                __('The file is larger than %d MB.', 'grcmanager'),
                intdiv(CisoAssistantLibrary::MAX_SIZE, 1024 * 1024)
            ),
            CisoAssistantLibrary::ERROR_INVALID_YAML   => __(
                'The file is not valid YAML, or uses tags that are refused (PHP objects, custom tags).',
                'grcmanager'
            ),
            CisoAssistantLibrary::ERROR_TOO_DEEP       => __(
                'The file is nested too deeply or contains too many values.',
                'grcmanager'
            ),
            CisoAssistantLibrary::ERROR_NOT_LIBRARY    => __(
                'The file is not a CISO Assistant library: the "urn" and "objects" fields are missing.',
                'grcmanager'
            ),
            CisoAssistantLibrary::ERROR_NO_FRAMEWORK   => __(
                'This CISO Assistant library contains no framework (risk matrix, threats or controls only).',
                'grcmanager'
            ),
            CisoAssistantLibrary::ERROR_IS_MAPPING     => __(
                'This is a CISO Assistant mapping file: import it in "Correspondences between frameworks".',
                'grcmanager'
            ),
            CisoAssistantLibrary::ERROR_NO_MAPPING     => __(
                'This CISO Assistant library contains no mapping between frameworks.',
                'grcmanager'
            ),
            CisoAssistantLibrary::ERROR_MAPPING_OTHER_FRAMEWORK => __(
                'This mapping file does not link this framework to ISO/IEC 27001:2022.',
                'grcmanager'
            ),
            CisoAssistantLibrary::ERROR_INVALID_NODE   => __('Requirement without an "urn" field.', 'grcmanager'),
            CisoAssistantLibrary::ERROR_TOO_MANY_NODES => sprintf(
                __('More than %s requirement nodes: the file is refused.', 'grcmanager'),
                $detail
            ),
            default                                   => $reason,
        };
    }

    /**
     * Lignes d'exemple du modèle, fictives.
     *
     * @return list<list<string>>
     */
    public static function templateExamples(): array
    {
        return [
            [
                'GRP-01',
                __('Governance', 'grcmanager'),
                __('Information security policy approved by management', 'grcmanager'),
                __('The policy is reviewed every year and published to all staff.', 'grcmanager'),
                'A.5.1, A.5.4',
            ],
            [
                'GRP-02',
                __('Access', 'grcmanager'),
                __('Multi-factor authentication for remote access', 'grcmanager'),
                __('Every remote access to the information system requires a second factor.', 'grcmanager'),
                'A.8.5',
            ],
            [
                'GRP-03',
                __('Suppliers', 'grcmanager'),
                __('Security clause in supplier contracts', 'grcmanager'),
                '',
                'A.5.19 A.5.20',
            ],
        ];
    }
}
