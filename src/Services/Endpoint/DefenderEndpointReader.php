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

namespace GlpiPlugin\Grcmanager\Services\Endpoint;

use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceRules as Rules;

/**
 * Issue #839 : lecture SEULE des machines et de leurs vulnérabilités dans l'API de Microsoft
 * Defender for Endpoint (client EntraGraphClient::forDefender(), même application Entra ID).
 *
 * - Machines : GET https://api.security.microsoft.com/api/machines, permission d'application
 *   Machine.Read.All ; « $top with max value of 10,000 », « $skip » ; 404 s'il n'y a aucune machine
 *   récente ; 100 appels par minute et 1 500 par heure
 *   (https://learn.microsoft.com/en-us/defender-endpoint/api/get-machines). Champs de la ressource
 *   (https://learn.microsoft.com/en-us/defender-endpoint/api/machine) : id, computerDnsName,
 *   osPlatform, version, healthStatus, onboardingStatus, riskScore, exposureLevel, aadDeviceId,
 *   lastSeen, lastIpAddress. La ressource n'a pas de numéro de série.
 * - Vulnérabilités : GET https://api.security.microsoft.com/api/vulnerabilities/machinesVulnerabilities,
 *   permission d'application Vulnerability.Read.All ; champs id, cveId, machineId, severity
 *   (https://learn.microsoft.com/en-us/defender-endpoint/api/get-all-vulnerabilities-by-machines).
 *   La page écrit « $stop with max value of 10,000 » : on lit « $top », documenté pour les machines
 *   et dans https://learn.microsoft.com/en-us/defender-endpoint/api/exposed-apis-odata-samples.
 * - Pagination : @odata.nextLink s'il est renvoyé (« Tip » de
 *   https://learn.microsoft.com/en-us/defender-endpoint/api/apis-intro), sinon $skip tant qu'une page
 *   est pleine. 429 : Retry-After (https://learn.microsoft.com/en-us/defender-endpoint/api/common-errors).
 *
 * Aucune action (isolement, analyse antivirus…) n'est jamais appelée.
 */
final class DefenderEndpointReader
{
    /** Taille de page documentée la plus grande. */
    public const PAGE_SIZE = 10000;

    /** Pages lues au plus par collection. */
    public const MAX_PAGES = 50;

    /** Valeurs documentées de riskScore et de healthStatus. */
    public const RISK_SCORES = ['None', 'Informational', 'Low', 'Medium', 'High'];
    public const HEALTH_STATUSES = [
        'Active', 'Inactive', 'ImpairedCommunication', 'NoSensorData', 'NoSensorDataImpairedCommunication', 'Unknown',
    ];

    public const MACHINES_PATH = 'machines';
    public const VULNERABILITIES_PATH = 'vulnerabilities/machinesVulnerabilities';

    public function __construct(
        private readonly EntraGraphClient $client,
        private readonly int $pageSize = self::PAGE_SIZE
    ) {
    }

    /**
     * @return array{devices: list<array<string, mixed>>, error: string}
     */
    public function read(int $maxPages = self::MAX_PAGES): array
    {
        $machines = $this->collect(self::MACHINES_PATH, $maxPages, true);
        if ($machines['error'] !== '') {
            return ['devices' => [], 'error' => $machines['error']];
        }
        $vulnerabilities = $this->collect(self::VULNERABILITIES_PATH, $maxPages, false);
        if ($vulnerabilities['error'] !== '') {
            return ['devices' => [], 'error' => $vulnerabilities['error']];
        }

        return [
            'devices' => self::devices($machines['items'], Rules::vulnerabilitiesByMachine($vulnerabilities['items'])),
            'error'   => '',
        ];
    }

    /**
     * Une collection entière : pages @odata.nextLink, sinon $skip tant que la page est pleine.
     *
     * @return array{items: list<array<string, mixed>>, error: string}
     */
    private function collect(string $path, int $maxPages, bool $emptyIfNotFound): array
    {
        $items = [];
        $pages = 0;
        $skip = 0;
        while (true) {
            $url = EntraGraphClient::DEFENDER_API . $path . '?$top=' . $this->pageSize . '&$skip=' . $skip;
            $fetch = $this->client->fetchCollection($url, max(1, $maxPages - $pages));
            if ($fetch['error'] === EntraGraphClient::ERROR_NOT_FOUND && $emptyIfNotFound && $skip === 0) {
                // « If there are no recent machines, you see 404 Not Found. »
                return ['items' => [], 'error' => ''];
            }
            if ($fetch['error'] !== '') {
                return ['items' => [], 'error' => $fetch['error']];
            }
            $pages += $fetch['pages'];
            array_push($items, ...$fetch['items']);
            if (!$fetch['complete']) {
                return ['items' => [], 'error' => EntraGraphClient::ERROR_TOO_LARGE];
            }
            if ($fetch['pages'] !== 1 || count($fetch['items']) < $this->pageSize) {
                return ['items' => $items, 'error' => ''];
            }
            if ($pages >= $maxPages) {
                return ['items' => [], 'error' => EntraGraphClient::ERROR_TOO_LARGE];
            }
            $skip += $this->pageSize;
        }
    }

    /**
     * Machines au format commun du module, avec leurs vulnérabilités regroupées.
     *
     * @param list<array<string, mixed>> $items
     * @param array<string, array<string, mixed>> $vulnerabilities par identifiant de machine
     * @return list<array<string, mixed>>
     */
    public static function devices(array $items, array $vulnerabilities): array
    {
        $str = static fn (array $item, string $key): string => is_string($item[$key] ?? null)
            ? mb_substr(trim($item[$key]), 0, 255) : '';
        $devices = [];
        foreach ($items as $item) {
            $id = $str($item, 'id');
            if ($id === '') {
                continue;
            }
            // La table des propriétés écrit « onboardingstatus », le filtre « onboardingStatus » : les deux.
            $onboarding = $str($item, 'onboardingStatus') !== ''
                ? $str($item, 'onboardingStatus') : $str($item, 'onboardingstatus');
            $ips = [];
            if ($str($item, 'lastIpAddress') !== '') {
                $ips[] = $str($item, 'lastIpAddress');
            }
            $devices[] = [
                'source'      => EndpointComplianceConfig::SOURCE_DEFENDER,
                'key'         => $id,
                'name'        => $str($item, 'computerDnsName'),
                'serial'      => '',
                'aad_id'      => mb_strtolower($str($item, 'aadDeviceId')),
                'os'          => $str($item, 'osPlatform'),
                'os_version'  => $str($item, 'version'),
                'compliance'  => '',
                'encrypted'   => null,
                'last_sync'   => Rules::date($item['lastSeen'] ?? null),
                'owner'       => '',
                'health'      => Rules::enum($item['healthStatus'] ?? null, self::HEALTH_STATUSES),
                'exposure'    => Rules::enum($item['exposureLevel'] ?? null, Rules::EXPOSURE_LEVELS),
                'risk'        => Rules::enum($item['riskScore'] ?? null, self::RISK_SCORES),
                'onboarding'  => mb_substr($onboarding, 0, 32),
                'ips'         => $ips,
                'vulns'       => $vulnerabilities[$id] ?? [
                    'total' => 0, 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'cves' => [],
                ],
            ];
        }

        return $devices;
    }
}
