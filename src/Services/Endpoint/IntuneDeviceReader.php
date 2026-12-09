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
 * Issue #839 : lecture SEULE des appareils gérés par Microsoft Intune, par Microsoft Graph v1.0.
 *
 * Requête : GET https://graph.microsoft.com/v1.0/deviceManagement/managedDevices, permission
 * d'application DeviceManagementManagedDevices.Read.All, licence Intune active du locataire
 * (https://learn.microsoft.com/en-us/graph/api/intune-devices-manageddevice-list?view=graph-rest-1.0).
 * Pas de $select : la page de la requête ne documente aucun paramètre de requête. Pages suivies par
 * @odata.nextLink (https://learn.microsoft.com/en-us/graph/paging), 429 et Retry-After
 * (https://learn.microsoft.com/en-us/graph/throttling) : EntraGraphClient.
 *
 * Champs lus (https://learn.microsoft.com/en-us/graph/api/resources/intune-devices-manageddevice?view=graph-rest-1.0) :
 * id, deviceName, serialNumber, azureADDeviceId, operatingSystem, osVersion, complianceState,
 * isEncrypted, lastSyncDateTime, managedDeviceOwnerType. Aucun compte utilisateur n'est gardé.
 * Aucune action (retrait, effacement, synchronisation…) n'est jamais appelée.
 */
final class IntuneDeviceReader
{
    /** Pages lues au plus (sur clic). */
    public const MAX_PAGES = 200;

    /** Valeurs documentées de managedDeviceOwnerType. */
    public const OWNER_TYPES = ['unknown', 'company', 'personal'];

    public function __construct(private readonly EntraGraphClient $client)
    {
    }

    /**
     * @return array{devices: list<array<string, mixed>>, error: string}
     */
    public function read(int $maxPages = self::MAX_PAGES): array
    {
        $fetch = $this->client->fetchCollection(EntraGraphClient::INTUNE_DEVICES_URL, $maxPages);
        if ($fetch['error'] !== '') {
            return ['devices' => [], 'error' => $fetch['error']];
        }
        if (!$fetch['complete']) {
            return ['devices' => [], 'error' => EntraGraphClient::ERROR_TOO_LARGE];
        }

        return ['devices' => self::devices($fetch['items']), 'error' => ''];
    }

    /**
     * Appareils au format commun du module (EndpointCompliance::store()).
     *
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    public static function devices(array $items): array
    {
        $str = static fn (array $item, string $key): string => is_string($item[$key] ?? null)
            ? mb_substr(trim($item[$key]), 0, 255) : '';
        $devices = [];
        foreach ($items as $item) {
            $id = $str($item, 'id');
            if ($id === '') {
                continue;
            }
            $devices[] = [
                'source'      => EndpointComplianceConfig::SOURCE_INTUNE,
                'key'         => $id,
                'name'        => $str($item, 'deviceName'),
                'serial'      => $str($item, 'serialNumber'),
                'aad_id'      => mb_strtolower($str($item, 'azureADDeviceId')),
                'os'          => $str($item, 'operatingSystem'),
                'os_version'  => $str($item, 'osVersion'),
                'compliance'  => Rules::compliance($item['complianceState'] ?? null),
                'encrypted'   => is_bool($item['isEncrypted'] ?? null) ? $item['isEncrypted'] : null,
                'last_sync'   => Rules::date($item['lastSyncDateTime'] ?? null),
                'owner'       => Rules::enum($item['managedDeviceOwnerType'] ?? null, self::OWNER_TYPES),
                'health'      => '',
                'exposure'    => '',
                'risk'        => '',
                'onboarding'  => '',
                'ips'         => [],
                'vulns'       => null,
            ];
        }

        return $devices;
    }
}
