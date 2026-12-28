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
use GlpiPlugin\Grcmanager\Compat\Base\CeRequirementBase;
use GlpiPlugin\Grcmanager\Install\CeTables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\CyberEssentials\CeCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\CyberEssentials\CeRules as Rules;
use GlpiPlugin\Grcmanager\Traits\NationalCodeRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalStatusRegisterTrait;

/**
 * Issue #1884 : registre Cyber Essentials (NCSC), une fiche par exigence pour chaque entité GLPI suivie,
 * sur le modèle du registre BSI C5 (C5Requirement, #1872) : applicabilité justifiée, état, responsable,
 * échéance, notes et documents.
 *
 * L'état est choisi par une personne. Les preuves proposées (CeEvidence) ne le changent jamais, et le
 * registre ne conclut ni à une conformité ni à une certification.
 */
class CeRequirement extends CeRequirementBase
{
    use NationalRegisterTrait;
    use NationalCodeRegisterTrait;
    use NationalStatusRegisterTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    public const ENTITIES_TABLE = CeTables::ENTITIES;

    private const PAGE = '/plugins/grcmanager/front/cerequirement.php';
    private const FORM = '/plugins/grcmanager/front/cerequirement.form.php';

    public static function getTable($classname = null)
    {
        return CeTables::REQUIREMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Cyber Essentials requirement', 'Cyber Essentials requirements', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-half-filled';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . self::PAGE;
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . self::FORM;
    }

    /** Sous-page de « Réglementations » (CeFeature), absente tant que le référentiel est désactivé. */
    public static function getMenuContent()
    {
        return self::isFrameworkEnabled() && self::canView()
            ? ['title' => 'Cyber Essentials', 'page' => self::PAGE, 'icon' => self::getIcon()]
            : false;
    }

