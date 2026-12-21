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
use CommonGLPI;
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\DesignProjectBase;
use GlpiPlugin\Grcmanager\Install\DesignProjectTables;
use GlpiPlugin\Grcmanager\Services\Quality\DesignProjectRules as Rules;
use GlpiPlugin\Grcmanager\Traits\Iso9001ScopedTrait;
use GlpiPlugin\Grcmanager\Traits\QualityRegisterTrait;
use Html;
use Log;
use Project;
use Session;

/**
 * Issue #1690 : conception et développement des produits et services (ISO 9001, 8.3).
 *
 * Registre des dossiers de conception, page de la rubrique « Qualité (ISO 9001) ». Un dossier suit
 * les étapes de la clause : planification (8.3.2), éléments d'entrée (8.3.3), maîtrise par des revues,
 * vérifications et validations (8.3.4), éléments de sortie (8.3.5) et modifications (8.3.6). Il
 * s'appuie sur les objets du cœur : un projet GLPI peut porter le calendrier et les tâches (lien
 * facultatif, onglet sur la fiche du projet), et les preuves sont des documents GLPI joints au dossier.
 * Une non-conformité se crée depuis le dossier, rattachée à ISO 9001, ou s'y lie.
 *
 * Droits : celui de la rubrique (SectionRights::QUALITY), l'accès à ISO 9001 et la norme active
 * (Iso9001ScopedTrait), les entités de la session. Rien ne change automatiquement : le statut est choisi
 * par l'utilisateur, « terminé » est seulement refusé tant qu'une étape manque (DesignProjectRules).
 */
class DesignProject extends DesignProjectBase
{
    use Iso9001ScopedTrait;
    use QualityRegisterTrait;

    public const RIGHTNAME = SectionRights::QUALITY;

    public const FK = 'plugin_grcmanager_designprojects_id';

    /** Exigence de la norme reprise dans la non-conformité créée. */
    public const CLAUSE = '8.3';

    /** Option de recherche du statut (liste, carte du tableau de bord). */
    public const SEARCH_STATUS = 3;

