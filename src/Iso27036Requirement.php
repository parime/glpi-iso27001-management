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

use CommonGLPI;
use Contract;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\Iso27036RequirementBase;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Iso27036Tables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Risk\Iso27036Catalog as Catalog;
use GlpiPlugin\Grcmanager\Services\Risk\Iso27036Rules as Rules;
use GlpiPlugin\Grcmanager\Traits\NationalCodeRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalRegisterTrait;
use Session;

/**
 * Issue #1876 : fiche d'un point ISO/IEC 27036-2 dans le registre d'une entité : applicabilité
 * justifiée, état, responsable, échéance, notes et documents. La lecture du registre (synthèse,
 * exports, preuve des mesures) est dans Iso27036Register ; les étapes de chaque fournisseur dans
 * Iso27036Relationship.
 *
 * Même mécanique que les autres registres tenus par entité (NationalRegisterTrait) et même droit que
 * les risques fournisseurs.
 */
class Iso27036Requirement extends Iso27036RequirementBase
{
    use NationalRegisterTrait;
    use NationalCodeRegisterTrait;

    public const RIGHTNAME = SupplierRisk::RIGHTNAME;

    public const ENTITIES_TABLE = Iso27036Tables::ENTITIES;

    public static function getTable($classname = null)
    {
        return Iso27036Tables::REQUIREMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('ISO/IEC 27036 point', 'ISO/IEC 27036 points', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-affiliate';
    }

    public static function getNameField()
    {
        return 'code';
    }

    /** Page du plugin : « iso27036requirement.php », « iso27036requirement.form.php »... */
    private static function page(string $file, bool $full): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/' . $file;
    }

    public static function getSearchURL($full = true)
    {
        return self::page('iso27036requirement.php', (bool) $full);
    }

    public static function getFormURL($full = true)
    {
        return self::page('iso27036requirement.form.php', (bool) $full);
    }

    public static function getExportURL(): string
    {
        return self::page('iso27036requirement.export.php', true);
    }

    public static function configUrl(): string
    {
        return ConfigTabs::anchorUrl(Rules::CONFIG_ANCHOR);
    }

