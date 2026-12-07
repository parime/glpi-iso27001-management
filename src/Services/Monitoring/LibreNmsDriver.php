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
 * Issue #1284 : pilote LibreNMS du module « Supervision (NMS) », en LECTURE SEULE.
 *
 * Repris du pilote LibreNMS du plugin « NMS Integration » (Teguh DHAMAR, GPL-3.0-or-later), réduit
 * aux lectures et adapté à MonitoringDriver : client, analyse des équipements et des alertes réunis
 * ici, appels par Http::send(), codes d'erreur communs, sans filtre de groupes d'équipements.
 *
 * Écrit d'après la documentation officielle de l'API, sans instance réelle (vérification prévue en
 * laboratoire avec l'image Docker officielle après la fusion) :
 * - jeton, en-têtes : https://docs.librenms.org/API/#tokens ;
 * - GET /api/v0/system (version, champ local_ver) : https://docs.librenms.org/API/System/#system ;
 * - GET /api/v0/devices?type=all : https://docs.librenms.org/API/Devices/#list_devices ;
 * - GET /api/v0/rules (name, severity des règles) : https://docs.librenms.org/API/Alerts/#list_alert_rules ;
 * - GET /api/v0/alerts?state=… : https://docs.librenms.org/API/Alerts/#list_alerts (nommé aussi
 *   /api/v0/faults ; /alerts reste l'alias documenté, présent dans toutes les versions).
 *
 * Règles :
 * - quatre appels, tous en GET (liste fermée READ_PATHS) ; jamais PUT /alerts/{id} (acquittement) ni
 *   aucune autre écriture ;
 * - jeton dans l'en-tête X-Auth-Token (accepté par l'API v0, y compris par les versions récentes qui
 *   documentent aussi Authorization: Bearer), jamais dans l'adresse, un message d'erreur ni un
 *   journal ; chiffré avec la clé de GLPI dans la configuration ;
 * - appels par Http::send() : proxy de GLPI, redirections refusées, adresses internes seulement si
 *   l'administrateur les a autorisées, certificat TLS vérifié.
 *
 * Correspondances :
 * - équipement : device_id (identifiant), hostname, display / sysName (nom), overwrite_ip / ip ;
 *   désactivé (disabled) ou ignoré (ignore) = non supervisé ; status 0 = injoignable ; serial =
 *   numéro de série (champ présent dans les exemples de get_device et list_devices). Les exemples de
 *   list_devices sont abrégés (« ... ») : sysName, display, ip, overwrite_ip, status, disabled et
 *   ignore sont les colonnes de l'équipement dans LibreNMS, absentes des exemples : À VÉRIFIER ;
 * - alerte ouverte : état 1 (alerte) ou 2 (acquittée), documentés ; 3 et 4 (aggravée, améliorée)
 *   sont des états internes de LibreNMS, non documentés par l'API, demandés aussi : À VÉRIFIER ;
 * - gravité : celle de la règle (list_alert_rules), critical → 5, warning → 3 ; l'exemple de
 *   list_alerts n'a pas de champ severity ;
 * - acquittement : état 2 ;
 * - heure : timestamp « Y-m-d H:i:s » sans fuseau, lu dans TIMESTAMP_ZONE (voir cette constante) ;
 *   c'est le dernier changement d'état de l'alerte, pas forcément son début (« au moins depuis ») ;
 * - LibreNMS garde une seule ligne d'alerte par équipement et par règle : code = rule_id.
 *
 * Laissés de côté : alertes revenues à la normale (état 0 : heure de fin non documentée, capacité
 * « recovery » désactivée), SLA (absent de LibreNMS).
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 * @phpstan-import-type FetchResult from MonitoringDriver
 * @phpstan-import-type HostRow from MonitoringDriver
 * @phpstan-import-type ProblemRow from MonitoringDriver
 */
final class LibreNmsDriver implements MonitoringDriver
{
    public const SOURCE = 'librenms';

    public const PATH_SYSTEM = '/api/v0/system';
    public const PATH_DEVICES = '/api/v0/devices';
    public const PATH_RULES = '/api/v0/rules';
    public const PATH_ALERTS = '/api/v0/alerts';

    /** Seuls appels envoyés : des lectures. */
    public const READ_PATHS = [self::PATH_SYSTEM, self::PATH_DEVICES, self::PATH_RULES, self::PATH_ALERTS];

    /** En-tête du jeton (https://docs.librenms.org/API/#tokens, « API v0 also supports »). */
    public const HEADER_TOKEN = 'X-Auth-Token';

