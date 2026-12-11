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

namespace GlpiPlugin\Grcmanager\Services\TenableSc;

use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports;

/**
 * Issue #1480 : lecture des réponses de l'API REST de Tenable Security Center. Fonctions pures,
 * sans base ni session.
 *
 * Documentation officielle suivie (seule source : rien de ce qui n'y figure n'est lu) :
 * - enveloppe commune des réponses (type, response, error_code, error_msg, warnings, timestamp),
 *   donnée dans chaque exemple de réponse de la référence :
 *   https://docs.tenable.com/security-center/api/index.htm
 * - GET /system : champs version, buildID (version rendue seulement à un appel authentifié) :
 *   https://docs.tenable.com/security-center/api/System.htm
 * - GET /currentUser : id, username, role {id, name, description} :
 *   https://docs.tenable.com/security-center/api/Current-User.htm
 * - GET /repository : id, uuid, name, description, type, dataFormat, vulnCount, lastVulnUpdate :
 *   https://docs.tenable.com/security-center/api/Repository.htm
 * - GET /hosts : liste d'hôtes (id, uuid, name, ipAddress, os, firstSeen, lastSeen, macAddress,
 *   netBios, systemType) : https://docs.tenable.com/security-center/api/Hosts.htm
 * - POST /analysis, type « vuln » : response.totalRecords, returnedRecords, startOffset, endOffset,
 *   results ; champs d'un résultat pluginID, severity {id, name}, ip, dnsName, netbiosName, port,
 *   protocol, pluginName (ou name dans l'exemple d'un dépôt IPv4), family {id, name}, cve,
 *   cvssV3BaseScore, baseScore, solution, firstSeen, lastSeen, repository {id, name} :
 *   https://docs.tenable.com/security-center/api/Analysis.htm
 *
 * Non lus faute de documentation : le format d'une liste de plusieurs CVE dans « cve » (l'exemple
 * est vide : les identifiants CVE valides sont relevés quel que soit le séparateur), la forme d'une
 * réponse paginée de GET /hosts (seule la liste de l'exemple est lue).
 */
final class TenableScParser
{
    /** Identifiant enregistré des constats (table des constats des scanners). */
    public const SCANNER = 'tenablesc';

    /** Niveaux de severity.id (0 : information, non lu). */
    private const LEVELS = [
        1 => ScannerReports::SEVERITY_LOW,
        2 => ScannerReports::SEVERITY_MEDIUM,
        3 => ScannerReports::SEVERITY_HIGH,
        4 => ScannerReports::SEVERITY_CRITICAL,
    ];

    private const MAX_SOLUTION = 2000;

    /**
     * Enveloppe d'une réponse : contenu de « response » et code d'erreur de l'API ; null si le
     * corps n'est pas l'enveloppe documentée.
     *
     * @return array{response: mixed, error_code: int}|null
     */
    public static function envelope(string $body): ?array
    {
        $data = json_decode($body, true);
        if (!is_array($data) || !array_key_exists('response', $data)) {
            return null;
        }
        $code = $data['error_code'] ?? 0;

        return [
            'response'   => $data['response'],
            'error_code' => is_numeric($code) ? (int) $code : -1,
        ];
    }

    /** Version de GET /system, '' si absente (appel non authentifié). */
    public static function version(mixed $response): string
    {
        $version = is_array($response) ? ($response['version'] ?? '') : '';

        return is_string($version) && preg_match('/^[0-9][0-9A-Za-z.\-]{0,31}$/', $version) === 1 ? $version : '';
    }

    /**
     * Compte de la clé (GET /currentUser) : nom et rôle.
     *
     * @return array{username: string, role: string}|null
     */
    public static function user(mixed $response): ?array
    {
        if (!is_array($response) || !isset($response['id'])) {
            return null;
        }
        $role = is_array($response['role'] ?? null) ? (string) ($response['role']['name'] ?? '') : '';

        return [
            'username' => ScannerReports::text((string) ($response['username'] ?? ''), 128),
            'role'     => ScannerReports::text($role, 128),
        ];
    }

