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

use CommonITILActor;
use CronTask;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\RiskIndicatorBase;
use GlpiPlugin\Grcmanager\Feature\FeatureRegistry;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\Services\Control\ControlTestRules;
use GlpiPlugin\Grcmanager\Services\Dashboard\DashboardCardService;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;
use GlpiPlugin\Grcmanager\Services\Ui\Badge;
use Group_Ticket;
use Html;
use Log;
use Session;
use Ticket;

/**
 * Issue #378 : indicateur de risque (KRI). Une valeur mesurée dans le temps, avec deux seuils
 * (orange, rouge) et un sens (une valeur haute ou basse est mauvaise), rattachée à une catégorie
 * de risque et, si on le souhaite, à un risque du registre.
 *
 * La valeur est saisie à la main, ou relevée automatiquement depuis les données du plugin et de
 * GLPI (contrôles techniques, vulnérabilités du parc, registre des risques) : chaque jour par la
 * tâche planifiée, ou à la demande. Chaque relevé reste dans l'historique (RiskIndicatorValue).
 *
 * Contrairement au registre des risques, un KRI appartient à une entité (non récursif) : il mesure
 * son entité et ses sous-entités et n'est visible que de qui accède à son entité. Choisir une source
 * automatique exige les droits de lecture sur les données mesurées et l'accès à tout ce périmètre :
 * le plugin ne fait pas compter ce que la personne ne pourrait pas voir. Droit : celui des registres
 * sensibles.
 *
 * Un KRI au rouge propose un ticket (jamais créé automatiquement), attribué au groupe RSSI et rangé
 * dans la catégorie « Sécurité SI » de Configuration GLPI Auto quand elles existent.
 */
class RiskIndicator extends RiskIndicatorBase
{
    public const RIGHTNAME = SectionRights::RISK;

    public const SOURCE_MANUAL = 'manual';

    /**
     * Sources automatiques : unité et droits natifs nécessaires pour la choisir.
     *
     * @var array<string, array{unit: string, direction: string, rights: array<string, int>, global: bool}>
     */
    public const SOURCES = [
        'unencrypted_computers'     => [
            'unit' => '%', 'direction' => KriRules::HIGHER_IS_WORSE,
            'rights' => ['computer' => READ], 'global' => false,
        ],
        'antivirus_gaps'            => [
            'unit' => '%', 'direction' => KriRules::HIGHER_IS_WORSE,
            'rights' => ['computer' => READ], 'global' => false,
        ],
        // Issue #847 : portables et tablettes dont un volume n'est pas chiffré.
        'unencrypted_laptops'       => [
            'unit' => '%', 'direction' => KriRules::HIGHER_IS_WORSE,
            'rights' => ['computer' => READ], 'global' => false,
        ],
        // Issue #854 : serveurs critiques dont les correctifs sont en retard.
        'late_patch_critical_servers' => [
            'unit' => '', 'direction' => KriRules::HIGHER_IS_WORSE,
            'rights' => ['computer' => READ], 'global' => false,
        ],
        // Issue #781 : ordinateurs analysés par OpenSCAP avec une règle de gravité haute en échec.
        'config_high_failures'      => [
            'unit' => '%', 'direction' => KriRules::HIGHER_IS_WORSE,
            'rights' => ['computer' => READ], 'global' => false,
        ],
        // Issue #853 : actifs critiques qui n'envoient pas leurs journaux, ou plus depuis N jours.
        'critical_assets_without_logging' => [
            'unit' => '%', 'direction' => KriRules::HIGHER_IS_WORSE,
            'rights' => ['computer' => READ], 'global' => false,
        ],
        'critical_vulnerabilities'  => [
            'unit' => '', 'direction' => KriRules::HIGHER_IS_WORSE, 'rights' => ['software' => READ], 'global' => false,
        ],
        'risks_above_tolerance'     => [
            'unit' => '', 'direction' => KriRules::HIGHER_IS_WORSE, 'rights' => [], 'global' => true,
        ],
        'overdue_treatment_actions' => [
            'unit' => '', 'direction' => KriRules::HIGHER_IS_WORSE, 'rights' => [], 'global' => true,
        ],
        // Issue #378, cinquième étape : autres sources, sur des compteurs déjà affichés ailleurs.
        'exploited_vulnerabilities' => [
            'unit' => '', 'direction' => KriRules::HIGHER_IS_WORSE, 'rights' => ['software' => READ], 'global' => false,
        ],
        // Issue #1585 : mesurée sur le périmètre du KRI (entité et sous-entités), plus sur toutes
        // les entités : vue seulement par qui voit tout ce périmètre.
        'overdue_corrective_actions' => [
            'unit' => '', 'direction' => KriRules::HIGHER_IS_WORSE,
            'rights' => [Nonconformity::RIGHTNAME => READ], 'global' => false,
        ],
        // Mesurée sur le périmètre du KRI (entité et sous-entités), plus sur les SoA des entités de
        // la session : vue seulement par qui voit tout ce périmètre (suite de l'issue #1585).
        'overdue_control_tests' => [
            'unit' => '', 'direction' => KriRules::HIGHER_IS_WORSE,
            'rights' => [Control::RIGHTNAME => READ], 'global' => false,
        ],
        'overdue_periodic_reviews' => [
            'unit' => '', 'direction' => KriRules::HIGHER_IS_WORSE,
            'rights' => [PeriodicReview::RIGHTNAME => READ], 'global' => false,
        ],
        // Issue #604 : taux de clic de la dernière simulation d'hameçonnage (taux agrégé).
        'phishing_click_rate' => [
            'unit' => '%', 'direction' => KriRules::HIGHER_IS_WORSE,
            'rights' => [PhishingCampaign::RIGHTNAME => READ], 'global' => false,
        ],
        // Issue #835 : pire score PingCastle des domaines (0 le meilleur, 100 le pire).
        'ad_security_score' => [
            'unit' => '', 'direction' => KriRules::HIGHER_IS_WORSE,
            'rights' => [AdSecurityAudit::RIGHTNAME => READ], 'global' => false,
        ],
    ];