    /** Sous-page de « Sécurité des fournisseurs » (Iso27036Feature), absente si le référentiel est désactivé. */
    public static function getMenuContent()
    {
        return self::isFrameworkEnabled() && self::canView()
            ? ['title' => 'ISO/IEC 27036', 'page' => self::getSearchURL(false), 'icon' => self::getIcon()]
            : false;
    }

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::ISO27036);
    }

    public static function canView(): bool
    {
        return self::isFrameworkEnabled() && (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canUpdate(): bool
    {
        return self::isFrameworkEnabled() && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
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

    protected static function registerRules(): string
    {
        return Rules::class;
    }

    protected static function missingRegisterCodes(array $existing): array
    {
        return array_values(array_diff(Catalog::codes(), $existing));
    }

    protected static function justificationRequiredMessage(): string
    {
        return __('Explain why the point does not fully apply to you.', 'grcmanager');
    }

    /** @return array<string, string> thème => libellé écrit par ce projet */
    public static function themeLabels(): array
    {
        return [
            'strategy'            => __('How you buy and sell', 'grcmanager'),
            'organization'        => __('People and resources', 'grcmanager'),
            'steering'            => __('Steering and risks', 'grcmanager'),
            'needs'               => __('Needs and design', 'grcmanager'),
            Catalog::RELATIONSHIP => __('The life of a relationship', 'grcmanager'),
        ];
    }

    /**
     * Écrans qui aident à tenir un point, limités à ceux que la personne peut ouvrir.
     *
     * @return list<array{label: string, url: string}>
     */
    private static function screens(string $code): array
    {
        $links = [];
        foreach (Catalog::listOf($code, 'modules') as $module) {
            /** @var class-string<CommonGLPI>|null $class */
            $class = match ($module) {
                'risks'                   => SupplierRisk::class,
                'general_risks'           => Risk::class,
                'questionnaires'          => SupplierQuestionnaireTemplate::class,
                'policies'                => Policy::class,
                'customer_questionnaires' => CustomerQuestionnaire::class,
                'obligations'             => ComplianceObligation::class,
                'trainings'               => Training::class,
                'responsibilities'        => ResponsibilityActivity::class,
                'nonconformities'         => Nonconformity::class,
                'reviews'                 => ManagementReview::class,
                'sbom'                    => ProductSbom::class,
                'indicators'              => RiskIndicator::class,
                'audits'                  => Audit::class,
                'contracts'               => Contract::class,
                'dora'                    => DoraRegister::class,
                default                   => null,
            };
            if ($class !== null && (bool) $class::canView()) {
                $links[] = [
                    'label' => $class::getTypeName(Session::getPluralNumber()),
                    'url'   => $class === DoraRegister::class
                        ? DoraRegister::getRegisterURL() : $class::getSearchURL(),
                ];
            }
        }

        return $links;
    }

    /**
     * Références proches d'un point (indicatif), pour les référentiels actifs ; une mesure de l'Annexe A
     * mène à sa fiche.
     *
     * @return list<array{label: string, url: string}>
     */
    private static function relatedReferences(string $code, int $entityId): array
    {
        $references = [];
        $controls = FrameworkConfig::isEnabled(FrameworkSelection::ISO27001) && (bool) Control::canView()
            ? Catalog::listOf($code, 'annex_a') : [];
        $ids = $controls === [] ? [] : EntityPerimeter::controlIdsByCode($entityId);
        foreach ($controls as $control) {
            $id = (int) ($ids[$control] ?? 0);
            $references[] = [
                'label' => $control . ' ' . Control::getControlTitle($control),
                'url'   => $id > 0 ? Control::getFormURLWithID($id) : '',
            ];
        }
        foreach (array_filter(Catalog::RELATED, FrameworkConfig::isEnabled(...)) as $framework) {
            $codes = implode(', ', Catalog::listOf($code, $framework));
            if ($codes !== '') {
                $references[] = ['label' => FrameworkSelection::FRAMEWORKS[$framework] . ' : ' . $codes, 'url' => ''];
            }
        }

        return $references;
    }

    /**
     * Synthèse du registre, lue par Iso27036Register (contrat de NationalRegisterTrait).
     *
     * @return array<string, mixed>
     */
    public static function dashboard(int $entityId): array
    {
        return Iso27036Register::overview($entityId);
    }

    protected static function codeSearchLabel(): string
    {
        return __('Reference', 'grcmanager');
    }

    public function rawSearchOptions()
    {
        $table = self::getTable();

        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            [
                'id' => 1, 'table' => $table, 'field' => 'code', 'name' => self::codeSearchLabel(),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            ['id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number',
                'massiveaction' => false],
            ['id' => 4, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
                'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all'],
            ['id' => 5, 'table' => $table, 'field' => 'due_date', 'name' => __('Due date', 'grcmanager'),
                'datatype' => 'date'],
            ['id' => 6, 'table' => $table, 'field' => 'comment', 'name' => __('Notes', 'grcmanager'),
                'datatype' => 'text'],
            ['id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => Entity::getTypeName(1),
                'datatype' => 'dropdown', 'massiveaction' => false],
        ];
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);
        $code = (string) $this->fields['code'];
        $entityId = (int) $this->fields['entities_id'];

        TemplateRenderer::getInstance()->display('@grcmanager/iso27036_requirement_form.html.twig', [
            'item'            => $this,
            'params'          => $options + ['candel' => false],
            'reference'       => Catalog::reference($code),
            'title'           => Catalog::title($code),
            'theme'           => self::themeLabels()[Catalog::themeOf($code)] ?? '',
            'applicabilities' => Control::getApplicabilities(),
            'statuses'        => Control::getImplementationStatuses(),
            'suppliers'       => Iso27036Relationship::stepTotals($code),
            'screens'         => self::screens($code),
            'related'         => self::relatedReferences($code, $entityId),
            'register_url'    => self::getSearchURL() . '?entities_id=' . $entityId,
            'sources'         => Catalog::SOURCE_URLS,
        ]);

        return true;
    }
}
