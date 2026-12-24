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
use Document;
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\CraProductBase;
use GlpiPlugin\Grcmanager\Install\CraTables;
use GlpiPlugin\Grcmanager\Install\SbomTables;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Cra\CraCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Cra\CraRules as Rules;
use GlpiPlugin\Grcmanager\Services\Sbom\VexRules;
use Html;
use Log;
use Session;
use Software;
use User;

/**
 * Issue #1809 : produits comportant des éléments numériques soumis au Cyber Resilience Act
 * (règlement (UE) 2024/2847), et leur évaluation des exigences de l'Annexe I (CraAssessment).
 * Sous-page de la rubrique « Réglementations », onglet « Cyber Resilience Act » des applications et
 * des logiciels de GLPI ; existe tant que le référentiel CRA est activé.
 *
 * Une fiche par produit : version, application de GLPI (celle qui porte les SBOM et VEX du module
 * #869), logiciel, responsable, fin de la période de support annoncée, adresse de signalement des
 * vulnérabilités et politique de divulgation coordonnée, preuves (documents de GLPI).
 *
 * Droit de la rubrique « Réglementations », dans les entités de la session ; les objets liés ne
 * sont montrés qu'avec leurs propres droits. Rien n'est modifié ailleurs.
 */
class CraProduct extends CraProductBase
{
    public const RIGHTNAME = SectionRights::REGULATION;

    /** Objets de GLPI liés : champ => classe (onglet « Cyber Resilience Act » de chacun). */
    public const ASSET_FIELDS = [
        'appliances_id' => Appliance::class,
        'softwares_id'  => Software::class,
    ];

    /** Langues des versions officielles du règlement sur EUR-Lex couvertes par nos traductions. */
    private const EURLEX_LANGUAGES = ['fr', 'en', 'de', 'es', 'it', 'pl', 'pt'];

    public static function getTable($classname = null)
    {
        return CraTables::PRODUCTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('CRA product', 'CRA products', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-package';
    }

    /** Le registre suit l'activation du référentiel Cyber Resilience Act. */
    public static function isModuleEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::CRA);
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
     * Sous-page de la rubrique « Réglementations » (CraProductFeature).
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
            ->addStandardTab(CraAssessment::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    // ------------------------------------------------------------------ Saisie.

    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }

        return $this->checkInput($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->checkInput(EntityPerimeter::guardUpdate($input), false);
    }

    /**
     * Contrôle des champs envoyés : nom obligatoire, date et adresse valides, objets liés visibles
     * par la personne. Refus avec un message, sans rien enregistrer.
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
                return self::refuse(__('Give the name of the product.', 'grcmanager'));
            }
        }
        $lengths = ['product_version' => 100, 'vulnerability_contact' => 255, 'cvd_policy_url' => 255];
        foreach ($lengths as $field => $max) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, $max);
            }
        }
        if (!Rules::isPolicyUrl((string) ($input['cvd_policy_url'] ?? ''))) {
            return self::refuse(__(
                'The address of the disclosure policy must start with https:// or http://.',
                'grcmanager'
            ));
        }
        if (array_key_exists('support_end_date', $input)) {
            $input['support_end_date'] = Rules::sanitizeDate($input['support_end_date']);
        }
        $links = self::ASSET_FIELDS + ['users_id_owner' => User::class];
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

    /** Les évaluations du produit partent avec lui. */
    public function cleanDBonPurge()
    {
        global $DB;

        $DB->delete(CraTables::ASSESSMENTS, ['plugin_grcmanager_craproducts_id' => $this->getID()]);
    }

