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

use CommonDBTM;
use Config;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Services\Fleet\ActiveFleetRules as Rules;
use Session;
use State;

/**
 * Issue #1818 : « parc actif », le matériel réellement en service selon un ou plusieurs statuts GLPI
 * réglés dans l'onglet Parc de la configuration du plugin.
 *
 * Source commune des vues de Parc > Sécurité du parc qui comptent le parc : chaque lecture du parc
 * (ordinateurs, matériels réseau, installations de logiciels...) passe sa requête par restrict() ou
 * restrictLinks(). Sans statut réglé, rien ne change. Règles (parents, matériel sans statut) :
 * ActiveFleetRules.
 *
 * Complète, sans la remplacer, la liste des statuts exclus des contrôles techniques
 * (ComplianceAudit::getExcludedStateIds()) : un matériel doit être dans le parc actif et hors des
 * statuts exclus.
 */
final class ActiveFleet
{
    public const STATES_KEY = 'active_fleet_states';
    public const UNSET_KEY = 'active_fleet_include_unset';
    public const ANCHOR = 'grc-active-fleet';

    /**
     * Pages de Parc > Sécurité du parc qui comptent le parc et portent la mention du filtre. Les autres
     * (sécurité physique, messagerie, flux réseau, code, rapports importés...) ne lisent pas
     * l'inventaire des matériels.
     */
    public const PAGES = [
        AssetSecurity::class,
        ParkVulnerability::class,
        Menu::MACHINE_RANKING,
        Menu::SOFTWARE_WATCH,
        HardwareModelEol::class,
        PatchCompliance::class,
        ComplianceAudit::class,
        DiskEncryption::class,
        LogCoverage::class,
        ZabbixMonitoring::class,
        UptimeKumaMonitoring::class,
        ServerManagement::class,
        BackupCoverage::class,
        EdrFleetCoverage::class,
        EndpointCompliance::class,
        Virtualization::class,
    ];

    /** @var array{states: list<int>, include_unset: bool}|null */
    private static ?array $settings = null;

    /** @var list<int>|null|false false : pas encore calculé */
    private static array|null|false $allowed = false;

    /** @var array<int, array{parent: int, name: string}>|null */
    private static ?array $tree = null;

    /** @var array<string, bool> */
    private static array $hasStateField = [];

    public static function reset(): void
    {
        self::$settings = null;
        self::$allowed = false;
        self::$tree = null;
        self::$hasStateField = [];
    }

