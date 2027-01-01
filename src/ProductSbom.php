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
use CommonGLPI;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\SbomTables;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;
use GlpiPlugin\Grcmanager\Services\Sbom\SbomParser;
use GlpiPlugin\Grcmanager\Services\Sbom\SoftwareMatchRules;
use GlpiPlugin\Grcmanager\Services\Sbom\VexRules;
use Html;
use Session;
use Software;
use Supplier;

/**
 * Issue #869 : nomenclature logicielle (SBOM) et déclarations VEX des produits fabriqués ou
 * développés par l'organisation, en complément du développement sécurisé (#777) et des délais
 * de notification du CRA (#600). Un produit est une application du cœur (comme le registre du
 * développement sécurisé) ; une nomenclature est importée par version.
 *
 * - Onglet « SBOM et VEX » de l'application : import CycloneDX ou SPDX (JSON), composants,
 *   vulnérabilités rapprochées, déclarations VEX saisies ou importées (CycloneDX VEX, OpenVEX).
 * - Vulnérabilités rapprochées sans aucun appel extérieur : celles que cite le fichier lui-même
 *   (CycloneDX), et celles que la veille des vulnérabilités du parc (#160) connaît déjà pour le même
 *   produit et la même version (alias d'un produit surveillé ou CPE du composant).
 * - Preuves des mesures A.5.21, A.8.8 et A.8.28.
 *
 * Droits : lecture du plugin et application visible (droit natif et entité, can()) pour voir ;
 * mise à jour du plugin pour importer, déclarer et supprimer. Rien n'est modifié ailleurs.
 *
 * Issue #1443 : le même onglet sur la fiche d'un fournisseur GLPI reçoit les SBOM et VEX que ce
 * fournisseur livre (CycloneDX JSON ou XML, SPDX 2.3 ; CycloneDX VEX, OpenVEX, CSAF 2.0 VEX). Le
 * produit décrit est rapproché d'un logiciel du parc (SoftwareMatchRules : CPE, purl, puis nom) ;
 * une réimportation du même produit et de la même version remplace la précédente. Droits : ceux de
 * l'onglet, avec le fournisseur (droit natif et entité) au lieu de l'application.
 */
final class ProductSbom extends CommonGLPI
{
    /** Mesures qui reçoivent les preuves des nomenclatures. */
    public const CONTROL_CODES = ['A.5.21', 'A.8.8', 'A.8.28'];

    /** Nomenclatures détaillées dans l'onglet (les plus récentes) ; les autres sont listées. */
    public const DETAILED_SBOMS = 5;

    /** Composants affichés par nomenclature. */
    public const LISTED_COMPONENTS = 1000;

    /** Propriétaire d'une nomenclature ou d'une déclaration : application développée (#869)... */
    public const OWNER_APPLIANCE = 'appliances_id';

    /** ... ou fournisseur GLPI qui l'a livrée (#1443). */
    public const OWNER_SUPPLIER = 'suppliers_id';

    public static function getTypeName($nb = 0)
    {
        return __('SBOM and VEX', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-packages';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/productsbom.form.php';
    }

    public static function getPageURL(bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/productsbom.php';
    }

    public static function canView(): bool
    {
        return SectionRights::can(SectionRights::ASSET) && Appliance::canView();
    }

    public static function canEdit(): bool
    {
        return self::canView() && SectionRights::can(SectionRights::ASSET, UPDATE);
    }

    /** Issue #1443 : onglet de la fiche fournisseur (droit du plugin et droit natif des fournisseurs). */
    public static function canViewSupplier(): bool
    {
        return SectionRights::can(SectionRights::ASSET) && (bool) Supplier::canView();
    }

    public static function canEditSupplier(): bool
    {
        return self::canViewSupplier() && SectionRights::can(SectionRights::ASSET, UPDATE);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Supplier && !$item->isNewItem() && self::canViewSupplier()) {
            $count = countElementsInTable(SbomTables::SBOMS, [self::OWNER_SUPPLIER => $item->getID()]);

            return [1 => self::createTabEntry(self::getTypeName(1), $count, null, self::getIcon())];
        }
        if (!$item instanceof Appliance || $item->isNewItem() || !self::canView()) {
            return '';
        }
        $count = countElementsInTable(SbomTables::SBOMS, ['appliances_id' => $item->getID()]);

        return [1 => self::createTabEntry(self::getTypeName(1), $count, null, self::getIcon())];
    }

