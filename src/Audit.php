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

use Document;
use Document_Item;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\AuditBase;
use GlpiPlugin\Grcmanager\Services\Audit\BodyResponseRules;
use GlpiPlugin\Grcmanager\Services\Audit\CertificationAuditRules;
use GlpiPlugin\Grcmanager\Services\Audit\DuplicationRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\Services\Ui\Badge;
use GlpiPlugin\Grcmanager\Traits\StandardFilteredTrait;
use Html;
use Log;
use Notepad;
use Session;
use Supplier;

/**
 * Internal audit program (ISO 27001 clause 9.2): one row per planned/performed internal audit.
 * Scoped either to specific Annex A controls (many-to-many via
 * glpi_plugin_grcmanager_audits_controls, same "direct $DB access, not a real CommonDBRelation"
 * pattern Control already uses for its own link to the risk register, see
 * TECH_DEBT.md Sprint 3) and/or to one or more risk categories (stored as a comma-separated list
 * of Risk::getCategories() keys, resolved through the same enum, never a second
 * copy of the category list).
 *
 * Findings raised during an audit are recorded as Nonconformity rows linked back
 * to this audit (inc/nonconformity.class.php), the "finding -> corrective/preventive action ->
 * closure" workflow ISO 27001 clause 10 requires.
 */
class Audit extends AuditBase
{
    // Issue #1529 : filtré par les normes de la session (ItemStandard).
    use StandardFilteredTrait;

    public const RIGHTNAME = SectionRights::AUDIT;

