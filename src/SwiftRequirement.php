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
use GlpiPlugin\Grcmanager\Compat\Base\SwiftRequirementBase;
use GlpiPlugin\Grcmanager\Config\Block\CustomFrameworkImportBlock;
use GlpiPlugin\Grcmanager\Install\SwiftTables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftRules as Rules;
use GlpiPlugin\Grcmanager\Traits\NationalCodeRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalStatusRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\ThemedRegisterTrait;
use Session;

/**
 * Issue #1886 : registre Swift CSCF, une fiche par mesure pour chaque entité GLPI suivie, sur le modèle du
 * registre Cyber Essentials (CeRequirement, #1884). Le type d'architecture de l'entité est affiché ; c'est
 * l'organisation qui écarte les mesures qui ne la concernent pas, avec une justification, et qui corrige
 * leur caractère obligatoire ou recommandé d'après son exemplaire du document.
 */
class SwiftRequirement extends SwiftRequirementBase
{
    use NationalRegisterTrait;
    use NationalCodeRegisterTrait {
        prepareInputForUpdate as private prepareRegisterUpdate;
    }
    use NationalStatusRegisterTrait;
    use ThemedRegisterTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    public const ENTITIES_TABLE = SwiftTables::ENTITIES;

    private const PAGE = '/plugins/grcmanager/front/swiftrequirement.php';
    private const FORM = '/plugins/grcmanager/front/swiftrequirement.form.php';

    /** Référentiels proches, montrés s'ils sont activés : clé du catalogue => clé du référentiel. */
    private const RELATED = [
        'nist_csf' => FrameworkSelection::NIST_CSF,
        'dora'     => FrameworkSelection::DORA,
        'pci_dss'  => FrameworkSelection::PCI_DSS,
    ];

    public static function getTable($classname = null)
    {
        return SwiftTables::REQUIREMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Swift CSCF requirement', 'Swift CSCF requirements', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-building-bank';
    }