    /**
     * ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : les droits sont
     * vérifiés ici aussi (droit du plugin, application lisible avec son entité).
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof Supplier) {
            if ($item->isNewItem() || !self::canViewSupplier() || !$item->can($item->getID(), READ)) {
                return false;
            }
            PageHelp::show('suppliersbom');
            TemplateRenderer::getInstance()->display(
                '@grcmanager/product_sbom_tab.html.twig',
                self::supplierTabData($item)
            );

            return true;
        }
        if (
            !$item instanceof Appliance || $item->isNewItem() || !self::canView()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        PageHelp::show('productsbom');
        TemplateRenderer::getInstance()->display('@grcmanager/product_sbom_tab.html.twig', self::tabData($item));

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public static function tabData(Appliance $appliance): array
    {
        $appliancesId = (int) $appliance->getID();
        $statements = self::statements($appliancesId);
        // Issue #1446 : règles de licence et dérogations rattachées, lues une fois pour l'onglet.
        $licensePolicy = SbomLicense::getPolicy();
        $waiverLinks = SbomLicense::waiverLinks($appliancesId);
        $sboms = [];
        foreach (self::sboms($appliancesId) as $index => $sbom) {
            if ($index < self::DETAILED_SBOMS) {
                $components = self::components((int) $sbom['id']);
                $findings = self::findings($sbom, $components, $statements);
                $sbom['findings'] = $findings;
                $sbom['indicators'] = VexRules::indicators($findings);
                $sbom['license'] = SbomLicense::forSbom($components, $waiverLinks, $licensePolicy);
                $sbom['listed_components'] = array_slice($components, 0, self::LISTED_COMPONENTS);
            }
            $sbom['date'] = Html::convDateTime((string) $sbom['date_creation']);
            $sbom['user_name'] = (int) $sbom['users_id'] > 0 ? getUserName((int) $sbom['users_id']) : '';
            $sboms[] = $sbom;
        }
        foreach ($statements as &$statement) {
            $statement['date'] = Html::convDateTime((string) $statement['date_mod']);
            $statement['user_name'] = (int) $statement['users_id'] > 0 ? getUserName((int) $statement['users_id']) : '';
        }
        unset($statement);

        return [
            'appliances_id'   => $appliancesId,
            'sboms'           => $sboms,
            'statements'      => array_reverse($statements),
            'journal'         => ImportJournal::latest(self::class, $appliance),
            'can_edit'        => self::canEdit(),
            'action'          => self::getFormURL(),
            'statuses'        => self::statusLabels(),
            'status_colors'   => self::statusColors(),
            'justifications'  => self::justificationLabels(),
            'sources'         => self::sourceLabels(),
            'formats'         => self::formatLabels(),
            'max_mb'          => (int) (SbomParser::MAX_BYTES / 1024 / 1024),
            'max_components'  => SbomParser::MAX_COMPONENTS,
            'detailed'        => self::DETAILED_SBOMS,
            'listed'          => self::LISTED_COMPONENTS,
            'register_url'    => SecureDevelopment::getPageURL(),
            // Issue #1442 : projets Dependency-Track rattachés à l'application (null sans connecteur).
            'dtrack'          => DependencyTrack::applicationData($appliance),
            // Issue #1446 : statuts de licence, dérogations rattachées et proposées.
            'license'         => SbomLicense::labels() + [
                'links'    => $waiverLinks,
                'waivers'  => self::canEdit() ? SbomLicense::availableWaivers() : [],
                'new_url'  => Waiver::canCreate() ? Waiver::getFormURL() : '',
            ],
        ];
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            VexRules::STATUS_AFFECTED            => __('Affected', 'grcmanager'),
            VexRules::STATUS_UNDER_INVESTIGATION => __('Under investigation', 'grcmanager'),
            VexRules::STATUS_FIXED               => __('Fixed', 'grcmanager'),
            VexRules::STATUS_NOT_AFFECTED        => __('Not affected', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function statusColors(): array
    {
        return [
            VexRules::STATUS_AFFECTED            => 'danger',
            VexRules::STATUS_UNDER_INVESTIGATION => 'warning',
            VexRules::STATUS_FIXED               => 'success',
            VexRules::STATUS_NOT_AFFECTED        => 'success',
        ];
    }

    /** @return array<string, string> */
    public static function justificationLabels(): array
    {
        return [
            'component_not_present'                             => __('Component not present', 'grcmanager'),
            'vulnerable_code_not_present'                       => __('Vulnerable code not present', 'grcmanager'),
            'vulnerable_code_not_in_execute_path'               => __('Vulnerable code never executed', 'grcmanager'),
            'vulnerable_code_cannot_be_controlled_by_adversary' => __(
                'Vulnerable code out of reach of an attacker',
                'grcmanager'
            ),
            'inline_mitigations_already_exist'                  => __('Protections already in place', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function sourceLabels(): array
    {
        return [
            VexRules::SOURCE_MANUAL      => __('Entered by hand', 'grcmanager'),
            SbomParser::FORMAT_CYCLONEDX => 'CycloneDX',
            SbomParser::FORMAT_OPENVEX   => 'OpenVEX',
            SbomParser::FORMAT_CSAF      => 'CSAF VEX',
            'sbom'                       => __('SBOM file', 'grcmanager'),
            'park'                       => __('Vulnerability watch', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function formatLabels(): array
    {
        return [SbomParser::FORMAT_CYCLONEDX => 'CycloneDX', SbomParser::FORMAT_SPDX => 'SPDX'];
    }

    public static function errorMessage(string $error): string
    {
        return match ($error) {
            SbomParser::ERROR_EMPTY     => __('The file is empty.', 'grcmanager'),
            SbomParser::ERROR_TOO_LARGE => sprintf(
                __('The file is larger than %d MB.', 'grcmanager'),
                (int) (SbomParser::MAX_BYTES / 1024 / 1024)
            ),
            SbomParser::ERROR_INVALID   => __(
                'The file is not valid JSON or XML, is nested too deeply, or declares XML entities.',
                'grcmanager'
            ),
            SbomParser::ERROR_NOT_SBOM  => __(
                'The file is neither a CycloneDX (JSON or XML) nor an SPDX 2 (JSON) software bill of materials.',
                'grcmanager'
            ),
            SbomParser::ERROR_NOT_VEX   => __(
                'The file contains no VEX statement (CycloneDX with an analysis, OpenVEX or CSAF VEX).',
                'grcmanager'
            ),
            SbomParser::ERROR_TOO_MANY  => sprintf(
                __('The file lists more than %d components or vulnerabilities: split it by product.', 'grcmanager'),
                SbomParser::MAX_COMPONENTS
            ),
            'vulnerability'               => __(
                'Enter a vulnerability identifier, such as CVE-2024-12345.',
                'grcmanager'
            ),
            'status'                      => __('Choose a status.', 'grcmanager'),
            'justification'               => __('Unknown justification.', 'grcmanager'),
            'not_affected_without_reason' => __(
                'A "not affected" statement needs a justification or an explanation.',
                'grcmanager'
            ),
            'version'                     => __('Enter the product version described by the file.', 'grcmanager'),
            'software'                    => __('Choose a software of the inventory that you can see.', 'grcmanager'),
            default                       => __('The file could not be read.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Page de lecture : nomenclatures importées par produit et par version, limitées aux
     * applications visibles (non supprimées, entités de la session).
     *
     * @return list<array<string, mixed>>
     */
    public static function allSboms(): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    SbomTables::SBOMS . '.*',
                    'glpi_appliances.name AS appliance_name',
                ],
                'FROM'       => SbomTables::SBOMS,
                'INNER JOIN' => [
                    'glpi_appliances' => ['FKEY' => [
                        'glpi_appliances' => 'id',
                        SbomTables::SBOMS => 'appliances_id',
                    ]],
                ],
                'WHERE'      => ['glpi_appliances.is_deleted' => 0]
                    + getEntitiesRestrictCriteria('glpi_appliances', '', '', true),
                'ORDER'      => ['glpi_appliances.name', SbomTables::SBOMS . '.date_creation DESC'],
            ]) as $row
        ) {
            $row['date'] = Html::convDateTime((string) $row['date_creation']);
            $row['appliance_url'] = Appliance::getFormURLWithID((int) $row['appliances_id']);
            $rows[] = $row;
        }

        return $rows;
    }

    public static function showPage(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/product_sbom_list.html.twig', [
            'sboms'        => self::allSboms(),
            'formats'      => self::formatLabels(),
            'register_url' => SecureDevelopment::getPageURL(),
        ]);
    }

    /**
     * Nomenclatures d'une application, les plus récentes d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function sboms(int $appliancesId, string $owner = self::OWNER_APPLIANCE): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => SbomTables::SBOMS,
                'WHERE' => [self::ownerField($owner) => $appliancesId],
                'ORDER' => ['date_creation DESC', 'id DESC'],
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function components(int $sbomsId): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => SbomTables::COMPONENTS,
                'WHERE' => ['plugin_grcmanager_sboms_id' => $sbomsId],
                'ORDER' => ['name', 'version'],
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Déclarations VEX d'une application, les plus anciennes d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function statements(int $appliancesId, string $owner = self::OWNER_APPLIANCE): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => SbomTables::VEX,
                'WHERE' => [self::ownerField($owner) => $appliancesId],
                'ORDER' => ['date_mod', 'id'],
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Vulnérabilités des composants d'une nomenclature : celles du fichier, puis celles de la veille
     * du parc pour le même produit et la même version, chacune avec sa déclaration VEX.
     *
     * @param array<string, mixed> $sbom
     * @param list<array<string, mixed>> $components
     * @param list<array<string, mixed>> $statements
     * @return list<array<string, mixed>>
     */
    public static function findings(array $sbom, array $components, array $statements): array
    {
        global $DB;

        // Issue #1443 : déclarations d'un fournisseur limitées au produit de la nomenclature.
        if ((int) ($sbom[self::OWNER_SUPPLIER] ?? 0) > 0) {
            $statements = array_values(array_filter(
                $statements,
                static fn (array $s): bool => in_array(
                    (string) ($s['product_key'] ?? ''),
                    ['', (string) ($sbom['product_key'] ?? '')],
                    true
                )
            ));
        }
        $byId = [];
        foreach ($components as $component) {
            $byId[(int) $component['id']] = $component;
        }
        $found = [];
        foreach (
            $DB->request([
                'FROM'  => SbomTables::VULNERABILITIES,
                'WHERE' => ['plugin_grcmanager_sboms_id' => (int) $sbom['id']],
            ]) as $row
        ) {
            $component = $byId[(int) $row['plugin_grcmanager_sbomcomponents_id']] ?? null;
            $key = $row['vulnerability_id'] . "\0" . (int) $row['plugin_grcmanager_sbomcomponents_id'];
            $found[$key] = [
                'vulnerability_id' => (string) $row['vulnerability_id'],
                'component'        => $component,
                'cvss'             => $row['cvss'] !== null ? (float) $row['cvss'] : null,
                'source'           => 'sbom',
            ];
        }
        foreach (self::parkMatches($components) as [$cveId, $componentId]) {
            $found[$cveId . "\0" . $componentId] ??= [
                'vulnerability_id' => $cveId,
                'component'        => $byId[$componentId],
                'cvss'             => null,
                'source'           => 'park',
            ];
        }
        if ($found === []) {
            return [];
        }

        $cves = array_values(array_unique(array_column($found, 'vulnerability_id')));
        $scores = [];
        $enrichments = ['FROM' => 'glpi_plugin_grcmanager_cveenrichments', 'WHERE' => ['cve_id' => $cves]];
        foreach ($DB->request($enrichments) as $row) {
            $scores[(string) $row['cve_id']] = $row['cvss_score'] !== null ? (float) $row['cvss_score'] : null;
        }
        $kev = [];
        $signals = ['FROM' => ParkVulnerabilitySync::SIGNALS_TABLE, 'WHERE' => ['cve_id' => $cves]];
        foreach ($DB->request($signals) as $row) {
            $kev[(string) $row['cve_id']] = (bool) $row['is_kev'];
        }

        $version = (string) $sbom['product_version'];
        $findings = [];
        foreach ($found as $finding) {
            $component = $finding['component']
                ?? ['bom_ref' => '', 'purl' => '', 'cpe' => '', 'name' => '', 'version' => ''];
            $id = $finding['vulnerability_id'];
            $statement = VexRules::statementFor($statements, $id, [
                'bom_ref' => (string) $component['bom_ref'],
                'purl'    => (string) $component['purl'],
                'name'    => (string) $component['name'],
                // Issue #1443 : un VEX CSAF désigne parfois le composant par sa CPE.
                'cpe'     => (string) ($component['cpe'] ?? ''),
            ], $version);
            $findings[] = [
                'vulnerability_id'  => $id,
                'is_cve'            => str_starts_with($id, 'CVE-'),
                'component_name'    => (string) $component['name'],
                'component_version' => (string) $component['version'],
                'component_key'     => (string) ($component['purl'] !== '' ? $component['purl'] : $component['name']),
                'cvss'              => $finding['cvss'] ?? ($scores[$id] ?? null),
                'is_kev'            => $kev[$id] ?? false,
                'source'            => $finding['source'],
                'status'            => $statement !== null ? (string) $statement['status'] : '',
                'justification'     => $statement !== null ? (string) $statement['justification'] : '',
                'detail'            => $statement !== null ? (string) $statement['detail'] : '',
            ];
        }
        // À traiter d'abord : affectées ou sans déclaration, puis par gravité.
        $rank = static fn (array $f): int => match ($f['status']) {
            VexRules::STATUS_AFFECTED => 0,
            '' => 1,
            VexRules::STATUS_UNDER_INVESTIGATION => 2,
            default => 3,
        };
        $order = static fn (array $f): array => [$rank($f), -($f['cvss'] ?? 0.0), $f['vulnerability_id']];
        usort($findings, static fn (array $a, array $b): int => $order($a) <=> $order($b));

        return $findings;
    }

    /**
     * Couples (CVE, composant) connus de la veille du parc : même produit surveillé (alias égal au
     * nom du composant, ou fabricant et produit de sa CPE) et même version. Aucun appel extérieur.
     *
     * @param list<array<string, mixed>> $components
     * @return list<array{0: string, 1: int}>
     */
    private static function parkMatches(array $components): array
    {
        global $DB;

        if ($components === []) {
            return [];
        }
        $aliases = [];
        foreach ($DB->request(['FROM' => ProductAlias::getTable()]) as $row) {
            $aliases[mb_strtolower((string) $row['alias'])] = (int) $row['plugin_grcmanager_canonicalproducts_id'];
        }
        $products = [];
        foreach ($DB->request(['FROM' => CanonicalProduct::getTable()]) as $row) {
            $products[strtolower($row['manufacturer'] . ':' . $row['product'])] = (int) $row['id'];
        }
        $pairs = [];
        foreach ($components as $component) {
            $version = (string) $component['version'];
            if ($version === '') {
                continue;
            }
            $name = mb_strtolower((string) $component['name']);
            $short = ($slash = strrpos($name, '/')) !== false ? substr($name, $slash + 1) : $name;
            $canonical = $aliases[$name] ?? ($aliases[$short] ?? 0);
            $cpe = VexRules::cpeVendorProduct((string) $component['cpe']);
            if ($canonical === 0 && $cpe !== null) {
                $canonical = $products[$cpe[0] . ':' . $cpe[1]] ?? 0;
            }
            if ($canonical > 0) {
                $pairs[$canonical . "\0" . $version][] = (int) $component['id'];
            }
        }
        if ($pairs === []) {
            return [];
        }
        $ids = [];
        $versions = [];
        foreach (array_keys($pairs) as $pair) {
            [$id, $version] = explode("\0", $pair, 2);
            $ids[] = (int) $id;
            $versions[] = $version;
        }
        $matches = [];
        foreach (
            $DB->request([
                'FROM'  => ParkVulnerabilitySync::PARK_CVES_TABLE,
                'WHERE' => [
                    'plugin_grcmanager_canonicalproducts_id' => array_values(array_unique($ids)),
                    'version'                                => array_values(array_unique($versions)),
                ],
            ]) as $row
        ) {
            $pair = $row['plugin_grcmanager_canonicalproducts_id'] . "\0" . $row['version'];
            foreach ($pairs[$pair] ?? [] as $componentId) {
                $matches[] = [(string) $row['cve_id'], $componentId];
            }
        }

        return $matches;
    }

    // ------------------------------------------------------------------ Écriture.

    /**
     * Importe une nomenclature pour une version de l'application ; les déclarations VEX qu'elle
     * contient (CycloneDX avec analyse) sont enregistrées aussi.
     *
     * @return array{error: string, id: int, components: int, vulnerabilities: int, statements: int,
     *     kept: int}
     */
    public static function importSbom(int $appliancesId, string $version, string $content, string $fileName): array
    {
        global $DB;

        $result = [
            'error' => '', 'id' => 0, 'components' => 0, 'vulnerabilities' => 0, 'statements' => 0, 'kept' => 0,
        ];
        $version = SbomParser::text($version, 100);
        if ($version === '') {
            return ['error' => 'version'] + $result;
        }
        $parsed = SbomParser::parseSbom($content);
        if ($parsed['error'] !== '') {
            return ['error' => $parsed['error']] + $result;
        }
        $sbomsId = self::storeSbom(['appliances_id' => $appliancesId], $version, $parsed, $fileName);
        $stored = self::storeContent($sbomsId, $parsed);
        [$statements, $kept] = self::saveStatements(
            ['appliances_id' => $appliancesId],
            $version,
            $parsed['vulnerabilities'],
            $parsed['format'],
            VexRules::ORIGIN_SBOM,
            $parsed['date']
        );

        return [
            'error' => '', 'id' => $sbomsId, 'components' => count($parsed['components']),
            'vulnerabilities' => $stored, 'statements' => $statements, 'kept' => $kept,
        ];
    }

    /**
     * @param array<string, int|string> $fields propriétaire et champs propres au fournisseur
     * @param array<string, mixed> $parsed
     */
    private static function storeSbom(array $fields, string $version, array $parsed, string $fileName): int
    {
        global $DB;

        $DB->insert(SbomTables::SBOMS, $fields + [
            'product_version' => $version,
            'format'          => $parsed['format'],
            'spec_version'    => $parsed['spec_version'],
            'document_name'   => $parsed['name'],
            'file_name'       => SbomParser::text(basename($fileName), 255),
            'components'      => count($parsed['components']),
            'users_id'        => (int) Session::getLoginUserID(),
            'date_creation'   => self::now(),
        ]);

        return (int) $DB->insertId();
    }

    /**
     * Composants et vulnérabilités citées d'une nomenclature qui vient d'être enregistrée.
     *
     * @param array<string, mixed> $parsed
     * @return int vulnérabilités enregistrées
     */
    private static function storeContent(int $sbomsId, array $parsed): int
    {
        global $DB;

        $refs = [];
        foreach ($parsed['components'] as $component) {
            $DB->insert(SbomTables::COMPONENTS, ['plugin_grcmanager_sboms_id' => $sbomsId] + $component);
            $componentId = (int) $DB->insertId();
            foreach ([$component['bom_ref'], $component['purl']] as $ref) {
                if ($ref !== '') {
                    $refs[$ref] ??= $componentId;
                }
            }
        }
        $count = 0;
        foreach ($parsed['vulnerabilities'] as $vulnerability) {
            foreach ($vulnerability['components'] as $ref) {
                if (!isset($refs[$ref])) {
                    continue;
                }
                $DB->insert(SbomTables::VULNERABILITIES, [
                    'plugin_grcmanager_sboms_id'          => $sbomsId,
                    'plugin_grcmanager_sbomcomponents_id' => $refs[$ref],
                    'vulnerability_id'                    => $vulnerability['id'],
                    'cvss'                                => $vulnerability['cvss'],
                ]);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Importe un document VEX (CycloneDX ou OpenVEX) pour une version de l'application (vide :
     * toutes les versions).
     *
     * @return array{error: string, statements: int, kept: int}
     */
    public static function importVex(int $appliancesId, string $version, string $content): array
    {
        $parsed = SbomParser::parseVex($content);
        if ($parsed['error'] !== '') {
            return ['error' => $parsed['error'], 'statements' => 0, 'kept' => 0];
        }

        [$statements, $kept] = self::saveStatements(
            ['appliances_id' => $appliancesId],
            SbomParser::text($version, 100),
            $parsed['vulnerabilities'],
            $parsed['format'],
            VexRules::ORIGIN_VEX,
            $parsed['date']
        );

        return ['error' => '', 'statements' => $statements, 'kept' => $kept];
    }

    /**
     * Déclarations d'un document importé ; origin (VexRules::ORIGIN_*) et date du document décident
     * si chacune remplace celle déjà enregistrée (issue #1679).
     *
     * @param array<string, int|string> $owner appliances_id, ou suppliers_id et product_key
     * @param list<array<string, mixed>> $vulnerabilities
     * @return array{0: int, 1: int} déclarations enregistrées, et déclarations en place gardées
     */
    private static function saveStatements(
        array $owner,
        string $version,
        array $vulnerabilities,
        string $source,
        string $origin,
        string $documentDate
    ): array {
        $count = 0;
        $kept = 0;
        $supplier = (int) ($owner[self::OWNER_SUPPLIER] ?? 0) > 0;
        foreach ($vulnerabilities as $vulnerability) {
            if ((string) $vulnerability['status'] === '') {
                continue;
            }
            // Issue #1443 : sans version saisie, celle que le document du fournisseur donne au produit.
            $statementVersion = $version === '' && $supplier ? (string) ($vulnerability['version'] ?? '') : $version;
            $components = $vulnerability['components'] === [] ? [''] : $vulnerability['components'];
            foreach ($components as $component) {
                $saved = self::upsertStatement($owner, [
                    'product_version'  => $statementVersion,
                    'vulnerability_id' => (string) $vulnerability['id'],
                    'component'        => (string) $component,
                    'status'           => (string) $vulnerability['status'],
                    'justification'    => (string) $vulnerability['justification'],
                    'detail'           => (string) $vulnerability['detail'],
                    'source'           => $source,
                    'origin'           => $origin,
                    'document_date'    => $documentDate,
                ]);
                $count += $saved ? 1 : 0;
                $kept += $saved ? 0 : 1;
            }
        }

        return [$count, $kept];
    }

    /**
     * Déclaration saisie dans l'onglet.
     *
     * @param array<string, mixed> $input
     * @return string code d'erreur, vide si enregistrée
     */
    public static function declare(int $appliancesId, array $input, string $owner = self::OWNER_APPLIANCE): string
    {
        $raw = $input['vulnerability_id'] ?? null;
        $id = SbomParser::vulnerabilityId(is_string($raw) ? trim($raw) : '');
        $status = is_string($input['status'] ?? null) ? $input['status'] : '';
        $justification = is_string($input['justification'] ?? null) ? $input['justification'] : '';
        $detail = SbomParser::text($input['detail'] ?? '', 2000);
        $error = VexRules::validate($id, $status, $justification, $detail);
        if ($error !== '') {
            return $error;
        }
        $key = self::ownerField($owner) === self::OWNER_SUPPLIER
            ? [
                self::OWNER_SUPPLIER => $appliancesId,
                'product_key'        => SbomParser::text($input['product_key'] ?? '', 255),
            ]
            : [self::OWNER_APPLIANCE => $appliancesId];
        self::upsertStatement($key, [
            'product_version'  => SbomParser::text($input['product_version'] ?? '', 100),
            'vulnerability_id' => $id,
            'component'        => SbomParser::text($input['component'] ?? '', 512),
            'status'           => $status,
            'justification'    => $justification,
            'detail'           => $detail,
            'source'           => VexRules::SOURCE_MANUAL,
            'origin'           => VexRules::ORIGIN_MANUAL,
            'document_date'    => self::now(),
        ]);

        return '';
    }

    /**
     * Une seule déclaration par application, version, vulnérabilité et composant. Issue #1679 : la
     * nouvelle ne remplace l'ancienne que si VexRules::replaces() le permet (un VEX importé à part
     * l'emporte sur l'analyse d'une nomenclature, puis la date du document décide).
     *
     * @param array<string, int|string> $owner appliances_id, ou suppliers_id et product_key
     * @param array<string, string> $fields
     * @return bool enregistrée (false : la déclaration en place est gardée)
     */
    private static function upsertStatement(array $owner, array $fields): bool
    {
        global $DB;

        $key = $owner + array_intersect_key(
            $fields,
            array_flip(['product_version', 'vulnerability_id', 'component'])
        );
        $documentDate = $fields['document_date'] ?? '';
        $values = ['document_date' => $documentDate !== '' ? $documentDate : null] + $fields + [
            'users_id' => (int) Session::getLoginUserID(), 'date_mod' => self::now(),
        ];
        $existing = $DB->request([
            'SELECT' => ['id', 'origin', 'document_date'], 'FROM' => SbomTables::VEX, 'WHERE' => $key, 'LIMIT' => 1,
        ])->current();
        if ($existing === null) {
            $DB->insert(SbomTables::VEX, $key + $values);

            return true;
        }
        if (
            !VexRules::replaces(
                (string) $existing['origin'],
                (string) ($existing['document_date'] ?? ''),
                $fields['origin'] ?? '',
                $documentDate
            )
        ) {
            return false;
        }
        $DB->update(SbomTables::VEX, $values, ['id' => (int) $existing['id']]);

        return true;
    }

    /** Application d'une nomenclature (0 si inconnue). */
    public static function applianceOfSbom(int $sbomsId): int
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => 'appliances_id', 'FROM' => SbomTables::SBOMS, 'WHERE' => ['id' => $sbomsId],
        ])->current();

        return $row !== null ? (int) $row['appliances_id'] : 0;
    }

    /** Application d'une déclaration (0 si inconnue). */
    public static function applianceOfStatement(int $statementsId): int
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => 'appliances_id', 'FROM' => SbomTables::VEX, 'WHERE' => ['id' => $statementsId],
        ])->current();

        return $row !== null ? (int) $row['appliances_id'] : 0;
    }

    public static function deleteSbom(int $sbomsId): void
    {
        global $DB;

        $DB->delete(SbomTables::VULNERABILITIES, ['plugin_grcmanager_sboms_id' => $sbomsId]);
        $DB->delete(SbomTables::COMPONENTS, ['plugin_grcmanager_sboms_id' => $sbomsId]);
        $DB->delete(SbomTables::SBOMS, ['id' => $sbomsId]);
    }

    public static function deleteStatement(int $statementsId): void
    {
        global $DB;

        $DB->delete(SbomTables::VEX, ['id' => $statementsId]);
    }

    private static function now(): string
    {
        return (string) (Session::getCurrentTime() ?? date('Y-m-d H:i:s'));
    }

    // ------------------------------------------------------------------ Fournisseurs (#1443).

    /** Colonne du propriétaire (application par défaut). */
    private static function ownerField(string $owner): string
    {
        return $owner === self::OWNER_SUPPLIER ? self::OWNER_SUPPLIER : self::OWNER_APPLIANCE;
    }

    /** @return array<string, string> */
    public static function matchLabels(): array
    {
        return [
            SoftwareMatchRules::STATUS_MATCHED   => __('Matched with the inventory', 'grcmanager'),
            SoftwareMatchRules::STATUS_MANUAL    => __('Matched by hand', 'grcmanager'),
            SoftwareMatchRules::STATUS_AMBIGUOUS => __('Ambiguous: several software', 'grcmanager'),
            SoftwareMatchRules::STATUS_NOT_FOUND => __('Not found in the inventory', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function matchColors(): array
    {
        return [
            SoftwareMatchRules::STATUS_MATCHED   => 'success',
            SoftwareMatchRules::STATUS_MANUAL    => 'success',
            SoftwareMatchRules::STATUS_AMBIGUOUS => 'warning',
            SoftwareMatchRules::STATUS_NOT_FOUND => 'secondary',
        ];
    }

    /** @return array<string, string> */
    public static function matchMethodLabels(): array
    {
        return [
            SoftwareMatchRules::METHOD_CPE  => __('by CPE identifier', 'grcmanager'),
            SoftwareMatchRules::METHOD_PURL => __('by package URL (purl)', 'grcmanager'),
            SoftwareMatchRules::METHOD_NAME => __('by name', 'grcmanager'),
        ];
    }

    /**
     * Importe la nomenclature livrée par un fournisseur. La version est celle saisie, sinon celle du
     * produit décrit par le fichier. Une nomenclature du même produit et de la même version remplace
     * la précédente (pas de doublon) ; un logiciel choisi à la main reste choisi si le nouveau
     * rapprochement ne trouve rien de sûr.
     *
     * @return array{error: string, id: int, components: int, vulnerabilities: int, statements: int,
     *     kept: int, match: string, replaced: bool}
     */
    public static function importSupplierSbom(
        int $suppliersId,
        string $version,
        string $content,
        string $fileName
    ): array {
        global $DB;

        $result = [
            'error' => '', 'id' => 0, 'components' => 0, 'vulnerabilities' => 0, 'statements' => 0,
            'kept' => 0, 'match' => '', 'replaced' => false,
        ];
        $parsed = SbomParser::parseSbom($content);
        if ($parsed['error'] !== '') {
            return ['error' => $parsed['error']] + $result;
        }
        $product = $parsed['product'];
        $product['name'] = $product['name'] !== '' ? $product['name'] : $parsed['name'];
        $version = SbomParser::text($version, 100);
        $version = $version !== '' ? $version : $product['version'];
        $product['version'] = $version;
        $key = SoftwareMatchRules::productKey($product['name'], $product['purl']);
        if ($version === '' || $key === '') {
            return ['error' => 'version'] + $result;
        }

        $previous = $DB->request([
            'FROM'  => SbomTables::SBOMS,
            'WHERE' => [self::OWNER_SUPPLIER => $suppliersId, 'product_key' => $key, 'product_version' => $version],
        ]);
        $manual = 0;
        foreach ($previous as $row) {
            if ((string) $row['match_status'] === SoftwareMatchRules::STATUS_MANUAL) {
                $manual = (int) $row['softwares_id'];
            }
            self::deleteSbom((int) $row['id']);
            $result['replaced'] = true;
        }

        $match = self::matchSoftware($product);
        if ($manual > 0 && $match['status'] !== SoftwareMatchRules::STATUS_MATCHED) {
            $match = ['status' => SoftwareMatchRules::STATUS_MANUAL, 'method' => '', 'softwares_id' => $manual];
        }
        $sbomsId = self::storeSbom([
            self::OWNER_SUPPLIER  => $suppliersId,
            'product_key'         => $key,
            'product_name'        => SbomParser::text($product['name'], 255),
            'product_purl'        => $product['purl'],
            'product_cpe'         => $product['cpe'],
            'softwares_id'        => $match['softwares_id'],
            'softwareversions_id' => self::versionOf($match['softwares_id'], $version),
            'match_status'        => $match['status'],
            'match_method'        => $match['method'],
        ], $version, $parsed, $fileName);
        $stored = self::storeContent($sbomsId, $parsed);
        [$statements, $kept] = self::saveStatements(
            [self::OWNER_SUPPLIER => $suppliersId, 'product_key' => $key],
            $version,
            $parsed['vulnerabilities'],
            $parsed['format'],
            VexRules::ORIGIN_SBOM,
            $parsed['date']
        );

        return [
            'error' => '', 'id' => $sbomsId, 'components' => count($parsed['components']),
            'vulnerabilities' => $stored, 'statements' => $statements, 'kept' => $kept,
            'match' => $match['status'],
        ] + $result;
    }

    /**
     * Document VEX d'un fournisseur (CycloneDX VEX, OpenVEX ou CSAF VEX), pour l'un de ses produits
     * (clé d'identité, vide : tous) ; sans version saisie, celle que le document donne au produit.
     *
     * @return array{error: string, statements: int, kept: int}
     */
    public static function importSupplierVex(
        int $suppliersId,
        string $productKey,
        string $version,
        string $content
    ): array {
        $parsed = SbomParser::parseVex($content);
        if ($parsed['error'] !== '') {
            return ['error' => $parsed['error'], 'statements' => 0, 'kept' => 0];
        }

        [$statements, $kept] = self::saveStatements(
            [self::OWNER_SUPPLIER => $suppliersId, 'product_key' => SbomParser::text($productKey, 255)],
            SbomParser::text($version, 100),
            $parsed['vulnerabilities'],
            $parsed['format'],
            VexRules::ORIGIN_VEX,
            $parsed['date']
        );

        return ['error' => '', 'statements' => $statements, 'kept' => $kept];
    }

    /**
     * Rapprochement d'un produit avec les logiciels visibles du parc (entités de la session, ni
     * supprimés ni modèles), par CPE, purl puis nom.
     *
     * @param array<string, string> $product
     * @return array{status: string, method: string, softwares_id: int, candidates: list<int>}
     */
    public static function matchSoftware(array $product): array
    {
        global $DB;

        $softwares = [];
        foreach (
            $DB->request([
                'SELECT'    => ['glpi_softwares.id', 'glpi_softwares.name', 'glpi_manufacturers.name AS manufacturer'],
                'FROM'      => 'glpi_softwares',
                'LEFT JOIN' => [
                    'glpi_manufacturers' => ['FKEY' => [
                        'glpi_manufacturers' => 'id',
                        'glpi_softwares'     => 'manufacturers_id',
                    ]],
                ],
                'WHERE'     => ['glpi_softwares.is_deleted' => 0, 'glpi_softwares.is_template' => 0]
                    + getEntitiesRestrictCriteria('glpi_softwares', '', '', true),
            ]) as $row
        ) {
            $softwares[] = [
                'id'           => (int) $row['id'],
                'name'         => (string) $row['name'],
                'manufacturer' => (string) ($row['manufacturer'] ?? ''),
            ];
        }
        $aliases = [];
        $aliasToProduct = [];
        foreach ($DB->request(['FROM' => ProductAlias::getTable()]) as $row) {
            $canonical = (int) $row['plugin_grcmanager_canonicalproducts_id'];
            $aliases[$canonical][] = (string) $row['alias'];
            $aliasToProduct[SoftwareMatchRules::normalize((string) $row['alias'])] = $canonical;
        }
        $cpeAliases = [];
        foreach ($DB->request(['FROM' => CanonicalProduct::getTable()]) as $row) {
            $cpeKey = strtolower($row['manufacturer'] . ':' . $row['product']);
            $cpeAliases[$cpeKey] = array_merge($cpeAliases[$cpeKey] ?? [], $aliases[(int) $row['id']] ?? []);
        }
        foreach ($DB->request(['FROM' => CpeReference::getTable()]) as $row) {
            $parts = VexRules::cpeVendorProduct((string) $row['cpe']);
            if ($parts !== null) {
                $cpeKey = $parts[0] . ':' . $parts[1];
                $cpeAliases[$cpeKey] = array_merge(
                    $cpeAliases[$cpeKey] ?? [],
                    $aliases[(int) $row['plugin_grcmanager_canonicalproducts_id']] ?? []
                );
            }
        }

        $match = SoftwareMatchRules::match($product, $softwares, $cpeAliases, $aliasToProduct, []);
        if ($match['status'] === SoftwareMatchRules::STATUS_AMBIGUOUS && ($product['version'] ?? '') !== '') {
            $versions = [];
            foreach (
                $DB->request([
                    'SELECT' => ['softwares_id', 'name'],
                    'FROM'   => 'glpi_softwareversions',
                    'WHERE'  => ['softwares_id' => $match['candidates']],
                ]) as $row
            ) {
                $versions[(int) $row['softwares_id']][] = (string) $row['name'];
            }
            $match = SoftwareMatchRules::match($product, $softwares, $cpeAliases, $aliasToProduct, $versions);
        }

        return $match;
    }

    /** Version du parc d'un logiciel qui correspond à la version du document (0 si aucune). */
    private static function versionOf(int $softwaresId, string $version): int
    {
        global $DB;

        if ($softwaresId <= 0) {
            return 0;
        }
        $versions = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => 'glpi_softwareversions',
                'WHERE'  => ['softwares_id' => $softwaresId],
            ]) as $row
        ) {
            $versions[(int) $row['id']] = (string) $row['name'];
        }

        return SoftwareMatchRules::versionId($version, $versions);
    }

    /**
     * Rattache à la main une nomenclature de fournisseur à un logiciel visible du parc.
     *
     * @return string code d'erreur, vide si enregistré
     */
    public static function linkSoftware(int $sbomsId, int $softwaresId): string
    {
        global $DB;

        $sbom = $DB->request(['FROM' => SbomTables::SBOMS, 'WHERE' => ['id' => $sbomsId]])->current();
        if ($sbom === null || (int) $sbom[self::OWNER_SUPPLIER] <= 0) {
            return 'software';
        }
        if ($softwaresId <= 0 || !(bool) Software::canView() || !(new Software())->can($softwaresId, READ)) {
            return 'software';
        }
        $DB->update(SbomTables::SBOMS, [
            'softwares_id'        => $softwaresId,
            'softwareversions_id' => self::versionOf($softwaresId, (string) $sbom['product_version']),
            'match_status'        => SoftwareMatchRules::STATUS_MANUAL,
            'match_method'        => '',
        ], ['id' => $sbomsId]);

        return '';
    }

    /**
     * Propriétaire d'une nomenclature : [colonne, identifiant] ; [appliances_id, 0] si inconnue.
     *
     * @return array{0: string, 1: int}
     */
    public static function ownerOfSbom(int $sbomsId): array
    {
        return self::ownerOf(SbomTables::SBOMS, $sbomsId);
    }

    /**
     * @return array{0: string, 1: int}
     */
    public static function ownerOfStatement(int $statementsId): array
    {
        return self::ownerOf(SbomTables::VEX, $statementsId);
    }

    /**
     * @return array{0: string, 1: int}
     */
    public static function ownerOf(string $table, int $id): array
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => [self::OWNER_APPLIANCE, self::OWNER_SUPPLIER], 'FROM' => $table, 'WHERE' => ['id' => $id],
        ])->current();
        if ($row !== null && (int) $row[self::OWNER_SUPPLIER] > 0) {
            return [self::OWNER_SUPPLIER, (int) $row[self::OWNER_SUPPLIER]];
        }

        return [self::OWNER_APPLIANCE, $row !== null ? (int) $row[self::OWNER_APPLIANCE] : 0];
    }

    /**
     * Données de l'onglet « SBOM et VEX » d'un fournisseur : mêmes nomenclatures détaillées que pour
     * une application, avec le produit décrit et son rapprochement avec le parc.
     *
     * @return array<string, mixed>
     */
    public static function supplierTabData(Supplier $supplier): array
    {
        global $DB;

        $suppliersId = (int) $supplier->getID();
        $statements = self::statements($suppliersId, self::OWNER_SUPPLIER);
        $canEdit = self::canEditSupplier();
        $canSeeSoftware = (bool) Software::canView();
        // Issue #1679 : mêmes règles de licence (#1446) que pour les nomenclatures d'une application.
        $licensePolicy = SbomLicense::getPolicy();
        $waiverLinks = SbomLicense::waiverLinks($suppliersId, self::OWNER_SUPPLIER);
        // Produits du fournisseur (clé d'identité vers nom), pour le VEX et la liste des déclarations.
        $products = [];
        $sboms = [];
        foreach (self::sboms($suppliersId, self::OWNER_SUPPLIER) as $index => $sbom) {
            if ($index < self::DETAILED_SBOMS) {
                $components = self::components((int) $sbom['id']);
                $findings = self::findings($sbom, $components, $statements);
                $sbom['findings'] = $findings;
                $sbom['indicators'] = VexRules::indicators($findings);
                $sbom['license'] = SbomLicense::forSbom($components, $waiverLinks, $licensePolicy);
                $sbom['listed_components'] = array_slice($components, 0, self::LISTED_COMPONENTS);
            }
            $sbom['date'] = Html::convDateTime((string) $sbom['date_creation']);
            $sbom['user_name'] = (int) $sbom['users_id'] > 0 ? getUserName((int) $sbom['users_id']) : '';
            $sbom['software'] = null;
            $sbom['software_hidden'] = FormPreset::isHidden(Software::class, (int) $sbom['softwares_id']);
            $softwaresId = (int) $sbom['softwares_id'];
            $software = new Software();
            if ($softwaresId > 0 && $canSeeSoftware && $software->can($softwaresId, READ)) {
                $versionsId = (int) $sbom['softwareversions_id'];
                $sbom['software'] = [
                    'name'          => (string) $software->fields['name'],
                    'url'           => Software::getFormURLWithID($softwaresId),
                    'version_found' => $versionsId > 0,
                    'installations' => $versionsId > 0 ? countElementsInTable(
                        'glpi_items_softwareversions',
                        ['softwareversions_id' => $versionsId, 'is_deleted' => 0]
                    ) : 0,
                ];
            }
            // Logiciels proposés pour un rapprochement ambigu (seulement ceux que la personne voit).
            $sbom['candidates'] = [];
            $ambiguous = (string) $sbom['match_status'] === SoftwareMatchRules::STATUS_AMBIGUOUS;
            if ($canEdit && $canSeeSoftware && $ambiguous) {
                $match = self::matchSoftware([
                    'name' => (string) $sbom['product_name'], 'version' => (string) $sbom['product_version'],
                    'purl' => (string) $sbom['product_purl'], 'cpe' => (string) $sbom['product_cpe'],
                    'supplier' => (string) $supplier->fields['name'],
                ]);
                foreach ($match['candidates'] as $candidate) {
                    $row = $DB->request([
                        'SELECT' => ['id', 'name', 'entities_id'],
                        'FROM'   => 'glpi_softwares',
                        'WHERE'  => ['id' => $candidate],
                    ])->current();
                    if ($row !== null) {
                        $sbom['candidates'][(int) $row['id']] = sprintf(
                            '%1$s (%2$s)',
                            (string) $row['name'],
                            Dropdown::getDropdownName('glpi_entities', (int) $row['entities_id'])
                        );
                    }
                }
            }
            $products[(string) $sbom['product_key']] ??= (string) $sbom['product_name'];
            $sboms[] = $sbom;
        }
        foreach ($statements as &$statement) {
            $statement['date'] = Html::convDateTime((string) $statement['date_mod']);
            $statement['user_name'] = (int) $statement['users_id'] > 0 ? getUserName((int) $statement['users_id']) : '';
            $statement['product_label'] = (string) $statement['product_key'] !== ''
                ? ($products[(string) $statement['product_key']] ?? (string) $statement['product_key'])
                : '';
        }
        unset($statement);

        return [
            'supplier_mode'   => true,
            'owner_field'     => self::OWNER_SUPPLIER,
            'owner_id'        => $suppliersId,
            'appliances_id'   => 0,
            'sboms'           => $sboms,
            'statements'      => array_reverse($statements),
            'products'        => $products,
            'journal'         => ImportJournal::latest(self::class, $supplier),
            'can_edit'        => $canEdit,
            'can_link'        => $canEdit && $canSeeSoftware,
            'action'          => self::getFormURL(),
            'statuses'        => self::statusLabels(),
            'status_colors'   => self::statusColors(),
            'justifications'  => self::justificationLabels(),
            'sources'         => self::sourceLabels(),
            'formats'         => self::formatLabels(),
            'match_labels'    => self::matchLabels(),
            'match_colors'    => self::matchColors(),
            'match_methods'   => self::matchMethodLabels(),
            'max_mb'          => (int) (SbomParser::MAX_BYTES / 1024 / 1024),
            'max_components'  => SbomParser::MAX_COMPONENTS,
            'detailed'        => self::DETAILED_SBOMS,
            'listed'          => self::LISTED_COMPONENTS,
            'register_url'    => '',
            'dtrack'          => null,
            'license'         => SbomLicense::labels() + [
                'links'    => $waiverLinks,
                'waivers'  => $canEdit ? SbomLicense::availableWaivers() : [],
                'new_url'  => Waiver::canCreate() ? Waiver::getFormURL() : '',
            ],
        ];
    }

    /**
     * Encadré de l'onglet « Sécurité » du fournisseur (A.5.21) : nomenclatures reçues, ou badge
     * « SBOM absent » ; null sans le droit de l'onglet « SBOM et VEX ».
     *
     * @return array{count: int, products: int, last: string, unmatched: int, affected: int,
     *     without_statement: int}|null
     */
    public static function supplierSummary(int $suppliersId): ?array
    {
        if (!self::canViewSupplier()) {
            return null;
        }
        $sboms = self::sboms($suppliersId, self::OWNER_SUPPLIER);
        $statements = $sboms !== [] ? self::statements($suppliersId, self::OWNER_SUPPLIER) : [];
        $latest = [];
        $unmatched = 0;
        foreach ($sboms as $sbom) {
            if (isset($latest[(string) $sbom['product_key']])) {
                continue;
            }
            $latest[(string) $sbom['product_key']] = $sbom;
            if (
                !in_array(
                    (string) $sbom['match_status'],
                    [SoftwareMatchRules::STATUS_MATCHED, SoftwareMatchRules::STATUS_MANUAL],
                    true
                )
            ) {
                $unmatched++;
            }
        }
        $indicators = VexRules::indicators([]);
        foreach ($latest as $sbom) {
            $findings = self::findings($sbom, self::components((int) $sbom['id']), $statements);
            foreach (VexRules::indicators($findings) as $key => $value) {
                $indicators[$key] += $value;
            }
        }

        return [
            'count'             => count($sboms),
            'products'          => count($latest),
            'last'              => $sboms !== []
                ? (string) Html::convDateTime((string) $sboms[0]['date_creation'])
                : '',
            'unmatched'         => $unmatched,
            'affected'          => $indicators[VexRules::STATUS_AFFECTED],
            'without_statement' => $indicators['without_statement'],
        ];
    }

    // ------------------------------------------------------------------ Preuves.

    /**
     * Preuves sur la fiche des mesures A.5.21, A.8.8 et A.8.28 : applications du registre du
     * développement sécurisé avec une nomenclature, et vulnérabilités de la dernière nomenclature de
     * chaque application visible, par statut VEX (null pour une autre mesure ou sans le droit).
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        global $DB;

        if (!in_array($code, self::CONTROL_CODES, true) || !self::canView()) {
            return null;
        }
        $latest = [];
        foreach (
            $DB->request([
                'SELECT'     => [SbomTables::SBOMS . '.*'],
                'FROM'       => SbomTables::SBOMS,
                'INNER JOIN' => [
                    'glpi_appliances' => ['FKEY' => ['glpi_appliances' => 'id', SbomTables::SBOMS => 'appliances_id']],
                ],
                'WHERE'      => ['glpi_appliances.is_deleted' => 0]
                    + getEntitiesRestrictCriteria('glpi_appliances', '', '', true),
                'ORDER'      => [SbomTables::SBOMS . '.date_creation DESC', SbomTables::SBOMS . '.id DESC'],
            ]) as $row
        ) {
            $latest[(int) $row['appliances_id']] ??= $row;
        }
        $indicators = VexRules::indicators([]);
        foreach ($latest as $appliancesId => $sbom) {
            $findings = self::findings($sbom, self::components((int) $sbom['id']), self::statements($appliancesId));
            foreach (VexRules::indicators($findings) as $key => $value) {
                $indicators[$key] += $value;
            }
        }
        // Issue #1443 : fournisseurs visibles dont au moins un SBOM a été reçu (A.5.21).
        $suppliers = 0;
        if ((bool) Supplier::canView()) {
            $suppliers = count($DB->request([
                'SELECT'     => [SbomTables::SBOMS . '.suppliers_id'],
                'DISTINCT'   => true,
                'FROM'       => SbomTables::SBOMS,
                'INNER JOIN' => [
                    'glpi_suppliers' => ['FKEY' => ['glpi_suppliers' => 'id', SbomTables::SBOMS => 'suppliers_id']],
                ],
                'WHERE'      => ['glpi_suppliers.is_deleted' => 0]
                    + getEntitiesRestrictCriteria('glpi_suppliers', '', '', true),
            ]));
        }
        $register = array_column(SecureDevelopment::applications(), 'appliances_id');
        $withSbom = array_intersect(array_map('intval', $register), array_keys($latest));

        return [
            'code'        => $code,
            'products'    => count($latest),
            'register'    => count($register),
            'register_without' => count($register) - count($withSbom),
            'indicators'  => $indicators,
            'suppliers'   => $suppliers,
            'date'        => (string) Html::convDateTime(self::now()),
            'url'         => SecureDevelopment::getPageURL(),
        ];
    }
}