    private const LINK_TABLE = 'glpi_plugin_grcmanager_audits_controls';

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_audits';
    }

    /**
     * Le titre tient lieu de nom : sans cela, l'en-tête de la fiche et les listes déroulantes
     * affichaient « N/A » (même correctif que Policy::getNameField()).
     */
    public static function getNameField()
    {
        return 'title';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Internal audit', 'Internal audits', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-clipboard-check';
    }

    /**
     * Rubrique « Audits et amélioration » : audits internes, non-conformités, objectifs et revues
     * de direction (Menu::sections()).
     */
    public static function getMenuContent()
    {
        // Issue #1038 : nom de la rubrique et page d'accueil déclarés dans src/Navigation/Section/.
        return Menu::withSubPages(self::class, parent::getMenuContent());
    }
    /**
     * @return array<string, string>
     */
    public static function getStatuses(): array
    {
        return [
            'planned'     => _x('masculine', 'Planned', 'grcmanager'),
            'in_progress' => __('In progress', 'grcmanager'),
            'completed'   => __('Completed', 'grcmanager'),
            'cancelled'   => __('Cancelled', 'grcmanager'),
        ];
    }

    /**
     * @param string $csv comma-separated Risk category keys, e.g. "people,technical"
     * @return array<int, string>
     */
    public static function splitRiskCategories(string $csv): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $csv))));
    }

    /**
     * Auto-populates `actual_date` the first time a save sets `status` to "completed" without
     * providing one explicitly, so a real end date is always recorded once an audit is actually
     * finished, without forcing an extra manual step (the audit list's own "En attente" filter on
     * `actual_date IS NULL` would otherwise stay wrong for every completed audit whose auditor
     * forgot to fill it in). Also normalizes `risk_categories` posted as a multi-select array
     * (`risk_categories[]` in the form) into the single comma-separated string the column stores.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        // Issue #536 : un audit appartient à une entité (par défaut l'entité active), sans ses
        // sous-entités sauf choix contraire.
        $input['entities_id']  = (int) ($input['entities_id'] ?? EntityPerimeter::activeEntity());
        $input['is_recursive'] = (int) (bool) ($input['is_recursive'] ?? 0);
        if (EntityPerimeter::hasSession() && !Session::haveAccessToEntity($input['entities_id'])) {
            Session::addMessageAfterRedirect(
                __('You cannot create an audit in this entity.', 'grcmanager'),
                false,
                ERROR
            );

            return false;
        }

        return $this->normalizeInput($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        // Issue #536 : un audit ne part que vers une entité de la session (modification en masse).
        if (
            isset($input['entities_id'])
            && EntityPerimeter::hasSession()
            && !Session::haveAccessToEntity((int) $input['entities_id'])
        ) {
            unset($input['entities_id']);
        }
        // Issue #773 : pas de démarrage ni de clôture avec un conflit d'indépendance non justifié.
        if (!AuditProgramme::allowsUpdate($this, $input)) {
            return false;
        }
        // Issue #1905 : option, pas de clôture tant que des feuilles de travail ne sont pas validées.
        if (!AuditWorksheetReview::allowsUpdate($this, $input)) {
            return false;
        }

        return $this->normalizeInput($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function normalizeInput(array $input): array
    {
        // Issue #772 : type d'audit connu, sinon « interne » ; organisme et référentiel nettoyés.
        if (array_key_exists('audit_type', $input)) {
            $input['audit_type'] = CertificationAuditRules::normalizeAuditType((string) $input['audit_type']);
        }
        if (array_key_exists('suppliers_id', $input)) {
            // Organisme : un fournisseur que la personne peut lire ; celui déjà enregistré est gardé sinon.
            $input['suppliers_id'] = FormPreset::linkToSave(
                Supplier::class,
                (int) $input['suppliers_id'],
                $this->recordedBody($input)
            );
        }
        foreach (['lead_auditor', 'certification_standard'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }
        // Issue #772, lot 3 : rapport de l'organisme et délais de réponse ; vide ou invalide : aucun.
        foreach (['body_report_date', 'body_response_due_date', 'body_evidence_due_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = BodyResponseRules::normalizeDate($input[$field]);
            }
        }

        if (isset($input['risk_categories']) && is_array($input['risk_categories'])) {
            $input['risk_categories'] = implode(',', array_filter(array_map('trim', $input['risk_categories'])));
        }

        $status     = (string) ($input['status'] ?? ($this->fields['status'] ?? 'planned'));
        $actualDate = $input['actual_date'] ?? ($this->fields['actual_date'] ?? null);

        if ($status === 'completed' && empty($actualDate)) {
            $input['actual_date'] = date('Y-m-d');
        }

        return $input;
    }

    /**
     * Organisme déjà enregistré : celui de l'audit, ou celui de l'audit lisible dont il est la copie.
     *
     * @param array<string, mixed> $input
     */
    private function recordedBody(array $input): int
    {
        if (!$this->isNewItem()) {
            return (int) ($this->fields['suppliers_id'] ?? 0);
        }
        $source = new self();
        $sourceId = (int) ($input[DuplicationRules::SOURCE_FIELD] ?? 0);

        return $sourceId > 0 && $source->can($sourceId, READ) ? (int) ($source->fields['suppliers_id'] ?? 0) : 0;
    }

    public function rawSearchOptions()
    {
        $tab = [];

        $tab[] = [
            'id'   => 'common',
            'name' => self::getTypeName(1),
        ];

        $tab[] = [
            'id'       => 1,
            'table'    => $this->getTable(),
            'field'    => 'title',
            'name'     => __('Title', 'grcmanager'),
            'datatype' => 'itemlink',
            'itemtype' => self::class,
        ];

        $tab[] = [
            'id'       => 2,
            'table'    => $this->getTable(),
            'field'    => 'status',
            'name'     => __('Status', 'grcmanager'),
            'datatype' => 'specific',
        ];

        $tab[] = [
            'id'       => 3,
            'table'    => 'glpi_users',
            'field'    => 'name',
            'name'     => __('Auditor', 'grcmanager'),
            'datatype' => 'dropdown',
            'right'    => 'all',
        ];

        $tab[] = [
            'id'       => 4,
            'table'    => $this->getTable(),
            'field'    => 'planned_date',
            'name'     => __('Planned date', 'grcmanager'),
            'datatype' => 'date',
        ];

        $tab[] = [
            'id'       => 5,
            'table'    => $this->getTable(),
            'field'    => 'actual_date',
            'name'     => __('Actual date', 'grcmanager'),
            'datatype' => 'date',
        ];

        $tab[] = [
            'id'       => 6,
            'table'    => $this->getTable(),
            'field'    => 'risk_categories',
            'name'     => __('Risk categories covered', 'grcmanager'),
            'datatype' => 'specific',
        ];

        $tab[] = [
            'id'       => 7,
            'table'    => $this->getTable(),
            'field'    => 'scope',
            'name'     => __('Scope', 'grcmanager'),
            'datatype' => 'text',
        ];

        $tab[] = [
            'id'       => 8,
            'table'    => $this->getTable(),
            'field'    => 'conclusion',
            'name'     => __('Conclusion', 'grcmanager'),
            'datatype' => 'text',
        ];

        // Row link, same "a list with no way back to showForm() is not self-explanatory" lesson
        // already applied throughout this plugin family.
        $tab[] = [
            'id'       => 9,
            'table'    => $this->getTable(),
            'field'    => 'id',
            'name'     => __('ID'),
            'datatype' => 'itemlink',
            'itemtype' => self::class,
        ];

        // Issue #772 : type d'audit et organisme de certification (identifiants 30 à 33).
        $tab[] = [
            'id'       => 30,
            'table'    => $this->getTable(),
            'field'    => 'audit_type',
            'name'     => __('Audit type', 'grcmanager'),
            'datatype' => 'specific',
        ];
        $tab[] = [
            'id'       => 31,
            'table'    => 'glpi_suppliers',
            'field'    => 'name',
            'name'     => __('Certification body', 'grcmanager'),
            'datatype' => 'dropdown',
        ];
        $tab[] = [
            'id'       => 32,
            'table'    => $this->getTable(),
            'field'    => 'lead_auditor',
            'name'     => __('Lead auditor', 'grcmanager'),
            'datatype' => 'string',
        ];
        $tab[] = [
            'id'       => 33,
            'table'    => $this->getTable(),
            'field'    => 'certification_standard',
            'name'     => __('Standard and edition', 'grcmanager'),
            'datatype' => 'string',
        ];
        // Issue #773, lot 2 : objectifs et critères de l'audit (identifiants 34 et 35).
        $tab[] = [
            'id'       => 34,
            'table'    => $this->getTable(),
            'field'    => 'objectives',
            'name'     => __('Audit objectives', 'grcmanager'),
            'datatype' => 'text',
        ];
        $tab[] = [
            'id'       => 35,
            'table'    => $this->getTable(),
            'field'    => 'criteria',
            'name'     => __('Audit criteria', 'grcmanager'),
            'datatype' => 'text',
        ];
        // Issue #772, lot 3 : rapport de l'organisme et délais de réponse (identifiants 36 à 38).
        foreach (
            [
                36 => ['body_report_date', __('Certification body report received on', 'grcmanager')],
                37 => ['body_response_due_date', __('Action plan due to the certification body', 'grcmanager')],
                38 => ['body_evidence_due_date', __('Evidence due to the certification body', 'grcmanager')],
            ] as $id => [$field, $name]
        ) {
            $tab[] = [
                'id'       => $id,
                'table'    => $this->getTable(),
                'field'    => $field,
                'name'     => $name,
                'datatype' => 'date',
            ];
        }

        // Issue #536 : périmètre de l'audit (entité GLPI) et visibilité dans les sous-entités.
        $tab[] = [
            'id'       => 80,
            'table'    => 'glpi_entities',
            'field'    => 'completename',
            'name'     => Entity::getTypeName(1),
            'datatype' => 'dropdown',
            // Modification en masse permise : ranger les audits migrés dans leurs entités.
            'massiveaction' => true,
        ];
        $tab[] = [
            'id'       => 86,
            'table'    => $this->getTable(),
            'field'    => 'is_recursive',
            'name'     => __('Child entities'),
            'datatype' => 'bool',
        ];

        // Issue #1505 (lot 2) : normes rattachées (recherche, colonne et exports).
        array_push($tab, ...ItemStandardSearch::optionsFor(self::class));

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }

        switch ($field) {
            case 'status':
                return self::statusBadge($values[$field] ?? null);

            case 'risk_categories':
                return self::riskCategoriesBadges((string) ($values[$field] ?? ''));

            case 'audit_type':
                return CertificationFinding::auditTypeBadge($values[$field] ?? null);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * Real `<select>` filter widgets for status/risk_categories, same lesson as
     * Risk::getSpecificValueToSelect()/Control::getSpecificValueToSelect().
     * For `risk_categories` (a comma-separated column), the filter searches for a single category
     * key via GLPI's default "contains" search type, matching if that category is anywhere in the
     * stored list; not a genuine multi-value AND/OR filter, a deliberate simplification for a
     * first version (see TECH_DEBT.md Sprint 4).
     */
    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }

        $options['display'] = false;
        $options['name']    = $name;
        $options['value']   = $values[$field] ?? '';

        switch ($field) {
            case 'status':
                return Dropdown::showFromArray($name, self::getStatuses(), $options);

            case 'risk_categories':
                return Dropdown::showFromArray($name, Risk::getCategories(), $options);

            case 'audit_type':
                return Dropdown::showFromArray($name, CertificationFinding::getAuditTypes(), $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    private static function statusBadge(?string $value): string
    {
        $map = [
            'planned'     => ['bg-secondary-lt', 'ti-calendar-event', _x('masculine', 'Planned', 'grcmanager')],
            'in_progress' => ['bg-blue-lt', 'ti-tool', __('In progress', 'grcmanager')],
            'completed'   => ['bg-green-lt', 'ti-check', __('Completed', 'grcmanager')],
            'cancelled'   => ['bg-dark-lt', 'ti-x', __('Cancelled', 'grcmanager')],
        ];

        [$class, $icon, $label] = $map[$value] ?? ['bg-secondary-lt', 'ti-help', (string) $value];

        return Badge::html($class, $icon, $label);
    }

    private static function riskCategoriesBadges(string $csv): string
    {
        $categories = self::splitRiskCategories($csv);

        if ($categories === []) {
            return '';
        }

        $labels = Risk::getCategories();
        $badges = [];

        foreach ($categories as $category) {
            $label    = $labels[$category] ?? $category;
            $badges[] = Badge::html('bg-azure-lt', null, $label);
        }

        return implode(' ', $badges);
    }

    /**
     * @return array<int, string> control id => "code - intitulé", for every control in this
     *                            audit's scope.
     */
    public static function getLinkedControls(int $auditId): array
    {
        global $DB;

        $controls = [];

        $rows = $DB->request([
            'SELECT'     => ['controls.id', 'controls.code'],
            'FROM'       => self::LINK_TABLE . ' AS links',
            'INNER JOIN' => [
                Control::getTable() . ' AS controls' => [
                    'FKEY' => [
                        'links'    => 'plugin_grcmanager_controls_id',
                        'controls' => 'id',
                    ],
                ],
            ],
            'WHERE'      => ['links.plugin_grcmanager_audits_id' => $auditId],
            'ORDER'      => 'controls.code ASC',
        ]);

        foreach ($rows as $row) {
            $controls[(int) $row['id']] = $row['code'] . ' - ' . Control::getControlTitle($row['code']);
        }

        return $controls;
    }

    /**
     * @return array<int, int> the linked control IDs only, for pre-selecting the form's multi-select.
     */
    public static function getLinkedControlIds(int $auditId): array
    {
        return array_keys(self::getLinkedControls($auditId));
    }

    /**
     * Replaces the full set of controls linked to this audit with exactly $controlIds (delete then
     * re-insert), same simplification (and same rationale: low cardinality) as
     * Control::syncLinkedRisks().
     *
     * @param array<int, int> $controlIds
     */
    private static function syncLinkedControls(int $auditId, array $controlIds, int $entityId = 0): void
    {
        global $DB;

        $DB->delete(self::LINK_TABLE, ['plugin_grcmanager_audits_id' => $auditId]);

        // Issue #536 : seules les mesures de la SoA que suit l'entité de l'audit.
        $controlIds = array_intersect(
            array_unique(array_filter(array_map('intval', $controlIds), static fn ($id) => $id > 0)),
            EntityPerimeter::controlIdsByCode($entityId)
        );

        foreach ($controlIds as $controlId) {
            $DB->insert(self::LINK_TABLE, [
                'plugin_grcmanager_audits_id'   => $auditId,
                'plugin_grcmanager_controls_id' => $controlId,
                'date_creation'                 => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * Issue #140 : équipe et historique des téléchargements disparaissent avec l'audit.
     */
    public function cleanDBonPurge()
    {
        // Issue #1529 : rattachements aux normes.
        ItemStandard::forget(static::class, (int) $this->getID());
        AuditTeam::purgeAudit($this->getID());
        DocumentAccess::purgeItem(self::class, $this->getID());
        // Issue #538 : demandes de preuves, pièces et accès des auditeurs.
        AuditEvidenceRequest::purgeAudit($this->getID());
        AuditorAccess::purgeAudit($this->getID());
        // Issue #606 : grille d'audit (les constats créés depuis la grille restent au registre).
        AuditChecklist::purgeAudit($this->getID());
        // Issue #773 : processus audités, justifications d'indépendance, remise du rapport.
        AuditProgramme::purgeAudit($this->getID());
        // Issue #2005 : rappels des délais de l'organisme.
        CertificationReminder::purgeAudit($this->getID());
    }

    public function post_addItem()
    {
        parent::post_addItem();

        if (array_key_exists('linked_controls', $this->input)) {
            self::syncLinkedControls(
                (int) $this->fields['id'],
                (array) $this->input['linked_controls'],
                (int) $this->fields['entities_id']
            );
        }
    }

    public function post_updateItem($history = true)
    {
        parent::post_updateItem($history);

        if (array_key_exists('linked_controls', $this->input)) {
            self::syncLinkedControls(
                (int) $this->fields['id'],
                (array) $this->input['linked_controls'],
                (int) $this->fields['entities_id']
            );
        }

        // Issue #536 : les constats de l'audit restés dans son ancienne entité le suivent.
        if (in_array('entities_id', $this->updates, true)) {
            Nonconformity::followAudit(
                $this->getID(),
                (int) ($this->oldvalues['entities_id'] ?? 0),
                (int) $this->fields['entities_id']
            );
        }

        // Issue #140 : à la clôture (passage à « Terminé »), le rapport d'audit est archivé en
        // document sur l'audit.
        if (in_array('status', $this->updates, true) && $this->fields['status'] === 'completed') {
            $this->archiveReport();
        }
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        // Issue #140 : plan d'audit, preuves collectées, rapport signé.
        $this->addDefaultFormTab($tabs)
            // Issue #538 : liste des pièces demandées par l'auditeur et accès de l'auditeur.
            ->addStandardTab(AuditEvidenceRequest::class, $tabs, $options)
            // Issue #606 : grille d'audit par exigence (question, audité, preuves, résultat).
            ->addStandardTab(AuditChecklist::class, $tabs, $options)
            // Issue #773 : processus audités, indépendance des auditeurs, remise du rapport.
            ->addStandardTab(AuditProgramme::class, $tabs, $options)
            // Issue #772, lot 2 : processus échantillonnés par l'organisme (audit de certification).
            ->addStandardTab(CertificationSampling::class, $tabs, $options)
            ->addStandardTab(Nonconformity::class, $tabs, $options)
            // Issue #772, lot 3 : réponse aux constats de l'organisme (délais, plan d'actions, preuves).
            ->addStandardTab(CertificationResponse::class, $tabs, $options)
            ->addStandardTab(AuditTeam::class, $tabs, $options)
            // Issue #881 : préparer l'audit du cycle suivant à partir de celui-ci.
            ->addStandardTab(AuditDuplication::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(DocumentAccess::class, $tabs, $options)
            ->addStandardTab(Notepad::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    /**
     * Constats (non-conformités et observations) rattachés à l'audit. Sans contrôle de droit : les
     * écrans internes le demandent avec le droit des non-conformités (issue #1481), et l'espace de
     * l'auditeur externe les montre selon son accès à l'audit.
     *
     * @return list<array<string, mixed>>
     */
    public static function getFindings(int $auditId): array
    {
        global $DB;

        $types = Nonconformity::getFindingTypes();
        $severities = Nonconformity::getSeverities();
        $statuses = Nonconformity::getStatuses();
        $findings = [];
        foreach (
            $DB->request([
                'FROM'  => Nonconformity::getTable(),
                // Issue #536 : constats des entités de la session.
                'WHERE' => array_merge(
                    ['plugin_grcmanager_audits_id' => $auditId],
                    EntityPerimeter::criteria(Nonconformity::getTable())
                ),
                'ORDER' => 'id',
            ]) as $row
        ) {
            $findings[] = [
                'id'                => (int) $row['id'],
                'title'             => (string) $row['title'],
                'type'              => $types[$row['finding_type']] ?? (string) $row['finding_type'],
                'severity'          => $severities[$row['severity']] ?? (string) $row['severity'],
                'status'            => $statuses[$row['status']] ?? (string) $row['status'],
                'corrective_action' => (string) ($row['corrective_action'] ?? ''),
                'due_date'          => Html::convDate($row['due_date']),
                'owner'             => $row['users_id'] ? getUserName((int) $row['users_id']) : '',
            ];
        }

        return $findings;
    }

    public static function renderReport(self $audit): string
    {
        $categories = Risk::getCategories();

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/internal_audit_report.html.twig', [
            'report_title'       => sprintf(__('Internal audit report: %s', 'grcmanager'), $audit->fields['title']),
            'generated_at_label' => sprintf(__(
                'Generated on %s',
                'grcmanager'
            ), Html::convDateTime(date('Y-m-d H:i:s'))),
            'audit'              => $audit->fields,
            // Issue #773, lot 2 : programme, indépendance et compétence (audits internes).
            'programme'          => AuditProgramme::isInternal($audit) ? AuditProgramme::reportData($audit) : null,
            'auditor'            => $audit->fields['users_id'] ? getUserName((int) $audit->fields['users_id']) : '',
            'status'             => self::getStatuses()[$audit->fields['status']] ?? $audit->fields['status'],
            'planned_date'       => Html::convDate($audit->fields['planned_date']),
            'actual_date'        => Html::convDate($audit->fields['actual_date']),
            'categories'         => array_map(
                static fn (string $key): string => $categories[$key] ?? $key,
                self::splitRiskCategories((string) ($audit->fields['risk_categories'] ?? ''))
            ),
            'controls'           => array_values(self::getLinkedControls($audit->getID())),
            // Issue #1481 : les constats sont des non-conformités, sous le droit de leur rubrique.
            'findings'           => Nonconformity::canView() ? self::getFindings($audit->getID()) : [],
            // Issue #538 : avancement et état des demandes de preuves.
            'evidence_progress'  => AuditEvidenceRequest::progressForAudit($audit->getID()),
            'evidence_requests'  => array_map(
                static fn (array $row): array => [
                    'label'    => AuditEvidenceRequest::label($row),
                    'control'  => AuditEvidenceRequest::controlLabel((int) $row['plugin_grcmanager_controls_id']),
                    'status'   => AuditEvidenceRequest::getStatusLabel((string) $row['status']),
                    'assignee' => (int) $row['users_id'] > 0 ? (string) getUserName((int) $row['users_id']) : '',
                    'due_date' => (string) Html::convDate($row['due_date']),
                ],
                AuditEvidenceRequest::getForAudit($audit->getID())
            ),
            // Issue #606 : grille d'audit (exigence, question, audité, preuves, résultat, constat).
            'checklist'          => AuditChecklist::reportData($audit->getID()),
            'checklist_results'  => AuditChecklist::getResultLabels(),
        ]);
    }

    /**
     * Génère le PDF du rapport et le joint à l'audit. Renvoie l'identifiant du document (0 en cas
     * d'échec, la clôture de l'audit n'est jamais bloquée).
     */
    public function archiveReport(): int
    {
        $fileName = sprintf('rapport-audit-%d-%s.pdf', $this->getID(), date('Ymd-His'));
        try {
            $pdf = \GlpiPlugin\Grcmanager\Pdf\PdfRenderer::renderHtmlToPdf(self::renderReport($this));
        } catch (\Throwable $e) {
            return 0;
        }
        if (file_put_contents(GLPI_TMP_DIR . '/' . $fileName, $pdf) === false) {
            return 0;
        }

        // Document::add() empile des messages techniques sans intérêt pour l'utilisateur.
        $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $documentsId = (int) (new Document())->add([
            'name'          => sprintf(__('Internal audit report - %s', 'grcmanager'), $this->fields['title']),
            // Le document ne se lit qu'avec le droit de lire l'audit (RestrictedDocument), jamais
            // avec le seul droit Documents d'une entité ; issue #536 : dans l'entité de l'audit,
            // non récursif pour ne pas descendre dans les sous-entités.
            'entities_id'   => (int) ($this->fields['entities_id'] ?? 0),
            'is_recursive'  => 0,
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;
        if ($documentsId > 0) {
            (new Document_Item())->add([
                'documents_id' => $documentsId,
                'itemtype'     => self::class,
                'items_id'     => $this->getID(),
            ]);
            RestrictedDocument::register($documentsId, $this);
            Session::addMessageAfterRedirect(
                __('The audit report has been archived in the Documents tab.', 'grcmanager')
            );
        }

        return $documentsId;
    }

    public function showForm($ID, array $options = []): bool
    {
        global $DB;

        $this->initForm($ID, $options);

        $controlTitles = [];
        // Issue #536 : mesures de la SoA suivie par l'entité de l'audit (l'entité active pour un
        // nouvel audit).
        $entityId = $this->isNewID($ID)
            ? EntityPerimeter::activeEntity()
            : (int) ($this->fields['entities_id'] ?? 0);
        foreach (EntityPerimeter::controlIdsByCode($entityId) as $code => $controlId) {
            $controlTitles[$controlId] = $code . ' - ' . Control::getControlTitle($code);
        }
        asort($controlTitles);

        TemplateRenderer::getInstance()->display('@grcmanager/audit_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'statuses'        => self::getStatuses(),
            'categories'      => Risk::getCategories(),
            'risk_categories' => $this->isNewID($ID)
                ? []
                : self::splitRiskCategories((string) ($this->fields['risk_categories'] ?? '')),
            'controls'        => $controlTitles,
            // Issue #1505 (lot 3) : mesures de l'annexe A seulement avec l'accès au SMSI (les liens
            // existants sont gardés : le champ absent n'est pas envoyé).
            'show_controls'   => StandardRights::has(StandardRules::ISO27001),
            'linked_controls' => $this->isNewID($ID) ? [] : self::getLinkedControlIds((int) $ID),
            // Issue #772 : type d'audit et organisme de certification.
            'audit_types'     => CertificationFinding::getAuditTypes(),
            'show_supplier'   => FormPreset::canChoose(Supplier::class, (int) ($this->fields['suppliers_id'] ?? 0)),
            'findings_url'    => CertificationFinding::canView() ? CertificationFinding::getSearchURL() : '',
        ]);

        return true;
    }
}