    /** Sous-page de « Réglementations » (SwiftFeature), absente tant que le référentiel est désactivé. */
    public static function getMenuContent()
    {
        return self::isFrameworkEnabled() && self::canView()
            ? ['title' => 'Swift CSCF', 'page' => self::PAGE, 'icon' => self::getIcon()]
            : false;
    }

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::SWIFT_CSCF);
    }

    public static function configUrl(): string
    {
        return Config\ConfigTabs::anchorUrl(Rules::CONFIG_ANCHOR);
    }

    /** @return array<string, string> types d'architecture */
    public static function scopeLabels(): array
    {
        return [
            'A1' => __('A1: communication interface on your side', 'grcmanager'),
            'A2' => __('A2: messaging interface only', 'grcmanager'),
            'A3' => __('A3: Swift connector', 'grcmanager'),
            'A4' => __('A4: customer connector', 'grcmanager'),
            'B'  => __('B: no Swift component on your side', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function levelLabels(): array
    {
        return [
            Catalog::MANDATORY => __('Mandatory', 'grcmanager'),
            Catalog::ADVISORY  => __('Advisory', 'grcmanager'),
        ];
    }

    protected static function registerRules(): string
    {
        return Rules::class;
    }

    protected static function themedCatalog(): string
    {
        return Catalog::class;
    }

    /** Droit de noter l'attestation d'une entité : modifier son registre, sans l'hériter d'une entité parente. */
    public static function canEditRegister(int $entityId): bool
    {
        return self::canUpdate() && self::categoryOf($entityId) !== '' && Session::haveAccessToEntity($entityId);
    }

    public function prepareInputForUpdate($input)
    {
        if (array_key_exists('level', $input)) {
            $input['level'] = Rules::normalizeLevel($input['level']);
        }

        return $this->prepareRegisterUpdate($input);
    }

    protected static function lineFor(array $row, string $today, array $documents = []): array
    {
        $code = (string) $row['code'];
        $level = Rules::levelOf($row);

        return [
            'code'        => $code,
            'title'       => Catalog::title($code),
            'level'       => $level,
            'level_label' => self::levelLabels()[$level],
        ] + self::trackingLine($row, $today, $documents);
    }

    /**
     * Synthèse générale, par caractère et par principe, avec les lignes et l'attestation annuelle.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(int $entityId): array
    {
        $today = date('Y-m-d');
        $rows = self::registerRows($entityId);

        return [
            'entity'       => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'scope_label'  => self::scopeLabels()[self::categoryOf($entityId)] ?? '',
            'summary'      => Rules::summary($rows, $today),
            'levels'       => Rules::summaryByLevel($rows, $today),
            'level_labels' => self::levelLabels(),
            'levels_check' => SwiftAttestation::levelsCheck($entityId),
            'themes'       => self::themeSections($rows, $today),
            'attestation'  => SwiftAttestation::forEntity($entityId, $today),
            'can_edit'     => $rows !== [] && self::canEditRegister($entityId),
        ];
    }

    /**
     * Carte de la page Référentiels : mesures par principe et accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        return ['themes' => self::catalogThemes()] + self::cardAccess() + self::sources();
    }

    /** @return array{version: string, source_url: string, import_url: string} */
    public static function sources(): array
    {
        return [
            'version'    => Catalog::VERSION,
            'source_url' => Catalog::SOURCE_URL,
            'import_url' => (bool) Session::haveRight(Install\Installer::RIGHT_NAME, UPDATE)
                ? CustomFrameworkImportBlock::url() : '',
        ];
    }

    /**
     * Lignes de l'export CSV, en-tête compris.
     *
     * @return list<list<string>>
     */
    public static function csvRows(int $entityId): array
    {
        $lines = [[
            __('Requirement', 'grcmanager'), __('Mandatory or advisory', 'grcmanager'), __('Title', 'grcmanager'),
            ...self::trackingHeaders(),
            __('Notes', 'grcmanager'), __('Documents', 'grcmanager'), 'ISO 27001', 'NIST CSF 2.0', 'DORA', 'PCI DSS',
            __('Origin of the classification', 'grcmanager'),
        ]];
        $notice = SwiftAttestation::levelsCheck($entityId)['notice'];
        $documents = self::documentCounts();
        foreach (self::registerRows($entityId) as $row) {
            $line = self::lineFor($row, date('Y-m-d'), $documents);
            $lines[] = [
                $line['code'], $line['level_label'], $line['title'],
                ...self::trackingCells($line, $row),
                (string) ($row['comment'] ?? ''), (string) $line['documents'],
                implode(', ', Catalog::annexAFor($line['code'])),
                ...array_map(
                    static fn (string $key): string => implode(', ', Catalog::relatedFor($line['code'], $key)),
                    array_keys(self::RELATED)
                ),
                $notice,
            ];
        }

        return $lines;
    }

    /** État du registre en PDF (HTML pour PdfRenderer). */
    public static function reportHtml(int $entityId): string
    {
        return self::renderReport(
            '@grcmanager/pdf/swift_report.html.twig',
            $entityId,
            __('Swift CSCF: status of the requirements', 'grcmanager'),
            self::sources()
        );
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);

        $code = (string) ($this->fields['code'] ?? '');
        $entityId = (int) ($this->fields['entities_id'] ?? 0);
        $related = [];
        foreach (self::RELATED as $key => $framework) {
            if (FrameworkConfig::isEnabled($framework)) {
                $related[FrameworkSelection::FRAMEWORKS[$framework]] = implode(', ', Catalog::relatedFor($code, $key));
            }
        }
        $levels = self::levelLabels();

        TemplateRenderer::getInstance()->display('@grcmanager/swift_requirement_form.html.twig', [
            'item'            => $this,
            'params'          => $options + ['candel' => false],
            'code'            => $code,
            'title'           => Catalog::title($code),
            'theme'           => Catalog::themeTitle(Catalog::themeOf($code)),
            'scope_label'     => self::scopeLabels()[self::categoryOf($entityId)] ?? '',
            'levels'          => [
                '' => sprintf(__('General case (%s)', 'grcmanager'), $levels[Catalog::levelFor($code)]),
            ] + $levels,
            'levels_check'    => SwiftAttestation::levelsCheck($entityId),
            'applicabilities' => Control::getApplicabilities(),
            'statuses'        => Control::getImplementationStatuses(),
            'annex_a'         => self::annexAReferences($entityId, Catalog::annexAFor($code)),
            'related'         => array_filter($related),
            'register_url'    => self::getSearchURL() . '?entities_id=' . $entityId,
        ] + self::sources());

        return true;
    }
}
