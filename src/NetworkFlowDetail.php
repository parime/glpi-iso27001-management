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
use Dropdown;
use GlpiPlugin\Grcmanager\Install\NetworkFlowDetailTables;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowDetailRules as Rules;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowRules;
use Location;
use Log;
use Session;

/**
 * Issue #832, lot 2 : protocole applicatif (proposé d'après le port, modifiable), chiffrement et
 * sites (lieux GLPI) des flux de la matrice des flux. Le site d'une extrémité est celui saisi, ou à
 * défaut le lieu de l'actif lié s'il est visible de la personne. Mêmes droits que la matrice.
 */
final class NetworkFlowDetail
{
    /** @var array<int, array{app_protocol: string, is_encrypted: string, source_locations_id: int,
     *     destination_locations_id: int}>|null */
    private static ?array $cache = null;

    /** @var array<string, int> lieu des actifs liés, par « type#id » */
    private static array $assetLocations = [];

    /**
     * @return array{app_protocol: string, is_encrypted: string, source_locations_id: int,
     *     destination_locations_id: int}
     */
    public static function forFlow(int $flowId): array
    {
        if (self::$cache === null) {
            global $DB;

            self::$cache = [];
            foreach ($DB->request(['FROM' => NetworkFlowDetailTables::DETAILS]) as $row) {
                self::$cache[(int) $row['plugin_grcmanager_networkflows_id']] = Rules::normalize($row);
            }
        }

        return self::$cache[$flowId] ?? Rules::normalize([]);
    }

    /**
     * @param array<mixed> $input
     */
    public static function save(int $flowId, array $input): void
    {
        global $DB;

        if ($flowId <= 0) {
            return;
        }
        $before = self::forFlow($flowId);
        $after = Rules::normalize($input);
        if ($before === $after) {
            return;
        }
        $DB->updateOrInsert(
            NetworkFlowDetailTables::DETAILS,
            $after + ['date_mod' => Session::getCurrentTime() ?? date('Y-m-d H:i:s')],
            ['plugin_grcmanager_networkflows_id' => $flowId]
        );
        self::$cache = null;
        Log::history($flowId, NetworkFlow::class, [
            0,
            '',
            __('Application protocol, encryption or sites updated', 'grcmanager'),
        ], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }

    public static function delete(int $flowId): void
    {
        global $DB;

        $DB->delete(NetworkFlowDetailTables::DETAILS, ['plugin_grcmanager_networkflows_id' => $flowId]);
        self::$cache = null;
    }

    /**
     * Contrôles du protocole applicatif d'un flux actif (ligne de la table des flux).
     *
     * @param array<string, mixed> $flow
     * @return list<string>
     */
    public static function checks(array $flow): array
    {
        if (isset($flow['is_active']) && (int) $flow['is_active'] === 0) {
            return [];
        }

        return Rules::checks(
            NetworkFlowRules::normalizeType($flow['flow_type'] ?? ''),
            (string) ($flow['ports'] ?? ''),
            self::forFlow((int) ($flow['id'] ?? 0))
        );
    }

    public static function getCheckLabel(string $check): string
    {
        return match ($check) {
            Rules::CHECK_CLEARTEXT_INTERNET => __('Unencrypted protocol exposed on the Internet', 'grcmanager'),
            Rules::CHECK_CLEARTEXT_ADMIN    => __('Unencrypted administration protocol', 'grcmanager'),
            default                         => $check,
        };
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    public static function protocolChoices(): array
    {
        $choices = [];
        foreach (Rules::PROTOCOLS as $key => $protocol) {
            $choices[$key] = $key === 'other' ? __('Other', 'grcmanager') : $protocol['name'];
        }

        return $choices;
    }

    /** @return array<string, string> */
    public static function encryptionChoices(): array
    {
        return ['yes' => __('Encrypted', 'grcmanager'), 'no' => __('Not encrypted', 'grcmanager')];
    }

    // ------------------------------------------------------------------ Sites.

    /** Lieu GLPI d'un actif lié, s'il en a un et que la personne peut voir l'actif. */
    public static function assetLocation(string $itemtype, int $itemsId): int
    {
        if ($itemtype === '' || $itemsId <= 0) {
            return 0;
        }
        $key = $itemtype . '#' . $itemsId;
        if (!isset(self::$assetLocations[$key])) {
            $item = getItemForItemtype($itemtype);
            self::$assetLocations[$key] = $item instanceof CommonDBTM && $item->getFromDB($itemsId)
                && $item->can($itemsId, READ) ? (int) ($item->fields['locations_id'] ?? 0) : 0;
        }

        return self::$assetLocations[$key];
    }

    /**
     * Sites retenus d'un flux : saisis, sinon lieux des actifs liés.
     *
     * @param array<string, mixed> $flow ligne de la table des flux
     * @return array{source: int, destination: int}
     */
    public static function sites(array $flow): array
    {
        $detail = self::forFlow((int) ($flow['id'] ?? 0));
        $sites = [];
        foreach (['source', 'destination'] as $side) {
            $sites[$side] = $detail[$side . '_locations_id'] > 0
                ? $detail[$side . '_locations_id']
                : self::assetLocation(
                    (string) ($flow[$side . '_itemtype'] ?? ''),
                    (int) ($flow[$side . '_items_id'] ?? 0)
                );
        }

        return $sites;
    }

    public static function siteName(int $locationsId): string
    {
        return $locationsId > 0 ? (string) Dropdown::getDropdownName(Location::getTable(), $locationsId) : '';
    }

    /**
     * Lieux retenus pour le filtre de la vue par site : le lieu choisi et ses sous-lieux.
     *
     * @return list<int>
     */
    public static function siteWithChildren(int $locationsId): array
    {
        if ($locationsId <= 0) {
            return [];
        }

        return array_values(array_map('intval', getSonsOf(Location::getTable(), $locationsId)));
    }

    // ------------------------------------------------------------------ Fiche du flux.

    /**
     * @param array<string, mixed> $fields champs du flux
     * @return array<string, mixed>
     */
    public static function formData(array $fields, bool $isNew): array
    {
        $detail = $isNew ? Rules::normalize([]) : self::forFlow((int) ($fields['id'] ?? 0));
        $ports = (string) ($fields['ports'] ?? '');
        $suggested = Rules::suggest($ports);
        $choices = self::protocolChoices();
        $deduced = [];
        foreach (['source', 'destination'] as $side) {
            $deduced[$side] = self::siteName(self::assetLocation(
                (string) ($fields[$side . '_itemtype'] ?? ''),
                (int) ($fields[$side . '_items_id'] ?? 0)
            ));
        }
        $sites = $isNew ? ['source' => 0, 'destination' => 0] : self::sites($fields);
        $effective = Rules::effectiveEncryption($detail, $ports);

        return [
            'values'              => $detail,
            'protocols'           => $choices,
            'encryption_choices'  => self::encryptionChoices(),
            'suggested_label'     => $suggested !== '' ? $choices[$suggested] : '',
            'effective_encrypted' => $effective,
            'deduced'             => $deduced,
            'inter_site'          => Rules::isInterSite($sites['source'], $sites['destination']),
            'site_names'          => [
                'source'      => self::siteName($sites['source']),
                'destination' => self::siteName($sites['destination']),
            ],
        ];
    }
}
