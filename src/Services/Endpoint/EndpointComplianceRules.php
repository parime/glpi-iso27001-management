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

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Issue #839 : règles de la conformité des postes, sans base de données ni appel réseau.
 *
 * Valeurs reprises de la documentation officielle, jamais devinées :
 * - complianceState d'Intune (unknown, compliant, noncompliant, conflict, error, inGracePeriod,
 *   configManager) :
 *   https://learn.microsoft.com/en-us/graph/api/resources/intune-devices-compliancestate?view=graph-rest-1.0
 * - managedDevice (isEncrypted, lastSyncDateTime, serialNumber, azureADDeviceId…) :
 *   https://learn.microsoft.com/en-us/graph/api/resources/intune-devices-manageddevice?view=graph-rest-1.0
 * - machine de Defender (healthStatus, riskScore, exposureLevel, onboardingStatus, aadDeviceId) :
 *   https://learn.microsoft.com/en-us/defender-endpoint/api/machine
 * - gravité d'une vulnérabilité (Low, Medium, High, Critical) :
 *   https://learn.microsoft.com/en-us/defender-endpoint/api/vulnerability
 */
final class EndpointComplianceRules
{
    /** Valeurs documentées de complianceState. */
    public const COMPLIANCE_STATES = [
        'unknown', 'compliant', 'noncompliant', 'conflict', 'error', 'inGracePeriod', 'configManager',
    ];

    /**
     * Non conformes : « noncompliant » (bloqué) et « inGracePeriod » (non conforme, accès encore
     * permis), d'après les descriptions de l'énumération.
     */
    public const NON_COMPLIANT = ['noncompliant', 'inGracePeriod'];

    /** À vérifier : conflit de règles, erreur, état inconnu. */
    public const TO_CHECK = ['conflict', 'error', 'unknown'];

    /** Dernière synchronisation avec Intune plus ancienne : poste à vérifier (choix du plugin). */
    public const STALE_DAYS = 30;

    /** Valeurs documentées de exposureLevel et des gravités de vulnérabilité. */
    public const EXPOSURE_LEVELS = ['None', 'Low', 'Medium', 'High'];
    public const SEVERITIES = ['Critical', 'High', 'Medium', 'Low'];

    /** Seule valeur de healthStatus qui signifie un capteur qui remonte normalement. */
    public const HEALTH_ACTIVE = 'Active';

    public const STATUS_OK = 'ok';
    public const STATUS_WARNING = 'warning';
    public const STATUS_CRITICAL = 'critical';

    /** État de conformité lu, ramené aux valeurs documentées (inconnu sinon). */
    public static function compliance(mixed $value): string
    {
        return is_string($value) && in_array($value, self::COMPLIANCE_STATES, true) ? $value : 'unknown';
    }

    public static function isNonCompliant(string $state): bool
    {
        return in_array($state, self::NON_COMPLIANT, true);
    }

    /**
     * Date ISO 8601 de l'API (fraction de seconde jusqu'à 7 chiffres, fuseau) en date locale
     * « Y-m-d H:i:s », null si absente ou illisible.
     */
    public static function date(mixed $value, ?string $timezone = null): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $clean = (string) preg_replace('/\.\d+/', '', trim($value));
        try {
            $date = new DateTimeImmutable($clean);
        } catch (Exception) {
            return null;
        }

        return $date->setTimezone(new DateTimeZone($timezone ?? date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    /** Synchronisation absente ou plus ancienne que STALE_DAYS jours. */
    public static function isStale(?string $lastSync, string $today): bool
    {
        if ($lastSync === null || $lastSync === '') {
            return true;
        }

        return substr($lastSync, 0, 10) < date('Y-m-d', (int) strtotime($today . ' -' . self::STALE_DAYS . ' days'));
    }

    /** Valeur d'une énumération documentée, vide sinon. */
    public static function enum(mixed $value, array $allowed): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : '';
    }

    /**
     * Vulnérabilités d'une machine, regroupées : nombre par gravité et CVE distinctes (les plus
     * graves d'abord, au plus $maxCves).
     *
     * @param list<array<string, mixed>> $items lignes de machinesVulnerabilities
     * @return array<string, array{total: int, critical: int, high: int, medium: int, low: int, cves: list<string>}>
     *     par identifiant de machine Defender
     */
    public static function vulnerabilitiesByMachine(array $items, int $maxCves = 20): array
    {
        $byMachine = [];
        foreach ($items as $item) {
            $machine = is_string($item['machineId'] ?? null) ? $item['machineId'] : '';
            $cve = is_string($item['cveId'] ?? null) ? strtoupper(trim($item['cveId'])) : '';
            if ($machine === '' || $cve === '') {
                continue;
            }
            $severity = self::enum($item['severity'] ?? null, self::SEVERITIES);
            $rank = $severity === '' ? 9 : (int) array_search($severity, self::SEVERITIES, true);
            // Une CVE peut toucher plusieurs logiciels d'une machine : comptée une fois, gravité la plus haute.
            $previous = $byMachine[$machine][$cve] ?? 9;
            $byMachine[$machine][$cve] = min($previous, $rank);
        }
        $out = [];
        foreach ($byMachine as $machine => $cves) {
            asort($cves);
            $counts = array_count_values(array_map('strval', $cves));
            $out[$machine] = [
                'total'    => count($cves),
                'critical' => $counts['0'] ?? 0,
                'high'     => $counts['1'] ?? 0,
                'medium'   => $counts['2'] ?? 0,
                'low'      => $counts['3'] ?? 0,
                'cves'     => array_slice(array_map('strval', array_keys($cves)), 0, $maxCves),
            ];
        }

        return $out;
    }

    /**
     * État d'un poste pour la vue 360° et le tri : critique (non conforme, non chiffré, exposition
     * élevée, vulnérabilité critique), attention (à vérifier, synchronisation ancienne, capteur
     * inactif, exposition moyenne, vulnérabilité élevée), sinon en ordre.
     *
     * @param array<string, mixed> $device
     */
    public static function status(array $device, string $today): string
    {
        if ($device['source'] === EndpointComplianceConfig::SOURCE_INTUNE) {
            if (self::isNonCompliant((string) $device['compliance']) || $device['encrypted'] === false) {
                return self::STATUS_CRITICAL;
            }
            if (
                in_array($device['compliance'], self::TO_CHECK, true)
                || self::isStale($device['last_sync'] ?? null, $today)
            ) {
                return self::STATUS_WARNING;
            }

            return self::STATUS_OK;
        }
        if ($device['exposure'] === 'High' || (int) $device['vuln_critical'] > 0) {
            return self::STATUS_CRITICAL;
        }
        if (
            $device['exposure'] === 'Medium' || (int) $device['vuln_high'] > 0
            || ($device['health'] !== '' && $device['health'] !== self::HEALTH_ACTIVE)
        ) {
            return self::STATUS_WARNING;
        }

        return self::STATUS_OK;
    }
}
