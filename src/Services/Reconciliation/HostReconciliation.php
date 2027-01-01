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

namespace GlpiPlugin\Grcmanager\Services\Reconciliation;

use Computer;
use ComputerType;
use GlpiPlugin\Grcmanager\ActiveFleet;
use GlpiPlugin\Grcmanager\AssetClassification;
use GlpiPlugin\Grcmanager\ComplianceAudit;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\NetworkFlow;
use GlpiPlugin\Grcmanager\Services\Compliance\PatchLagRules;
use GlpiPlugin\Grcmanager\Services\Cve\OperatingSystemInventory;
use NetworkEquipment;

/**
 * Issue #945 : inventaire commun des actifs à rapprocher des hôtes vus par un outil extérieur
 * (supervision #836, journalisation #853, sauvegardes #838). Lecture seule dans GLPI.
 *
 * - Actifs : ordinateurs et matériels réseau (si la personne peut les voir, ou sans session) des
 *   entités données ou de la session, hors corbeille, modèles et états exclus de l'audit.
 * - Criticité : classification C/I/D et publication sur Internet.
 * - Description : type, serveur, entité, adresse de la fiche.
 * - Index de rapprochement : numéros de série, noms complets et courts, adresses IP inventoriées
 *   (HostMatchRules).
 *
 * Aucune page, aucun réglage : chaque module garde son écran et ses règles d'état.
 */
final class HostReconciliation
{
    /**
     * Ordinateurs et matériels réseau des entités données, ou de la session (null).
     *
     * @param list<int>|null $entities
     * @return array<string, array{itemtype: class-string, kind: string, id: int, name: string, serial: string,
     *     entities_id: int, type_id: int}> par clé « type:id »
     */
    public static function assets(?array $entities): array
    {
        global $DB;

        $excluded = ComplianceAudit::getExcludedStateIds();
        $itemtypes = [Computer::class => 'computer'];
        if ($entities !== null || (bool) NetworkEquipment::canView()) {
            $itemtypes[NetworkEquipment::class] = 'network';
        }
        $assets = [];
        foreach ($itemtypes as $itemtype => $kind) {
            $table = $itemtype::getTable();
            $where = ['is_deleted' => 0, 'is_template' => 0]
                + ($entities === null
                    ? getEntitiesRestrictCriteria($table, '', '', true)
                    : [$table . '.entities_id' => $entities === [] ? [-1] : $entities]);
            if ($excluded !== []) {
                $where[] = ['NOT' => ['states_id' => $excluded]];
            }
            // Issue #1818 : parc actif (supervision, journalisation, sauvegardes).
            $where = ActiveFleet::restrict($where, $table);
            $select = ['id', 'name', 'serial', 'entities_id'];
            if ($itemtype === Computer::class) {
                $select[] = 'computertypes_id';
            }
            foreach ($DB->request(['SELECT' => $select, 'FROM' => $table, 'WHERE' => $where]) as $row) {
                $id = (int) $row['id'];
                $assets[$itemtype . ':' . $id] = [
                    'itemtype'    => $itemtype,
                    'kind'        => $kind,
                    'id'          => $id,
                    'name'        => (string) $row['name'],
                    'serial'      => (string) ($row['serial'] ?? ''),
                    'entities_id' => (int) $row['entities_id'],
                    'type_id'     => (int) ($row['computertypes_id'] ?? 0),
                ];
            }
        }

        return $assets;
    }

    /**
     * Classification C/I/D et publication sur Internet des actifs.
     *
     * @param array<string, array<string, mixed>> $assets
     * @return array{levels: array<string, array{confidentiality: string, integrity: string, availability: string}>,
     *     exposed: array<string, true>}
     */
    public static function criticality(array $assets): array
    {
        global $DB;

        $levels = [];
        $exposed = [];
        foreach (self::idsByType($assets) as $itemtype => $ids) {
            foreach (
                $DB->request([
                    'SELECT' => ['items_id', 'confidentiality', 'integrity', 'availability'],
                    'FROM'   => AssetClassification::getTable(),
                    'WHERE'  => ['itemtype' => $itemtype, 'items_id' => $ids],
                ]) as $row
            ) {
                $levels[$itemtype . ':' . (int) $row['items_id']] = [
                    'confidentiality' => (string) $row['confidentiality'],
                    'integrity'       => (string) $row['integrity'],
                    'availability'    => (string) $row['availability'],
                ];
            }
            foreach (
                $DB->request([
                    'SELECT' => ['destination_items_id'],
                    'FROM'   => NetworkFlow::getTable(),
                    'WHERE'  => [
                        'flow_type'            => 'internet_publication',
                        'is_active'            => 1,
                        'destination_itemtype' => $itemtype,
                        'destination_items_id' => $ids,
                    ],
                ]) as $row
            ) {
                $exposed[$itemtype . ':' . (int) $row['destination_items_id']] = true;
            }
        }

        return ['levels' => $levels, 'exposed' => $exposed];
    }

    /**
     * Index de rapprochement : numéros de série uniques, noms complets et courts, adresses IP
     * inventoriées (première adresse rencontrée).
     *
     * @param array<string, array<string, mixed>> $assets
     * @return array{serials: array<string, string>, names: array<string, string>, ips: array<string, string>}
     */
    public static function lookup(array $assets): array
    {
        $first = static fn (array $owners): string => (string) reset($owners);

        return HostMatchRules::index($assets, array_map($first, self::addressOwners($assets)));
    }