    /**
     * Dépôts (GET /repository).
     *
     * @return list<array{id: int, name: string, type: string, data_format: string, vulns: int|null,
     *     last_update: string}>|null
     */
    public static function repositories(mixed $response): ?array
    {
        if (!is_array($response) || !array_is_list($response)) {
            return null;
        }
        $rows = [];
        foreach ($response as $item) {
            $id = is_array($item) ? self::int($item['id'] ?? null) : null;
            if ($id === null || $id <= 0) {
                continue;
            }
            $rows[] = [
                'id'          => $id,
                'name'        => ScannerReports::text((string) ($item['name'] ?? ''), 255),
                'type'        => ScannerReports::text((string) ($item['type'] ?? ''), 32),
                'data_format' => ScannerReports::text((string) ($item['dataFormat'] ?? ''), 32),
                'vulns'       => self::int($item['vulnCount'] ?? null),
                'last_update' => self::timestamp($item['lastVulnUpdate'] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * Hôtes (GET /hosts) ; la réponse documentée est une liste.
     *
     * @return list<array{uuid: string, name: string, ip: string, os: string, mac: string, netbios: string,
     *     system_type: string, first_seen: string, last_seen: string}>|null
     */
    public static function hosts(mixed $response): ?array
    {
        if (!is_array($response) || !array_is_list($response)) {
            return null;
        }
        $rows = [];
        foreach ($response as $item) {
            if (!is_array($item)) {
                continue;
            }
            $uuid = strtolower(trim((string) ($item['uuid'] ?? '')));
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid) !== 1) {
                continue;
            }
            $ip = trim((string) ($item['ipAddress'] ?? ''));
            $rows[] = [
                'uuid'        => $uuid,
                'name'        => ScannerReports::text((string) ($item['name'] ?? ''), 255),
                'ip'          => filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '',
                'os'          => ScannerReports::text((string) ($item['os'] ?? ''), 255),
                'mac'         => ScannerReports::text((string) ($item['macAddress'] ?? ''), 64),
                'netbios'     => ScannerReports::text((string) ($item['netBios'] ?? ''), 255),
                'system_type' => ScannerReports::text((string) ($item['systemType'] ?? ''), 64),
                'first_seen'  => self::timestamp($item['firstSeen'] ?? null),
                'last_seen'   => self::timestamp($item['lastSeen'] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * Page d'une analyse (POST /analysis) : nombre total d'enregistrements et résultats.
     *
     * @return array{total: int|null, results: list<array<string, mixed>>}|null
     */
    public static function analysisPage(mixed $response): ?array
    {
        if (!is_array($response) || !is_array($response['results'] ?? null) || !array_is_list($response['results'])) {
            return null;
        }

        return [
            'total'   => self::int($response['totalRecords'] ?? null),
            'results' => array_values(array_filter($response['results'], 'is_array')),
        ];
    }

    /**
     * Constat au format des rapports de scanners (ScannerReports), null pour une information
     * (severity 0), un niveau inconnu ou un résultat sans hôte.
     *
     * @param array<string, mixed> $result
     * @return array<string, mixed>|null
     */
    public static function finding(array $result): ?array
    {
        $severity = is_array($result['severity'] ?? null) ? self::int($result['severity']['id'] ?? null) : null;
        $level = $severity === null ? null : (self::LEVELS[$severity] ?? null);
        $pluginId = self::int($result['pluginID'] ?? null);
        $host = self::host($result);
        if ($level === null || $pluginId === null || $host['host'] === '') {
            return null;
        }
        $score = ScannerReports::resolveScore([
            ScannerReports::SCORE_CVSS3 => ScannerReports::score((string) ($result['cvssV3BaseScore'] ?? '')),
            ScannerReports::SCORE_CVSS2 => ScannerReports::score((string) ($result['baseScore'] ?? '')),
        ], $level);
        $name = (string) ($result['pluginName'] ?? '');
        $name = $name !== '' ? $name : (string) ($result['name'] ?? '');
        $family = is_array($result['family'] ?? null) ? (string) ($result['family']['name'] ?? '') : '';
        $port = self::int($result['port'] ?? null);

        return [
            'host'          => $host['host'],
            'hostname'      => $host['hostname'],
            'port'          => $port === null || $port === 0
                ? '' : ScannerReports::port((string) $port, (string) ($result['protocol'] ?? '')),
            'test_id'       => (string) $pluginId,
            'name'          => ScannerReports::text($name),
            'family'        => ScannerReports::text($family, 128),
            'severity'      => $score['score'],
            'score_source'  => $score['source'],
            'qod'           => null,
            'cves'          => ScannerReports::cves([(string) ($result['cve'] ?? '')]),
            'solution_type' => '',
            'solution'      => ScannerReports::text((string) ($result['solution'] ?? ''), self::MAX_SOLUTION, true),
            'first_seen'    => self::timestamp($result['firstSeen'] ?? null),
        ];
    }

    /**
     * Hôte d'un résultat : adresse IP (champ ip), sinon nom DNS ; nom : dnsName, sinon le nom
     * NetBIOS (partie après « DOMAINE\ »). Une adresse web (« http:// », analyses d'applications
     * web) n'est pas un nom d'hôte.
     *
     * @param array<string, mixed> $result
     * @return array{host: string, hostname: string}
     */
    public static function host(array $result): array
    {
        $ip = ScannerReports::normalizeHost((string) ($result['ip'] ?? ''));
        $dns = ScannerReports::normalizeHost(ScannerReports::text((string) ($result['dnsName'] ?? '')));
        if (str_contains($dns, '://') || str_contains($dns, '/')) {
            $dns = '';
        }
        $netbios = (string) ($result['netbiosName'] ?? '');
        $netbios = ScannerReports::normalizeHost(ScannerReports::text(
            str_contains($netbios, '\\') ? substr($netbios, (int) strrpos($netbios, '\\') + 1) : $netbios
        ));
        $hostname = $dns !== '' ? $dns : $netbios;
        $host = filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : $dns;

        return ['host' => $host, 'hostname' => $hostname];
    }

    /** Entier d'un champ (l'API rend les nombres en texte), null sinon. */
    public static function int(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\d{1,18}$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        return null;
    }

    /**
     * Horodatage Unix de l'API (en texte) au format de la base, dans le fuseau du serveur ; '' s'il
     * est absent, négatif (« -1 ») ou hors de 2000 à 2100.
     */
    public static function timestamp(mixed $value): string
    {
        $seconds = self::int($value);
        if ($seconds === null || $seconds <= 0) {
            return '';
        }
        $date = (new \DateTimeImmutable('@' . $seconds))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        $year = (int) $date->format('Y');

        return $year >= 2000 && $year <= 2100 ? $date->format('Y-m-d H:i:s') : '';
    }
}
