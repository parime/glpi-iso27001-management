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

use Computer;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use Html;
use Session;

/**
 * Issue #1493 : postes d'un logiciel surveillé (vulnérabilités du parc), avec la version installée,
 * l'architecture, l'adresse IP de contact de l'agent et la date du dernier inventaire, à l'écran,
 * en CSV et en PDF. Lecture seule, dans les entités actives (installation et ordinateur) ; l'adresse
 * IP n'est lue qu'avec le droit de lecture des ordinateurs.
 */
final class ParkSoftwareMachines
{
    /** Postes listés au plus (page, CSV et PDF). */
    public const MAX_ROWS = 2000;

    /**
     * Adresse de la liste, pour un produit et, au choix, certaines versions.
     *
     * @param list<string> $versions
     */
    public static function getURL(int $canonicalId, array $versions = [], string $export = ''): string
    {
        global $CFG_GLPI;

        $query = ['id' => $canonicalId];
        if ($versions !== []) {
            $query['versions'] = array_values($versions);
        }
        if ($export !== '') {
            $query['export'] = $export;
        }

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/parksoftwaremachines.php?' . http_build_query($query);
    }

    /**
     * L'adresse IP de l'agent est une donnée des ordinateurs : seulement avec leur droit de lecture.
     */
    public static function canSeeIp(): bool
    {
        return (bool) Session::haveRight(Computer::$rightname, READ);
    }

    /**
     * Nom du produit surveillé, null s'il n'existe pas ou n'est pas surveillé.
     */
    public static function productLabel(int $canonicalId): ?string
    {
        $product = new CanonicalProduct();
        if ($canonicalId <= 0 || !$product->getFromDB($canonicalId) || self::aliases($canonicalId) === []) {
            return null;
        }

        return ParkVulnerability::productLabel(
            (string) $product->fields['manufacturer'],
            (string) $product->fields['product']
        );
    }