    /**
     * Actifs qui portent chaque adresse IP inventoriée, dans l'ordre de lecture.
     *
     * @param array<string, array<string, mixed>> $assets
     * @return array<string, list<string>> adresse en minuscules => clés « type:id »
     */
    public static function addressOwners(array $assets): array
    {
        global $DB;

        $addresses = [];
        foreach (self::idsByType($assets) as $itemtype => $ids) {
            foreach (
                $DB->request([
                    'SELECT' => ['mainitems_id', 'name'],
                    'FROM'   => 'glpi_ipaddresses',
                    'WHERE'  => ['mainitemtype' => $itemtype, 'mainitems_id' => $ids, 'is_deleted' => 0],
                ]) as $row
            ) {
                $address = mb_strtolower(trim((string) $row['name']));
                if ($address !== '') {
                    $addresses[$address][] = $itemtype . ':' . (int) $row['mainitems_id'];
                }
            }
        }

        return $addresses;
    }

    /**
     * Actifs décrits : type, serveur, criticité, entité et adresse de la fiche. Sans session (tâche
     * automatique, KRI), $withLabels = false laisse vides l'entité et l'adresse.
     *
     * @param array<string, array<string, mixed>> $assets
     * @param array{levels: array<string, array{confidentiality: string, integrity: string, availability: string}>,
     *     exposed: array<string, true>} $criticality
     * @return array<string, array{key: string, itemtype: string, id: int, name: string, url: string, kind: string,
     *     type: string, type_id: int, entity: string, entities_id: int, is_server: bool, critical: bool,
     *     exposed: bool}>
     */
    public static function describe(array $assets, array $criticality, bool $withLabels = true): array
    {
        global $DB;

        // Types et systèmes des ordinateurs (serveurs).
        $computerIds = [];
        $typeIds = [];
        foreach ($assets as $asset) {
            if ($asset['itemtype'] === Computer::class) {
                $computerIds[] = (int) $asset['id'];
                $typeIds[(int) $asset['type_id']] = true;
            }
        }
        $systems = OperatingSystemInventory::forComputers($computerIds);
        $typeNames = [];
        unset($typeIds[0]);
        if ($typeIds !== []) {
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'name'],
                    'FROM'   => ComputerType::getTable(),
                    'WHERE'  => ['id' => array_keys($typeIds)],
                ]) as $row
            ) {
                $typeNames[(int) $row['id']] = (string) $row['name'];
            }
        }

        $entityNames = [];
        $described = [];
        foreach ($assets as $key => $asset) {
            $levels = $criticality['levels'][$key]
                ?? ['confidentiality' => '', 'integrity' => '', 'availability' => ''];
            $exposed = isset($criticality['exposed'][$key]);
            $isNetwork = $asset['kind'] === 'network';
            $typeName = $typeNames[(int) $asset['type_id']] ?? '';
            $entityId = (int) $asset['entities_id'];
            $entityNames[$entityId] ??= $withLabels
                ? EntityPerimeter::entityName($entityId) : '';
            /** @var class-string<\CommonDBTM> $itemtype */
            $itemtype = (string) $asset['itemtype'];
            $name = (string) $asset['name'];
            $described[$key] = [
                'key'         => $key,
                'itemtype'    => $itemtype,
                'id'          => (int) $asset['id'],
                'name'        => $name !== ''
                    ? $name : sprintf('%s %d', $itemtype::getTypeName(1), (int) $asset['id']),
                'url'         => $withLabels ? $itemtype::getFormURLWithID((int) $asset['id']) : '',
                'kind'        => (string) $asset['kind'],
                'type'        => $isNetwork ? NetworkEquipment::getTypeName(1) : $typeName,
                // Issue #1646 : type d'ordinateur de GLPI (profils de sauvegarde attendus).
                'type_id'     => $isNetwork ? 0 : (int) $asset['type_id'],
                'entity'      => $entityNames[$entityId],
                'entities_id' => $entityId,
                'is_server'   => !$isNetwork
                    && PatchLagRules::isServer($typeName, (string) ($systems[(int) $asset['id']]['name'] ?? '')),
                'critical'    => HostMatchRules::isCritical(
                    $levels['confidentiality'],
                    $levels['integrity'],
                    $levels['availability'],
                    $exposed
                ),
                'exposed'     => $exposed,
            ];
        }

        return $described;
    }

    /**
     * Inventaire complet : actifs décrits et index de rapprochement.
     *
     * @param list<int>|null $entities périmètre (tâche automatique, KRI) ; null = session
     * @return array{assets: array<string, array{key: string, itemtype: string, id: int, name: string, url: string,
     *     kind: string, type: string, type_id: int, entity: string, entities_id: int, is_server: bool,
     *     critical: bool, exposed: bool}>, serials: array<string, string>, names: array<string, string>,
     *     ips: array<string, string>}
     */
    public static function inventory(?array $entities, bool $withLabels = true): array
    {
        $assets = self::assets($entities);

        return ['assets' => self::describe($assets, self::criticality($assets), $withLabels)] + self::lookup($assets);
    }

    /**
     * @param array<string, array<string, mixed>> $assets
     * @return array<string, list<int>>
     */
    private static function idsByType(array $assets): array
    {
        $byType = [];
        foreach ($assets as $asset) {
            $byType[(string) $asset['itemtype']][] = (int) $asset['id'];
        }

        return $byType;
    }
}