    public static function getNameField()
    {
        return 'code';
    }

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::CYBER_ESSENTIALS);
    }

    public static function configUrl(): string
    {
        return Config\ConfigTabs::anchorUrl(Rules::CONFIG_ANCHOR);
    }

    /** @return array<string, string> périmètre évalué */
    public static function scopeLabels(): array
    {
        return [
            Catalog::SCOPE_WHOLE  => __('Whole organisation', 'grcmanager'),
            Catalog::SCOPE_SUBSET => __('Separate sub-set, justified', 'grcmanager'),
        ];
    }

    protected static function registerRules(): string
    {
        return Rules::class;
    }

    protected static function missingRegisterCodes(array $existing): array
    {
        return Rules::missingCodes($existing);
    }

    protected static function annexACodesOf(string $code): array
    {
        return Catalog::annexAFor($code);
    }

    protected static function codeSearchLabel(): string
    {
        return __('Requirement', 'grcmanager');
    }

    protected static function justificationRequiredMessage(): string
    {
        return __('A justification is required whenever a requirement is not fully applicable.', 'grcmanager');
    }

    protected static function lineFor(array $row, string $today, array $documents = []): array
    {
        $code = (string) $row['code'];

        return ['code' => $code, 'title' => Catalog::title($code)] + self::trackingLine($row, $today, $documents);
    }

    /**
     * Synthèse générale et par thème, avec les lignes.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(int $entityId): array
    {
        $today = date('Y-m-d');
        $rows = self::registerRows($entityId);
        $documents = self::documentCounts();
        $themes = [];
        foreach (array_keys(Catalog::THEMES) as $theme) {
            $own = array_values(array_filter(
                $rows,
                static fn (array $row): bool => Catalog::themeOf((string) $row['code']) === $theme
            ));
            $themes[] = [
                'key'     => $theme,
                'name'    => Catalog::themeTitle($theme),
                'summary' => Rules::summary($own, $today),
                'lines'   => array_map(static fn (array $row): array => self::lineFor($row, $today, $documents), $own),
            ];
        }

        return [
            'entity'      => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'scope_label' => self::scopeLabels()[self::categoryOf($entityId)] ?? '',
            'summary'     => Rules::summary($rows, $today),
            'themes'      => $themes,
            'can_edit'    => $rows !== [] && (new self())->can((int) $rows[0]['id'], UPDATE),
        ];
    }

    /**
     * Carte de la page Référentiels : exigences par thème et accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $themes = [];
        foreach (Catalog::codes() as $code) {
            $theme = Catalog::themeOf($code);
            $themes[$theme] ??= ['name' => Catalog::themeTitle($theme), 'lines' => []];
            $themes[$theme]['lines'][] = [
                'code' => $code, 'title' => Catalog::title($code), 'annex_a' => Catalog::annexAFor($code),
            ];
        }

        return ['themes' => array_values($themes)] + self::cardAccess() + self::sources();
    }

    /** @return array{version: string, source_url: string, license: string, license_url: string} */
    public static function sources(): array
    {
        return [
            'version'     => Catalog::VERSION,
            'source_url'  => Catalog::SOURCE_URL,
            'license'     => Catalog::LICENSE,
            'license_url' => Catalog::LICENSE_URL,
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
            __('Requirement', 'grcmanager'), __('Theme', 'grcmanager'), __('Title', 'grcmanager'),
            ...self::trackingHeaders(),
            __('Notes', 'grcmanager'), __('Documents', 'grcmanager'), 'ISO 27001', 'CIS Controls v8', 'ANSSI',
        ]];
        $documents = self::documentCounts();
        foreach (self::registerRows($entityId) as $row) {
            $line = self::lineFor($row, date('Y-m-d'), $documents);
            $code = $line['code'];
            $lines[] = [
                $code, Catalog::themeTitle(Catalog::themeOf($code)), $line['title'],
                ...self::trackingCells($line, $row),
                (string) ($row['comment'] ?? ''), (string) $line['documents'],
                implode(', ', Catalog::annexAFor($code)),
                implode(', ', Catalog::cisFor($code)),
                implode(', ', Catalog::anssiFor($code)),
            ];
        }

        return $lines;
    }

    /** État du registre en PDF (HTML pour PdfRenderer). */
    public static function reportHtml(int $entityId): string
    {
        return self::renderReport(
            '@grcmanager/pdf/ce_report.html.twig',
            $entityId,
            __('Cyber Essentials: status of the requirements', 'grcmanager'),
            self::sources()
        );
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);

        $code = (string) ($this->fields['code'] ?? '');
        $entityId = (int) ($this->fields['entities_id'] ?? 0);
        // CIS et guide de l'ANSSI, seulement si le référentiel est actif.
        $related = [];
        if (FrameworkConfig::isEnabled(FrameworkSelection::CIS_CONTROLS)) {
            $related['CIS Controls v8'] = implode(', ', Catalog::cisFor($code));
        }
        if (FrameworkConfig::isEnabled(FrameworkSelection::ANSSI)) {
            $related['ANSSI, ' . __('IT hygiene guide', 'grcmanager')] = implode(', ', Catalog::anssiFor($code));
        }

        TemplateRenderer::getInstance()->display('@grcmanager/ce_requirement_form.html.twig', [
            'item'            => $this,
            'params'          => $options + ['candel' => false],
            'code'            => $code,
            'title'           => Catalog::title($code),
            'theme'           => Catalog::themeTitle(Catalog::themeOf($code)),
            'followed'        => self::categoryOf($entityId) !== '',
            'applicabilities' => Control::getApplicabilities(),
            'statuses'        => Control::getImplementationStatuses(),
            'measured'        => Catalog::evidenceFor($code) !== [],
            'evidence'        => CeEvidence::forRequirement($code),
            'annex_a'         => self::annexAReferences($entityId, Catalog::annexAFor($code)),
            'related'         => array_filter($related),
            'register_url'    => self::getSearchURL() . '?entities_id=' . $entityId,
        ] + self::sources());

        return true;
    }
}