    /** États d'alerte demandés, un appel chacun (1 alerte et 2 acquittée documentés ; 3, 4 à vérifier). */
    public const OPEN_STATES = [1, 2, 3, 4];
    private const STATE_ACKNOWLEDGED = 2;

    /**
     * Fuseau horaire des champs timestamp. La documentation ne le donne pas : '' = fuseau du serveur
     * GLPI (hypothèse d'un LibreNMS et d'un GLPI réglés sur le même fuseau). À VÉRIFIER en laboratoire ;
     * mettre par exemple 'UTC' si LibreNMS renvoie l'heure UTC.
     */
    public const TIMESTAMP_ZONE = '';

    /** Équipements et alertes lus au plus (sur clic : la page web doit répondre). */
    public const MAX_HOSTS = 10000;
    public const MAX_ALARMS = 5000;

    public const TIMEOUT = 30;

    /** État d'interface « indisponible » attendu par ZabbixRules::status(). */
    private const UNAVAILABLE = 2;

    /** @var Transport */
    private Closure $transport;

    /**
     * @param string $baseUrl adresse du serveur, déjà normalisée (normalizeBaseUrl())
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     */
    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $token,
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
     * Adresse du serveur LibreNMS (https://hôte:port, éventuel chemin d'un mandataire), sans
     * identifiants, paramètres ni fragment ; http:// seulement si les adresses internes sont
     * autorisées. Mêmes contrôles que l'adresse de Zabbix (ZabbixRules::normalizeApiUrl()).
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
            self::CAPABILITY_SERIAL          => true,
            self::CAPABILITY_RECOVERY        => false,
        ];
    }

    /**
     * Un appel GET. Refuse tout chemin hors de READ_PATHS.
     *
     * @param array<string, string|int> $query
     * @return array{result: mixed, error: string, status: int}
     */
    public function get(string $path, array $query = []): array
    {
        if (!self::isReadPath($path)) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_METHOD, 'status' => 0];
        }
        // Jeton : 32 caractères hexadécimaux (anciennes versions) ou « {id}|{secret} » (récentes) ;
        // tout caractère hors de l'ASCII visible est refusé avant l'envoi (en-tête HTTP).
        if ($this->baseUrl === '' || preg_match('/^[\x21-\x7E]{1,255}$/', $this->token) !== 1) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_CONFIG, 'status' => 0];
        }
        $url = $this->baseUrl . $path
            . ($query !== [] ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $result = ($this->transport)(
            'GET',
            $url,
            [self::HEADER_TOKEN => $this->token, 'Accept' => 'application/json'],
            null
        );
        $status = (int) $result['status'];
        if ($status === 0) {
            $transportError = (string) ($result['error'] ?? '');

            return ['result' => null, 'status' => 0, 'error' => str_starts_with($transportError, Http::ERROR_INTERNAL)
                || str_starts_with($transportError, Http::ERROR_GLPI_CONTEXT)
                ? ZabbixClient::ERROR_INTERNAL : ZabbixClient::ERROR_UNREACHABLE];
        }
        $error = match (true) {
            $status === 401                 => ZabbixClient::ERROR_UNAUTHORIZED,
            $status === 403                 => ZabbixClient::ERROR_FORBIDDEN,
            $status < 200 || $status >= 300 => ZabbixClient::ERROR_STATUS,
            default                         => '',
        };
        if ($error !== '') {
            return ['result' => null, 'error' => $error, 'status' => $status];
        }
        $data = json_decode($result['body'], true);
        if (!is_array($data)) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_INVALID, 'status' => $status];
        }
        // Réponses de l'API : « status » vaut « ok » ou « error » (avec un « message »).
        if (($data['status'] ?? null) === 'error') {
            return ['result' => null, 'error' => ZabbixClient::ERROR_API, 'status' => $status];
        }

        return ['result' => $data, 'error' => '', 'status' => $status];
    }

    /**
     * Essai de la connexion : la version (GET /system), sinon, si ce jeton ne peut pas la lire, la
     * liste des équipements. Rien n'est enregistré.
     */
    public function test(): array
    {
        $system = $this->version();
        if ($system['error'] !== '') {
            return $system;
        }
        if ($system['readable']) {
            return ['version' => $system['version'], 'error' => ''];
        }
        $devices = $this->list(self::PATH_DEVICES, ['type' => 'all'], 'devices');

        return ['version' => '', 'error' => $devices['error']];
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
        $system = $this->version();
        if ($system['error'] !== '') {
            return ['error' => $system['error']] + $out;
        }
        $devices = $this->list(self::PATH_DEVICES, ['type' => 'all'], 'devices');
        if ($devices['error'] !== '') {
            return ['error' => $devices['error']] + $out;
        }
        $rules = $this->list(self::PATH_RULES, [], 'rules');
        if ($rules['error'] !== '') {
            return ['error' => $rules['error']] + $out;
        }
        // Un appel par état ; tout échec arrête la lecture : une liste partielle ne doit jamais faire
        // croire qu'une alerte est revenue à la normale.
        $alerts = [];
        foreach (self::OPEN_STATES as $state) {
            $answer = $this->list(self::PATH_ALERTS, ['state' => $state], 'alerts');
            if ($answer['error'] !== '') {
                return ['error' => $answer['error']] + $out;
            }
            foreach ($answer['rows'] as $alert) {
                $id = self::identifier($alert['id'] ?? '');
                if ($id !== '' && (int) ($alert['state'] ?? 0) !== 0) {
                    $alerts[$id] ??= $alert;
                }
            }
        }

        $hostList = $devices['rows'];
        if (count($hostList) > self::MAX_HOSTS) {
            $hostList = array_slice($hostList, 0, self::MAX_HOSTS);
            $out['truncated'] = true;
        }
        $hosts = self::deviceRows($hostList);
        $problems = self::alertRows(array_values($alerts), self::ruleMap($rules['rows']), $now);
        // Les plus graves d'abord, puis les plus récentes, pour ne perdre que les moins utiles.
        usort($problems, static fn (array $a, array $b): int
            => [$b['severity'], $b['clock']] <=> [$a['severity'], $a['clock']]);
        if (count($problems) > self::MAX_ALARMS) {
            $problems = array_slice($problems, 0, self::MAX_ALARMS);
            $out['truncated'] = true;
        }

        return [
            'version'  => $system['version'],
            'hosts'    => $hosts,
            'problems' => $problems,
            'complete' => true,
        ] + $out;
    }

    /**
     * Version de LibreNMS (system[0].local_ver). Un jeton sans droit sur /system (403) ou une
     * instance sans cet appel (404) n'empêchent pas la lecture : readable = false, version vide.
     *
     * @return array{version: string, readable: bool, error: string}
     */
    private function version(): array
    {
        $answer = $this->get(self::PATH_SYSTEM);
        if ($answer['status'] === 403 || $answer['status'] === 404) {
            return ['version' => '', 'readable' => false, 'error' => ''];
        }
        if ($answer['error'] !== '') {
            return ['version' => '', 'readable' => false, 'error' => $answer['error']];
        }
        $version = $answer['result']['system'][0]['local_ver'] ?? '';

        return [
            'version'  => is_string($version) ? mb_substr(trim($version), 0, 64) : '',
            'readable' => true,
            'error'    => '',
        ];
    }

    /**
     * Liste d'une réponse (clé $key : devices, rules, alerts).
     *
     * @param array<string, string|int> $query
     * @return array{rows: list<array<string, mixed>>, error: string}
     */
    private function list(string $path, array $query, string $key): array
    {
        $answer = $this->get($path, $query);
        if ($answer['error'] !== '') {
            return ['rows' => [], 'error' => $answer['error']];
        }
        $rows = $answer['result'][$key] ?? null;
        // Une liste vide peut arriver sans la clé (aucun équipement, aucune alerte).
        if ($rows === null && ($answer['result']['status'] ?? null) === 'ok') {
            return ['rows' => [], 'error' => ''];
        }
        if (!is_array($rows) || !array_is_list($rows)) {
            return ['rows' => [], 'error' => ZabbixClient::ERROR_INVALID];
        }

        return ['rows' => array_values(array_filter($rows, 'is_array')), 'error' => ''];
    }

    /**
     * Identifiant : texte d'une ligne, 255 caractères au plus.
     */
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
            $id = self::identifier($device['device_id'] ?? '');
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $hostname = self::text($device, 'hostname');
            $display = self::text($device, 'display');
            $sysName = self::text($device, 'sysName');
            $name = $display !== '' ? $display : ($sysName !== '' ? $sysName : $hostname);
            $ips = [];
            foreach ([self::text($device, 'overwrite_ip'), self::text($device, 'ip'), $hostname] as $ip) {
                if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false && !in_array($ip, $ips, true)) {
                    $ips[] = $ip;
                }
            }
            $dns = $hostname !== '' && filter_var($hostname, FILTER_VALIDATE_IP) === false
                && preg_match('/^[A-Za-z0-9.\-_]{1,253}$/', $hostname) === 1 && str_contains($hostname, '.')
                ? [$hostname] : [];
            $monitored = (int) ($device['disabled'] ?? 0) === 0 && (int) ($device['ignore'] ?? 0) === 0;
            $rows[] = [
                'hostid'       => $id,
                'host'         => mb_substr($hostname !== '' ? $hostname : $id, 0, 255),
                'name'         => mb_substr($name !== '' ? $name : $id, 0, 255),
                'monitored'    => $monitored,
                'ips'          => $ips,
                'dns'          => $dns,
                'availability' => $monitored && is_numeric($device['status'] ?? null) && (int) $device['status'] === 0
                    ? [self::UNAVAILABLE] : [],
                'serial'       => mb_substr(self::text($device, 'serial'), 0, 255),
            ];
        }

        return $rows;
    }

    /**
     * Règles d'alerte : id => [nom, gravité].
     *
     * @param list<array<string, mixed>> $rules
     * @return array<string, array{name: string, severity: string}>
     */
    public static function ruleMap(array $rules): array
    {
        $map = [];
        foreach ($rules as $rule) {
            $id = self::identifier($rule['id'] ?? '');
            if ($id !== '') {
                $map[$id] = [
                    'name'     => self::text($rule, 'name'),
                    'severity' => strtolower(self::text($rule, 'severity')),
                ];
            }
        }

        return $map;
    }

    /**
     * Gravité GRC (0 à 5, échelle de Zabbix) d'une gravité de règle LibreNMS : critical → 5,
     * warning → 3, ok ou inconnue → non classée.
     */
    public static function severity(string $severity): int
    {
        return match (strtolower(trim($severity))) {
            'critical' => ZabbixRules::SEVERITY_DISASTER,
            'warning'  => ZabbixRules::SEVERITY_AVERAGE,
            default    => ZabbixRules::SEVERITY_NOT_CLASSIFIED,
        };
    }

    /**
     * Fuseau des horodatages de LibreNMS (TIMESTAMP_ZONE), vide = fuseau de GLPI. Passé par une
     * méthode : la constante reste vide tant que le fuseau n'est pas vérifié sur une vraie instance.
     */
    private static function timestampZone(): string
    {
        return self::TIMESTAMP_ZONE;
    }

    /**
     * Heure d'un timestamp « Y-m-d H:i:s » lu dans TIMESTAMP_ZONE ; null si le format diffère.
     */
    public static function timestamp(string $value): ?int
    {
        $configured = self::timestampZone();
        $zone = new DateTimeZone($configured !== '' ? $configured : date_default_timezone_get());
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, $zone);

        return $date !== false && $date->format('Y-m-d H:i:s') === $value ? $date->getTimestamp() : null;
    }

    /**
     * Alertes ouvertes au format des lignes stockées. Nom = nom de la règle ; gravité de la règle
     * (sinon un éventuel champ severity de l'alerte) ; heure inconnue ou illisible = $now.
     *
     * @param list<array<string, mixed>> $alerts
     * @param array<string, array{name: string, severity: string}> $rules
     * @return list<ProblemRow>
     */
    public static function alertRows(array $alerts, array $rules, int $now): array
    {
        $rows = [];
        foreach ($alerts as $alert) {
            $id = self::identifier($alert['id'] ?? '');
            $hostId = self::identifier($alert['device_id'] ?? '');
            $state = (int) ($alert['state'] ?? 0);
            if ($id === '' || $hostId === '' || $state === 0) {
                continue;
            }
            $ruleId = self::identifier($alert['rule_id'] ?? '');
            $rule = $rules[$ruleId] ?? ['name' => '', 'severity' => ''];
            $name = mb_substr($rule['name'] !== '' ? $rule['name'] : '#' . $ruleId, 0, 255);
            $severity = $rule['severity'] !== '' ? $rule['severity'] : self::text($alert, 'severity');
            $rows[] = [
                'eventid'      => $id,
                'hostid'       => $hostId,
                'name'         => $name,
                'severity'     => self::severity($severity),
                'clock'        => self::timestamp(self::text($alert, 'timestamp')) ?? $now,
                'r_clock'      => null,
                'is_open'      => true,
                'acknowledged' => $state === self::STATE_ACKNOWLEDGED,
                'capacity'     => (string) ZabbixRules::capacityKind($name),
                'code'         => $ruleId,
            ];
        }

        return $rows;
    }
}