    /**
     * Postes qui portent le produit (et les versions demandées), triés par nom.
     *
     * @param list<string> $versions Vide : toutes les versions.
     * @return list<array{computers_id: int, name: string, url: string, entities_id: int, entity: string,
     *     version: string, arch: string, ip: string, last_inventory: string}>
     */
    public static function rows(int $canonicalId, array $versions = [], ?bool $withIp = null): array
    {
        global $DB;

        $aliases = self::aliases($canonicalId);
        if ($aliases === []) {
            return [];
        }
        $where = [
            'glpi_softwares.name'                          => $aliases,
            'glpi_softwares.is_deleted'                    => 0,
            'glpi_items_softwareversions.is_deleted'       => 0,
            'glpi_items_softwareversions.is_deleted_item'  => 0,
            'glpi_items_softwareversions.is_template_item' => 0,
            'glpi_computers.is_deleted'                    => 0,
            'glpi_computers.is_template'                   => 0,
        ];
        if ($versions !== []) {
            $where['glpi_softwareversions.name'] = $versions;
        }
        // Issue #1818 : postes du parc actif seulement.
        $where = ActiveFleet::restrict($where, 'glpi_computers');
        // Entités : celles de l'installation et celles de l'ordinateur (comme l'inventaire Ansible).
        $entityWhere = array_values(array_filter(
            [
                getEntitiesRestrictCriteria('glpi_items_softwareversions'),
                getEntitiesRestrictCriteria('glpi_computers'),
            ],
            static fn (array $criteria): bool => $criteria !== []
        ));
        $rows = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'glpi_computers.id AS computers_id',
                    'glpi_computers.name',
                    'glpi_computers.entities_id',
                    'glpi_computers.last_inventory_update',
                    'glpi_softwareversions.id AS versions_id',
                    'glpi_softwareversions.name AS version',
                ],
                'FROM'       => 'glpi_items_softwareversions',
                'INNER JOIN' => [
                    'glpi_softwareversions' => ['FKEY' => [
                        'glpi_items_softwareversions' => 'softwareversions_id',
                        'glpi_softwareversions'       => 'id',
                    ]],
                    'glpi_softwares' => ['FKEY' => [
                        'glpi_softwareversions' => 'softwares_id',
                        'glpi_softwares'        => 'id',
                    ]],
                    'glpi_computers' => ['FKEY' => [
                        'glpi_items_softwareversions' => 'items_id',
                        'glpi_computers'              => 'id',
                        ['AND' => ['glpi_items_softwareversions.itemtype' => Computer::class]],
                    ]],
                ],
                'WHERE'      => array_merge($where, $entityWhere),
                'ORDER'      => ['glpi_computers.name', 'glpi_softwareversions.name'],
                'LIMIT'      => self::MAX_ROWS,
            ]) as $row
        ) {
            $rows[] = [
                'computers_id'   => (int) $row['computers_id'],
                'name'           => (string) $row['name'],
                'url'            => Computer::getFormURLWithID((int) $row['computers_id']),
                'entities_id'    => (int) $row['entities_id'],
                'entity'         => self::entityName((int) $row['entities_id']),
                'versions_id'    => (int) $row['versions_id'],
                'version'        => (string) $row['version'],
                'arch'           => '',
                'ip'             => '',
                'last_inventory' => (string) ($row['last_inventory_update'] ?? ''),
            ];
        }
        $arch = self::architectures(array_values(array_unique(array_column($rows, 'versions_id'))));
        $ips = ($withIp ?? self::canSeeIp())
            ? self::agentAddresses(array_values(array_unique(array_column($rows, 'computers_id'))))
            : [];
        foreach ($rows as $i => $row) {
            $rows[$i]['arch'] = $arch[$row['versions_id']] ?? '';
            $rows[$i]['ip'] = $ips[$row['computers_id']] ?? '';
            unset($rows[$i]['versions_id']);
        }

        return $rows;
    }

    /**
     * Architecture de chaque version (glpi_softwareversions.arch), lue à part : une base sans ce
     * champ garde la liste, avec une colonne vide.
     *
     * @param list<int> $versionIds
     * @return array<int, string>
     */
    public static function architectures(array $versionIds): array
    {
        global $DB;

        if ($versionIds === [] || !$DB->fieldExists('glpi_softwareversions', 'arch')) {
            return [];
        }
        $arch = [];
        $criteria = ['SELECT' => ['id', 'arch'], 'FROM' => 'glpi_softwareversions', 'WHERE' => ['id' => $versionIds]];
        foreach ($DB->request($criteria) as $row) {
            $arch[(int) $row['id']] = trim((string) ($row['arch'] ?? ''));
        }

        return $arch;
    }

    /**
     * Adresse de contact de l'agent d'inventaire de chaque ordinateur (glpi_agents.remote_addr), la
     * plus récente quand un ordinateur a plusieurs agents.
     *
     * @param list<int> $computerIds
     * @return array<int, string>
     */
    public static function agentAddresses(array $computerIds): array
    {
        global $DB;

        if ($computerIds === [] || !$DB->tableExists('glpi_agents')) {
            return [];
        }
        $ips = [];
        foreach (
            $DB->request([
                'SELECT' => ['items_id', 'remote_addr'],
                'FROM'   => 'glpi_agents',
                'WHERE'  => ['itemtype' => Computer::class, 'items_id' => $computerIds],
                'ORDER'  => ['last_contact DESC', 'id DESC'],
            ]) as $row
        ) {
            $ip = trim((string) ($row['remote_addr'] ?? ''));
            if ($ip !== '' && !isset($ips[(int) $row['items_id']])) {
                $ips[(int) $row['items_id']] = $ip;
            }
        }

        return $ips;
    }

    /**
     * Lignes du CSV, en-tête compris. La colonne IP n'existe qu'avec le droit de lecture des
     * ordinateurs.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<list<string>>
     */
    public static function csvRows(array $rows, bool $withIp): array
    {
        $header = [
            __('Computer', 'grcmanager'),
            __('Entity', 'grcmanager'),
            __('Installed version', 'grcmanager'),
            __('Architecture', 'grcmanager'),
        ];
        if ($withIp) {
            $header[] = __('IP address', 'grcmanager');
        }
        $header[] = __('Last inventory', 'grcmanager');
        $lines = [$header];
        foreach ($rows as $row) {
            $line = [
                (string) $row['name'],
                (string) $row['entity'],
                (string) $row['version'],
                (string) $row['arch'],
            ];
            if ($withIp) {
                $line[] = (string) $row['ip'];
            }
            $line[] = self::dateTime((string) $row['last_inventory']);
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * HTML du PDF (rendu par Pdf\PdfRenderer).
     *
     * @param list<string> $versions
     */
    public static function renderPdfHtml(int $canonicalId, array $versions = []): string
    {
        $withIp = self::canSeeIp();
        $product = (string) self::productLabel($canonicalId);
        $rows = self::rows($canonicalId, $versions, $withIp);
        foreach ($rows as $i => $row) {
            $rows[$i]['last_inventory_label'] = self::dateTime($row['last_inventory']);
        }

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/park_software_machines.html.twig', [
            'report_title'       => sprintf(__('Computers with %s', 'grcmanager'), $product),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'perimeter'          => EntityPerimeter::isMultiEntity()
                ? (string) Dropdown::getDropdownName('glpi_entities', Session::getActiveEntity())
                : '',
            'versions'           => $versions,
            'rows'               => $rows,
            'with_ip'            => $withIp,
            'max_rows'           => self::MAX_ROWS,
            'generated_by'       => getUserName((int) Session::getLoginUserID()),
        ]);
    }

    /**
     * Nom du fichier exporté (CSV ou PDF).
     */
    public static function filename(int $canonicalId, string $extension, ?string $today = null): string
    {
        return 'postes-logiciel-' . $canonicalId . '-' . ($today ?? date('Y-m-d')) . '.' . $extension;
    }

    /**
     * Noms de logiciels de l'inventaire rattachés au produit surveillé.
     *
     * @return list<string>
     */
    private static function aliases(int $canonicalId): array
    {
        global $DB;

        $aliases = [];
        foreach (
            $DB->request([
                'FROM'  => ProductAlias::getTable(),
                'WHERE' => ['plugin_grcmanager_canonicalproducts_id' => $canonicalId],
            ]) as $row
        ) {
            $aliases[] = (string) $row['alias'];
        }

        return $aliases;
    }

    private static function entityName(int $entityId): string
    {
        static $names = [];

        return $names[$entityId] ??= (string) Dropdown::getDropdownName('glpi_entities', $entityId);
    }

    private static function dateTime(string $value): string
    {
        return $value === '' ? '' : (string) Html::convDateTime($value);
    }
}