    /**
     * Sources automatiques : celles de SOURCES et celles des fonctionnalités (src/Feature/,
     * RiskIndicatorSourcesProvider), chacune à sa place dans la liste de choix.
     *
     * @return array<string, array{unit: string, direction: string, rights: array<string, int>, global: bool}>
     */
    public static function sourceDefinitions(): array
    {
        // Issue #1263 : les fonctionnalités construisent leurs sources avec leurs libellés traduits,
        // ce qui coûte quelques millisecondes sous GLPI 11 ; la liste ne dépend que du code (ni de
        // la langue ni des droits) : calculée une fois par requête.
        if (self::$sourceDefinitions !== null) {
            return self::$sourceDefinitions;
        }
        $features = [];
        foreach (FeatureRegistry::riskIndicatorSources() as $key => $source) {
            $features[$key] = [
                'unit' => $source['unit'], 'direction' => $source['direction'],
                'rights' => $source['rights'], 'global' => $source['global'], 'after' => $source['after'] ?? '',
            ];
        }

        /** @var array<string, array{unit: string, direction: string, rights: array<string, int>, global: bool}> $definitions */
        $definitions = FeatureRegistry::insertAfter(self::SOURCES, $features);
        self::$sourceDefinitions = $definitions;

        return $definitions;
    }

    /** @var array<string, array{unit: string, direction: string, rights: array<string, int>, global: bool}>|null */
    private static ?array $sourceDefinitions = null;

    /** @var array<string, array<string, string>> libellés des sources, par langue (getSources()) */
    private static array $sourceLabels = [];

