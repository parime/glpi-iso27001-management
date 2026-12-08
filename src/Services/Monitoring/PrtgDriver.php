<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * Portions Copyright (C) 2026 Teguh DHAMAR (NMS Integration)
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

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #1284 : pilote Paessler PRTG du module « Supervision (NMS) », en LECTURE SEULE, par l'API
 * HTTP classique.
 *
 * Repris du pilote PRTG du plugin « NMS Integration » (Teguh DHAMAR, GPL-3.0-or-later), réduit aux
 * lectures et adapté à MonitoringDriver : client et analyse réunis ici, API classique seulement
 * (l'API v2 est encore expérimentale chez Paessler), appels par Http::send(), codes d'erreur
 * communs, sans filtre de groupes ni mode identifiant + mot de passe (PRTG les attend dans l'adresse).
 *
 * L'édition gratuite de PRTG ne fonctionne que sous Windows : comme le pilote OpManager, ce pilote
 * est écrit d'après la documentation officielle et vérifié contre un faux serveur, pas sur une
 * instance réelle.
 * - clé d'API dans l'en-tête « Authorization: Bearer », prioritaire sur l'adresse ; codes 400 et
 *   401 : https://www.paessler.com/manuals/prtg/http_api ;
 * - GET /api/table.json : paramètres content, columns, count (500 par défaut, 1 à 50 000), start,
 *   filter_status (répété = OU) ; codes d'état 0 à 14 ; colonnes objid, device, host, group, probe,
 *   tags, sensor, parentid, status, message, lastcheck ; valeurs « _RAW » ; dates brutes en jours
 *   depuis le 30/12/1899 : https://www.paessler.com/manuals/prtg/multiple_object_property_or_status.
 *
 * Règles :
 * - un seul chemin, en GET (liste fermée READ_PATHS) : jamais d'acquittement, de pause ni de
 *   modification (acknowledgealarm.htm, pause.htm, setobjectproperty.htm... ne sont jamais appelés) ;
 * - clé d'API jamais dans l'adresse, un message d'erreur ni un journal ; chiffrée avec la clé de GLPI ;
 * - appels par Http::send() : proxy de GLPI, redirections refusées, adresses internes seulement si
 *   l'administrateur les a autorisées, certificat TLS vérifié.
 *
 * Correspondances :
 * - équipement : objid (identifiant), device (nom), host (adresse IP ou nom DNS) ; en pause (7, 8, 9,
 *   11, 12) = non supervisé. L'état d'un équipement PRTG résume ses capteurs (un capteur de disque
 *   « Down » le met « Down ») : il ne dit pas que l'équipement est injoignable, il n'est donc pas lu
 *   comme une indisponibilité ; les problèmes viennent des capteurs ;
 * - problème : un capteur dans un état d'alarme, rattaché à son équipement par parentid ; 5 Down,
 *   13 Down (acquitté), 14 Down (partiel) → gravité 5 ; 4 Warning, 10 Unusual → gravité 3 ;
 *   acquitté = 13 ; code de récurrence = objid du capteur ;
 * - heure : lastcheck (dernier résultat du capteur), pas le début du problème (« au moins depuis »).
 *
 * Points non documentés, À VÉRIFIER (rien n'est caché) :
 * - l'enveloppe JSON de table.json (clé de la liste = valeur de content, version dans
 *   « prtg-version ») : la documentation ne décrit que la sortie XML ;
 * - l'orthographe des colonnes brutes en JSON : « status_raw » ou « status_RAW » (les deux sont lues) ;
 * - le fuseau horaire des dates brutes : constante RAW_DATE_ZONE.
 *
 * Absents de l'API lue : numéro de série, SLA, heure de retour à la normale (capacités désactivées).
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 * @phpstan-import-type FetchResult from MonitoringDriver
 * @phpstan-import-type HostRow from MonitoringDriver
 * @phpstan-import-type ProblemRow from MonitoringDriver
 */
final class PrtgDriver implements MonitoringDriver
{
    public const SOURCE = 'prtg';

    public const PATH_TABLE = '/api/table.json';

    /** Seul appel envoyé : une lecture. */
    public const READ_PATHS = [self::PATH_TABLE];

    public const COLUMNS_DEVICES = 'objid,device,host,group,probe,status,tags';
    public const COLUMNS_SENSORS = 'objid,sensor,device,parentid,status,message,lastcheck';

    /** Lignes par page (count documenté de 1 à 50 000 ; start pour la page suivante). */
    public const PAGE_SIZE = 2500;

    /** Équipements et capteurs en alarme lus au plus (sur clic : la page web doit répondre). */
    public const MAX_HOSTS = 10000;
    public const MAX_ALARMS = 5000;

    public const TIMEOUT = 30;

    /** Codes d'état documentés « en pause » : utilisateur, dépendance, planning, licence, jusqu'à une date. */
    public const PAUSED = [7, 8, 9, 11, 12];

    /** Codes d'état d'alarme et gravité GRC (échelle de Zabbix). */
    public const ALARM_SEVERITY = [
        5  => ZabbixRules::SEVERITY_DISASTER,
        13 => ZabbixRules::SEVERITY_DISASTER,
        14 => ZabbixRules::SEVERITY_DISASTER,
        4  => ZabbixRules::SEVERITY_AVERAGE,
        10 => ZabbixRules::SEVERITY_AVERAGE,
    ];
    private const DOWN_ACKNOWLEDGED = 13;

    /**
     * Fuseau horaire des dates brutes (jours depuis le 30/12/1899). La documentation ne le donne pas :
     * 'UTC' est supposé. À VÉRIFIER ; mettre '' (fuseau du serveur GLPI) si un vrai PRTG donne l'heure
     * locale de son serveur.
     */
    public const RAW_DATE_ZONE = 'UTC';

    /** Jours entre le 30/12/1899 et le 01/01/1970. */
    private const RAW_DATE_EPOCH_DAYS = 25569;

    /** @var Transport */
    private Closure $transport;

    /**
     * @param string $baseUrl adresse du serveur, déjà normalisée (normalizeBaseUrl())
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     */
    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $apiKey,
        ?Closure $transport = null
    ) {
        $this->transport = $transport ?? static function (
            string $method,
            string $url,
            array $headers,
            ?string $body
        ): array {
            $error = null;
            $response = Http::send($method, $url, $headers, $error, self::TIMEOUT, $body);

            return $response + ['error' => (string) $error];
        };
    }

    /**
     * Adresse du serveur PRTG (https://hôte:port, éventuel chemin d'un mandataire), mêmes contrôles
     * que l'adresse de Zabbix (ZabbixRules::normalizeApiUrl()).
     */
    public static function normalizeBaseUrl(string $url, bool $allowHttp = false): ?string
    {
        return OpManagerDriver::normalizeBaseUrl($url, $allowHttp);
    }

    public static function isReadPath(string $path): bool
    {
        return in_array($path, self::READ_PATHS, true);
    }

    public function source(): string
    {
        return self::SOURCE;
    }

    public function capabilities(): array
    {
        return [
            self::CAPABILITY_SLA             => false,
            self::CAPABILITY_ACKNOWLEDGEMENT => true,
            self::CAPABILITY_SERIAL          => false,
            self::CAPABILITY_RECOVERY        => false,
            // Issue #945 : la disponibilité reste déduite des capteurs Down.
            self::CAPABILITY_HOST_AVAILABILITY => false,
        ];
    }

    /**
     * Un appel GET. Refuse tout chemin hors de READ_PATHS. $query : paires nom => valeur, un même nom
     * pouvant revenir (filter_status répété = OU).
     *
     * @param list<array{0: string, 1: string}> $query
     * @return array{result: mixed, error: string}
     */
    public function get(string $path, array $query = []): array
    {
        if (!self::isReadPath($path)) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_METHOD];
        }
        // Tout caractère hors de l'ASCII visible est refusé avant l'envoi (en-tête HTTP).
        if ($this->baseUrl === '' || preg_match('/^[\x21-\x7E]{1,255}$/', $this->apiKey) !== 1) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_CONFIG];
        }
        $pairs = [];
        foreach ($query as [$name, $value]) {
            $pairs[] = rawurlencode($name) . '=' . str_replace('%2C', ',', rawurlencode($value));
        }
        $url = $this->baseUrl . $path . ($pairs !== [] ? '?' . implode('&', $pairs) : '');
        $result = ($this->transport)(
            'GET',
            $url,
            ['Authorization' => 'Bearer ' . $this->apiKey, 'Accept' => 'application/json'],
            null
        );
        $status = (int) $result['status'];
        if ($status === 0) {
            $transportError = (string) ($result['error'] ?? '');

            return ['result' => null, 'error' => str_starts_with($transportError, Http::ERROR_INTERNAL)
                || str_starts_with($transportError, Http::ERROR_GLPI_CONTEXT)
                ? ZabbixClient::ERROR_INTERNAL : ZabbixClient::ERROR_UNREACHABLE];
        }
        $error = match (true) {
            $status === 401                 => ZabbixClient::ERROR_UNAUTHORIZED,
            $status === 403                 => ZabbixClient::ERROR_FORBIDDEN,
            // 400 : « the response contains the error message » (appel refusé par PRTG).
            $status === 400                 => ZabbixClient::ERROR_API,
            $status < 200 || $status >= 300 => ZabbixClient::ERROR_STATUS,
            default                         => '',
        };
        if ($error !== '') {
            return ['result' => null, 'error' => $error];
        }
        $data = json_decode($result['body'], true);
        if (!is_array($data)) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_INVALID];
        }
        if (isset($data['error'])) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_API];
        }

        return ['result' => $data, 'error' => ''];
    }

    /**
     * Essai de la connexion : un équipement. Rien n'est enregistré. Version : « prtg-version » de
     * l'enveloppe si présente (non documentée), sinon vide.
     */
    public function test(): array
    {
        $answer = $this->get(self::PATH_TABLE, [['content', 'devices'], ['columns', 'objid'], ['count', '1']]);
        if ($answer['error'] !== '') {
            return ['version' => '', 'error' => $answer['error']];
        }
        if (!is_array($answer['result']['devices'] ?? null)) {
            return ['version' => '', 'error' => ZabbixClient::ERROR_INVALID];
        }

        return ['version' => self::version($answer['result']), 'error' => ''];
    }

    /**
     * @return FetchResult
     */
    public function fetch(int $periodDays, int $now): array
    {
        $out = [
            'version' => '', 'hosts' => [], 'problems' => [], 'services' => [], 'sla_supported' => false,
            'truncated' => false, 'complete' => false, 'error' => '',
        ];
        $devices = $this->table('devices', self::COLUMNS_DEVICES, [], self::MAX_HOSTS);
        if ($devices['error'] !== '') {
            return ['error' => $devices['error']] + $out;
        }
        $filters = [];
        foreach (array_keys(self::ALARM_SEVERITY) as $code) {
            $filters[] = ['filter_status', (string) $code];
        }
        // Une seule liste (filtres en OU) ; tout échec arrête la lecture : une liste partielle ne doit
        // jamais faire croire qu'un capteur est revenu à la normale.
        $sensors = $this->table('sensors', self::COLUMNS_SENSORS, $filters, self::MAX_ALARMS);
        if ($sensors['error'] !== '') {
            return ['error' => $sensors['error']] + $out;
        }

        return [
            'version'   => $devices['version'],
            'hosts'     => self::deviceRows($devices['rows']),
            'problems'  => self::sensorRows($sensors['rows'], $now),
            'truncated' => $devices['truncated'] || $sensors['truncated'],
            'complete'  => true,
        ] + $out;
    }

    /**
     * Une table, page par page (count, start), jusqu'à $max lignes.
     *
     * @param list<array{0: string, 1: string}> $filters
     * @return array{rows: list<array<string, mixed>>, version: string, truncated: bool, error: string}
     */
    private function table(string $content, string $columns, array $filters, int $max): array
    {
        $rows = [];
        $version = '';
        $failed = static fn (string $error): array
            => ['rows' => [], 'version' => '', 'truncated' => false, 'error' => $error];
        for ($start = 0; ; $start += self::PAGE_SIZE) {
            $answer = $this->get(self::PATH_TABLE, array_merge([
                ['content', $content], ['columns', $columns],
                ['count', (string) self::PAGE_SIZE], ['start', (string) $start],
            ], $filters));
            if ($answer['error'] !== '') {
                return $failed($answer['error']);
            }
            $page = $answer['result'][$content] ?? null;
            if (!is_array($page) || !array_is_list($page)) {
                return $failed(ZabbixClient::ERROR_INVALID);
            }
            $version = $version !== '' ? $version : self::version($answer['result']);
            foreach ($page as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            $truncated = count($rows) > $max;
            if ($truncated || count($page) < self::PAGE_SIZE) {
                return [
                    'rows' => array_slice($rows, 0, $max), 'version' => $version, 'truncated' => $truncated,
                    'error' => '',
                ];
            }
        }
    }

    /**
     * @param array<mixed> $envelope
     */
    private static function version(array $envelope): string
    {
        $version = $envelope['prtg-version'] ?? '';

        return is_string($version) ? mb_substr(trim($version), 0, 64) : '';
    }

    private static function identifier(mixed $value): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value !== '' && mb_strlen($value) <= 255 && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1
            ? $value : '';
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function text(array $row, string $key): string
    {
        $value = $row[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * Valeur brute d'une colonne (« status_raw » ou « status_RAW » : orthographe JSON non documentée).
     *
     * @param array<string, mixed> $row
     */
    private static function raw(array $row, string $column): mixed
    {
        return $row[$column . '_raw'] ?? $row[$column . '_RAW'] ?? null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function statusCode(array $row): int
    {
        $raw = self::raw($row, 'status');

        return is_numeric($raw) ? (int) $raw : 0;
    }

    // ------------------------------------------------------------------ Mise en forme des réponses.

    /**
     * Équipements au format des lignes stockées.
     *
     * @param list<array<string, mixed>> $devices
     * @return list<HostRow>
     */
    public static function deviceRows(array $devices): array
    {
        $rows = [];
        $seen = [];
        foreach ($devices as $device) {
            $id = self::identifier($device['objid'] ?? '');
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $host = self::text($device, 'host');
            $name = self::text($device, 'device');
            $isIp = $host !== '' && filter_var($host, FILTER_VALIDATE_IP) !== false;
            $rows[] = [
                'hostid'       => $id,
                'host'         => mb_substr($host !== '' ? $host : $id, 0, 255),
                'name'         => mb_substr($name !== '' ? $name : ($host !== '' ? $host : $id), 0, 255),
                'monitored'    => !in_array(self::statusCode($device), self::PAUSED, true),
                'ips'          => $isIp ? [$host] : [],
                'dns'          => !$isIp && preg_match('/^[A-Za-z0-9.\-_]{1,253}$/', $host) === 1
                    && str_contains($host, '.') ? [$host] : [],
                // L'état d'un équipement résume ses capteurs : pas lu comme une indisponibilité.
                'availability' => [],
                'serial'       => '',
            ];
        }

        return $rows;
    }

    /**
     * Fuseau des dates brutes (RAW_DATE_ZONE), vide = fuseau de GLPI. Passé par une méthode : la
     * constante reste 'UTC' tant que le fuseau n'est pas vérifié sur une vraie instance.
     */
    private static function rawDateZone(): string
    {
        return self::RAW_DATE_ZONE;
    }

    /**
     * Date brute PRTG (jours depuis le 30/12/1899, fraction = part du jour) lue dans RAW_DATE_ZONE ;
     * null si ce n'est pas un nombre.
     */
    public static function rawDate(mixed $value): ?int
    {
        if (!is_numeric($value) || (float) $value <= 0) {
            return null;
        }
        $seconds = (int) round(((float) $value - self::RAW_DATE_EPOCH_DAYS) * 86400);
        $configured = self::rawDateZone();
        if ($configured === 'UTC') {
            return $seconds;
        }
        // Heure locale du serveur : mêmes composantes, lues dans le fuseau choisi.
        $zone = new DateTimeZone($configured !== '' ? $configured : date_default_timezone_get());
        $date = new DateTimeImmutable(gmdate('Y-m-d H:i:s', $seconds), $zone);

        return $date->getTimestamp();
    }

    /**
     * Message d'un capteur sans balises HTML, entités décodées une fois, espaces réduits.
     */
    public static function cleanMessage(string $message): string
    {
        $text = (string) preg_replace('/<!--.*?-->|<\/?[A-Za-z][^<>]*>/s', '', $message);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Capteurs en alarme au format des lignes stockées : les plus graves d'abord, puis les plus
     * récents. Un capteur dans un autre état est ignoré.
     *
     * @param list<array<string, mixed>> $sensors
     * @return list<ProblemRow>
     */
    public static function sensorRows(array $sensors, int $now): array
    {
        $rows = [];
        foreach ($sensors as $sensor) {
            $id = self::identifier($sensor['objid'] ?? '');
            $hostId = self::identifier($sensor['parentid'] ?? '');
            $code = self::statusCode($sensor);
            if ($id === '' || $hostId === '' || !isset(self::ALARM_SEVERITY[$code])) {
                continue;
            }
            $sensorName = self::text($sensor, 'sensor');
            $message = self::cleanMessage(self::text($sensor, 'message'));
            $name = mb_substr($message !== '' ? $sensorName . ': ' . $message : $sensorName, 0, 255);
            $rows[] = [
                'eventid'      => $id,
                'hostid'       => $hostId,
                'name'         => $name !== '' ? $name : '#' . $id,
                'severity'     => self::ALARM_SEVERITY[$code],
                'clock'        => self::rawDate(self::raw($sensor, 'lastcheck')) ?? $now,
                'r_clock'      => null,
                'is_open'      => true,
                'acknowledged' => $code === self::DOWN_ACKNOWLEDGED,
                'capacity'     => (string) ZabbixRules::capacityKind($sensorName),
                'code'         => $id,
            ];
        }
        usort($rows, static fn (array $a, array $b): int
            => [$b['severity'], $b['clock']] <=> [$a['severity'], $a['clock']]);

        return $rows;
    }
}
