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

use Appliance;
use CommonDBTM;
use CommonGLPI;
use CommonITILObject;
use CronTask;
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\AiSystemBase;
use GlpiPlugin\Grcmanager\Install\AiSystemTables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules as Rules;
use GlpiPlugin\Grcmanager\Services\ApprovedApplication\ApprovedApplicationRules;
use GlpiPlugin\Grcmanager\Services\Control\AiActCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Ui\Fragment;
use Html;
use Log;
use Session;
use Software;
use Supplier;
use Ticket;
use User;

/**
 * Issue #621 : registre des systèmes d'IA utilisés ou fournis par l'organisation (règlement (UE)
 * 2024/1689 sur l'intelligence artificielle, ISO/IEC 42001). Sous-page de la rubrique
 * « Réglementation », onglet « Systèmes d'IA » des logiciels, applications et fournisseurs de GLPI.
 *
 * Une fiche par système : rôle de l'organisation et catégorie de risque avec sa justification,
 * finalité, services utilisateurs, responsable, fournisseur, logiciel et application de GLPI,
 * données utilisées (traitement du registre RGPD et son AIPD, niveau de confidentialité autorisé),
 * contrôle humain, risque du registre, statut d'approbation, revue périodique et preuves
 * (documents de GLPI). Les obligations du catalogue AI Act qui s'appliquent selon le rôle et la
 * catégorie sont affichées sur la fiche quand ce référentiel est activé.
 *
 * Droit général du plugin, dans les entités de la session ; le registre existe tant que le
 * référentiel AI Act ou ISO/IEC 42001 est activé. Les objets liés ne sont montrés qu'avec leurs
 * propres droits. Rien n'est modifié automatiquement, hormis le lien vers le ticket de revue
 * ouvert à l'échéance.
 */
class AiSystem extends AiSystemBase
{
    public const RIGHTNAME = SectionRights::REGULATION;

    /** Tâche automatique quotidienne : tickets de revue à l'échéance. */
    public const CRON_NAME = 'aisystemreview';

    /** Objets de GLPI liés : champ => classe (onglet « Systèmes d'IA » de chacun). */
    public const ASSET_FIELDS = [
        'softwares_id'  => Software::class,
        'appliances_id' => Appliance::class,
        'suppliers_id'  => Supplier::class,
    ];

    /** Numéros des colonnes de recherche utilisées par les liens filtrés. */
    public const SEARCH_CATEGORY = 4;
    public const SEARCH_STATUS = 5;

    /** Langues des versions officielles du règlement sur EUR-Lex couvertes par nos traductions. */
    private const EURLEX_LANGUAGES = ['fr', 'en', 'de', 'es', 'it', 'pl', 'pt'];