    /** Score CVSS à partir duquel une vulnérabilité est critique. */
    public const CRITICAL_CVSS = 9.0;

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_riskindicators';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Risk indicator (KRI)', 'Risk indicators (KRI)', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-activity-heartbeat';
    }

    /**
     * @return array<string, string>
     */
    public static function getSources(): array
    {
        // Issue #1263 : appelée pour chaque ligne de la liste (colonne « Source ») : une fois par
        // requête et par langue.
        $language = (string) ($_SESSION['glpilanguage'] ?? '');
        if (isset(self::$sourceLabels[$language])) {
            return self::$sourceLabels[$language];
        }
        $labels = self::coreSourceLabels();
        $order = array_merge([self::SOURCE_MANUAL], array_keys(self::sourceDefinitions()));
        foreach (FeatureRegistry::riskIndicatorSources() as $key => $source) {
            $labels[$key] = $source['label'];
        }
        $sources = [];
        foreach ($order as $key) {
            if (isset($labels[$key])) {
                $sources[$key] = $labels[$key];
            }
        }
        // Issue #1184 : recherche enregistrée de GLPI (nombre de résultats), à la fin de la liste.
        $sources[RiskIndicatorSavedSearch::SOURCE] = __('GLPI saved search (number of results)', 'grcmanager');
        self::$sourceLabels[$language] = $sources;

        return $sources;
    }

    /**
     * Libellés des sources de SOURCES (les fonctionnalités donnent les leurs).
     *
     * @return array<string, string>
     */
    private static function coreSourceLabels(): array
    {
        return [
            self::SOURCE_MANUAL         => __('Manual entry', 'grcmanager'),
            'unencrypted_computers'     => __('Computers with an unencrypted disk (%)', 'grcmanager'),
            'antivirus_gaps'            => __('Computers without an up-to-date antivirus (%)', 'grcmanager'),
            'unencrypted_laptops'       => __('Laptops with an unencrypted disk (%)', 'grcmanager'),
            'late_patch_critical_servers' => __('Critical servers with overdue patches', 'grcmanager'),
            'config_high_failures'      => __(
                'Scanned computers with a high severity configuration rule failed (%)',
                'grcmanager'
            ),
            'critical_assets_without_logging' => __('Critical assets without logging (%)', 'grcmanager'),
            'critical_vulnerabilities'  => __('Open critical vulnerabilities in the fleet', 'grcmanager'),
            'risks_above_tolerance'     => __('Open risks above tolerance', 'grcmanager'),
            'overdue_treatment_actions' => __('Overdue risk treatment actions', 'grcmanager'),
            'exploited_vulnerabilities' => __(
                'Actively exploited vulnerabilities in the fleet (CISA KEV)',
                'grcmanager'
            ),
            'overdue_corrective_actions' => __('Overdue corrective actions (non-conformities)', 'grcmanager'),
            'overdue_control_tests'     => __('Overdue control effectiveness tests', 'grcmanager'),
            'overdue_periodic_reviews'  => __('Overdue periodic reviews', 'grcmanager'),
            'phishing_click_rate'       => __('Click rate of the last phishing simulation (%)', 'grcmanager'),
            'ad_security_score'         => __(
                'Active Directory security score (PingCastle or Purple Knight, 0 is best)',
                'grcmanager'
            ),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getDirections(): array
    {
        return [
            KriRules::HIGHER_IS_WORSE => __('A high value is bad', 'grcmanager'),
            KriRules::LOWER_IS_WORSE  => __('A low value is bad', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getStatuses(): array
    {
        return [
            KriRules::GREEN  => __('Green', 'grcmanager'),
            KriRules::ORANGE => __('Orange', 'grcmanager'),
            KriRules::RED    => __('Red', 'grcmanager'),
            KriRules::NONE   => __('Not measured', 'grcmanager'),
        ];
    }

    /**
     * Badge d'un statut (classe, icône, libellé), pour les gabarits (_badge.html.twig).
     *
     * @return array{class: string, icon: string, label: string}
     */
    public static function statusBadgeData(?string $status): array
    {
        $map = [
            KriRules::GREEN  => ['bg-green-lt', 'ti-circle-check'],
            KriRules::ORANGE => ['bg-orange-lt', 'ti-alert-triangle'],
            KriRules::RED    => ['bg-red-lt', 'ti-alert-octagon'],
            KriRules::NONE   => ['bg-secondary-lt', 'ti-help'],
        ];
        $status = isset($map[$status]) ? (string) $status : KriRules::NONE;

        return ['class' => $map[$status][0], 'icon' => $map[$status][1], 'label' => self::getStatuses()[$status]];
    }

    public static function statusBadge(?string $status): string
    {
        $badge = self::statusBadgeData($status);

        return Badge::html($badge['class'], $badge['icon'], $badge['label']);
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(Session::getPluralNumber()),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
            'links' => self::canCreate() ? ['add' => self::getFormURL(false)] : [],
        ];
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    /**
     * Les valeurs d'une source automatique agrègent des données du périmètre du KRI : on ne les
     * montre qu'à qui voit ces données (droits natifs, accès à l'entité et à ses sous-entités).
     */
    public function canViewItem(): bool
    {
        return parent::canViewItem()
            && $this->canUseOwnSource();
    }

    public function canUpdateItem(): bool
    {
        return parent::canUpdateItem()
            && $this->canUseOwnSource();
    }

    public function canPurgeItem(): bool
    {
        return parent::canPurgeItem()
            && $this->canUseOwnSource();
    }

    /**
     * Source de ce KRI utilisable par la personne connectée (issue #1184 : avec sa recherche
     * enregistrée pour une source « recherche »).
     */
    private function canUseOwnSource(): bool
    {
        return self::canUseSource(
            (string) ($this->fields['source'] ?? ''),
            (int) ($this->fields['entities_id'] ?? 0),
            RiskIndicatorSavedSearch::savedSearchOf((int) ($this->fields['id'] ?? 0))
        );
    }

    /**
     * Même règle pour les listes (moteur de recherche de GLPI), le tableau de bord et la fiche d'un
     * risque : saisie manuelle, source globale dont la personne a les droits natifs, ou source
     * automatique qu'elle peut utiliser dans une entité dont elle voit tout le périmètre (même règle
     * que canUseSource(), issue #1273). S'ajoute au filtre d'entité habituel.
     *
     * @return array<int|string, mixed>
     */
    public static function getSystemSQLCriteria(?string $tablename = null): array
    {
        $prefix = ($tablename ?? self::getTable()) . '.';
        $open = [self::SOURCE_MANUAL];
        $bySource = [];
        // Issue #1263 : même règle que canUseSource(), mais les droits sont vérifiés une fois par
        // source et le périmètre une fois par entité (et non pour chaque couple source et entité :
        // 27 sources fois chaque entité active, à chaque requête du moteur de recherche).
        // Issue #1273 : une source globale exige aussi ses droits natifs (par exemple la lecture des
        // non-conformités ou des mesures), comme dans canUseSource() : sans eux, ni le nom ni la
        // dernière valeur du KRI ne s'affichent (moindre privilège). Les sources globales sans
        // droit propre (registre des risques) restent ouvertes à qui voit les registres sensibles.
        foreach (self::sourceDefinitions() as $source => $definition) {
            if (!self::hasSourceRights($source, $definition)) {
                continue;
            }
            if ($definition['global']) {
                $open[] = $source;
            } else {
                $bySource[] = $source;
            }
        }
        $or = [[$prefix . 'source' => $open]];
        if ($bySource !== []) {
            $entities = self::fullyVisibleEntities();
            if ($entities !== []) {
                $or[] = [$prefix . 'source' => $bySource, $prefix . 'entities_id' => $entities];
            }
        }
        // Issue #1184 : KRI d'une recherche enregistrée, un par un (recherche, types lus, périmètre).
        $savedSearchKris = RiskIndicatorSavedSearch::visibleKriIds();
        if ($savedSearchKris !== []) {
            $or[] = [$prefix . 'source' => RiskIndicatorSavedSearch::SOURCE, $prefix . 'id' => $savedSearchKris];
        }

        return [['OR' => $or]];
    }

    /**
     * La source automatique est-elle utilisable par la personne connectée pour cette entité ? Il
     * lui faut les droits natifs de lecture des données mesurées et l'accès à toute l'entité et ses
     * sous-entités, le périmètre que le KRI mesure. Une source globale (registre des risques) ne
     * demande que le droit des registres sensibles, déjà requis. Une recherche enregistrée (issue
     * #1184) se juge avec la recherche choisie : RiskIndicatorSavedSearch::canUse().
     */
    public static function canUseSource(string $source, int $entitiesId, int $savedSearchId = 0): bool
    {
        if ($source === self::SOURCE_MANUAL) {
            return true;
        }
        if ($source === RiskIndicatorSavedSearch::SOURCE) {
            return RiskIndicatorSavedSearch::canUse($savedSearchId, $entitiesId);
        }
        $definition = self::sourceDefinitions()[$source] ?? null;
        if ($definition === null || !self::hasSourceRights($source, $definition)) {
            return false;
        }

        return $definition['global'] || Session::haveAccessToAllOfEntities(self::perimeter($entitiesId));
    }

    /**
     * Droits natifs de lecture des données qu'une source automatique mesure (sans le périmètre).
     *
     * @param array{rights: array<string, int>} $definition
     */
    private static function hasSourceRights(string $source, array $definition): bool
    {
        foreach ($definition['rights'] as $right => $value) {
            if (!Session::haveRight($right, $value)) {
                return false;
            }
        }
        $fleet = ['critical_vulnerabilities', 'exploited_vulnerabilities'];

        return !in_array($source, $fleet, true) || ParkVulnerability::canView();
    }

    /**
     * Issue #1263 : entités actives dont la personne voit tout le périmètre (l'entité et toutes ses
     * sous-entités), calculées en une passe sur les entités actives.
     *
     * @return list<int>
     */
    private static function fullyVisibleEntities(): array
    {
        $active = array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? []));
        $isActive = array_fill_keys($active, true);
        $visible = [];
        foreach ($active as $entity) {
            $complete = true;
            foreach (self::perimeter($entity) as $son) {
                if (!isset($isActive[$son])) {
                    $complete = false;
                    break;
                }
            }
            if ($complete) {
                $visible[] = $entity;
            }
        }

        return $visible;
    }

    /**
     * Entité du KRI et ses sous-entités.
     *
     * @return list<int>
     */
    public static function perimeter(int $entitiesId): array
    {
        return array_values(array_map('intval', getSonsOf(Entity::getTable(), $entitiesId)));
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function prepareInput(array $input, bool $isNew)
    {
        // Champs calculés : jamais repris de la requête.
        unset(
            $input['last_value'],
            $input['last_value_date'],
            $input['status'],
            $input['tickets_id'],
            $input['alert_status']
        );
        // Un KRI ne change pas d'entité : ce serait contourner le contrôle fait sur son entité.
        if ($isNew) {
            $input['entities_id'] = (int) ($input['entities_id'] ?? Session::getActiveEntity());
        } else {
            unset($input['entities_id']);
        }

        $source = (string) ($input['source'] ?? ($this->fields['source'] ?? self::SOURCE_MANUAL));
        if (!array_key_exists($source, self::getSources())) {
            $source = self::SOURCE_MANUAL;
        }
        $input['source'] = $source;
        $entitiesId = (int) ($input['entities_id'] ?? ($this->fields['entities_id'] ?? 0));
        $sourceChanged = $isNew || $source !== ($this->fields['source'] ?? '')
            || $entitiesId !== (int) ($this->fields['entities_id'] ?? 0);
        // Issue #1184 : recherche enregistrée choisie (champ du formulaire, rangé hors de la table).
        $currentSearch = $isNew ? 0 : RiskIndicatorSavedSearch::savedSearchOf($this->getID());
        $savedSearchId = array_key_exists('savedsearches_id', $input)
            ? (int) $input['savedsearches_id'] : $currentSearch;
        unset($input['savedsearches_id'], $input['_savedsearches_id']);
        if ($source === RiskIndicatorSavedSearch::SOURCE) {
            $sourceChanged = $sourceChanged || $savedSearchId !== $currentSearch;
            if ($sourceChanged) {
                // La personne qui choisit la recherche devient celle qui mesure (post_addItem/post_updateItem).
                $input['_savedsearches_id'] = $savedSearchId;
            }
        }
        if ($sourceChanged && !self::canUseSource($source, $entitiesId, $savedSearchId)) {
            Session::addMessageAfterRedirect(
                $source === RiskIndicatorSavedSearch::SOURCE
                    ? __(
                        'You cannot use this saved search: choose one of your own searches or a public search, on a '
                            . 'type of item you can read in full in this entity and its sub-entities.',
                        'grcmanager'
                    )
                    : __(
                        'You cannot use this automatic source: it measures data you cannot read in this entity and '
                            . 'its sub-entities.',
                        'grcmanager'
                    ),
                false,
                ERROR
            );

            return false;
        }
        // Une recherche enregistrée garde l'unité et le sens choisis (un nombre peut être bon ou mauvais).
        $definition = self::sourceDefinitions()[$source] ?? null;
        if ($definition !== null) {
            $input['unit'] = $definition['unit'];
            $input['direction'] = $definition['direction'];
        }

        if (array_key_exists('direction', $input) && !KriRules::isDirection((string) $input['direction'])) {
            $input['direction'] = KriRules::HIGHER_IS_WORSE;
        }
        if (
            array_key_exists('category', $input)
            && !array_key_exists((string) $input['category'], Risk::getCategories())
        ) {
            $input['category'] = '';
        }
        if (array_key_exists('plugin_grcmanager_risks_id', $input)) {
            $riskId = (int) $input['plugin_grcmanager_risks_id'];
            $input['plugin_grcmanager_risks_id'] = $riskId > 0 && (new Risk())->can($riskId, READ) ? $riskId : 0;
        }
        // Un seuil illisible était effacé sans message : l'indicateur ne changeait alors plus de couleur.
        $input = NumberInput::clean($input, [
            'threshold_warning'  => __('Orange threshold', 'grcmanager'),
            'threshold_critical' => __('Red threshold', 'grcmanager'),
        ]);
        if ($input === false) {
            return false;
        }
        $direction = (string) ($input['direction'] ?? ($this->fields['direction'] ?? KriRules::HIGHER_IS_WORSE));
        $warning = array_key_exists('threshold_warning', $input)
            ? $input['threshold_warning'] : self::toNumber($this->fields['threshold_warning'] ?? null);
        $critical = array_key_exists('threshold_critical', $input)
            ? $input['threshold_critical'] : self::toNumber($this->fields['threshold_critical'] ?? null);
        if (!KriRules::areThresholdsValid($direction, $warning, $critical)) {
            Session::addMessageAfterRedirect(
                __(
                    'The red threshold must be beyond the orange threshold, in the direction of the indicator.',
                    'grcmanager'
                ),
                false,
                ERROR
            );

            return false;
        }
        if ($isNew && trim((string) ($input['name'] ?? '')) === '') {
            Session::addMessageAfterRedirect(__('The indicator needs a name.', 'grcmanager'), false, ERROR);

            return false;
        }

        return $input;
    }

    public function prepareInputForAdd($input)
    {
        return $this->prepareInput($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->prepareInput($input, false);
    }

    public function post_addItem()
    {
        $this->saveSavedSearchLink();
        parent::post_addItem();
    }

    /**
     * Issue #1184 : enregistre la recherche choisie et la personne qui mesure (celle qui l'a
     * choisie, droits vérifiés par prepareInput()), ou retire le lien d'une autre source.
     */
    private function saveSavedSearchLink(): void
    {
        if (($this->fields['source'] ?? '') !== RiskIndicatorSavedSearch::SOURCE) {
            RiskIndicatorSavedSearch::purge($this->getID());

            return;
        }
        if (isset($this->input['_savedsearches_id'])) {
            RiskIndicatorSavedSearch::save(
                $this->getID(),
                (int) $this->input['_savedsearches_id'],
                (int) Session::getLoginUserID()
            );
        }
    }

    public function post_updateItem($history = true)
    {
        $this->saveSavedSearchLink();
        // Seuils ou sens changés : le statut suit. Un KRI réactivé repasse par l'alerte.
        if (
            array_intersect(['threshold_warning', 'threshold_critical', 'direction', 'is_active'], $this->updates)
            !== []
        ) {
            $this->refresh();
        }
        parent::post_updateItem($history);
    }

    public function cleanDBonPurge()
    {
        (new RiskIndicatorValue())->deleteByCriteria(['plugin_grcmanager_riskindicators_id' => $this->getID()]);
        RiskIndicatorSavedSearch::purge($this->getID());
    }

    public static function toNumber(mixed $value): ?float
    {
        if ($value === null || $value === '' || $value === 'NULL') {
            return null;
        }
        $value = str_replace([' ', ','], ['', '.'], (string) $value);

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * Statut d'une valeur avec les seuils de ce KRI.
     */
    public function statusFor(?float $value): string
    {
        return KriRules::status(
            $value,
            (string) ($this->fields['direction'] ?? KriRules::HIGHER_IS_WORSE),
            self::toNumber($this->fields['threshold_warning'] ?? null),
            self::toNumber($this->fields['threshold_critical'] ?? null)
        );
    }

    /**
     * Enregistre un relevé puis met à jour la dernière valeur et le statut du KRI.
     */
    public function recordValue(float $value, string $date, string $comment = '', bool $automatic = false): bool
    {
        $id = (new RiskIndicatorValue())->add([
            'plugin_grcmanager_riskindicators_id' => $this->getID(),
            'value_date'   => $date,
            'value'        => $value,
            'status'       => $this->statusFor($value),
            'comment'      => $comment,
            'users_id'     => (int) Session::getLoginUserID(),
            'is_automatic' => $automatic ? 1 : 0,
        ]);
        if (!$id) {
            return false;
        }
        $this->refresh();
        if (!$automatic) {
            AuditLog::record('create', RiskIndicatorValue::class, (int) $id, 0, 'success', [
                'kri' => $this->getID(), 'value' => $value,
            ]);
        }

        return true;
    }

    /**
     * Recalcule dernière valeur et statut depuis l'historique, puis prévient si l'état d'alerte a
     * changé (KriAlert).
     */
    public function refresh(): void
    {
        $values = RiskIndicatorValue::getValues($this->getID());
        $last = $values === [] ? null : $values[array_key_last($values)];
        $value = $last === null ? null : (float) $last['value'];
        $this->getFromDB($this->getID());
        $previous = (string) ($this->fields['status'] ?? KriRules::NONE);
        $status = $this->statusFor($value);
        // Sans historique ni droit : écriture directe des champs calculés.
        global $DB;
        $DB->update(self::getTable(), [
            'last_value'      => $value,
            'last_value_date' => $last['value_date'] ?? null,
            'status'          => $status,
        ], ['id' => $this->getID()]);
        $this->fields['last_value'] = $value;
        $this->fields['last_value_date'] = $last['value_date'] ?? null;
        $this->fields['status'] = $status;
        KriAlert::check($this, $previous);
    }

    /**
     * Valeur actuelle d'une source automatique sur le périmètre de ce KRI, null si non mesurable.
     */
    public function computeSourceValue(): ?float
    {
        $source = (string) ($this->fields['source'] ?? self::SOURCE_MANUAL);
        $perimeter = self::perimeter((int) $this->fields['entities_id']);

        return match ($source) {
            'unencrypted_computers'     => ComplianceAudit::gapRate('encryption', $perimeter),
            'antivirus_gaps'            => ComplianceAudit::gapRate('antivirus', $perimeter),
            'unencrypted_laptops'       => ComplianceAudit::gapRate('laptop_encryption', $perimeter),
            'late_patch_critical_servers' => PatchCompliance::lateCriticalServers($perimeter),
            'config_high_failures'      => ConfigurationCompliance::highFailureRate($perimeter),
            'critical_assets_without_logging' => LogCoverage::criticalWithoutLogging($perimeter),
            'critical_vulnerabilities'  => (float) count(array_filter(
                ParkVulnerability::getVulnerabilityRows(
                    false,
                    ['glpi_items_softwareversions.entities_id' => $perimeter]
                ),
                static fn (array $row): bool => ($row['cvss'] !== null && $row['cvss'] >= self::CRITICAL_CVSS)
                    || strtoupper((string) $row['severity']) === 'CRITICAL'
            )),
            'risks_above_tolerance'     => (float) RiskAppetite::countAbove(true),
            'overdue_treatment_actions' => (float) DashboardCardService::overdueTreatmentActionsCount()['number'],
            'exploited_vulnerabilities' => (float) count(array_filter(
                ParkVulnerability::getVulnerabilityRows(
                    false,
                    ['glpi_items_softwareversions.entities_id' => $perimeter]
                ),
                static fn (array $row): bool => (bool) $row['is_kev']
            )),
            'overdue_corrective_actions' => (float) self::overdueCorrectiveActions($perimeter),
            'overdue_control_tests'     => self::asValue(self::overdueControlTests($perimeter)),
            'overdue_periodic_reviews'  => (float) self::overduePeriodicReviews($perimeter),
            'phishing_click_rate'       => PhishingCampaign::lastClickRate($perimeter),
            'ad_security_score'         => AdSecurityAudit::worstScore($perimeter),
            // Issue #1184 : droits de la personne qui mesure, sur le périmètre (RiskIndicatorSavedSearch).
            RiskIndicatorSavedSearch::SOURCE => RiskIndicatorSavedSearch::measure($this),
            default                    => self::featureSourceValue($source, $perimeter),
        };
    }

    /**
     * Valeur d'une source d'une fonctionnalité (src/Feature/), null si la source est inconnue.
     *
     * @param list<int> $perimeter
     */
    private static function featureSourceValue(string $source, array $perimeter): ?float
    {
        $definition = FeatureRegistry::riskIndicatorSources()[$source] ?? null;

        return $definition === null ? null : ($definition['compute'])($perimeter);
    }

    /**
     * Revues périodiques en retard dans le périmètre du KRI (sans dépendre de la session : la tâche
     * planifiée relève sans utilisateur connecté).
     *
     * @param list<int> $perimeter
     */
    private static function overduePeriodicReviews(array $perimeter): int
    {
        global $DB;

        $today = date('Y-m-d');
        $count = 0;
        $table = PeriodicReview::getTable();
        foreach ($DB->request(['FROM' => $table, 'WHERE' => ['entities_id' => $perimeter]]) as $row) {
            $review = new PeriodicReview();
            $review->getFromResultSet($row);
            if ($review->isOverdue($today)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Issue #1585 : actions correctives en retard (non-conformités ni closes ni vérifiées, échéance
     * passée) dans le périmètre du KRI, sans dépendre de la session : la tâche planifiée relève
     * sans utilisateur connecté, et la valeur ne couvre plus les entités hors du périmètre.
     *
     * @param list<int> $perimeter
     */
    public static function overdueCorrectiveActions(array $perimeter): int
    {
        global $DB;

        if ($perimeter === []) {
            return 0;
        }

        return (int) $DB->request([
            'COUNT' => 'c',
            'FROM'  => Nonconformity::getTable(),
            'WHERE' => [
                'entities_id' => $perimeter,
                'status'      => ['NOT IN', ['closed', 'verified']],
                'due_date'    => ['<', date('Y-m-d')],
            ],
        ])->current()['c'];
    }

    /**
     * Tests d'efficacité en retard des mesures applicables des SoA qui s'appliquent au périmètre du
     * KRI (suite de l'issue #1585), avec la règle de retard de la carte du tableau de bord, mais sans
     * dépendre de la session : ni de ses entités ni de ses normes (la tâche planifiée relève sans
     * utilisateur). Issue #1607 : une entité du périmètre sans SoA propre suit la SoA de sa mère la
     * plus proche qui en tient une (soaEntity()), comme l'évaluation héritée ; de cette SoA héritée,
     * seules les mesures récursives comptent, car seules elles sont visibles depuis le périmètre.
     * Null (pas de donnée) quand aucune mesure applicable de ces SoA n'est visible : jamais de 0
     * rassurant sans SoA.
     *
     * @param list<int> $perimeter
     */
    public static function overdueControlTests(array $perimeter): ?int
    {
        [$own, $inherited] = self::controlTestSoaEntities($perimeter);
        $applicable = ['applicability' => ['yes', 'partial']];
        $visible = ($own === [] ? 0 : countElementsInTable(Control::getTable(), $applicable + [
            'entities_id' => $own,
        ])) + ($inherited === [] ? 0 : countElementsInTable(Control::getTable(), $applicable + [
            'entities_id'  => $inherited,
            'is_recursive' => 1,
        ]));
        if ($visible === 0) {
            return null;
        }
        $today = date('Y-m-d');
        $count = 0;
        $schedule = array_merge(ControlTest::scheduleIn($own), ControlTest::scheduleIn($inherited, true));
        foreach ($schedule as $entry) {
            if (ControlTestRules::dueStatus($entry['next'], $today) === ControlTestRules::DUE_OVERDUE) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * SoA qui s'appliquent aux entités du périmètre (issue #1607) : celles tenues dans le périmètre,
     * puis celles héritées d'une entité mère hors du périmètre.
     *
     * @param list<int> $perimeter
     * @return array{0: list<int>, 1: list<int>}
     */
    private static function controlTestSoaEntities(array $perimeter): array
    {
        $own = [];
        $inherited = [];
        foreach ($perimeter as $entityId) {
            $soa = EntityPerimeter::soaEntity((int) $entityId);
            if (in_array($soa, $perimeter, true)) {
                $own[$soa] = $soa;
            } else {
                $inherited[$soa] = $soa;
            }
        }

        return [array_values($own), array_values($inherited)];
    }

    private static function asValue(?int $value): ?float
    {
        return $value === null ? null : (float) $value;
    }

    /**
     * Relève maintenant la valeur d'une source automatique. Un seul relevé automatique par jour :
     * un second relevé du même jour remplace le premier.
     */
    public function measure(): bool
    {
        if (($this->fields['source'] ?? self::SOURCE_MANUAL) === self::SOURCE_MANUAL) {
            return false;
        }
        $value = $this->computeSourceValue();
        if ($value === null) {
            return false;
        }
        $today = date('Y-m-d');
        (new RiskIndicatorValue())->deleteByCriteria([
            'plugin_grcmanager_riskindicators_id' => $this->getID(),
            'value_date'   => $today,
            'is_automatic' => 1,
        ]);

        return $this->recordValue($value, $today, '', true);
    }

    /** @param string $name */
    public static function cronInfo($name): array
    {
        return ['description' => __('Measure automatic risk indicators (KRI)', 'grcmanager')];
    }

    /**
     * Tâche planifiée quotidienne : relève les KRI actifs à source automatique.
     */
    public static function cronRiskindicatormeasure(CronTask $task): int
    {
        global $DB;

        $done = 0;
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['is_active' => 1, 'NOT' => ['source' => self::SOURCE_MANUAL]],
            ]) as $row
        ) {
            // Issue #2042 : ligne déjà lue en entier.
            if (LinkedItems::fromRow(self::class, $row)->measure()) {
                $done++;
            }
        }
        $task->addVolume($done);

        return $done > 0 ? 1 : 0;
    }

    /**
     * Ticket encore ouvert créé depuis ce KRI, s'il existe.
     */
    public function openTicket(): ?Ticket
    {
        $ticket = new Ticket();
        $ticketsId = (int) ($this->fields['tickets_id'] ?? 0);
        if (
            $ticketsId > 0
            && $ticket->getFromDB($ticketsId)
            && empty($ticket->fields['is_deleted'])
            && !in_array(
                (int) $ticket->fields['status'],
                array_merge(Ticket::getSolvedStatusArray(), Ticket::getClosedStatusArray()),
                true
            )
        ) {
            return $ticket;
        }

        return null;
    }

    /**
     * Ticket proposé pour un KRI au rouge : dans l'entité du KRI, attribué au groupe RSSI, rangé
     * dans la catégorie « Sécurité SI » de Configuration GLPI Auto si elle existe. Un ticket encore
     * ouvert est réutilisé.
     *
     * @return int id du ticket, 0 si rien à faire ou refusé
     */
    public function createTicket(): int
    {
        return SourceLock::run(self::getTable(), (int) $this->getID(), function (): int {
            $this->getFromDB((int) $this->getID());

            return $this->createTicketLocked();
        }) ?? 0;
    }

    /**
     * Corps de createTicket(), exécuté sous le verrou de l'élément source.
     *
     * @return int id du ticket, 0 si rien à faire ou refusé
     */
    private function createTicketLocked(): int
    {
        global $DB;

        if (
            !$this->can($this->getID(), UPDATE)
            || !Session::haveRight(Ticket::$rightname, CREATE)
            || ($this->fields['status'] ?? '') !== KriRules::RED
        ) {
            return 0;
        }
        $existing = $this->openTicket();
        if ($existing !== null) {
            return $existing->getID();
        }
        $entitiesId = (int) $this->fields['entities_id'];
        $input = [
            'name'        => sprintf(__('Risk indicator in the red: %s', 'grcmanager'), $this->fields['name']),
            'content'     => TemplateRenderer::getInstance()->render('@grcmanager/ticket/risk_indicator.html.twig', [
                'name'      => (string) $this->fields['name'],
                'value'     => $this->fields['last_value'],
                'unit'      => (string) $this->fields['unit'],
                'date'      => (string) $this->fields['last_value_date'],
                'warning'   => $this->fields['threshold_warning'],
                'critical'  => $this->fields['threshold_critical'],
                'direction' => self::getDirections()[$this->fields['direction']] ?? '',
                'url'       => self::getFormURLWithID($this->getID()),
            ]),
            'type'        => Ticket::DEMAND_TYPE,
            'entities_id' => $entitiesId,
        ];
        $category = SecurityCategoryLink::forRequest($entitiesId);
        if ($category > 0) {
            $input['itilcategories_id'] = $category;
        }
        $group = AuditTeam::getCisoGroupId();
        if ($group > 0) {
            $input['_groups_id_assign'] = $group;
        }
        $ticketsId = (int) (new Ticket())->add($input);
        if ($ticketsId <= 0) {
            return 0;
        }
        // Une règle métier (celles de SLA de Configuration GLPI Auto, par exemple) peut remplacer le
        // groupe demandé : le RSSI doit recevoir le ticket, en plus du groupe de la règle.
        if ($group > 0) {
            $assignment = ['tickets_id' => $ticketsId, 'groups_id' => $group, 'type' => CommonITILActor::ASSIGN];
            if (countElementsInTable('glpi_groups_tickets', $assignment) === 0) {
                (new Group_Ticket())->add($assignment);
            }
        }
        $DB->update(self::getTable(), ['tickets_id' => $ticketsId], ['id' => $this->getID()]);
        $this->fields['tickets_id'] = $ticketsId;
        AuditLog::record('ticket_create', Ticket::class, $ticketsId, 0, 'success', [
            'itemtype' => self::class, 'items_id' => $this->getID(),
        ]);

        return $ticketsId;
    }

    public function rawSearchOptions()
    {
        $tab = [['id' => 'common', 'name' => self::getTypeName(1)]];
        $table = $this->getTable();
        $tab[] = [
            'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Name'),
            'datatype' => 'itemlink', 'itemtype' => self::class,
        ];
        $tab[] = [
            'id' => 2, 'table' => $table, 'field' => 'status',
            'name' => __('Status', 'grcmanager'), 'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 3, 'table' => $table, 'field' => 'last_value',
            'name' => __('Last value', 'grcmanager'), 'datatype' => 'decimal',
        ];
        $tab[] = [
            'id' => 4, 'table' => $table, 'field' => 'last_value_date',
            'name' => __('Last measured on', 'grcmanager'), 'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 5, 'table' => $table, 'field' => 'threshold_warning',
            'name' => __('Orange threshold', 'grcmanager'), 'datatype' => 'decimal',
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'threshold_critical',
            'name' => __('Red threshold', 'grcmanager'), 'datatype' => 'decimal',
        ];
        $tab[] = [
            'id' => 7, 'table' => $table, 'field' => 'source',
            'name' => __('Source', 'grcmanager'), 'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 8, 'table' => $table, 'field' => 'category',
            'name' => __('Category', 'grcmanager'), 'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 9, 'table' => 'glpi_users', 'field' => 'name', 'name' => _x('owner', 'Owner', 'grcmanager'),
            'datatype' => 'dropdown', 'right' => 'all',
        ];
        $tab[] = [
            'id' => 10, 'table' => $table, 'field' => 'id', 'name' => __('ID'),
            'datatype' => 'itemlink', 'itemtype' => self::class,
        ];
        $tab[] = [
            'id' => 11, 'table' => $table, 'field' => 'unit',
            'name' => __('Unit', 'grcmanager'), 'datatype' => 'string',
        ];
        $tab[] = [
            'id' => 12, 'table' => $table, 'field' => 'is_active',
            'name' => __('Active'), 'datatype' => 'bool',
        ];
        $tab[] = [
            'id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => Entity::getTypeName(1),
            'datatype' => 'dropdown',
        ];

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        $value = $values[$field] ?? null;

        return match ($field) {
            'status'   => self::statusBadge((string) $value),
            'source'   => htmlescape(self::getSources()[$value] ?? (string) $value),
            'category' => htmlescape(Risk::getCategories()[$value] ?? ''),
            default    => parent::getSpecificValueToDisplay($field, $values, $options),
        };
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        $options['display'] = false;
        $options['value'] = $values[$field] ?? '';

        return match ($field) {
            'status'   => Dropdown::showFromArray($name, self::getStatuses(), $options),
            'source'   => Dropdown::showFromArray($name, self::getSources(), $options),
            'category' => Dropdown::showFromArray($name, Risk::getCategories(), $options),
            default    => parent::getSpecificValueToSelect($field, $name, $values, $options),
        };
    }

    public function showForm($ID, array $options = []): bool
    {
        global $DB, $CFG_GLPI;

        $this->initForm($ID, $options);
        $isNew = $this->isNewID($ID);
        $risks = [0 => Dropdown::EMPTY_VALUE];
        // Issue #536 : risques des entités de la session.
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title'],
                'FROM'   => Risk::getTable(),
                'WHERE'  => EntityPerimeter::criteria(Risk::getTable()),
                'ORDER'  => 'title',
            ]) as $row
        ) {
            $risks[(int) $row['id']] = (string) $row['title'];
        }
        TemplateRenderer::getInstance()->display('@grcmanager/risk_indicator_form.html.twig', [
            'item'       => $this,
            'params'     => $options,
            'is_new'     => $isNew,
            'sources'    => self::getSources(),
            'directions' => self::getDirections(),
            'categories' => ['' => Dropdown::EMPTY_VALUE] + Risk::getCategories(),
            'risks'      => $risks,
            'status'     => $isNew ? null : self::statusBadgeData((string) $this->fields['status']),
        ] + $this->savedSearchFormData($isNew));

        if (!$isNew) {
            $values = RiskIndicatorValue::getValues((int) $ID);
            $trend = KriRules::trend(array_map(static fn (array $row): float => (float) $row['value'], $values));
            $canUpdate = $this->can((int) $ID, UPDATE);
            $ticket = $this->openTicket();
            $rows = [];
            foreach (array_reverse($values) as $row) {
                $rows[] = $row + ['status_badge' => self::statusBadgeData((string) $row['status'])];
            }
            TemplateRenderer::getInstance()->display('@grcmanager/risk_indicator_values.html.twig', [
                'kri_id'       => (int) $ID,
                'action'       => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/riskindicatorvalue.form.php',
                'can_edit'     => $canUpdate,
                'can_purge'    => $canUpdate && Session::haveRight(self::$rightname, PURGE),
                'automatic'    => ($this->fields['source'] ?? self::SOURCE_MANUAL) !== self::SOURCE_MANUAL,
                'unit'         => (string) $this->fields['unit'],
                'today'        => date('Y-m-d'),
                'values'       => $rows,
                'trend'        => $trend,
                'worsening'    => KriRules::isWorsening($trend, (string) $this->fields['direction']),
                'is_red'       => ($this->fields['status'] ?? '') === KriRules::RED,
                'can_ticket'   => $canUpdate && Session::haveRight(Ticket::$rightname, CREATE),
                'ticket_url'   => $ticket === null ? '' : Ticket::getFormURLWithID($ticket->getID()),
                'ticket_id'    => $ticket === null ? 0 : $ticket->getID(),
                'chart'        => $this->trendChart($values),
            ]);
        }

        return true;
    }

    /**
     * Issue #1184 : champ « Recherche enregistrée » de la fiche. La recherche actuelle reste dans la
     * liste même si elle n'est plus proposée (la changer ne serait alors plus permis).
     *
     * @return array{saved_searches: array<int, string>, saved_search_id: int, saved_search_measurer: string}
     */
    private function savedSearchFormData(bool $isNew): array
    {
        $link = $isNew ? null : RiskIndicatorSavedSearch::linkOf($this->getID());
        $current = (int) ($link['savedsearches_id'] ?? 0);
        $choices = [0 => Dropdown::EMPTY_VALUE] + RiskIndicatorSavedSearch::choices();
        if ($current > 0 && !isset($choices[$current])) {
            $choices[$current] = RiskIndicatorSavedSearch::label($current);
        }

        return [
            'saved_searches'        => $choices,
            'saved_search_id'       => $current,
            'saved_search_measurer' => ($link['users_id'] ?? 0) > 0 ? getUserName((int) $link['users_id']) : '',
        ];
    }

    /** Nombre de relevés au plus dans la courbe de tendance de la fiche. */
    public const TREND_POINTS = 180;

    /**
     * Courbe de tendance de la fiche : derniers relevés et seuils.
     *
     * @param list<array<string, mixed>> $values relevés chronologiques
     * @return array{points: list<array{date: string, value: float}>, warning: ?float, critical: ?float,
     *     labels: array<string, string>}
     */
    public function trendChart(array $values): array
    {
        $points = [];
        foreach (array_slice($values, -self::TREND_POINTS) as $row) {
            $points[] = ['date' => (string) Html::convDate($row['value_date']), 'value' => (float) $row['value']];
        }

        return [
            'points'   => $points,
            'warning'  => self::toNumber($this->fields['threshold_warning'] ?? null),
            'critical' => self::toNumber($this->fields['threshold_critical'] ?? null),
            'labels'   => [
                'value'    => __('Value', 'grcmanager'),
                'warning'  => __('Orange threshold', 'grcmanager'),
                'critical' => __('Red threshold', 'grcmanager'),
            ],
        ];
    }

    /**
     * Valeurs des KRI visibles (actifs, entités de l'utilisateur, même règle de source que la
     * liste), regroupées par KRI, pour la carte de tendance.
     *
     * @return array<int, list<array{date: string, status: string}>>
     */
    public static function visibleValuesByKri(): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => self::getTable(),
                'WHERE'  => ['is_active' => 1]
                    + getEntitiesRestrictCriteria(self::getTable()) + self::getSystemSQLCriteria(),
            ]) as $row
        ) {
            $ids[] = (int) $row['id'];
        }
        if ($ids === []) {
            return [];
        }
        $byKri = [];
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_riskindicators_id', 'value_date', 'status'],
                'FROM'   => RiskIndicatorValue::getTable(),
                'WHERE'  => ['plugin_grcmanager_riskindicators_id' => $ids],
                'ORDER'  => ['value_date ASC', 'id ASC'],
            ]) as $row
        ) {
            $byKri[(int) $row['plugin_grcmanager_riskindicators_id']][] = [
                'date'   => (string) $row['value_date'],
                'status' => (string) $row['status'],
            ];
        }

        return $byKri;
    }

    /**
     * Fiche d'un risque : ses KRI visibles (entités de l'utilisateur).
     *
     * @return list<array<string, mixed>>
     */
    public static function forRisk(int $risksId): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['plugin_grcmanager_risks_id' => $risksId]
                    + getEntitiesRestrictCriteria(self::getTable()) + self::getSystemSQLCriteria(),
                'ORDER' => 'name',
            ]) as $row
        ) {
            $rows[] = [
                'name'        => (string) $row['name'],
                'url'         => self::getFormURLWithID((int) $row['id']),
                'value'       => $row['last_value'],
                'unit'        => (string) $row['unit'],
                'status_badge' => self::statusBadgeData((string) $row['status']),
            ];
        }

        return $rows;
    }

    /**
     * Nombre de KRI actifs par statut, dans les entités de l'utilisateur.
     *
     * @return array<string, int>
     */
    public static function countByStatus(): array
    {
        global $DB;

        $counts = array_fill_keys(KriRules::STATUSES, 0);
        foreach (
            $DB->request([
                'SELECT'  => ['status', 'COUNT' => 'id AS c'],
                'FROM'    => self::getTable(),
                'WHERE'   => ['is_active' => 1]
                    + getEntitiesRestrictCriteria(self::getTable()) + self::getSystemSQLCriteria(),
                'GROUPBY' => 'status',
            ]) as $row
        ) {
            if (isset($counts[$row['status']])) {
                $counts[$row['status']] = (int) $row['c'];
            }
        }

        return $counts;
    }
}
