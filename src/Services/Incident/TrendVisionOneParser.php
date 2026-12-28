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

namespace GlpiPlugin\Grcmanager\Services\Incident;

use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrValues;

/**
 * Issue #1918 : lecture des réponses de l'API publique de Trend Vision One (v3.0). Fonctions pures,
 * sans base ni réseau : chaque objet est ramené à des chaînes bornées ; un objet sans identifiant
 * est ignoré (null). Aucune valeur n'est interprétée comme du HTML.
 *
 * Seuls les champs publiés par Trend sont lus :
 * - alertes : exemples de réponse de https://github.com/trendmicro/tm-v1-api-mockup
 *   (mappings/xdr/v3/workbench/alert/get_alert_list_200.json) et modèles Alert, SaeAlert, TiAlert,
 *   ImpactScope, HostInfo, MatchedFilter de
 *   https://github.com/trendmicro/tm-v1-pytv1/blob/main/src/pytmv1/model/common.py
 * - postes : modèles EndpointSecurityEndpoint, EppAgent et EdrSensor du même fichier ; valeurs
 *   possibles des états :
 *   https://github.com/trendmicro/vision-one-mcp-server/blob/main/internal/v1mcp/tooldescriptions/descriptions.go
 *   (FilterEndpoints).
 * Produit payant : rien n'a été vérifié contre une vraie console Trend Vision One.
 */
final class TrendVisionOneParser
{
    /** Éléments lus au plus dans une page (les pages demandées en ont 200 au plus). */
    public const MAX_ITEMS = 1000;

    /** Techniques MITRE ATT&CK gardées au plus par alerte. */
    public const MAX_TECHNIQUES = 20;

    /** Capteur de détection et réponse arrêté (edrSensor.status). */
    public const SENSOR_DISABLED = 'disabled';

    /** Domaines de Trend acceptés pour le lien vers l'alerte (workbenchLink). */
    private const CONSOLE_DOMAINS = ['trendmicro.com', 'trendmicro.co.jp'];

    /**
     * Page d'une liste : items, nextLink ('' à la dernière page) et totalCount ; null si la réponse
     * n'a pas la forme documentée.
     *
     * @return array{items: list<array<string, mixed>>, next_link: string, total: int|null}|null
     */
    public static function page(string $body): ?array
    {
        $json = json_decode($body, true);
        if (!is_array($json) || !array_key_exists('items', $json) || !is_array($json['items'] ?? [])) {
            return null;
        }
        $total = $json['totalCount'] ?? null;
        $items = array_values(array_filter($json['items'] ?? [], 'is_array'));

        return [
            'items'     => array_slice($items, 0, self::MAX_ITEMS),
            'next_link' => EdrValues::str($json, 'nextLink'),
            'total'     => is_int($total) && $total >= 0 ? $total : null,
        ];
    }

    /**
     * Poste de l'inventaire. « last_seen » : dernier contact de l'agent de protection ou du
     * capteur ; « protected_at » : même date sans un capteur arrêté, qui ne protège plus. Un poste
     * découvert sur le réseau sans agent n'a ni l'une ni l'autre.
     *
     * @param array<string, mixed> $item
     * @return array{agent_guid: string, computer_name: string, serial: string, os: string, type: string,
     *     agent_version: string, sensor_status: string, isolation: string, last_seen: string,
     *     protected_at: string}|null
     */
    public static function endpoint(array $item): ?array
    {
        $guid = EdrValues::str($item, 'agentGuid');
        if ($guid === '') {
            return null;
        }
        $agent = EdrValues::arr($item, 'eppAgent');
        $sensor = EdrValues::arr($item, 'edrSensor');
        $agentSeen = self::contact($agent);
        $sensorSeen = self::contact($sensor);
        $sensorStatus = EdrValues::str($sensor, 'status');

        return [
            'agent_guid'    => mb_substr($guid, 0, 64),
            'computer_name' => mb_substr(EdrValues::str($item, 'endpointName'), 0, 255),
            'serial'        => mb_substr(EdrValues::str($item, 'serialNumber'), 0, 255),
            'os'            => mb_substr(
                trim(EdrValues::str($item, 'osName') . ' ' . EdrValues::str($item, 'osVersion')),
                0,
                255
            ),
            'type'          => mb_substr(EdrValues::str($item, 'type'), 0, 16),
            'agent_version' => mb_substr(
                EdrValues::str($agent, 'version') ?: EdrValues::str($sensor, 'version'),
                0,
                64
            ),
            'sensor_status' => mb_substr($sensorStatus, 0, 16),
            'isolation'     => mb_substr(EdrValues::str($item, 'isolationStatus'), 0, 16),
            'last_seen'     => max($agentSeen, $sensorSeen),
            'protected_at'  => $sensorStatus === self::SENSOR_DISABLED ? $agentSeen : max($agentSeen, $sensorSeen),
        ];
    }

