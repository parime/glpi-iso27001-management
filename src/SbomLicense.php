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
use Config;
use GlpiPlugin\Grcmanager\Config\Block\SbomLicensePolicyBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SbomLicenseTables;
use GlpiPlugin\Grcmanager\Install\SbomTables;
use GlpiPlugin\Grcmanager\Services\Sbom\LicensePolicyRules as Rules;
use GlpiPlugin\Grcmanager\Services\Sbom\SbomParser;
use GlpiPlugin\Grcmanager\Services\Sbom\SpdxLicenseList;
use GlpiPlugin\Grcmanager\Services\Waiver\WaiverRules;
use Html;
use Session;
use Supplier;

/**
 * Issue #1446 : licences des composants des SBOM (#869) face aux règles de l'organisation.
 *
 * - Règles : réglage du plugin (onglet « Parc », bloc SbomLicensePolicyBlock) : licence SPDX
 *   autorisée, à examiner ou interdite, familles de copyleft proposées, statut des licences sans
 *   règle. Calcul local (liste SPDX embarquée), aucun appel extérieur.
 * - Constat par composant et par version dans l'onglet « SBOM et VEX » de l'application ; une
 *   dérogation (#170) peut couvrir un composant (toutes ses versions ou une seule).
 * - Encadré sur la mesure A.5.32 (droits de propriété intellectuelle) et sur la page du registre du
 *   développement sécurisé.
 *
 * Droits : ceux de l'onglet « SBOM et VEX » (ProductSbom) pour voir et rattacher une dérogation,
 * lecture des dérogations pour les nommer ; configuration du plugin (mise à jour) pour les règles.
 */
final class SbomLicense
{
    public const POLICY_KEY = 'sbom_license_policy';

    /** Mesure qui reçoit l'encadré des licences. */
    public const CONTROL_CODE = 'A.5.32';

    /** Spécification des expressions de licence suivie (annexe D de SPDX 2.3). */
    public const SPEC_URL = 'https://spdx.github.io/spdx-spec/v2.3/SPDX-license-expressions/';

    /** @var array{default: string, rules: array<string, string>}|null */
    private static ?array $policyCache = null;

    // ------------------------------------------------------------------ Règles.

