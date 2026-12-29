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

use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\Iso27035RequirementBase;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\Iso27035Tables;
use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Incident\Iso27035Catalog as Catalog;
use GlpiPlugin\Grcmanager\Services\Incident\Iso27035Rules as Rules;
use GlpiPlugin\Grcmanager\Services\Itsm\Iso20000EvidenceRules;
use GlpiPlugin\Grcmanager\Services\Itsm\Iso27035IncidentEvidence;
use GlpiPlugin\Grcmanager\Traits\NationalCodeRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalRegisterTrait;
use Html;
use PluginGrcmanagerSecurityIncident;
use Session;

/**
 * Issue #1877 : registre ISO/IEC 27035, la maturité du processus de gestion des incidents. Une fiche
 * par point du catalogue pour chaque entité suivie : applicabilité justifiée, état, responsable,
 * échéance, notes et documents.
 *
 * Ce n'est pas un second registre d'incidents : les incidents restent dans leur module, et les
 * indicateurs (Iso27035IncidentEvidence) y sont lus. Ils aident à choisir un état, sans le changer.
 *
 * Même mécanique que les registres tenus par entité (NationalRegisterTrait) : une sous-entité non
 * suivie dépend du registre de son parent, et ne plus suivre une entité ne supprime rien.
 */
class Iso27035Requirement extends Iso27035RequirementBase
{
    use NationalRegisterTrait;
    use NationalCodeRegisterTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    public const ENTITIES_TABLE = Iso27035Tables::ENTITIES;

    private const PAGE = '/plugins/grcmanager/front/iso27035requirement';