    /**
     * Alerte Workbench ramenée aux champs de l'import EDR, ou null sans identifiant. Le poste et le
     * compte sont les premiers de impactScope.entities ; les autres se lisent dans la console.
     *
     * @param array<string, mixed> $item
     * @return array<string, string>|null
     */
    public static function alert(array $item): ?array
    {
        $id = EdrValues::str($item, 'id');
        if ($id === '') {
            return null;
        }
        $scope = EdrValues::arr($item, 'impactScope');
        $host = self::firstOf($scope, 'entities', 'entityType', 'host');
        $hostInfo = EdrValues::arr($host, 'entityValue');
        $account = self::firstOf($scope, 'entities', 'entityType', 'account');

        return EdrValues::bounded([
            'kind'           => 'alert',
            'alert_id'       => $id,
            'detected_at'    => EdrValues::str($item, 'createdDateTime'),
            'title'          => EdrValues::str($item, 'model') ?: $id,
            'classification' => EdrValues::str($item, 'description'),
            'hostname'       => EdrValues::str($hostInfo, 'name'),
            'agent_id'       => EdrValues::str($hostInfo, 'guid'),
            'username'       => EdrValues::str($account, 'entityValue'),
            'severity'       => EdrValues::str($item, 'severity'),
            'tactic'         => '',
            'technique'      => implode(' ', self::techniques($item)),
            'command_line'   => EdrValues::str(self::firstOf($item, 'indicators', 'type', 'command_line'), 'value'),
            'sha256'         => '',
            'md5'            => '',
            'file_name'      => EdrValues::str(self::firstOf($item, 'indicators', 'type', 'fullpath'), 'value'),
            'ip'             => '',
            'domain'         => '',
            'url'            => '',
            'console_url'    => self::consoleUrl(EdrValues::str($item, 'workbenchLink')),
            'status'         => EdrValues::str($item, 'status') ?: EdrValues::str($item, 'investigationStatus'),
        ]);
    }

    /**
     * Techniques MITRE ATT&CK des filtres déclenchés (matchedRules, matchedFilters,
     * mitreTechniqueIds). Trend y mêle des identifiants préfixés d'une version (« V9.T1548.002 ») et
     * d'anciens identifiants retirés d'ATT&CK (T1088) : le préfixe est ôté et seules les techniques
     * connues du référentiel embarqué sont gardées.
     *
     * @param array<string, mixed> $item
     * @return list<string>
     */
    public static function techniques(array $item): array
    {
        $known = MitreAttack::techniques();
        $found = [];
        foreach (array_filter(EdrValues::items($item, 'matchedRules'), 'is_array') as $rule) {
            foreach (array_filter(EdrValues::items($rule, 'matchedFilters'), 'is_array') as $filter) {
                foreach (array_filter(EdrValues::items($filter, 'mitreTechniqueIds'), 'is_string') as $id) {
                    $id = (string) preg_replace('/^V\d+\./', '', strtoupper(trim($id)));
                    if (isset($known[$id])) {
                        $found[$id] = true;
                    }
                }
            }
        }

        return array_slice(array_map('strval', array_keys($found)), 0, self::MAX_TECHNIQUES);
    }

    /** Lien vers l'alerte, gardé seulement en https vers un domaine de Trend. */
    public static function consoleUrl(string $url): string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user'])) {
            return '';
        }
        $host = '.' . strtolower($parts['host'] ?? '');
        foreach (self::CONSOLE_DOMAINS as $domain) {
            if (str_ends_with($host, '.' . $domain)) {
                return $url;
            }
        }

        return '';
    }

    /** Date UTC attendue par startDateTime (« yyyy-MM-ddThh:mm:ssZ »). */
    public static function apiDate(string $date): string
    {
        return EdrValues::utc($date);
    }

    /**
     * Dernier contact d'un agent (lastConnectedDateTime) en UTC, '' s'il manque.
     *
     * @param array<string, mixed> $agent
     */
    private static function contact(array $agent): string
    {
        $date = EdrValues::str($agent, 'lastConnectedDateTime');

        $date = $date === '' ? '' : self::apiDate($date);

        // Date illisible ou valeur d'époque : pas un contact.
        return str_starts_with($date, '1970-') ? '' : $date;
    }

    /**
     * Premier objet de la liste $key dont le champ $field vaut $value ; [] sinon.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function firstOf(array $data, string $key, string $field, string $value): array
    {
        foreach (EdrValues::items($data, $key) as $entry) {
            if (is_array($entry) && ($entry[$field] ?? null) === $value) {
                return $entry;
            }
        }

        return [];
    }
}
