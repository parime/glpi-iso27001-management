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
use GlpiPlugin\Grcmanager\Compat\Base\C5RequirementBase;
use GlpiPlugin\Grcmanager\Install\C5Tables;
use GlpiPlugin\Grcmanager\Services\C5\C5CatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\C5\C5Rules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Traits\NationalCodeRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\NationalStatusRegisterTrait;

/**
 * Issue #1872 : registre BSI C5:2026, une fiche par critère pour chaque entité GLPI réglée comme
 * prestataire cloud (critères de base, avec ou sans les complémentaires) ou comme client, sur le
 * modèle du registre NIS2 Portugal (Dl125Requirement, #1255).
 *
 * - Suivi propre : applicabilité justifiée, état, responsable, échéance, notes et documents.
 * - Les fiches appartiennent à l'entité réglée, visibles de ses sous-entités (récursives) ; droits
 *   d'entité standards du cœur (check()).
 * - Catalogue fixe : ni création ni suppression depuis l'interface ; changer de rôle ne perd rien.
 */
class C5Requirement extends C5RequirementBase
{
    use NationalRegisterTrait;
    use NationalCodeRegisterTrait;
    use NationalStatusRegisterTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    public const ENTITIES_TABLE = C5Tables::ENTITIES;

    public static function getTable($classname = null)
    {
        return C5Tables::REQUIREMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('BSI C5 criterion', 'BSI C5 criteria', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-cloud-check';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/c5requirement.php';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/c5requirement.form.php';
    }

    /** Sous-page de « Réglementations » (C5Feature), absente tant que le référentiel est désactivé. */
    public static function getMenuContent()
    {
        if (!self::isFrameworkEnabled() || !self::canView()) {
            return false;
        }

        return ['title' => 'BSI C5', 'page' => self::getSearchURL(false), 'icon' => self::getIcon()];
    }

    public static function getNameField()
    {
        return 'code';
    }

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::BSI_C5);
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function roleLabels(): array
    {
        return [
            Catalog::ROLE_PROVIDER      => __('Cloud provider: basic criteria', 'grcmanager'),
            Catalog::ROLE_PROVIDER_PLUS => __('Cloud provider: basic and additional criteria', 'grcmanager'),
            Catalog::ROLE_CUSTOMER      => __('Customer of a cloud service', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function partLabels(): array
    {
        return [
            Catalog::PART_BASIC      => __('Basic criterion', 'grcmanager'),
            Catalog::PART_ADDITIONAL => __('Additional criterion', 'grcmanager'),
            Catalog::PART_CUSTOMER   => __('Customer side', 'grcmanager'),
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

    protected static function annexACodesOf(string $code): array
    {
        return Catalog::annexAFor($code);
    }

    protected static function justificationRequiredMessage(): string
    {
        return __('A justification is required whenever a criterion is not fully applicable.', 'grcmanager');
    }

    // ------------------------------------------------------------------
    // Synthèse, cartes et exports
    // ------------------------------------------------------------------

    /**
     * Synthèse générale, par type de critère et par domaine, avec les lignes.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(int $entityId): array
    {
        $today = date('Y-m-d');
        $rows = self::registerRows($entityId);
        $documents = self::documentCounts();
        $byDomain = [];
        $byPart = [];
        foreach ($rows as $row) {
            $byDomain[Catalog::domainOf((string) $row['code'])][] = $row;
            $byPart[Catalog::partOf((string) $row['code'])][] = $row;
        }
        $parts = [];
        foreach (array_intersect_key(self::partLabels(), $byPart) as $part => $label) {
            $parts[] = ['key' => $part, 'name' => $label, 'summary' => Rules::summary($byPart[$part], $today)];
        }
        $domains = [];
        foreach ($byDomain as $domain => $domainRows) {
            $domains[] = [
                'key'     => $domain,
                'name'    => Catalog::domainTitle($domain),
                'summary' => Rules::summary($domainRows, $today),
                'lines'   => array_map(
                    static fn (array $row): array => self::lineFor($row, $today, $documents),
                    $domainRows
                ),
            ];
        }
        $role = self::categoryOf($entityId);

        return [
            'entity'     => Dropdown::getDropdownName(Entity::getTable(), $entityId),
            'role'       => $role,
            'role_label' => self::roleLabels()[$role] ?? '',
            'summary'    => Rules::summary($rows, $today),
            'parts'      => $parts,
            'domains'    => $domains,
            'can_edit'   => $rows !== [] && (new self())->can((int) $rows[0]['id'], UPDATE),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, int> $documents voir documentCounts()
     * @return array<string, mixed>
     */
    protected static function lineFor(array $row, string $today, array $documents = []): array
    {
        $code = (string) $row['code'];
        $part = Catalog::partOf($code);

        return [
            'code'       => $code,
            'number'     => Catalog::numberOf($code),
            'part'       => $part,
            'part_label' => self::partLabels()[$part],
            'title'      => Catalog::title($code),
        ] + self::trackingLine($row, $today, $documents);
    }

    /**
     * Carte de la page Référentiels : critères par domaine et accès au registre.
     *
     * @return array<string, mixed>
     */
    public static function referentialCard(): array
    {
        $domains = [];
        foreach (Catalog::codes() as $code) {
            $domain = Catalog::domainOf($code);
            $domains[$domain] ??= ['key' => $domain, 'name' => Catalog::domainTitle($domain), 'items' => []];
            $domains[$domain]['items'][] = [
                'number'     => Catalog::numberOf($code),
                'part'       => Catalog::partOf($code),
                'part_label' => self::partLabels()[Catalog::partOf($code)],
                'title'      => Catalog::title($code),
                'annex_a'    => Catalog::annexAFor($code),
            ];
        }
        $counts = [];
        foreach (self::roleLabels() as $role => $label) {
            $counts[] = ['label' => $label, 'count' => count(Catalog::codesFor($role))];
        }

        return [
            'domains' => array_values($domains),
            'counts'  => $counts,
        ] + self::cardAccess() + self::sources();
    }

    public static function configUrl(): string
    {
        return Config\ConfigTabs::anchorUrl(Rules::CONFIG_ANCHOR);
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
     * Lignes de l'export CSV, en-tête compris : déclaration d'applicabilité et état de chaque critère.
     *
     * @return list<list<string>>
     */
    public static function csvRows(int $entityId): array
    {
        $lines = [[
            __('Criterion', 'grcmanager'),
            __('Type', 'grcmanager'),
            __('Sub-criteria', 'grcmanager'),
            __('Theme', 'grcmanager'),
            __('Title', 'grcmanager'),
            ...self::trackingHeaders(),
            __('Notes', 'grcmanager'),
            __('Documents', 'grcmanager'),
            'ISO 27001',
            'ISO 27017',
            'ISO 27018',
        ]];
        $today = date('Y-m-d');
        $documents = self::documentCounts();
        foreach (self::registerRows($entityId) as $row) {
            $line = self::lineFor($row, $today, $documents);
            $domain = Catalog::domainOf($line['code']);
            $cloud = Catalog::cloudStandardsFor($line['code']);
            $lines[] = [
                $line['number'],
                $line['part_label'],
                implode(', ', Catalog::subcriteria($line['code'])),
                $domain . '. ' . Catalog::domainTitle($domain),
                $line['title'],
                ...self::trackingCells($line, $row),
                (string) ($row['comment'] ?? ''),
                (string) $line['documents'],
                implode(', ', Catalog::annexAFor($line['code'])),
                implode(', ', $cloud['iso27017']),
                implode(', ', $cloud['iso27018']),
            ];
        }

        return $lines;
    }

    /** Déclaration d'applicabilité en PDF (HTML pour PdfRenderer). */
    public static function reportHtml(int $entityId): string
    {
        return self::renderReport(
            '@grcmanager/pdf/c5_report.html.twig',
            $entityId,
            __('BSI C5:2026 statement of applicability', 'grcmanager'),
            self::sources()
        );
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    protected static function codeSearchLabel(): string
    {
        return __('Criterion', 'grcmanager');
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);

        $code = (string) ($this->fields['code'] ?? '');
        $entityId = (int) ($this->fields['entities_id'] ?? 0);
        $role = self::categoryOf($entityId);
        $domain = Catalog::domainOf($code);
        $part = Catalog::partOf($code);

        // ISO 27017 et 27018, seulement si le référentiel est actif.
        $cloud = [];
        $names = [FrameworkSelection::ISO27017 => 'ISO 27017', FrameworkSelection::ISO27018 => 'ISO 27018'];
        foreach (Catalog::cloudStandardsFor($code) as $key => $references) {
            foreach (FrameworkConfig::isEnabled($key) ? $references : [] as $reference) {
                $cloud[] = $names[$key] . ' ' . $reference;
            }
        }

        TemplateRenderer::getInstance()->display('@grcmanager/c5_requirement_form.html.twig', [
            'item'            => $this,
            'params'          => $options + ['candel' => false],
            'number'          => Catalog::numberOf($code),
            'title'           => Catalog::title($code),
            'domain'          => $domain . '. ' . Catalog::domainTitle($domain),
            'part'            => $part,
            'part_label'      => self::partLabels()[$part],
            'subcriteria'     => Catalog::subcriteria($code),
            'in_scope'        => Catalog::inScope($code, $role),
            'role_label'      => self::roleLabels()[$role] ?? '',
            'applicabilities' => Control::getApplicabilities(),
            'statuses'        => Control::getImplementationStatuses(),
            'annex_a'         => self::annexAReferences($entityId, Catalog::annexAFor($code)),
            'cloud'           => $cloud,
            'register_url'    => self::getSearchURL() . '?entities_id=' . $entityId,
        ] + self::sources());

        return true;
    }
}
