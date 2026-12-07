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

namespace GlpiPlugin\Grcmanager\Services\Monitoring;

/**
 * Issue #1254 : pilote Zabbix du module « Supervision (NMS) ». Enveloppe ZabbixClient SANS changer
 * son comportement (mêmes appels JSON-RPC en lecture seule, mêmes contrôles des identifiants
 * numériques dans hostRows() et problemRows()) ; seule la mise au format commun est faite ici.
 * Issue #945 : ajoute la disponibilité mesurée des hôtes (ZabbixClient::hostAvailability()).
 *
 * @phpstan-import-type FetchResult from MonitoringDriver
 */
final class ZabbixDriver implements MonitoringDriver
{
    public const SOURCE = 'zabbix';

    public function __construct(private readonly ZabbixClient $client)
    {
    }

    public function source(): string
    {
        return self::SOURCE;
    }

    public function client(): ZabbixClient
    {
        return $this->client;
    }

    public function test(): array
    {
        return $this->client->test();
    }

    /**
     * @return FetchResult
     */
    public function fetch(int $periodDays, int $now): array
    {
        $fetch = $this->client->fetch($periodDays, $now);
        $out = [
            'version'       => $fetch['version'],
            'hosts'         => [],
            'problems'      => [],
            'services'      => [],
            'sla_supported' => $fetch['sla_supported'],
            'truncated'     => $fetch['truncated'],
            'complete'      => $fetch['complete'],
            'error'         => $fetch['error'],
        ];
        if ($fetch['error'] !== '' || !$fetch['complete']) {
            return $out;
        }
        $out['hosts'] = ZabbixClient::hostRows($fetch['hosts']);
        $out['problems'] = ZabbixClient::problemRows($fetch['events'], $fetch['open'], $fetch['recoveries']);
        $out['services'] = ZabbixClient::serviceRows($fetch['slas']);

        // Issue #945 : disponibilité mesurée des hôtes supervisés, sur les heures complètes de la période.
        $to = AvailabilityRules::lastFullHour($now);
        $from = $to - $periodDays * 86400;
        $monitored = array_column(
            array_filter($out['hosts'], static fn (array $host): bool => $host['monitored']),
            'hostid'
        );
        $availability = $this->client->hostAvailability($monitored, $from, $to);
        $out['availability'] = $availability['error'] === ''
            ? ZabbixClient::availabilityRows($availability, $from, $to) : [];
        $out['availability_error'] = $availability['error'];
        $out['truncated'] = $out['truncated'] || $availability['truncated'];

        return $out;
    }

    public function capabilities(): array
    {
        return [
            self::CAPABILITY_SLA             => true,
            self::CAPABILITY_ACKNOWLEDGEMENT => true,
            self::CAPABILITY_SERIAL          => true,
            self::CAPABILITY_RECOVERY        => true,
            self::CAPABILITY_HOST_AVAILABILITY => true,
        ];
    }
}