    /**
     * Statuts réglés (sans leurs descendants) et prise en compte du matériel sans statut.
     *
     * @return array{states: list<int>, include_unset: bool}
     */
    public static function getSettings(): array
    {
        if (self::$settings !== null) {
            return self::$settings;
        }
        $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::STATES_KEY, self::UNSET_KEY]);
        $states = json_decode((string) ($values[self::STATES_KEY] ?? ''), true);

        return self::$settings = [
            'states'        => Rules::normalizeIds(is_array($states) ? $states : []),
            // Par défaut, le matériel sans statut compte (machine tout juste inventoriée).
            'include_unset' => (string) ($values[self::UNSET_KEY] ?? '1') !== '0',
        ];
    }

    /**
     * Enregistre le réglage ; les statuts qui n'existent pas sont écartés.
     *
     * @param array<mixed> $states
     * @return array{states: list<int>, include_unset: bool}
     */
    public static function setSettings(array $states, bool $includeUnset): array
    {
        self::reset();
        $ids = Rules::normalizeIds($states);
        $existing = array_values(array_filter($ids, static fn (int $id): bool => isset(self::stateTree()[$id])));
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, [
            self::STATES_KEY => json_encode($existing),
            self::UNSET_KEY  => $includeUnset ? '1' : '0',
        ]);
        self::reset();

        return self::getSettings();
    }

    /**
     * Valeurs de states_id du parc actif (descendants et « sans statut » compris), null sans filtre.
     *
     * @return list<int>|null
     */
    public static function allowedStates(): ?array
    {
        if (self::$allowed !== false) {
            return self::$allowed;
        }
        $settings = self::getSettings();
        $tree = self::stateTree();
        $selected = array_values(array_filter($settings['states'], static fn (int $id): bool => isset($tree[$id])));

        return self::$allowed = Rules::allowedStates(
            Rules::withDescendants($selected, array_map(static fn (array $s): int => $s['parent'], $tree)),
            $settings['include_unset']
        );
    }

    public static function isFiltered(): bool
    {
        return self::allowedStates() !== null;
    }

    /**
     * Ajoute à une clause WHERE la restriction au parc actif sur la table de l'actif (sans effet si
     * aucun statut n'est réglé ou si la table n'a pas de statut).
     *
     * @param array<mixed> $where
     * @param string $table table de l'actif, ou son alias dans la requête
     * @param string|null $realTable table réelle quand $table est un alias
     * @return array<mixed>
     */
    public static function restrict(array $where, string $table, ?string $realTable = null): array
    {
        $allowed = self::allowedStates();
        if ($allowed === null || !self::hasStateField($realTable ?? $table)) {
            return $where;
        }
        $where[] = [$table . '.states_id' => $allowed];

        return $where;
    }

    /**
     * Même restriction pour une table de liaison polymorphe (itemtype, items_id), par exemple
     * glpi_items_softwareversions : les éléments d'un type sans statut ne sont pas filtrés.
     *
     * @param array<mixed> $where
     * @param list<mixed>|null $itemtypes types d'actifs liés possibles ; null : types qui portent des
     *     logiciels ($CFG_GLPI['software_types'])
     * @return array<mixed>
     */
    public static function restrictLinks(
        array $where,
        string $linkTable = 'glpi_items_softwareversions',
        ?array $itemtypes = null
    ): array {
        global $CFG_GLPI;

        $allowed = self::allowedStates();
        if ($allowed === null) {
            return $where;
        }
        $itemtypes ??= (array) ($CFG_GLPI['software_types'] ?? []);
        $or = [];
        $filtered = [];
        foreach ($itemtypes as $itemtype) {
            if (!is_string($itemtype) || !is_a($itemtype, CommonDBTM::class, true)) {
                continue;
            }
            $table = $itemtype::getTable();
            if (!self::hasStateField($table)) {
                continue;
            }
            $filtered[] = $itemtype;
            $or[] = ['AND' => [
                $linkTable . '.itemtype' => $itemtype,
                $linkTable . '.items_id' => new QuerySubQuery([
                    'SELECT' => 'id',
                    'FROM'   => $table,
                    'WHERE'  => ['states_id' => $allowed],
                ]),
            ]];
        }
        if ($filtered === []) {
            return $where;
        }
        $or[] = ['NOT' => [$linkTable . '.itemtype' => $filtered]];
        $where[] = ['OR' => $or];

        return $where;
    }

    /** Un élément (fiche ouverte) fait-il partie du parc actif ? Vrai sans filtre ou sans statut. */
    public static function isActiveItem(CommonDBTM $item): bool
    {
        if (!self::isFiltered() || !array_key_exists('states_id', $item->fields)) {
            return true;
        }

        return Rules::isActive((int) $item->fields['states_id'], self::allowedStates());
    }

    /**
     * Noms complets des statuts réglés (« En service > Prêt »), triés.
     *
     * @return list<string>
     */
    public static function stateLabels(): array
    {
        $tree = self::stateTree();
        $labels = [];
        foreach (self::getSettings()['states'] as $id) {
            if (isset($tree[$id])) {
                $labels[] = $tree[$id]['name'];
            }
        }
        sort($labels, SORT_NATURAL | SORT_FLAG_CASE);

        return $labels;
    }

    /** Modifier le réglage : droit de modification de la rubrique Sécurité du parc. */
    public static function canManage(): bool
    {
        return (bool) Session::haveRight(SectionRights::ASSET, UPDATE);
    }

    public static function settingsUrl(): string
    {
        return ConfigTabs::url('assets', self::ANCHOR);
    }

    /**
     * Mention « Parc limité aux statuts : ... » des pages filtrées, null sans filtre.
     *
     * @return array{states: list<string>, include_unset: bool, url: string}|null
     */
    public static function notice(): ?array
    {
        if (!self::isFiltered()) {
            return null;
        }

        return [
            'states'        => self::stateLabels(),
            'include_unset' => self::getSettings()['include_unset'],
            'url'           => self::canManage() ? self::settingsUrl() : '',
        ];
    }

    /** Affiche la mention du filtre sur une page de la rubrique qui compte le parc. */
    public static function showNotice(string $page): void
    {
        if (!in_array($page, self::PAGES, true)) {
            return;
        }
        $notice = self::notice();
        if ($notice !== null) {
            TemplateRenderer::getInstance()->display('@grcmanager/_active_fleet_notice.html.twig', $notice);
        }
    }

    /**
     * Statuts GLPI : identifiant => parent et nom complet.
     *
     * @return array<int, array{parent: int, name: string}>
     */
    private static function stateTree(): array
    {
        global $DB;

        if (self::$tree !== null) {
            return self::$tree;
        }
        $tree = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'states_id', 'completename', 'name'],
                'FROM'   => State::getTable(),
            ]) as $row
        ) {
            $name = trim((string) ($row['completename'] ?? ''));
            $tree[(int) $row['id']] = [
                'parent' => (int) $row['states_id'],
                'name'   => $name !== '' ? $name : (string) $row['name'],
            ];
        }

        return self::$tree = $tree;
    }

    private static function hasStateField(string $table): bool
    {
        global $DB;

        return self::$hasStateField[$table] ??= $DB->tableExists($table) && $DB->fieldExists($table, 'states_id');
    }
}