    // ------------------------------------------------------------------ Fiche.

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            FormPreset::forget($this, array_keys(self::ASSET_FIELDS));
            foreach (self::ASSET_FIELDS as $field => $itemtype) {
                // Objet reçu dans l'URL repris seulement s'il est lisible dans la session (#1534).
                $preset = FormPreset::readableId($itemtype, (int) ($options[$field] ?? 0));
                if ($preset > 0) {
                    $this->fields[$field] = $preset;
                    if ((string) ($this->fields['name'] ?? '') === '') {
                        $this->fields['name'] = (string) Dropdown::getDropdownName($itemtype::getTable(), $preset);
                    }
                }
            }
        }
        $today = date('Y-m-d');

        TemplateRenderer::getInstance()->display('@grcmanager/cra_product_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'show_software'   => (bool) Software::canView(),
            'show_appliances' => (bool) Appliance::canView(),
            'summary'         => $this->isNewItem() ? null : self::summaryOf($this->fields, $today),
            'evidence'        => $this->isNewItem() ? [] : self::evidenceLinks($this->fields, $today),
            'assess_url'      => $this->isNewItem() ? '' : self::assessUrl((int) $this->getID()),
        ]);

        return true;
    }

    /** Onglet « Évaluation de l'Annexe I » de la fiche. */
    public static function assessUrl(int $id): string
    {
        return self::getFormURLWithID($id) . '&forcetab=' . rawurlencode(CraAssessment::class . '$1');
    }

    /**
     * Synthèse d'un produit : taux, nombre d'exigences par statut, badge de support.
     *
     * @param array<string, mixed> $product
     * @return array<string, mixed>
     */
    public static function summaryOf(array $product, string $today): array
    {
        $summary = Rules::summary(self::assessmentsOf((int) $product['id']));

        return $summary + [
            'rate_class' => self::rateClass($summary['rate'], $summary['assessed']),
            'support'    => self::supportBadge($product, $today),
        ];
    }

    /**
     * Badge de la période de support : inconnue, terminée ou en cours.
     *
     * @param array<string, mixed> $product
     * @return array{state: string, class: string, icon: string, label: string}
     */
    public static function supportBadge(array $product, string $today): array
    {
        $end = self::dateOf($product['support_end_date'] ?? null);
        $ended = Rules::supportEnded($end, $today);
        if ($ended === null) {
            return ['state' => 'missing', 'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon' => 'ti-calendar-question', 'label' => __('Support period not given', 'grcmanager')];
        }
        $date = (string) Html::convDate((string) $end);

        return $ended
            ? ['state' => 'warning', 'class' => 'bg-danger-subtle text-danger-emphasis', 'icon' => 'ti-calendar-x',
                'label' => sprintf(__('Support ended on %s', 'grcmanager'), $date)]
            : ['state' => 'ok', 'class' => 'bg-success-subtle text-success-emphasis', 'icon' => 'ti-calendar-check',
                'label' => sprintf(__('Supported until %s', 'grcmanager'), $date)];
    }

    private static function dateOf(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? substr($value, 0, 10) : null;
    }

    /** Couleur du taux : rien d'évalué, faible, moyen, bon. */
    public static function rateClass(?float $rate, int $assessed): string
    {
        return match (true) {
            $assessed === 0 || $rate === null => 'bg-secondary-subtle text-secondary-emphasis',
            $rate < 50                        => 'bg-danger-subtle text-danger-emphasis',
            $rate < 80                        => 'bg-warning-subtle text-warning-emphasis',
            default                           => 'bg-success-subtle text-success-emphasis',
        };
    }

    /**
     * Évaluations enregistrées d'un produit, par code d'exigence.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function assessmentsOf(int $productId): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => CraTables::ASSESSMENTS,
                'WHERE' => ['plugin_grcmanager_craproducts_id' => $productId],
            ]) as $row
        ) {
            $rows[(string) $row['code']] = $row;
        }

        return $rows;
    }

    /**
     * Preuves que le plugin tient déjà pour le produit, citées par les exigences
     * (CraCatalogDefaults::LINK_*) : SBOM et VEX de l'application liée (#869), SBOM reçus des
     * fournisseurs pour le logiciel lié (#1443), adresse de signalement et période de support.
     * Chaque entrée : état (ok, warning, missing), libellé et lien éventuel.
     *
     * @param array<string, mixed> $product
     * @return array<string, array{state: string, label: string, url: string}>
     */
    public static function evidenceLinks(array $product, string $today): array
    {
        $applianceId = (int) ($product['appliances_id'] ?? 0);
        $canSbom = $applianceId > 0 && ProductSbom::canView() && self::canSeeLinkedItem(Appliance::class, $applianceId);
        $sbomUrl = $canSbom ? Appliance::getFormURLWithID($applianceId) . '&forcetab='
            . rawurlencode(ProductSbom::class . '$1') : '';
        $support = self::supportBadge($product, $today);

        return [
            Catalog::LINK_SBOM    => self::sbomEvidence($product, $canSbom, $sbomUrl),
            Catalog::LINK_VEX     => self::vexEvidence($canSbom ? ProductSbom::statements($applianceId) : [], $sbomUrl),
            Catalog::LINK_CONTACT => self::contactEvidence($product),
            Catalog::LINK_SUPPORT => ['state' => $support['state'], 'url' => '', 'label' => $support['label']],
        ];
    }

    /**
     * SBOM : les nomenclatures de l'application, sinon celles reçues des fournisseurs pour le logiciel.
     *
     * @param array<string, mixed> $product
     * @return array{state: string, label: string, url: string}
     */
    private static function sbomEvidence(array $product, bool $canSbom, string $sbomUrl): array
    {
        $sboms = $canSbom ? ProductSbom::sboms((int) $product['appliances_id']) : [];
        if ($sboms !== []) {
            $latest = $sboms[0];

            return ['state' => 'ok', 'url' => $sbomUrl, 'label' => sprintf(
                _n(
                    '%1$d SBOM, latest: version %2$s of %3$s',
                    '%1$d SBOMs, latest: version %2$s of %3$s',
                    count($sboms),
                    'grcmanager'
                ),
                count($sboms),
                (string) $latest['product_version'] !== '' ? (string) $latest['product_version'] : '-',
                (string) Html::convDate(substr((string) $latest['date_creation'], 0, 10))
            )];
        }
        $softwareId = (int) ($product['softwares_id'] ?? 0);
        $received = $softwareId > 0 && ProductSbom::canViewSupplier()
            ? countElementsInTable(SbomTables::SBOMS, ['softwares_id' => $softwareId, 'suppliers_id' => ['>', 0]])
            : 0;
        if ($received > 0) {
            return ['state' => 'warning', 'url' => '', 'label' => sprintf(
                _n(
                    'No SBOM of your own; %d SBOM received from suppliers for the linked software',
                    'No SBOM of your own; %d SBOMs received from suppliers for the linked software',
                    $received,
                    'grcmanager'
                ),
                $received
            )];
        }

        return ['state' => 'missing', 'url' => $sbomUrl, 'label' => (int) ($product['appliances_id'] ?? 0) > 0
            ? __('No SBOM imported for the linked appliance', 'grcmanager')
            : __('Link an appliance to import its SBOM', 'grcmanager')];
    }

    /**
     * VEX : déclarations de l'application, dont celles encore « affecté » ou « en cours d'analyse ».
     *
     * @param list<array<string, mixed>> $statements
     * @return array{state: string, label: string, url: string}
     */
    private static function vexEvidence(array $statements, string $sbomUrl): array
    {
        if ($statements === []) {
            return ['state' => 'missing', 'url' => $sbomUrl,
                'label' => __('No VEX statement for the linked appliance', 'grcmanager')];
        }
        $open = count(array_filter($statements, static fn (array $row): bool => in_array(
            (string) $row['status'],
            [VexRules::STATUS_AFFECTED, VexRules::STATUS_UNDER_INVESTIGATION],
            true
        )));

        return ['state' => $open > 0 ? 'warning' : 'ok', 'url' => $sbomUrl, 'label' => sprintf(
            __('%1$d VEX statements, %2$d affected or under investigation', 'grcmanager'),
            count($statements),
            $open
        )];
    }

    /**
     * Adresse de signalement et politique de divulgation coordonnée (Annexe I, partie II, points 5 et 6).
     *
     * @param array<string, mixed> $product
     * @return array{state: string, label: string, url: string}
     */
    private static function contactEvidence(array $product): array
    {
        $contact = trim((string) ($product['vulnerability_contact'] ?? ''));
        if ($contact === '') {
            return ['state' => 'missing', 'url' => '',
                'label' => __('No vulnerability reporting contact given', 'grcmanager')];
        }
        $policy = trim((string) ($product['cvd_policy_url'] ?? ''));

        return $policy === ''
            ? ['state' => 'warning', 'url' => '',
                'label' => sprintf(__('Reporting contact: %s; no disclosure policy given', 'grcmanager'), $contact)]
            : ['state' => 'ok', 'url' => Rules::isPolicyUrl($policy) ? $policy : '',
                'label' => sprintf(__('Reporting contact: %s; disclosure policy given', 'grcmanager'), $contact)];
    }

    /**
     * Documents joints au produit (onglet Documents), proposés comme preuve d'une exigence.
     *
     * @return array<int, string> id => nom
     */
    public static function documentsOf(int $productId): array
    {
        $documents = [];
        foreach ((new Document_Item())->find(['itemtype' => self::class, 'items_id' => $productId]) as $link) {
            $document = new Document();
            if ($document->getFromDB((int) $link['documents_id'])) {
                $documents[(int) $document->getID()] = (string) $document->fields['name'];
            }
        }
        asort($documents);

        return $documents;
    }

    /** Texte du règlement sur EUR-Lex, dans la langue de la personne si elle est proposée. */
    public static function eurLexUrl(): string
    {
        $language = CatalogLanguage::current();
        if (!in_array($language, self::EURLEX_LANGUAGES, true)) {
            $language = 'en';
        }

        return 'https://eur-lex.europa.eu/legal-content/' . strtoupper($language) . '/TXT/?uri=CELEX:32024R2847';
    }

    /**
     * Échéances du règlement avec leur libellé, pour la page Référentiels et le registre.
     *
     * @return list<array<string, mixed>>
     */
    public static function deadlines(string $today): array
    {
        $labels = [
            'notified_bodies' => __('Rules on notified bodies (chapter IV)', 'grcmanager'),
            'reporting'       => __(
                'Reporting of actively exploited vulnerabilities and severe incidents (article 14)',
                'grcmanager'
            ),
            'application'     => __(
                'General application: every obligation, including the Annex I requirements',
                'grcmanager'
            ),
        ];
        $list = [];
        foreach (Rules::deadlines($today) as $deadline) {
            $passed = $deadline['state'] === Rules::DEADLINE_PASSED;
            $list[] = $deadline + [
                'label'       => $labels[$deadline['key']],
                'date_label'  => (string) Html::convDate($deadline['date']),
                'class'       => match ($deadline['state']) {
                    Rules::DEADLINE_PASSED => 'bg-danger-subtle text-danger-emphasis',
                    Rules::DEADLINE_SOON   => 'bg-warning-subtle text-warning-emphasis',
                    default                => 'bg-blue-subtle text-blue-emphasis',
                },
                'icon'        => $passed ? 'ti-alarm' : 'ti-calendar-event',
                'state_label' => $passed
                    ? __('In force', 'grcmanager')
                    : sprintf(_n('In %d day', 'In %d days', $deadline['days'], 'grcmanager'), $deadline['days']),
            ];
        }

        return $list;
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
            'id' => 3, 'table' => $table, 'field' => 'product_version', 'name' => __('Version'),
            'datatype' => 'string',
        ];
        $tab[] = [
            'id' => 4, 'table' => 'glpi_appliances', 'field' => 'name', 'linkfield' => 'appliances_id',
            'name' => Appliance::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 5, 'table' => 'glpi_softwares', 'field' => 'name', 'linkfield' => 'softwares_id',
            'name' => Software::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 6, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_owner',
            'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 7, 'table' => $table, 'field' => 'support_end_date',
            'name' => __('End of the support period', 'grcmanager'), 'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 8, 'table' => $table, 'field' => 'vulnerability_contact',
            'name' => __('Vulnerability reporting contact', 'grcmanager'), 'datatype' => 'string',
        ];
        $tab[] = [
            'id' => 9, 'table' => $table, 'field' => 'date_mod', 'name' => __('Last update'),
            'datatype' => 'datetime', 'massiveaction' => false,
        ];
        foreach (EntityPerimeter::searchOptions($table) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    // ------------------------------------------------------------------ Registre.

    /**
     * Produits des entités de la session (vide sans le droit de lire le registre).
     *
     * @param array<string, mixed> $where
     *
     * @return list<array<string, mixed>>
     */
    public static function products(array $where = []): array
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
     * Lignes d'un tableau de produits.
     *
     * @param list<array<string, mixed>> $products
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(array $products, string $today): array
    {
        $list = [];
        foreach ($products as $product) {
            $list[] = [
                'name'       => (string) $product['name'],
                'version'    => (string) $product['product_version'],
                'url'        => self::getFormURLWithID((int) $product['id']),
                'assess_url' => self::assessUrl((int) $product['id']),
                'summary'    => self::summaryOf($product, $today),
            ];
        }

        return $list;
    }

    /**
     * Encadré de la page du registre : échéances du règlement et taux de chaque produit.
     */
    public static function showOverview(): void
    {
        $today = date('Y-m-d');
        TemplateRenderer::getInstance()->display('@grcmanager/cra_product_overview.html.twig', [
            'deadlines'  => self::deadlines($today),
            'rows'       => self::rows(self::products(), $today),
            'can_create' => self::canCreate(),
            'add_url'    => self::getFormURL(),
            'source_url' => self::eurLexUrl(),
        ]);
    }

    /**
     * Carte de la page Référentiels : échéances, exigences par partie, accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $parts = [];
        foreach (array_keys(Catalog::PARTS) as $part) {
            $requirements = [];
            foreach (Catalog::codesOf($part) as $code) {
                $requirements[] = [
                    'code'    => $code,
                    'point'   => Catalog::point($code),
                    'title'   => Catalog::title($code),
                    'summary' => Catalog::summary($code),
                    'annex_a' => Catalog::annexAFor($code),
                ];
            }
            $parts[] = ['part' => $part, 'title' => Catalog::partTitle($part), 'requirements' => $requirements];
        }
        $today = date('Y-m-d');
        $products = self::products();
        $rates = [];
        foreach (self::rows($products, $today) as $row) {
            if ($row['summary']['assessed'] > 0 && $row['summary']['rate'] !== null) {
                $rates[] = (float) $row['summary']['rate'];
            }
        }

        return [
            'deadlines'    => self::deadlines($today),
            'parts'        => $parts,
            'count'        => count(Catalog::codes()),
            'products'     => count($products),
            'average'      => $rates === [] ? null : round(array_sum($rates) / count($rates), 1),
            'register_url' => self::getSearchURL(),
            'can_view'     => self::canView(),
            'source_url'   => self::eurLexUrl(),
            'eli_url'      => Catalog::SOURCE_URL,
        ];
    }

    // ------------------------------------------------------------------ Onglets des objets liés.

    /** Champ de lien d'un objet de GLPI (onglet « Cyber Resilience Act »), null s'il n'en a pas. */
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
            $field === null || !self::isModuleEnabled() || !self::canView()
            || !$item instanceof CommonDBTM || $item->isNewItem()
        ) {
            return '';
        }
        $count = $_SESSION['glpishow_count_on_tabs'] ? count(self::products([$field => $item->getID()])) : 0;

        return self::createTabEntry(__('Cyber Resilience Act', 'grcmanager'), $count, null, self::getIcon());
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
        TemplateRenderer::getInstance()->display('@grcmanager/cra_product_tab.html.twig', [
            'rows'       => self::rows(self::products([$field => $item->getID()]), date('Y-m-d')),
            'can_create' => self::canCreate(),
            'add_url'    => self::getFormURL() . '?' . http_build_query([$field => $item->getID()]),
            'list_url'   => self::getSearchURL(),
        ]);

        return true;
    }
}