    public static function getTable($classname = null)
    {
        return AiSystemTables::SYSTEMS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('AI system', 'AI systems', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-robot';
    }

    /** Le registre suit l'activation du référentiel AI Act ou ISO/IEC 42001. */
    public static function isModuleEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::AI_ACT)
            || FrameworkConfig::isEnabled(FrameworkSelection::ISO42001);
    }

    /** Obligations AI Act affichées sur la fiche seulement si ce référentiel est activé. */
    public static function isAiActEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::AI_ACT);
    }

    public static function canView(): bool
    {
        return self::isModuleEnabled() && (bool) parent::canView();
    }

    public static function canCreate(): bool
    {
        return self::isModuleEnabled() && (bool) parent::canCreate();
    }

    public static function canUpdate(): bool
    {
        return self::isModuleEnabled() && (bool) parent::canUpdate();
    }

    public static function canDelete(): bool
    {
        return self::isModuleEnabled() && (bool) parent::canDelete();
    }

    public static function canPurge(): bool
    {
        return self::isModuleEnabled() && (bool) parent::canPurge();
    }

    /**
     * Sous-page de la rubrique « Réglementation » (AiSystemFeature), avec le droit général du plugin.
     *
     * @return array<string, mixed>|false
     */
    public static function getMenuContent()
    {
        if (!self::isModuleEnabled() || !self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(Session::getPluralNumber()),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    public static function roleLabels(): array
    {
        return [
            Rules::ROLE_DEPLOYER    => __('Deployer (uses the system)', 'grcmanager'),
            Rules::ROLE_PROVIDER    => __('Provider (develops or markets the system)', 'grcmanager'),
            Rules::ROLE_IMPORTER    => __('Importer', 'grcmanager'),
            Rules::ROLE_DISTRIBUTOR => __('Distributor', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function categoryLabels(): array
    {
        return [
            Rules::CATEGORY_NONE       => __('Not classified yet', 'grcmanager'),
            Rules::CATEGORY_PROHIBITED => __('Prohibited practice', 'grcmanager'),
            Rules::CATEGORY_HIGH       => __('High risk', 'grcmanager'),
            Rules::CATEGORY_LIMITED    => __('Transparency obligations (limited risk)', 'grcmanager'),
            Rules::CATEGORY_MINIMAL    => __('Minimal risk', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_EVALUATION => __('Under evaluation', 'grcmanager'),
            Rules::STATUS_APPROVED   => __('Approved', 'grcmanager'),
            Rules::STATUS_REFUSED    => __('Refused', 'grcmanager'),
        ];
    }

    /** @return array{key: string, label: string, class: string, icon: string} */
    public static function categoryBadge(string $category): array
    {
        $category = Rules::sanitizeCategory($category);
        $style = match ($category) {
            Rules::CATEGORY_PROHIBITED => ['bg-red-subtle text-red-emphasis', 'ti-ban'],
            Rules::CATEGORY_HIGH       => ['bg-orange-subtle text-orange-emphasis', 'ti-alert-triangle'],
            Rules::CATEGORY_LIMITED    => ['bg-yellow-subtle text-yellow-emphasis', 'ti-eye'],
            Rules::CATEGORY_MINIMAL    => ['bg-green-subtle text-green-emphasis', 'ti-circle-check'],
            default                    => ['bg-secondary-subtle text-secondary-emphasis', 'ti-help'],
        };

        return [
            'key'   => $category,
            'label' => self::categoryLabels()[$category],
            'class' => $style[0],
            'icon'  => $style[1],
        ];
    }

    /** @return array{key: string, label: string, class: string, icon: string} */
    public static function statusBadge(string $status): array
    {
        $status = Rules::sanitizeStatus($status);
        $style = match ($status) {
            Rules::STATUS_APPROVED => ['bg-green-subtle text-green-emphasis', 'ti-circle-check'],
            Rules::STATUS_REFUSED  => ['bg-red-subtle text-red-emphasis', 'ti-ban'],
            default                => ['bg-blue-subtle text-blue-emphasis', 'ti-hourglass'],
        };

        return [
            'key'   => $status,
            'label' => self::statusLabels()[$status],
            'class' => $style[0],
            'icon'  => $style[1],
        ];
    }

    /** @return array{key: string, label: string, class: string, icon: string} */
    public static function reviewBadge(string $state): array
    {
        $badges = ApprovedApplication::reviewBadges();
        $state = isset($badges[$state]) ? $state : ApprovedApplicationRules::REVIEW_NONE;

        return ['key' => $state] + $badges[$state];
    }

    /** @return array<string, string> */
    public static function gapLabels(): array
    {
        return [
            Rules::GAP_NOT_CLASSIFIED   => __('Risk category not set', 'grcmanager'),
            Rules::GAP_NO_JUSTIFICATION => __('Category not justified', 'grcmanager'),
            Rules::GAP_NO_OWNER         => __('No owner', 'grcmanager'),
            Rules::GAP_NO_PURPOSE       => __('Purpose not described', 'grcmanager'),
            Rules::GAP_NO_OVERSIGHT     => __('No human oversight measure', 'grcmanager'),
            Rules::GAP_NO_DATA_LEVEL    => __('Data level not set', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------ Saisie.

    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }
        // Le ticket de revue n'est jamais choisi dans le formulaire.
        unset($input['review_tickets_id']);

        return $this->checkInput($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        $input = EntityPerimeter::guardUpdate($input);
        unset($input['review_tickets_id']);

        return $this->checkInput($input, false);
    }

    /**
     * Contrôle des champs envoyés : nom obligatoire, listes fermées, objets liés visibles par la
     * personne, pratique interdite jamais approuvée. Refus avec un message, sans rien enregistrer.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        if ($isAdd || array_key_exists('name', $input)) {
            $input['name'] = trim((string) ($input['name'] ?? ''));
            if ($input['name'] === '') {
                return self::refuse(__('Give the name of the AI system.', 'grcmanager'));
            }
        }
        if ($isAdd || array_key_exists('org_role', $input)) {
            $input['org_role'] = Rules::sanitizeRole($input['org_role'] ?? '');
        }
        if ($isAdd || array_key_exists('risk_category', $input)) {
            $input['risk_category'] = Rules::sanitizeCategory($input['risk_category'] ?? '');
        }
        if ($isAdd || array_key_exists('status', $input)) {
            $input['status'] = Rules::sanitizeStatus($input['status'] ?? '');
        }
        if (array_key_exists('max_data_level', $input)) {
            $input['max_data_level'] = Rules::sanitizeLevel($input['max_data_level']);
        }
        if (array_key_exists('review_months', $input)) {
            $input['review_months'] = Rules::sanitizeMonths($input['review_months']);
        }
        if (array_key_exists('last_review_date', $input)) {
            $input['last_review_date'] = Rules::sanitizeDate($input['last_review_date']);
        }
        $category = (string) ($input['risk_category'] ?? $this->fields['risk_category'] ?? '');
        $status = (string) ($input['status'] ?? $this->fields['status'] ?? '');
        if (!Rules::isConsistent($category, $status)) {
            return self::refuse(__('A prohibited AI practice cannot be approved.', 'grcmanager'));
        }
        $links = self::ASSET_FIELDS + [
            'users_id_owner'                            => User::class,
            'plugin_grcmanager_processingactivities_id' => ProcessingActivity::class,
            'plugin_grcmanager_risks_id'                => Risk::class,
        ];
        foreach ($links as $field => $itemtype) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $input[$field] = max(0, (int) $input[$field]);
            if ($input[$field] > 0 && !self::canSeeLinkedItem($itemtype, $input[$field])) {
                return self::refuse(__('A linked item cannot be found.', 'grcmanager'));
            }
        }

        return $input;
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /**
     * L'objet lié existe-t-il et la personne peut-elle le voir ? Un responsable doit seulement
     * exister (choisi dans la liste des utilisateurs de GLPI).
     *
     * @param class-string $itemtype
     */
    private static function canSeeLinkedItem(string $itemtype, int $id): bool
    {
        if ($itemtype === User::class) {
            return (new User())->getFromDB($id);
        }
        $item = getItemForItemtype($itemtype);

        return $item instanceof CommonDBTM && $item->getFromDB($id) && $item->canViewItem();
    }

    /**
     * Choix d'une liste d'éléments du plugin dans les entités de la session ; la valeur actuelle
     * reste choisie même hors de la liste (affichée par son numéro).
     *
     * @return array<int, string>
     */
    private static function choices(string $table, string $field, int $current): array
    {
        global $DB;

        $choices = [0 => Dropdown::EMPTY_VALUE];
        foreach (
            $DB->request([
                'SELECT' => ['id', $field],
                'FROM'   => $table,
                'WHERE'  => EntityPerimeter::criteria($table),
                'ORDER'  => $field,
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row[$field];
        }
        if ($current > 0 && !isset($choices[$current])) {
            $choices[$current] = '#' . $current;
        }

        return $choices;
    }

    // ------------------------------------------------------------------ Fiche.

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            $this->fields['org_role'] = Rules::ROLE_DEPLOYER;
            $this->fields['status'] = Rules::STATUS_EVALUATION;
            $this->fields['review_months'] = ApprovedApplicationRules::DEFAULT_REVIEW_MONTHS;
            FormPreset::forget($this, array_keys(self::ASSET_FIELDS));
            foreach (self::ASSET_FIELDS as $field => $itemtype) {
                // Issue #1534 : objet reçu dans l'URL repris seulement s'il est lisible dans la session.
                $preset = FormPreset::readableId($itemtype, (int) ($options[$field] ?? 0));
                if ($preset > 0) {
                    $this->fields[$field] = $preset;
                }
            }
            // Issue #1825 : nom proposé par la liste des usages d'IA repérés (texte libre, échappé à
            // l'affichage), seulement s'il n'est pas déjà saisi.
            $presetName = mb_substr(trim((string) ($options['name'] ?? '')), 0, 255);
            if ($presetName !== '' && trim((string) ($this->fields['name'] ?? '')) === '') {
                $this->fields['name'] = $presetName;
            }
        }
        $showProcessing = (bool) ProcessingActivity::canView();
        $showRisks = (bool) Risk::canView();
        $today = date('Y-m-d');

        TemplateRenderer::getInstance()->display('@grcmanager/ai_system_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'roles'           => self::roleLabels(),
            'categories'      => self::categoryLabels(),
            'statuses'        => self::statusLabels(),
            'levels'          => ['' => Dropdown::EMPTY_VALUE] + ApprovedApplication::levelLabels(),
            'show_processing' => $showProcessing,
            'processing'      => $showProcessing ? self::choices(
                ProcessingActivity::getTable(),
                'name',
                (int) ($this->fields['plugin_grcmanager_processingactivities_id'] ?? 0)
            ) : [],
            'show_risks'      => $showRisks,
            'risks'           => $showRisks ? self::choices(
                Risk::getTable(),
                'title',
                (int) ($this->fields['plugin_grcmanager_risks_id'] ?? 0)
            ) : [],
            'show_suppliers'  => (bool) Supplier::canView(),
            'show_software'   => (bool) Software::canView(),
            'show_appliances' => (bool) Appliance::canView(),
            'max_months'      => ApprovedApplicationRules::MAX_REVIEW_MONTHS,
            'summary'         => $this->isNewItem() ? null : $this->summary($today),
            'obligations'     => self::isAiActEnabled() ? self::obligations(
                (string) $this->fields['org_role'],
                (string) ($this->fields['risk_category'] ?? '')
            ) : null,
        ]);

        return true;
    }

    /**
     * Encadré en tête de la fiche : badges, revue, écarts, AIPD du traitement lié.
     *
     * @return array<string, mixed>
     */
    private function summary(string $today): array
    {
        $next = Rules::nextReview($this->fields, $today);
        $dpia = null;
        $activityId = (int) ($this->fields['plugin_grcmanager_processingactivities_id'] ?? 0);
        if ($activityId > 0 && ProcessingActivity::canView()) {
            $activity = new ProcessingActivity();
            if ($activity->getFromDB($activityId) && $activity->canViewItem()) {
                $record = Dpia::forActivity($activityId);
                $dpia = [
                    'url'   => ProcessingActivity::getFormURLWithID($activityId),
                    'name'  => (string) $activity->fields['name'],
                    'state' => $record === null ? 'none' : (string) $record->fields['status'],
                ];
            }
        }
        $riskId = (int) ($this->fields['plugin_grcmanager_risks_id'] ?? 0);
        $ticketId = (int) ($this->fields['review_tickets_id'] ?? 0);

        return [
            'category'    => self::categoryBadge((string) $this->fields['risk_category']),
            'status'      => self::statusBadge((string) $this->fields['status']),
            'review'      => self::reviewBadge(Rules::reviewState($next, $today)),
            'next_review' => $next !== null ? (string) Html::convDate($next) : '',
            'gaps'        => self::gapTexts($this->fields),
            'dpia'        => $dpia,
            'risk_url'    => $riskId > 0 && Risk::canView() ? Risk::getFormURLWithID($riskId) : '',
            'ticket_url'  => $ticketId > 0 && Ticket::canView() ? Ticket::getFormURLWithID($ticketId) : '',
        ];
    }

    /**
     * @param array<string, mixed> $system
     *
     * @return list<string>
     */
    private static function gapTexts(array $system): array
    {
        $labels = self::gapLabels();

        return array_values(array_map(
            static fn(string $gap): string => $labels[$gap] ?? $gap,
            Rules::gaps($system)
        ));
    }

    /**
     * Obligations du catalogue AI Act qui s'appliquent au rôle et à la catégorie, dans la langue de
     * la personne, avec le lien vers l'article sur EUR-Lex.
     *
     * @return array{articles: list<array<string, string>>, role_not_detailed: bool, prohibited: bool,
     *     not_classified: bool, source_url: string}
     */
    public static function obligations(string $role, string $category): array
    {
        $role = Rules::sanitizeRole($role);
        $category = Rules::sanitizeCategory($category);
        $source = self::eurLexUrl();
        $list = [];
        foreach (Rules::applicableArticles($role, $category, AiActCatalogDefaults::ARTICLES) as $number) {
            $article = AiActCatalogDefaults::ARTICLES[$number];
            $list[] = [
                'number'  => $number,
                'title'   => CatalogLanguage::pick($article, 'title_'),
                'summary' => CatalogLanguage::pick($article),
                'applies' => (string) Html::convDate($article['applies']),
                'url'     => $source . '#art_' . $number,
            ];
        }

        return [
            'articles'          => $list,
            'role_not_detailed' => Rules::roleNotDetailed($role, $category),
            'prohibited'        => $category === Rules::CATEGORY_PROHIBITED,
            'not_classified'    => $category === Rules::CATEGORY_NONE,
            'source_url'        => $source,
        ];
    }

    /** Texte consolidé du règlement sur EUR-Lex, dans la langue de la personne si elle est proposée. */
    public static function eurLexUrl(): string
    {
        $language = CatalogLanguage::current();
        if (!in_array($language, self::EURLEX_LANGUAGES, true)) {
            $language = 'en';
        }

        return str_replace('/FR/', '/' . strtoupper($language) . '/', AiActCatalogDefaults::SOURCE_URL);
    }

    // ------------------------------------------------------------------ Recherche.

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = [];
        $tab[] = ['id' => 'common', 'name' => self::getTypeName(1)];
        $tab[] = [
            'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Name'),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = ['id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number'];
        $tab[] = [
            'id' => 3, 'table' => $table, 'field' => 'org_role', 'name' => __('Role of the organisation', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => self::SEARCH_CATEGORY, 'table' => $table, 'field' => 'risk_category',
            'name' => __('Risk category', 'grcmanager'), 'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => self::SEARCH_STATUS, 'table' => $table, 'field' => 'status',
            'name' => __('Approval status', 'grcmanager'), 'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 6, 'table' => 'glpi_suppliers', 'field' => 'name', 'linkfield' => 'suppliers_id',
            'name' => Supplier::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 7, 'table' => 'glpi_softwares', 'field' => 'name', 'linkfield' => 'softwares_id',
            'name' => Software::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 8, 'table' => 'glpi_appliances', 'field' => 'name', 'linkfield' => 'appliances_id',
            'name' => Appliance::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 9, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_owner',
            'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 10, 'table' => $table, 'field' => 'last_review_date',
            'name' => __('Last review', 'grcmanager'), 'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 11, 'table' => $table, 'field' => 'purpose', 'name' => __('Purpose', 'grcmanager'),
            'datatype' => 'text',
        ];
        $tab[] = [
            'id' => 12, 'table' => $table, 'field' => 'user_services', 'name' => __('User services', 'grcmanager'),
            'datatype' => 'text',
        ];
        $tab[] = [
            'id' => 13, 'table' => $table, 'field' => 'date_mod', 'name' => __('Last update'),
            'datatype' => 'datetime', 'massiveaction' => false,
        ];
        foreach (EntityPerimeter::searchOptions($table) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = (string) ($values[$field] ?? '');

        return match ($field) {
            'org_role'      => htmlescape(self::roleLabels()[Rules::sanitizeRole($value)]),
            'risk_category' => htmlescape(self::categoryLabels()[Rules::sanitizeCategory($value)]),
            'status'        => htmlescape(self::statusLabels()[Rules::sanitizeStatus($value)]),
            default         => parent::getSpecificValueToDisplay($field, $values, $options),
        };
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        $labels = match ($field) {
            'org_role'      => self::roleLabels(),
            'risk_category' => self::categoryLabels(),
            'status'        => self::statusLabels(),
            default         => null,
        };
        if ($labels !== null) {
            return Dropdown::showFromArray($name, $labels, ['display' => false] + $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    // ------------------------------------------------------------------ Registre.

    /**
     * Systèmes des entités de la session (vide sans le droit de lire le registre).
     *
     * @param array<string, mixed> $where
     *
     * @return list<array<string, mixed>>
     */
    public static function systems(array $where = []): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => array_merge($where, EntityPerimeter::criteria(self::getTable())),
                'ORDER' => 'name',
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Lignes d'un tableau de systèmes.
     *
     * @param list<array<string, mixed>> $systems
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(array $systems, string $today): array
    {
        $list = [];
        foreach ($systems as $system) {
            $next = Rules::nextReview($system, $today);
            $list[] = [
                'name'        => (string) $system['name'],
                'url'         => self::getFormURLWithID((int) $system['id']),
                'role'        => self::roleLabels()[Rules::sanitizeRole($system['org_role'] ?? '')],
                'category'    => self::categoryBadge((string) $system['risk_category']),
                'status'      => self::statusBadge((string) $system['status']),
                'review'      => self::reviewBadge(Rules::reviewState($next, $today)),
                'next_review' => $next !== null ? (string) Html::convDate($next) : '',
                'gaps'        => self::gapTexts($system),
            ];
        }

        return $list;
    }

    /**
     * Encadré de la page du registre : indicateurs par catégorie, systèmes à revoir ou à compléter.
     */
    public static function showOverview(): void
    {
        $today = date('Y-m-d');
        $systems = self::systems();
        $attention = array_values(array_filter(
            self::rows($systems, $today),
            static fn(array $row): bool => $row['gaps'] !== [] || in_array(
                $row['review']['key'],
                [ApprovedApplicationRules::REVIEW_OVERDUE, ApprovedApplicationRules::REVIEW_SOON],
                true
            )
        ));
        $indicators = Rules::indicators($systems, $today);
        $byCategory = [];
        foreach ($indicators['by_category'] as $category => $count) {
            $byCategory[] = ['count' => $count, 'url' => self::categorySearchUrl((string) $category)]
                + self::categoryBadge((string) $category);
        }
        TemplateRenderer::getInstance()->display('@grcmanager/ai_system_overview.html.twig', [
            // Issue #1825 : outils d'IA repérés sur le parc hors registre.
            'detected'    => AiToolUsage::overview(),
            'indicators'  => $indicators,
            'by_category' => $byCategory,
            'attention'   => $attention,
            'can_create'  => self::canCreate(),
            'add_url'     => self::getFormURL(),
            'ai_act'      => self::isAiActEnabled(),
            'source_url'  => self::eurLexUrl(),
        ]);
    }

    /** Registre filtré sur une catégorie de risque. */
    public static function categorySearchUrl(string $category): string
    {
        return self::getSearchURL() . '?' . http_build_query([
            'criteria' => [['field' => self::SEARCH_CATEGORY, 'searchtype' => 'equals', 'value' => $category]],
            'reset'    => 'reset',
        ]);
    }

    // ------------------------------------------------------------------ Onglets des objets liés.

    /** Champ de lien d'un objet de GLPI (onglet « Systèmes d'IA »), null s'il n'en a pas. */
    private static function linkField(CommonGLPI $item): ?string
    {
        foreach (self::ASSET_FIELDS as $field => $itemtype) {
            if ($item instanceof $itemtype) {
                return $field;
            }
        }

        return null;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        $field = self::linkField($item);
        if (
            $field === null || !self::isModuleEnabled() || !self::canView() || !$item instanceof CommonDBTM
            || $item->isNewItem()
        ) {
            return '';
        }
        $count = $_SESSION['glpishow_count_on_tabs'] ? count(self::systems([$field => $item->getID()])) : 0;

        return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $count, null, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        $field = self::linkField($item);
        if (
            $field === null || !self::canView() || !$item instanceof CommonDBTM || $item->isNewItem()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/ai_system_tab.html.twig', [
            'rows'       => self::rows(self::systems([$field => $item->getID()]), date('Y-m-d')),
            'can_create' => self::canCreate(),
            'add_url'    => self::getFormURL() . '?' . http_build_query([$field => $item->getID()]),
            'list_url'   => self::getSearchURL(),
        ]);

        return true;
    }

    // ------------------------------------------------------------------ Tableau de bord.

    /**
     * Carte « Systèmes d'IA par catégorie de risque » (vide sans droit ou module désactivé).
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public static function byCategoryCard(array $params = []): array
    {
        $data = [];
        $labels = self::categoryLabels();
        foreach (Rules::indicators(self::systems(), date('Y-m-d'))['by_category'] as $category => $count) {
            if ($count === 0) {
                continue;
            }
            $data[] = [
                'label'  => $labels[(string) $category] ?? (string) $category,
                'number' => $count,
                'url'    => self::categorySearchUrl((string) $category),
            ];
        }

        return [
            'data'  => $data,
            'label' => $params['label'] ?? __('AI systems by risk category', 'grcmanager'),
            'icon'  => 'ti ti-robot',
        ];
    }

    /**
     * Carte « Systèmes d'IA non approuvés » (en évaluation ou refusés ; zéro sans droit).
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public static function notApprovedCard(array $params = []): array
    {
        return [
            'number' => Rules::indicators(self::systems(), date('Y-m-d'))['not_approved'],
            'url'    => self::getSearchURL() . '?' . http_build_query([
                'criteria' => [[
                    'field' => self::SEARCH_STATUS, 'searchtype' => 'notequals', 'value' => Rules::STATUS_APPROVED,
                ]],
                'reset'    => 'reset',
            ]),
            'label'  => $params['label'] ?? __('AI systems not approved', 'grcmanager'),
            'icon'   => 'ti ti-robot-off',
        ];
    }

    // ------------------------------------------------------------------ Revue périodique.

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return [
            'description' => __('Opens a review ticket for each AI system whose review is due', 'grcmanager'),
        ];
    }

    public static function cronAisystemreview(CronTask $task): int
    {
        $result = self::openReviewTickets(date('Y-m-d'));
        $task->addVolume($result['opened']);
        $task->log(sprintf(
            __('%1$d AI system(s) to review, %2$d ticket(s) opened.', 'grcmanager'),
            $result['due'],
            $result['opened']
        ));

        return $result['due'] > 0 ? 1 : 0;
    }

    /**
     * À l'échéance de la revue, un ticket « Revoir le système d'IA » pour son responsable, dans
     * l'entité du système. Un seul ticket tant qu'il reste ouvert ; rien n'est modifié sur la
     * fiche, hormis le lien vers le ticket. Toutes les entités (pas de session). Registre
     * désactivé : aucun ticket.
     *
     * @return array{due: int, opened: int}
     */
    public static function openReviewTickets(string $today): array
    {
        global $DB;

        $due = 0;
        $opened = 0;
        if (!self::isModuleEnabled() || !$DB->tableExists(self::getTable())) {
            return ['due' => 0, 'opened' => 0];
        }
        $rows = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['NOT' => ['status' => Rules::STATUS_REFUSED]],
        ]);
        foreach ($rows as $row) {
            $next = Rules::nextReview($row, $today);
            if (Rules::reviewState($next, $today) !== ApprovedApplicationRules::REVIEW_OVERDUE) {
                continue;
            }
            $due++;
            $ticketsId = (int) ($row['review_tickets_id'] ?? 0);
            $existing = new Ticket();
            if (
                $ticketsId > 0 && $existing->getFromDB($ticketsId)
                && !in_array(
                    (int) $existing->fields['status'],
                    [CommonITILObject::SOLVED, CommonITILObject::CLOSED],
                    true
                )
            ) {
                continue;
            }
            $name = (string) $row['name'];
            $input = [
                'name'        => sprintf(__('Review the AI system %s', 'grcmanager'), $name),
                'content'     => Fragment::ticketContent(
                    [
                        sprintf(
                            __('The periodic review of the AI system "%1$s" was due on %2$s.', 'grcmanager'),
                            $name,
                            Html::convDate((string) $next)
                        ),
                        __(
                            'Check that the role, the risk category, the data used and the human oversight are '
                                . 'still right, then record the date of the review on the sheet of the system.',
                            'grcmanager'
                        ),
                    ],
                    self::getFormURLWithID((int) $row['id']),
                    __('Open the AI system', 'grcmanager')
                ),
                'type'        => Ticket::DEMAND_TYPE,
                'entities_id' => (int) $row['entities_id'],
            ];
            $owner = (int) $row['users_id_owner'];
            if ($owner > 0) {
                $input['_users_id_requester'] = $owner;
                $input['_users_id_assign'] = $owner;
            }
            $newTicket = (int) (new Ticket())->add($input);
            if ($newTicket > 0) {
                $DB->update(self::getTable(), ['review_tickets_id' => $newTicket], ['id' => (int) $row['id']]);
                $opened++;
            }
        }

        return ['due' => $due, 'opened' => $opened];
    }
}