    /** @return array{default: string, rules: array<string, string>} */
    public static function getPolicy(): array
    {
        if (self::$policyCache === null) {
            $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::POLICY_KEY]);
            $stored = json_decode((string) ($values[self::POLICY_KEY] ?? ''), true);
            self::$policyCache = Rules::normalizePolicy(is_array($stored) ? $stored : null);
        }

        return self::$policyCache;
    }

    /**
     * @param array<mixed>|null $policy null : aucune règle, licences à examiner
     * @return array{default: string, rules: array<string, string>}
     */
    public static function setPolicy(?array $policy): array
    {
        $policy = Rules::normalizePolicy($policy);
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::POLICY_KEY => json_encode($policy)]);
        self::$policyCache = $policy;

        return $policy;
    }

    public static function canManagePolicy(): bool
    {
        return (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE);
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::ALLOWED   => _x('licence status', 'Allowed', 'grcmanager'),
            Rules::REVIEW    => _x('licence status', 'To review', 'grcmanager'),
            Rules::FORBIDDEN => _x('licence status', 'Forbidden', 'grcmanager'),
            Rules::NONE      => __('No licence declared', 'grcmanager'),
            Rules::WAIVED    => __('Covered by a waiver', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function statusColors(): array
    {
        return [
            Rules::ALLOWED   => 'success',
            Rules::REVIEW    => 'warning',
            Rules::FORBIDDEN => 'danger',
            Rules::NONE      => 'secondary',
            Rules::WAIVED    => 'info',
        ];
    }

    /** @return array<string, string> */
    public static function statusIcons(): array
    {
        return [
            Rules::ALLOWED   => 'ti-circle-check',
            Rules::REVIEW    => 'ti-alert-triangle',
            Rules::FORBIDDEN => 'ti-ban',
            Rules::NONE      => 'ti-help-circle',
            Rules::WAIVED    => 'ti-file-alert',
        ];
    }

    /** @return array<string, string> */
    public static function familyLabels(): array
    {
        return [
            SpdxLicenseList::FAMILY_WEAK    => __('Weak copyleft (LGPL, MPL, EPL...)', 'grcmanager'),
            SpdxLicenseList::FAMILY_STRONG  => __('Strong copyleft (GPL...)', 'grcmanager'),
            SpdxLicenseList::FAMILY_NETWORK => __('Network copyleft (AGPL, EUPL, OSL, SSPL...)', 'grcmanager'),
            SpdxLicenseList::FAMILY_MAXIMAL => __('Maximal copyleft (RPL, Parity, CAL)', 'grcmanager'),
        ];
    }

    /** Adresse du réglage des règles (onglet « Parc » de la configuration du plugin). */
    public static function settingsUrl(): string
    {
        return ConfigTabs::url('assets', SbomLicensePolicyBlock::ANCHOR);
    }

    /**
     * Données communes des écrans qui montrent un statut de licence.
     *
     * @return array<string, mixed>
     */
    public static function labels(): array
    {
        return [
            'statuses'     => self::statusLabels(),
            'colors'       => self::statusColors(),
            'icons'        => self::statusIcons(),
            'settings_url' => self::canManagePolicy() ? self::settingsUrl() : '',
        ];
    }

    // ------------------------------------------------------------------ Dérogations.

    /**
     * Dérogations rattachées aux composants d'une application (ou d'un fournisseur, issue #1679), avec
     * leur état (seulement celles que la personne peut lire ; les autres comptent sans être nommées).
     *
     * @return list<array<string, mixed>>
     */
    public static function waiverLinks(int $ownerId, string $ownerField = ProductSbom::OWNER_APPLIANCE): array
    {
        global $DB;

        $links = [];
        foreach (
            $DB->request([
                'FROM'  => SbomLicenseTables::WAIVERS,
                'WHERE' => [self::ownerField($ownerField) => $ownerId],
                'ORDER' => ['component', 'component_version'],
            ]) as $row
        ) {
            $links[] = $row;
        }
        if ($links === []) {
            return [];
        }
        $waivers = [];
        $ids = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['plugin_grcmanager_waivers_id'],
            $links
        )));
        foreach (
            $DB->request([
                'FROM'  => Waiver::getTable(),
                'WHERE' => ['id' => $ids, 'is_deleted' => 0],
            ]) as $row
        ) {
            $waivers[(int) $row['id']] = $row;
        }
        $today = date('Y-m-d');
        $canRead = (bool) Session::haveRight(Waiver::RIGHTNAME, READ);
        $out = [];
        foreach ($links as $link) {
            $waiver = $waivers[(int) $link['plugin_grcmanager_waivers_id']] ?? null;
            $state = $waiver !== null
                ? WaiverRules::state((string) $waiver['status'], $waiver['date_end'], $today)
                : WaiverRules::STATE_EXPIRED;
            $visible = $waiver !== null && $canRead && (new Waiver())->can((int) $waiver['id'], READ);
            $badge = $waiver !== null ? Waiver::stateBadge((string) $waiver['status'], $waiver['date_end']) : null;
            $out[] = [
                'id'                => (int) $link['id'],
                'component'         => (string) $link['component'],
                'component_version' => (string) $link['component_version'],
                'active'            => in_array($state, [WaiverRules::STATE_ACTIVE, WaiverRules::STATE_EXPIRING], true),
                'exists'            => $waiver !== null,
                'name'              => $visible ? (string) $waiver['name'] : '',
                'url'               => $visible ? Waiver::getFormURLWithID((int) $waiver['id']) : '',
                'date_end'          => $waiver !== null && $waiver['date_end'] !== null
                    ? Html::convDate((string) $waiver['date_end'])
                    : '',
                'badge'             => $badge,
            ];
        }

        return $out;
    }

    /**
     * Dérogations proposées pour un rattachement : demandées ou validées, non échues, des entités
     * de la session (vide sans le droit de lire les dérogations).
     *
     * @return array<int, string>
     */
    public static function availableWaivers(): array
    {
        global $DB;

        if (!Session::haveRight(Waiver::RIGHTNAME, READ)) {
            return [];
        }
        $today = date('Y-m-d');
        $out = [];
        foreach (
            $DB->request([
                'FROM'  => Waiver::getTable(),
                'WHERE' => array_merge([
                    'is_deleted' => 0,
                    'status'     => [WaiverRules::STATUS_REQUESTED, WaiverRules::STATUS_APPROVED],
                ], EntityPerimeter::criteria(Waiver::getTable())),
                'ORDER' => ['name', 'id'],
                'LIMIT' => 500,
            ]) as $row
        ) {
            if (WaiverRules::state((string) $row['status'], $row['date_end'], $today) === WaiverRules::STATE_EXPIRED) {
                continue;
            }
            $out[(int) $row['id']] = (string) $row['name'] !== '' ? (string) $row['name'] : sprintf(
                __('Waiver %d', 'grcmanager'),
                (int) $row['id']
            );
        }

        return $out;
    }

    /**
     * Rattache une dérogation lisible par la personne à un composant de l'application, ou d'une
     * nomenclature du fournisseur (issue #1679) : une seule par composant et version, la nouvelle
     * remplace l'ancienne.
     *
     * @return string code d'erreur, vide si enregistré
     */
    public static function linkWaiver(
        int $ownerId,
        string $component,
        string $version,
        int $waiversId,
        string $ownerField = ProductSbom::OWNER_APPLIANCE
    ): string {
        global $DB;

        $component = SbomParser::text($component, 255);
        $version = SbomParser::text($version, 100);
        if ($component === '') {
            return 'component';
        }
        if (
            $waiversId <= 0 || !Session::haveRight(Waiver::RIGHTNAME, READ)
            || !(new Waiver())->can($waiversId, READ)
            || !array_key_exists($waiversId, self::availableWaivers())
        ) {
            return 'waiver';
        }
        $field = self::ownerField($ownerField);
        $key = [
            ProductSbom::OWNER_APPLIANCE => $field === ProductSbom::OWNER_APPLIANCE ? $ownerId : 0,
            ProductSbom::OWNER_SUPPLIER  => $field === ProductSbom::OWNER_SUPPLIER ? $ownerId : 0,
            'component'                  => $component,
            'component_version'          => $version,
        ];
        $values = [
            'plugin_grcmanager_waivers_id' => $waiversId,
            'users_id'                     => (int) Session::getLoginUserID(),
            'date_creation'                => (string) (Session::getCurrentTime() ?? date('Y-m-d H:i:s')),
        ];
        $existing = $DB->request([
            'SELECT' => 'id', 'FROM' => SbomLicenseTables::WAIVERS, 'WHERE' => $key, 'LIMIT' => 1,
        ])->current();
        if ($existing !== null) {
            $DB->update(SbomLicenseTables::WAIVERS, $values, ['id' => (int) $existing['id']]);
        } else {
            $DB->insert(SbomLicenseTables::WAIVERS, $key + $values);
        }

        return '';
    }

    /** Application d'un rattachement (0 si inconnu). */
    public static function applianceOfLink(int $linksId): int
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => 'appliances_id', 'FROM' => SbomLicenseTables::WAIVERS, 'WHERE' => ['id' => $linksId],
        ])->current();

        return $row !== null ? (int) $row['appliances_id'] : 0;
    }

    /**
     * Propriétaire d'un rattachement : [champ, identifiant] (issue #1679), [appliances_id, 0] si inconnu.
     *
     * @return array{0: string, 1: int}
     */
    public static function ownerOfLink(int $linksId): array
    {
        return ProductSbom::ownerOf(SbomLicenseTables::WAIVERS, $linksId);
    }

    private static function ownerField(string $field): string
    {
        return $field === ProductSbom::OWNER_SUPPLIER ? ProductSbom::OWNER_SUPPLIER : ProductSbom::OWNER_APPLIANCE;
    }

    public static function unlinkWaiver(int $linksId): void
    {
        global $DB;

        $DB->delete(SbomLicenseTables::WAIVERS, ['id' => $linksId]);
    }

    public static function errorMessage(string $error): string
    {
        return match ($error) {
            'component' => __('Choose a component.', 'grcmanager'),
            default     => __('Choose a waiver that you can see and that has not expired.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Constats.

    /**
     * Statut de licence de chaque composant d'une nomenclature, dérogations comprises.
     *
     * @param list<array<string, mixed>> $components
     * @param list<array<string, mixed>> $links dérogations rattachées (waiverLinks())
     * @param array{default: string, rules: array<string, string>}|null $policy
     * @return array{counts: array<string, int>, by_component: array<int, array<string, mixed>>,
     *     issues: list<array<string, mixed>>}
     */
    public static function forSbom(array $components, array $links, ?array $policy = null): array
    {
        $policy ??= self::getPolicy();
        $cache = [];
        $byComponent = [];
        $issues = [];
        $statuses = [];
        foreach ($components as $component) {
            $licenses = (string) $component['licenses'];
            $cache[$licenses] ??= Rules::evaluate($licenses, $policy);
            $result = $cache[$licenses];
            $base = $result['status'];
            $waiver = null;
            if ($base !== Rules::ALLOWED) {
                $waiver = self::linkFor($links, (string) $component['name'], (string) $component['version']);
            }
            $status = $waiver !== null && $waiver['active'] ? Rules::WAIVED : $base;
            $entry = [
                'id'        => (int) $component['id'],
                'name'      => (string) $component['name'],
                'version'   => (string) $component['version'],
                'licenses'  => $licenses,
                'status'    => $status,
                'base'      => $base,
                'invalid'   => $result['invalid'],
                'details'   => $result['licenses'],
                'waiver'    => $waiver,
            ];
            $byComponent[(int) $component['id']] = $entry;
            $statuses[] = $status;
            if ($base !== Rules::ALLOWED) {
                $issues[] = $entry;
            }
        }
        // À traiter d'abord : interdites, à examiner, non déclarées, puis couvertes par une dérogation.
        $rank = [Rules::FORBIDDEN => 0, Rules::REVIEW => 1, Rules::NONE => 2, Rules::WAIVED => 3];
        usort($issues, static fn (array $a, array $b): int => [$rank[$a['status']] ?? 4, $a['name'], $a['version']]
            <=> [$rank[$b['status']] ?? 4, $b['name'], $b['version']]);

        return ['counts' => Rules::counts($statuses), 'by_component' => $byComponent, 'issues' => $issues];
    }

    /**
     * Rattachement qui couvre un composant : version exacte d'abord, puis toutes les versions.
     *
     * @param list<array<string, mixed>> $links
     * @return array<string, mixed>|null
     */
    private static function linkFor(array $links, string $name, string $version): ?array
    {
        $all = null;
        foreach ($links as $link) {
            if (mb_strtolower((string) $link['component']) !== mb_strtolower($name)) {
                continue;
            }
            if ((string) $link['component_version'] === $version && $version !== '') {
                return $link;
            }
            if ((string) $link['component_version'] === '') {
                $all = $link;
            }
        }

        return $all;
    }

    /**
     * Dernière nomenclature de chaque application visible : composants interdits, à examiner, sans
     * licence ou couverts par une dérogation, et produits concernés (null sans le droit).
     *
     * @return array<string, mixed>|null
     */
    public static function summary(): ?array
    {
        global $DB;

        if (!ProductSbom::canView()) {
            return null;
        }
        $latest = [];
        foreach (
            $DB->request([
                'SELECT'     => [SbomTables::SBOMS . '.*', 'glpi_appliances.name AS appliance_name'],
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
        $policy = self::getPolicy();
        $counts = Rules::counts([]);
        $products = [];
        $entries = [];
        foreach ($latest as $appliancesId => $sbom) {
            $entries[] = [
                'sbom'  => $sbom,
                'links' => self::waiverLinks($appliancesId),
                'name'  => (string) $sbom['appliance_name'],
                'url'   => Appliance::getFormURLWithID($appliancesId),
            ];
        }
        // Issue #1679 : dernière nomenclature de chaque produit des fournisseurs visibles.
        foreach (self::latestSupplierSboms() as $sbom) {
            $suppliersId = (int) $sbom[ProductSbom::OWNER_SUPPLIER];
            $entries[] = [
                'sbom'  => $sbom,
                'links' => self::waiverLinks($suppliersId, ProductSbom::OWNER_SUPPLIER),
                'name'  => sprintf('%1$s (%2$s)', (string) $sbom['product_name'], (string) $sbom['supplier_name']),
                'url'   => Supplier::getFormURLWithID($suppliersId),
            ];
        }
        foreach ($entries as $entry) {
            $sbom = $entry['sbom'];
            $result = self::forSbom(ProductSbom::components((int) $sbom['id']), $entry['links'], $policy);
            foreach ($result['counts'] as $key => $value) {
                $counts[$key] += $value;
            }
            if ($result['counts'][Rules::FORBIDDEN] + $result['counts'][Rules::REVIEW] > 0) {
                $products[] = [
                    'name'      => $entry['name'],
                    'version'   => (string) $sbom['product_version'],
                    'url'       => $entry['url'],
                    'forbidden' => $result['counts'][Rules::FORBIDDEN],
                    'review'    => $result['counts'][Rules::REVIEW],
                ];
            }
        }
        usort($products, static fn (array $a, array $b): int => [-$a['forbidden'], -$a['review'], $a['name']]
            <=> [-$b['forbidden'], -$b['review'], $b['name']]);

        return [
            'products'           => count($entries),
            'with_forbidden'     => count(array_filter($products, static fn (array $p): bool => $p['forbidden'] > 0)),
            'counts'             => $counts,
            'to_handle'          => array_slice($products, 0, 10),
            'rules'              => count($policy['rules']),
            'default'            => $policy['default'],
            'spdx_version'       => SpdxLicenseList::version(),
            'date'               => (string) Html::convDateTime(
                (string) (Session::getCurrentTime() ?? date('Y-m-d H:i:s'))
            ),
            'url'                => ProductSbom::getPageURL(),
        ] + self::labels();
    }

    /**
     * Dernière nomenclature de chaque produit (clé d'identité) des fournisseurs visibles, vide sans
     * le droit de l'onglet fournisseur.
     *
     * @return list<array<string, mixed>>
     */
    private static function latestSupplierSboms(): array
    {
        global $DB;

        if (!ProductSbom::canViewSupplier()) {
            return [];
        }
        $latest = [];
        foreach (
            $DB->request([
                'SELECT'     => [SbomTables::SBOMS . '.*', 'glpi_suppliers.name AS supplier_name'],
                'FROM'       => SbomTables::SBOMS,
                'INNER JOIN' => [
                    'glpi_suppliers' => ['FKEY' => ['glpi_suppliers' => 'id', SbomTables::SBOMS => 'suppliers_id']],
                ],
                'WHERE'      => ['glpi_suppliers.is_deleted' => 0]
                    + getEntitiesRestrictCriteria('glpi_suppliers', '', '', true),
                'ORDER'      => [SbomTables::SBOMS . '.date_creation DESC', SbomTables::SBOMS . '.id DESC'],
            ]) as $row
        ) {
            $latest[(int) $row['suppliers_id'] . "\0" . (string) $row['product_key']] ??= $row;
        }

        return array_values($latest);
    }

    /**
     * Encadré de la mesure A.5.32 (null pour une autre mesure ou sans le droit).
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== self::CONTROL_CODE) {
            return null;
        }

        return self::summary();
    }
}