    public static function getTable($classname = null)
    {
        return Iso27035Tables::REQUIREMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('ISO/IEC 27035 point', 'ISO/IEC 27035 points', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-urgent';
    }

    public static function getSearchURL($full = true)
    {
        return self::pageUrl('.php', $full);
    }

    public static function getFormURL($full = true)
    {
        return self::pageUrl('.form.php', $full);
    }

    /** Adresse d'une page du registre : $suffix « .php », « .form.php » ou « .export.php ». */
    public static function pageUrl(string $suffix, bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . self::PAGE . $suffix;
    }

    public static function configUrl(): string
    {
        return ConfigTabs::anchorUrl(Rules::CONFIG_ANCHOR);
    }

    /** Onglet de « Incidents de sécurité » (Iso27035Feature), absent tant que le référentiel est désactivé. */
    public static function getMenuContent()
    {
        if (!self::isFrameworkEnabled() || !self::canView()) {
            return false;
        }

        return ['title' => 'ISO/IEC 27035', 'page' => self::getSearchURL(false), 'icon' => self::getIcon()];
    }

    public static function getNameField()
    {
        return 'code';
    }

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::ISO27035);
    }

    public static function canView(): bool
    {
        return self::isFrameworkEnabled() && (bool) parent::canView();
    }

    public static function canUpdate(): bool
    {
        return self::isFrameworkEnabled() && (bool) parent::canUpdate();
    }

    /** Catalogue fixe : ni création, ni suppression depuis l'interface. */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(): bool
    {
        return false;
    }

    public static function canPurge(): bool
    {
        return false;
    }

    /** @return array<string, string> phase => libellé écrit par ce projet */
    public static function phaseLabels(): array
    {
        return [
            'plan'    => __('Get ready', 'grcmanager'),
            'detect'  => __('Spot and report', 'grcmanager'),
            'assess'  => __('Qualify', 'grcmanager'),
            'respond' => __('Handle', 'grcmanager'),
            'learn'   => __('Draw lessons', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------
    // Registre et saisie : NationalRegisterTrait, NationalCodeRegisterTrait
    // ------------------------------------------------------------------

    protected static function registerRules(): string
    {
        return Rules::class;
    }

    protected static function missingRegisterCodes(array $existing): array
    {
        return Rules::missingCodes($existing);
    }

    protected static function justificationRequiredMessage(): string
    {
        return __('Explain why the point does not fully apply to you.', 'grcmanager');
    }

    /** Registre de l'entité active, ou premier accessible ; null sans droit ni registre. */
    private static function currentRegister(): ?int
    {
        return self::canView() ? self::selectedRegister(self::availableRegisters(), null) : null;
    }

    /**
     * Fiches affichables d'un registre.
     *
     * @return list<array<string, mixed>>
     */
    private static function lines(int $entityId): array
    {
        $today = date('Y-m-d');
        $applicabilities = Control::getApplicabilities();
        $statuses = Control::getImplementationStatuses();
        $lines = [];
        foreach (self::registerRows($entityId) as $row) {
            $code = (string) $row['code'];
            $applicability = AcnRules::normalizeApplicability($row['applicability']);
            $status = AcnRules::normalizeStatus($row['implementation_status']);
            $lines[] = [
                'url'                 => self::getFormURLWithID((int) $row['id']),
                'reference'           => Catalog::reference($code),
                'title'               => Catalog::title($code),
                'phase'               => Catalog::phaseOf($code),
                'applicable'          => AcnRules::isApplicable($row),
                'applicability'       => $applicability,
                'applicability_label' => $applicabilities[$applicability],
                'status'              => $status,
                'status_label'        => $statuses[$status],
                'owner'               => (int) $row['users_id'] > 0 ? (string) getUserName((int) $row['users_id']) : '',
                'overdue'             => AcnRules::isOverdue($row, $today),
                'row'                 => $row,
            ];
        }

        return $lines;
    }

    /**
     * Synthèse du registre, générale et par phase, avec les lignes.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(int $entityId): array
    {
        $today = date('Y-m-d');
        $lines = self::lines($entityId);
        $phases = [];
        foreach (self::phaseLabels() as $phase => $label) {
            $own = array_values(array_filter($lines, static fn (array $line): bool => $line['phase'] === $phase));
            $phases[] = [
                'key'     => $phase,
                'name'    => $label,
                'summary' => Rules::summary(array_column($own, 'row'), $today),
                'lines'   => $own,
            ];
        }

        return [
            'entity'  => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'summary' => Rules::summary(array_column($lines, 'row'), $today),
            'phases'  => $phases,
        ];
    }

    /**
     * Carte du tableau de bord : taux de mise en œuvre du registre de l'entité active. Aucune donnée
     * sans droit ou référentiel désactivé.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function dashboardCard(array $params = []): array
    {
        $entityId = self::currentRegister();
        $rate = $entityId === null
            ? null
            : Rules::summary(self::registerRows($entityId), date('Y-m-d'))['rate'];

        return [
            'number' => (int) round($rate ?? 0),
            'label'  => $params['label'] ?? '',
            'icon'   => self::getIcon(),
        ] + ($entityId === null ? [] : ['url' => self::getSearchURL()]);
    }

    /**
     * Cadre de la fiche d'une mesure de l'Annexe A : points reliés et leur état. Null sans droit, sans
     * registre ou sans point relié.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $annexACode): ?array
    {
        $codes = Catalog::codesCiting('annex_a', $annexACode);
        $entityId = $codes === [] ? null : self::currentRegister();
        if ($entityId === null) {
            return null;
        }

        return [
            'url'   => self::getSearchURL(),
            'lines' => array_values(array_filter(
                self::lines($entityId),
                static fn (array $line): bool => in_array((string) $line['row']['code'], $codes, true)
            )),
        ];
    }

    /**
     * Mesures de l'évaluation par référentiel, avec leur état de preuve. Null sans droit ni registre.
     *
     * @param callable(int): string $evidenceOf état de preuve d'une fiche
     * @return list<array<string, mixed>>|null
     */
    public static function assessmentMeasures(callable $evidenceOf): ?array
    {
        $entityId = self::currentRegister();
        if ($entityId === null) {
            return null;
        }

        return array_map(static fn (array $line): array => [
            'code'                  => $line['reference'],
            'id'                    => (int) $line['row']['id'],
            'implementation_status' => $line['status'],
            'evidence'              => $evidenceOf((int) $line['row']['id']),
        ] + $line, self::lines($entityId));
    }

    /**
     * Carte de la page Référentiels : points par phase et accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $phases = [];
        foreach (self::phaseLabels() as $phase => $label) {
            $phases[$phase] = ['name' => $label, 'points' => []];
        }
        foreach (Catalog::codes() as $code) {
            $phases[Catalog::phaseOf($code)]['points'][] = [
                'reference' => Catalog::reference($code),
                'title'     => Catalog::title($code),
                'annex_a'   => Catalog::listOf($code, 'annex_a'),
            ];
        }

        return [
            'phases'        => $phases,
            'register_url'  => self::getSearchURL(),
            'has_register'  => self::availableRegisters() !== [],
            'config_url'    => self::configUrl(),
            'can_configure' => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE),
            'sources'       => Catalog::SOURCE_URLS,
        ];
    }

    /**
     * Export CSV, en-tête compris : déclaration d'applicabilité et état de chaque point.
     *
     * @return list<list<string>>
     */
    public static function csvRows(int $entityId): array
    {
        $phases = self::phaseLabels();
        $rows = [[
            __('Reference', 'grcmanager'), __('Phase', 'grcmanager'), __('Summary', 'grcmanager'),
            __('Applicability', 'grcmanager'), __('Justification', 'grcmanager'),
            __('Implementation status', 'grcmanager'), __('Owner', 'grcmanager'), __('Due date', 'grcmanager'),
            __('Notes', 'grcmanager'), 'ISO/IEC 27001', 'NIS2', 'DORA', 'NIST CSF 2.0',
        ]];
        foreach (self::lines($entityId) as $line) {
            $row = $line['row'];
            $code = (string) $row['code'];
            $rows[] = array_merge(
                [$line['reference'], $phases[$line['phase']], $line['title'], $line['applicability_label']],
                [(string) $row['justification'], $line['status_label'], $line['owner']],
                [(string) $row['due_date'], (string) $row['comment']],
                array_map(
                    static fn (string $name): string => implode(', ', Catalog::listOf($code, $name)),
                    ['annex_a', ...Catalog::RELATED]
                )
            );
        }

        return $rows;
    }

    /** Rapport PDF (HTML pour PdfRenderer) : déclaration d'applicabilité et indicateurs sur un an. */
    public static function reportHtml(int $entityId): string
    {
        $dashboard = self::dashboard($entityId);

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/iso27035_report.html.twig', $dashboard + [
            'report_title'       => __('ISO/IEC 27035: statement of applicability', 'grcmanager'),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'perimeter'          => $dashboard['entity'],
            'indicators'         => Iso27035IncidentEvidence::compute(12),
            'period'             => 12,
            'sources'            => Catalog::SOURCE_URLS,
        ]);
    }

    /**
     * Écrans du plugin qui aident à tenir un point, limités à ceux que la personne peut ouvrir.
     *
     * @return list<array{label: string, url: string}>
     */
    private static function moduleLinks(string $code): array
    {
        $classes = [
            'incidents'       => PluginGrcmanagerSecurityIncident::class,
            'playbooks'       => Playbook::class,
            'exercises'       => CrisisExercise::class,
            'contacts'        => OfficialContact::class,
            'policies'        => Policy::class,
            'trainings'       => Training::class,
            'nonconformities' => Nonconformity::class,
            'risks'           => Risk::class,
            'reviews'         => ManagementReview::class,
        ];
        $links = [];
        foreach (Catalog::listOf($code, 'modules') as $module) {
            $class = $classes[$module];
            if ((bool) $class::canView()) {
                $links[] = [
                    'label' => $class::getTypeName(Session::getPluralNumber()),
                    'url'   => $module === 'contacts' ? OfficialContact::getRegisterURL() : $class::getSearchURL(),
                ];
            }
        }

        return $links;
    }

    /**
     * Références proches d'un point (indicatif) : Annexe A avec un lien vers la mesure de l'entité,
     * puis NIS2, DORA et NIST CSF, pour les référentiels actifs.
     *
     * @return list<array{label: string, url: string}>
     */
    private static function relatedReferences(string $code, int $entityId): array
    {
        $references = [];
        if (FrameworkConfig::isEnabled(FrameworkSelection::ISO27001) && (bool) Control::canView()) {
            $controls = EntityPerimeter::controlIdsByCode($entityId);
            foreach (Catalog::listOf($code, 'annex_a') as $control) {
                $references[] = [
                    'label' => $control . ' ' . Control::getControlTitle($control),
                    'url'   => isset($controls[$control]) ? Control::getFormURLWithID($controls[$control]) : '',
                ];
            }
        }
        foreach (Catalog::RELATED as $framework) {
            $codes = Catalog::listOf($code, $framework);
            if ($codes !== [] && FrameworkConfig::isEnabled($framework)) {
                $references[] = [
                    'label' => FrameworkSelection::FRAMEWORKS[$framework] . ' : ' . implode(', ', $codes),
                    'url'   => '',
                ];
            }
        }

        return $references;
    }

    protected static function codeSearchLabel(): string
    {
        return __('Reference', 'grcmanager');
    }

    public function rawSearchOptions()
    {
        $tab = [['id' => 'common', 'name' => self::getTypeName(1)]];
        $columns = [
            1 => ['code', self::codeSearchLabel(), 'itemlink'],
            2 => ['id', __('ID'), 'number'],
            5 => ['due_date', __('Due date', 'grcmanager'), 'date'],
            6 => ['comment', __('Notes', 'grcmanager'), 'text'],
            7 => ['date_mod', __('Last update', 'grcmanager'), 'datetime'],
        ];
        foreach ($columns as $id => [$field, $name, $datatype]) {
            $tab[] = [
                'id' => $id, 'table' => self::getTable(), 'field' => $field, 'name' => $name,
                'datatype' => $datatype, 'massiveaction' => $id === 5 || $id === 6,
            ];
        }
        $tab[] = [
            'id' => 4, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
            'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
        ];
        $tab[] = [
            'id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => Entity::getTypeName(1),
            'datatype' => 'dropdown', 'massiveaction' => false,
        ];

        return $tab;
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);

        $code = (string) ($this->fields['code'] ?? '');
        $entityId = (int) ($this->fields['entities_id'] ?? 0);
        $keys = Catalog::listOf($code, 'evidence');
        $indicators = $keys === [] ? [] : array_values(array_filter(
            Iso27035IncidentEvidence::compute(Iso20000EvidenceRules::DEFAULT_PERIOD),
            static fn (array $row): bool => in_array($row['key'], $keys, true)
        ));

        TemplateRenderer::getInstance()->display('@grcmanager/iso27035_requirement_form.html.twig', [
            'item'            => $this,
            'params'          => $options + ['candel' => false],
            'reference'       => Catalog::reference($code),
            'title'           => Catalog::title($code),
            'phase'           => self::phaseLabels()[Catalog::phaseOf($code)] ?? '',
            'applicabilities' => Control::getApplicabilities(),
            'statuses'        => Control::getImplementationStatuses(),
            'indicators'      => $indicators,
            'period'          => Iso20000EvidenceRules::DEFAULT_PERIOD,
            'modules'         => self::moduleLinks($code),
            'related'         => self::relatedReferences($code, $entityId),
            'register_url'    => self::getSearchURL() . '?entities_id=' . $entityId,
            'sources'         => Catalog::SOURCE_URLS,
        ]);

        return true;
    }
}