    public static function getTable($classname = null)
    {
        return DesignProjectTables::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Design and development project', 'Design and development projects', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-bulb';
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_PLANNING    => __('Planning', 'grcmanager'),
            Rules::STATUS_IN_PROGRESS => __('Design in progress', 'grcmanager'),
            Rules::STATUS_COMPLETED   => __('Completed, design validated', 'grcmanager'),
            Rules::STATUS_CANCELLED   => __('Cancelled', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function kindLabels(): array
    {
        return [
            Rules::KIND_REVIEW       => __('Design review', 'grcmanager'),
            Rules::KIND_VERIFICATION => __('Verification', 'grcmanager'),
            Rules::KIND_VALIDATION   => __('Validation', 'grcmanager'),
            Rules::KIND_CHANGE       => __('Design change', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function resultLabels(): array
    {
        return [
            Rules::RESULT_CONFORM     => __('Conforming', 'grcmanager'),
            Rules::RESULT_ACTIONS     => __('Actions needed', 'grcmanager'),
            Rules::RESULT_NOT_CONFORM => __('Not conforming', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function stepLabels(): array
    {
        return [
            Rules::STEP_PLANNING     => __('Planning of the design', 'grcmanager'),
            Rules::STEP_INPUTS       => __('Design inputs', 'grcmanager'),
            Rules::STEP_REVIEW       => __('At least one design review', 'grcmanager'),
            Rules::STEP_VERIFICATION => __('At least one verification', 'grcmanager'),
            Rules::STEP_VALIDATION   => __('A conforming validation', 'grcmanager'),
            Rules::STEP_OUTPUTS      => __('Design outputs', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function recordErrorLabels(): array
    {
        return [
            Rules::RECORD_MISSING_DATE       => __('Give the date.', 'grcmanager'),
            Rules::RECORD_DATE_FUTURE        => __('The date cannot be in the future.', 'grcmanager'),
            Rules::RECORD_MISSING_SUMMARY    => __(
                'Describe what was done or the reason for the change.',
                'grcmanager'
            ),
            Rules::RECORD_MISSING_ACTIONS    => __(
                'Describe the actions decided when the result is not conforming.',
                'grcmanager'
            ),
            Rules::RECORD_MISSING_AUTHORISER => __('Name the person who authorised the change.', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------
    // Saisie du dossier
    // ------------------------------------------------------------------

    protected static function fixedFields(): array
    {
        return ['users_id'];
    }

    protected static function selectChoices(): array
    {
        return ['status' => self::statusLabels()];
    }

    /**
     * Normalise et vérifie la saisie : produit ou service, dates, projet GLPI et non-conformité
     * lisibles, étapes faites avant le statut « terminé ».
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = self::normalize($input, $isAdd);
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Name the product or service designed.', 'grcmanager'));
        }
        if ($this->linksUnreadable($input, 'projects_id', Project::class)) {
            return self::refuse(__('Choose a project you can view.', 'grcmanager'));
        }
        if ($this->linksUnreadable($input, 'nonconformities_id', Nonconformity::class)) {
            return self::refuse(__('Choose a nonconformity you can view.', 'grcmanager'));
        }
        $merged = $input + ($isAdd ? [] : $this->fields);
        if (Rules::dateError($merged['start_date'] ?? null, $merged['target_date'] ?? null) !== '') {
            return self::refuse(__('The target date cannot precede the start date.', 'grcmanager'));
        }
        $records = $isAdd ? [] : self::records((int) $this->getID());
        $missing = Rules::missing((string) ($merged['status'] ?? ''), $merged, $records);
        if ($missing !== []) {
            $labels = array_map(static fn (string $step): string => self::stepLabels()[$step], $missing);

            return self::refuse(sprintf(
                __('The design cannot be completed yet. Missing: %s.', 'grcmanager'),
                implode(', ', $labels)
            ));
        }

        return $input;
    }

    /**
     * Valeurs reçues remises en forme (texte coupé, statut de la liste, dates, nombres).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function normalize(array $input, bool $isAdd): array
    {
        if (array_key_exists('name', $input)) {
            $input['name'] = mb_substr(trim((string) $input['name']), 0, 255);
        }
        if ($isAdd || array_key_exists('status', $input)) {
            $input['status'] = Rules::status($input['status'] ?? Rules::STATUS_PLANNING);
        }
        foreach (['start_date', 'target_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::date($input[$field]);
            }
        }
        foreach (['projects_id', 'users_id_manager', 'nonconformities_id'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = max(0, (int) $input[$field]);
            }
        }

        return $input;
    }

    // ------------------------------------------------------------------
    // Revues, vérifications, validations et modifications
    // ------------------------------------------------------------------

    /**
     * Enregistrements du dossier, du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    public static function records(int $projectId): array
    {
        global $DB;

        if ($projectId <= 0) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => DesignProjectTables::RECORDS,
                'WHERE' => [self::FK => $projectId],
                'ORDER' => ['record_date DESC', 'id DESC'],
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Ajoute un enregistrement au dossier (droit de modification vérifié par l'appelant).
     *
     * @param array<string, mixed> $input
     * @return int identifiant, 0 si refusé (message affiché)
     */
    public static function addRecord(self $project, array $input): int
    {
        global $DB;

        $record = [
            'kind'              => Rules::kind($input['kind'] ?? ''),
            'record_date'       => Rules::date($input['record_date'] ?? null),
            'summary'           => trim((string) ($input['summary'] ?? '')),
            'participants'      => mb_substr(trim((string) ($input['participants'] ?? '')), 0, 255),
            'result'            => Rules::result($input['result'] ?? ''),
            'actions'           => trim((string) ($input['actions'] ?? '')),
            'users_id_decision' => max(0, (int) ($input['users_id_decision'] ?? 0)),
        ];
        if ($record['kind'] === '') {
            self::refuse(__('Choose the kind of record.', 'grcmanager'));

            return 0;
        }
        if ($record['kind'] === Rules::KIND_CHANGE) {
            $record['result'] = '';
        }
        $errors = Rules::recordErrors($record, CalibrationPlan::today());
        if ($errors !== []) {
            self::refuse(implode(' ', array_map(
                static fn (string $error): string => self::recordErrorLabels()[$error],
                $errors
            )));

            return 0;
        }
        $DB->insert(DesignProjectTables::RECORDS, $record + [
            self::FK        => (int) $project->getID(),
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ]);
        $recordId = (int) $DB->insertId();
        Log::history(
            (int) $project->getID(),
            self::class,
            [0, '', sprintf(
                '%s, %s',
                self::kindLabels()[$record['kind']],
                Html::convDate((string) $record['record_date'])
            )],
            '',
            Log::HISTORY_LOG_SIMPLE_MESSAGE
        );

        return $recordId;
    }

    /** Supprime un enregistrement du dossier (droit de modification vérifié par l'appelant). */
    public static function deleteRecord(self $project, int $recordId): bool
    {
        global $DB;

        if ($recordId <= 0) {
            return false;
        }

        return (bool) $DB->delete(
            DesignProjectTables::RECORDS,
            ['id' => $recordId, self::FK => (int) $project->getID()]
        );
    }

    /**
     * Enregistrement mis en forme (onglet du dossier).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function describeRecord(array $row): array
    {
        $kind = Rules::kind($row['kind'] ?? '');
        $result = Rules::result($row['result'] ?? '');
        $decider = (int) ($row['users_id_decision'] ?? 0);

        return [
            'id'           => (int) $row['id'],
            'kind_label'   => $kind === '' ? '' : self::kindLabels()[$kind],
            'kind_style'   => Rules::kindStyle($kind),
            'clause'       => Rules::CLAUSES[$kind] ?? '',
            'date'         => (string) ($row['record_date'] ?? ''),
            'summary'      => (string) ($row['summary'] ?? ''),
            'participants' => (string) ($row['participants'] ?? ''),
            'result_label' => $result === '' ? '' : self::resultLabels()[$result],
            'result_style' => Rules::resultStyle($result),
            'actions'      => (string) ($row['actions'] ?? ''),
            'decider'      => $decider > 0 ? (string) getUserName($decider) : '',
        ];
    }

    // ------------------------------------------------------------------
    // Non-conformité liée
    // ------------------------------------------------------------------

    /**
     * Crée la non-conformité du dossier, rattachée à ISO 9001 (exigence 8.3), une seule fois, et l'y lie.
     *
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    public function createNonconformity(): int
    {
        $lines = [sprintf(__('Product or service designed: %s', 'grcmanager'), (string) $this->fields['name'])];
        foreach (self::records((int) $this->getID()) as $row) {
            if (Rules::result($row['result'] ?? '') === Rules::RESULT_NOT_CONFORM) {
                $record = self::describeRecord($row);
                $lines[] = sprintf(
                    __('%1$s of %2$s: %3$s', 'grcmanager'),
                    $record['kind_label'],
                    Html::convDate($record['date']),
                    $record['summary']
                );
                break;
            }
        }

        return $this->addLinkedNonconformity(
            sprintf(__('Design and development: %s', 'grcmanager'), (string) $this->fields['name']),
            $lines,
            (int) $this->fields['users_id_manager']
        );
    }

    // ------------------------------------------------------------------
    // Onglets (dossier et projet GLPI)
    // ------------------------------------------------------------------

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(self::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!self::canView() || !$item instanceof CommonDBTM || $item->isNewItem()) {
            return '';
        }
        if ($item instanceof self) {
            return self::createTabEntry(
                __('Reviews, verifications, validations and changes', 'grcmanager'),
                count(self::records((int) $item->getID())),
                self::class,
                'ti ti-list-check'
            );
        }
        if ($item instanceof Project) {
            // Onglet toujours proposé (droit Qualité et ISO 9001) : un dossier s'ouvre depuis le projet.
            $count = count(self::forProject((int) $item->getID()));

            return self::createTabEntry(self::getTypeName(2), $count, $item::class, self::getIcon());
        }

        return '';
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!self::canView()) {
            return false;
        }
        if ($item instanceof self) {
            if ($item->isNewItem() || !$item->can((int) $item->getID(), READ)) {
                return false;
            }
            $kinds = [];
            foreach (Rules::KINDS as $kind) {
                $kinds[$kind] = sprintf('%s (%s)', self::kindLabels()[$kind], Rules::CLAUSES[$kind]);
            }
            TemplateRenderer::getInstance()->display('@grcmanager/tabs/design_project_records.html.twig', [
                'project'  => $item,
                'records'  => array_map(self::describeRecord(...), self::records((int) $item->getID())),
                'can_edit' => (bool) $item->can((int) $item->getID(), UPDATE),
                'kinds'    => $kinds,
                'results'  => ['' => Dropdown::EMPTY_VALUE] + self::resultLabels(),
                'action'   => self::getFormURL(),
                'today'    => CalibrationPlan::today(),
            ]);

            return true;
        }
        if ($item instanceof Project) {
            TemplateRenderer::getInstance()->display('@grcmanager/tabs/design_project_glpi_project.html.twig', [
                'rows'    => self::forProject((int) $item->getID()),
                'add_url' => self::canCreate() && (bool) $item->can((int) $item->getID(), READ)
                    ? self::getFormURL() . '?projects_id=' . (int) $item->getID()
                    : '',
            ]);

            return true;
        }

        return false;
    }

    /**
     * Dossiers liés au projet GLPI, des entités de la session.
     *
     * @return list<array<string, mixed>>
     */
    public static function forProject(int $projectsId): array
    {
        global $DB;

        if ($projectsId <= 0 || !self::canView()) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => array_merge(
                    ['projects_id' => $projectsId],
                    EntityPerimeter::criteria(self::getTable())
                ),
                'ORDER' => ['id DESC'],
            ]) as $row
        ) {
            $rows[] = self::describe($row);
        }

        return $rows;
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            // Liens repris de l'adresse seulement s'ils sont vérifiés (projet lisible ci-dessous).
            FormPreset::forget($this, ['nonconformities_id', 'projects_id']);
            $this->fields['status'] = Rules::STATUS_PLANNING;
            $this->fields['users_id_manager'] = (int) Session::getLoginUserID();
            $projectsId = FormPreset::readableId(Project::class, (int) ($options['projects_id'] ?? 0));
            if ($projectsId > 0) {
                $glpiProject = new Project();
                $glpiProject->getFromDB($projectsId);
                $this->fields['projects_id'] = $projectsId;
                $this->fields['name'] = (string) $glpiProject->getName();
                $this->fields['entities_id'] = (int) $glpiProject->fields['entities_id'];
            }
        }
        $ncId = (int) ($this->fields['nonconformities_id'] ?? 0);
        $records = $this->isNewItem() ? [] : self::records((int) $this->getID());
        $steps = Rules::steps($this->fields, $records);
        $checklist = [];
        foreach ($steps as $step => $done) {
            $checklist[] = [
                'label'  => self::stepLabels()[$step],
                'clause' => Rules::CLAUSES[$step],
                'done'   => $done,
            ];
        }

        TemplateRenderer::getInstance()->display('@grcmanager/design_project_form.html.twig', [
            'item'              => $this,
            'params'            => $options,
            'statuses'          => self::statusLabels(),
            'checklist'         => $checklist,
            'progress'          => Rules::progress($steps),
            'glpi_project'      => self::linkedProject((int) ($this->fields['projects_id'] ?? 0)),
            'can_view_projects' => (bool) Project::canView(),
            'nonconformities'   => NonconformingOutput::nonconformityChoices($ncId),
            'nc'                => NonconformingOutput::readableNonconformity($ncId),
            'can_create_nc'     => $this->canCreateNonconformity(),
        ]);

        return true;
    }

    /** @return array{name: string, url: string, percent: int}|null */
    public static function linkedProject(int $projectsId): ?array
    {
        if (FormPreset::readableId(Project::class, $projectsId) === 0) {
            return null;
        }
        $project = new Project();
        $project->getFromDB($projectsId);

        return [
            'name'    => (string) $project->getName(),
            'url'     => Project::getFormURLWithID($projectsId),
            'percent' => (int) ($project->fields['percent_done'] ?? 0),
        ];
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $DB->delete(DesignProjectTables::RECORDS, [self::FK => (int) $this->getID()]);
    }

    /**
     * Hooks::ITEM_PURGE (hook.php) : un projet GLPI supprimé définitivement n'est plus lié ; le dossier
     * de conception reste au registre.
     */
    public static function forgetProject(CommonDBTM $item): void
    {
        global $DB;

        if (!$item instanceof Project || !$DB->tableExists(self::getTable())) {
            return;
        }
        $DB->update(self::getTable(), ['projects_id' => 0], ['projects_id' => (int) $item->getID()]);
    }

    // ------------------------------------------------------------------
    // Recherche, liste et tableau de bord
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = [['id' => 'common', 'name' => self::getTypeName(1)]];
        $tab[] = [
            'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Product or service', 'grcmanager'),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => self::SEARCH_STATUS, 'table' => $table, 'field' => 'status', 'name' => __('Status'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 4, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_manager',
            'name' => __('Design manager', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 5, 'table' => $table, 'field' => 'start_date', 'name' => __('Start date'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'target_date', 'name' => __('Target date', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 7, 'table' => Project::getTable(), 'field' => 'name', 'linkfield' => 'projects_id',
            'name' => Project::getTypeName(1), 'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 8, 'table' => Nonconformity::getTable(), 'field' => 'title',
            'linkfield' => 'nonconformities_id', 'name' => Nonconformity::getTypeName(1),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 9, 'table' => $table, 'field' => 'inputs', 'name' => __('Design inputs', 'grcmanager'),
            'datatype' => 'text', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 10, 'table' => $table, 'field' => 'outputs', 'name' => __('Design outputs', 'grcmanager'),
            'datatype' => 'text', 'massiveaction' => false,
        ];
        foreach (EntityPerimeter::searchOptions($table) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;
        if ($field === 'status') {
            $status = Rules::status($value);

            return self::badge(self::statusLabels()[$status], Rules::statusStyle($status));
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * Ligne mise en forme (onglet du projet GLPI).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function describe(array $row): array
    {
        $status = Rules::status($row['status'] ?? '');

        return [
            'id'           => (int) $row['id'],
            'name'         => (string) $row['name'],
            'url'          => self::getFormURLWithID((int) $row['id']),
            'target_date'  => (string) ($row['target_date'] ?? ''),
            'status_label' => self::statusLabels()[$status],
            'status_style' => Rules::statusStyle($status),
            'progress'     => Rules::progress(Rules::steps($row, self::records((int) $row['id']))),
        ];
    }

    /**
     * Nombre de dossiers par statut, des entités de la session ; rien sans le droit de la page.
     *
     * @return array<string, int>
     */
    public static function counts(): array
    {
        global $DB;

        $counts = array_fill_keys(Rules::STATUSES, 0);
        if (!self::canView()) {
            return $counts;
        }
        foreach (
            $DB->request([
                'SELECT'  => ['status', 'COUNT' => 'id AS total'],
                'FROM'    => self::getTable(),
                'WHERE'   => EntityPerimeter::criteria(self::getTable()),
                'GROUPBY' => ['status'],
            ]) as $row
        ) {
            $counts[Rules::status($row['status'])] += (int) $row['total'];
        }

        return $counts;
    }

    /** Adresse de la liste filtrée sur un statut, ou de toute la liste. */
    public static function listUrl(string $status = ''): string
    {
        if ($status === '') {
            return self::getSearchURL();
        }

        return self::getSearchURL() . '?' . http_build_query([
            'criteria' => [['field' => self::SEARCH_STATUS, 'searchtype' => 'equals', 'value' => $status]],
            'reset'    => 'reset',
        ]);
    }

    /** Encadré de la liste : un compteur par statut, chacun menant à la liste filtrée. */
    public static function showOverview(): void
    {
        $counts = self::counts();
        $cards = [];
        foreach (Rules::STATUSES as $status) {
            $cards[] = [
                'label' => self::statusLabels()[$status],
                'count' => $counts[$status],
                'style' => Rules::statusStyle($status),
                'url'   => self::listUrl($status),
            ];
        }
        TemplateRenderer::getInstance()->display('@grcmanager/design_project_overview.html.twig', [
            'cards'   => $cards,
            'add_url' => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    /**
     * Carte « Conceptions en cours » (planification ou conception en cours). Sans le droit de la
     * rubrique, l'accès à ISO 9001 ou la norme active, elle reste vide.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function openCard(array $params = []): array
    {
        $counts = self::counts();

        return [
            'number' => $counts[Rules::STATUS_PLANNING] + $counts[Rules::STATUS_IN_PROGRESS],
            'url'    => self::canView() ? self::listUrl(Rules::STATUS_IN_PROGRESS) : '',
            'label'  => $params['label'] ?? __('Designs in progress', 'grcmanager'),
            'icon'   => 'ti ti-bulb',
        ];
    }

    /**
     * Envois de la fiche (front/designproject.form.php) : enregistrements du dossier (ajout,
     * suppression), sinon ceux du registre (QualityRegisterTrait). Droit ET entité du dossier visé
     * (check) pour chaque écriture ; jeton CSRF vérifié par GLPI.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $displayOptions
     */
    public static function handleRequest(array $post, array $displayOptions): void
    {
        if (isset($post['add_record']) || isset($post['delete_record'])) {
            $project = new self();
            $project->check((int) ($post['id'] ?? 0), UPDATE);
            if (isset($post['add_record'])) {
                if (self::addRecord($project, $post) > 0) {
                    Session::addMessageAfterRedirect(htmlescape(__('Record added to the design file.', 'grcmanager')));
                }
            } else {
                self::deleteRecord($project, (int) ($post['records_id'] ?? 0));
            }
            Html::back();
        }
        self::handleFormRequest($post, $displayOptions);
    }
}
