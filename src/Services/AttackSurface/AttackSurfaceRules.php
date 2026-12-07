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

namespace GlpiPlugin\Grcmanager\Services\AttackSurface;

/**
 * Issue #856 : règles pures de la surface d'attaque externe passive (aucun accès à la base ni au réseau).
 *
 * - Réponse JSON de crt.sh (journaux publics de transparence des certificats, RFC 6962). Le format
 *   n'a pas de documentation formelle : il est produit par la fonction web_apis du code public de
 *   crt.sh (https://github.com/crtsh/certwatch_db, fnc/web_apis.fnc, « row_to_json » de la requête
 *   d'identité) : un tableau d'objets avec issuer_ca_id, issuer_name, common_name, name_value (un
 *   ou plusieurs noms séparés par des retours à la ligne), id, not_before, not_after,
 *   serial_number et result_count. Seuls name_value, common_name, not_before, not_after et
 *   issuer_name sont lus ; tout le reste est ignoré.
 * - Export Shodan : fichier de « bannières », une bannière JSON par ligne, éventuellement compressé
 *   par gzip (https://help.shodan.io/mastery/working-with-shodan-data-files) ; propriétés de la
 *   spécification des bannières (https://datapedia.shodan.io/) : ip_str, port, transport,
 *   hostnames, domains, timestamp, product, version, vulns.
 * - Export Censys (Search 2.0) : enregistrements d'hôtes
 *   (https://docs.censys.com/docs/ls-hosts) : ip, services[].port, services[].service_name,
 *   services[].extended_service_name, services[].transport_protocol, dns.names, last_updated_at ;
 *   tableau JSON de résultats de l'outil en ligne de commande
 *   (https://docs.censys.com/docs/ls-export-results,
 *   https://censys-python.readthedocs.io/en/stable/usage-cli.html) ou un seul hôte (« censys view »).
 *   Le schéma de la nouvelle « Censys Platform » n'est pas lu (non documenté ici).
 */
final class AttackSurfaceRules
{
    public const SOURCE_CT = 'ct';
    public const SOURCE_SHODAN = 'shodan';
    public const SOURCE_CENSYS = 'censys';
    public const SOURCE_TRAEFIK = 'traefik';

    public const IMPORT_SOURCES = [self::SOURCE_SHODAN, self::SOURCE_CENSYS];

    /** Résultat d'une recherche dans les journaux de transparence. */
    public const STATUS_OK = 'ok';
    public const STATUS_UNAVAILABLE = 'unavailable';
    public const STATUS_RATE_LIMITED = 'rate_limited';
    public const STATUS_INVALID = 'invalid';
    public const STATUS_TOO_LARGE = 'too_large';
    public const STATUS_REFUSED = 'refused';

    /** Verdict d'un sous-domaine. */
    public const VERDICT_UNKNOWN = 'unknown';
    public const VERDICT_UNDECLARED = 'undeclared';
    public const VERDICT_KNOWN = 'known';
    public const VERDICT_REVIEWED = 'reviewed';

    /** Noms gardés au plus par recherche, services gardés au plus par import. */
    public const MAX_HOSTS = 2000;
    public const MAX_SERVICES = 5000;

    /** Taille au plus d'une réponse de crt.sh et d'un fichier importé décompressé (octets). */
    public const MAX_RESPONSE_BYTES = 32 * 1024 * 1024;
    public const MAX_IMPORT_BYTES = 64 * 1024 * 1024;

    /** Profondeur JSON au plus (les bannières Shodan imbriquent ssl.cert.issuer...). */
    private const JSON_DEPTH = 64;

    /**
     * Nom de domaine saisi (example.org), en minuscules et sans point final ; null s'il n'est pas valide.
     */
    public static function normalizeDomain(string $value): ?string
    {
        $value = rtrim(strtolower(trim($value)), '.');
        if ($value === '' || strlen($value) > 253) {
            return null;
        }
        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

        return preg_match('/^(?:' . $label . '\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})$/', $value) === 1
            ? $value
            : null;
    }

    /**
     * Nom d'hôte lu dans un certificat ou un export : minuscules, sans point final ; « *. » retiré
     * (le joker est signalé par $wildcard). null pour une adresse e-mail, une adresse IP ou un nom
     * invalide.
     *
     * @param-out bool $wildcard
     */
    public static function normalizeHost(string $value, ?bool &$wildcard = null): ?string
    {
        $wildcard = false;
        $value = rtrim(strtolower(trim($value)), '.');
        if (str_starts_with($value, '*.')) {
            $wildcard = true;
            $value = substr($value, 2);
        }
        if ($value === '' || strlen($value) > 253 || filter_var($value, FILTER_VALIDATE_IP) !== false) {
            return null;
        }
        // Le trait bas existe dans des noms de certificats internes : accepté, comme le fait crt.sh.
        $label = '[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?';

        return preg_match('/^(?:' . $label . '\.)+[a-z0-9-]{2,63}$/', $value) === 1 ? $value : null;
    }

    /**
     * Le nom est-il le domaine ou l'un de ses sous-domaines ?
     */
    public static function belongsTo(string $host, string $domain): bool
    {
        return $host === $domain || str_ends_with($host, '.' . $domain);
    }

    /**
     * Adresse de la recherche crt.sh d'un domaine : tous les certificats qui portent un nom du
     * domaine (« %.domaine »), en JSON, chaque paire précertificat et certificat comptée une fois.
     * Seul le domaine est envoyé.
     */
    public static function crtShUrl(string $domain): string
    {
        return 'https://crt.sh/?q=' . rawurlencode('%.' . $domain) . '&output=json&deduplicate=Y';
    }

    /**
     * Statut d'une réponse HTTP de crt.sh (code 0 : pas de réponse, délai dépassé, adresse refusée).
     */
    public static function httpStatus(int $code, string $body, ?string $error): string
    {
        if ($code === 0) {
            return $error !== null && str_starts_with($error, 'internal_address')
                ? self::STATUS_REFUSED
                : self::STATUS_UNAVAILABLE;
        }
        if ($code === 429) {
            return self::STATUS_RATE_LIMITED;
        }
        if ($code < 200 || $code >= 300) {
            return self::STATUS_UNAVAILABLE;
        }

        return strlen($body) > self::MAX_RESPONSE_BYTES ? self::STATUS_TOO_LARGE : self::STATUS_OK;
    }

    /**
     * Noms du domaine trouvés dans une réponse JSON de crt.sh, regroupés par nom.
     *
     * @return array{status: string, hosts: array<string, array{hostname: string, wildcard: bool,
     *     cert_count: int, first_seen: ?string, cert_expiry: ?string, issuer: string}>, truncated: bool}
     */
    public static function parseCrtSh(string $body, string $domain): array
    {
        $invalid = ['status' => self::STATUS_INVALID, 'hosts' => [], 'truncated' => false];
        if (strlen($body) > self::MAX_RESPONSE_BYTES) {
            return ['status' => self::STATUS_TOO_LARGE, 'hosts' => [], 'truncated' => false];
        }
        try {
            $entries = json_decode($body, true, self::JSON_DEPTH, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $invalid;
        }
        if (!is_array($entries) || !array_is_list($entries)) {
            return $invalid;
        }
        /** @var array<string, array{hostname: string, wildcard: bool, cert_count: int, first_seen: ?string,
         *     cert_expiry: ?string, issuer: string}> $hosts */
        $hosts = [];
        $truncated = false;
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $names = [];
            foreach (['name_value', 'common_name'] as $key) {
                if (is_string($entry[$key] ?? null)) {
                    $names = array_merge($names, preg_split('/[\r\n]+/', $entry[$key]) ?: []);
                }
            }
            $notBefore = self::date($entry['not_before'] ?? null);
            $notAfter = self::date($entry['not_after'] ?? null);
            $issuer = is_string($entry['issuer_name'] ?? null) ? self::issuerName($entry['issuer_name']) : '';
            // Noms du certificat, chacun compté une fois (« VPN.Example.Test. » et « vpn.example.test »).
            $certificate = [];
            foreach ($names as $raw) {
                $host = self::normalizeHost((string) $raw, $wildcard);
                if ($host !== null && self::belongsTo($host, $domain)) {
                    $certificate[$host] = ($certificate[$host] ?? false) || $wildcard;
                }
            }
            foreach ($certificate as $host => $wildcard) {
                if (!isset($hosts[$host])) {
                    if (count($hosts) >= self::MAX_HOSTS) {
                        $truncated = true;
                        continue;
                    }
                    $hosts[$host] = [
                        'hostname'    => $host,
                        'wildcard'    => false,
                        'cert_count'  => 0,
                        'first_seen'  => null,
                        'cert_expiry' => null,
                        'issuer'      => '',
                    ];
                }
                $row = &$hosts[$host];
                $row['wildcard'] = $row['wildcard'] || $wildcard;
                $row['cert_count']++;
                if ($notBefore !== null && ($row['first_seen'] === null || $notBefore < $row['first_seen'])) {
                    $row['first_seen'] = $notBefore;
                }
                if ($notAfter !== null && ($row['cert_expiry'] === null || $notAfter > $row['cert_expiry'])) {
                    $row['cert_expiry'] = $notAfter;
                    $row['issuer'] = $issuer;
                }
                unset($row);
            }
        }
        ksort($hosts);

        return ['status' => self::STATUS_OK, 'hosts' => $hosts, 'truncated' => $truncated];
    }

    /**
     * Organisation (O=) ou nom commun (CN=) de l'émetteur « C=US, O=Let's Encrypt, CN=R11 ».
     */
    public static function issuerName(string $dn): string
    {
        foreach (['O', 'CN'] as $key) {
            if (preg_match('/(?:^|,\s*)' . $key . '=("[^"]*"|[^,]*)/', $dn, $m) === 1) {
                return mb_substr(trim($m[1], " \""), 0, 255);
            }
        }

        return mb_substr(trim($dn), 0, 255);
    }

    /**
     * Date et heure « 2026-01-31T12:00:00 » (crt.sh, Shodan, Censys) au format de la base, ou null.
     */
    public static function date(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}:\d{2})/', $value, $m) !== 1) {
            return null;
        }

        return $m[1] . ' ' . $m[2];
    }

    // ------------------------------------------------------------------ Imports Shodan et Censys.

    /**
     * Décompresse un fichier gzip (signature 1f 8b) en restant sous la taille permise ; renvoie le
     * contenu tel quel s'il n'est pas compressé, null s'il est illisible ou trop grand.
     */
    public static function inflate(string $content): ?string
    {
        if (!str_starts_with($content, "\x1f\x8b")) {
            return strlen($content) > self::MAX_IMPORT_BYTES ? null : $content;
        }
        $inflated = @gzdecode($content, self::MAX_IMPORT_BYTES);

        return is_string($inflated) ? $inflated : null;
    }

    /**
     * Services exposés lus dans un export, regroupés par adresse, port et transport.
     *
     * @return array{error: string, services: list<array<string, mixed>>, skipped: int, truncated: bool}
     *     error : '' si lu, « format » si le fichier n'est pas un export de la source choisie
     */
    public static function parseExport(string $source, string $content): array
    {
        $empty = ['error' => 'format', 'services' => [], 'skipped' => 0, 'truncated' => false];
        $compressed = str_starts_with($content, "\x1f\x8b");
        $content = self::inflate($content);
        if ($content === null) {
            // Fichier trop grand, ou archive gzip illisible (ou trop grande une fois décompressée).
            return ['error' => $compressed ? 'format' : 'size'] + $empty;
        }
        $records = match ($source) {
            self::SOURCE_SHODAN => self::shodanRecords($content),
            self::SOURCE_CENSYS => self::censysRecords($content),
            default             => null,
        };
        if ($records === null) {
            return $empty;
        }
        $services = [];
        $skipped = 0;
        $truncated = false;
        foreach ($records['services'] as $service) {
            $key = $service['ip'] . '|' . $service['port'] . '|' . $service['transport'];
            if (isset($services[$key])) {
                $services[$key]['hostnames'] = array_values(array_unique(
                    array_merge($services[$key]['hostnames'], $service['hostnames'])
                ));
                $services[$key]['vulns'] = array_values(array_unique(
                    array_merge($services[$key]['vulns'], $service['vulns'])
                ));
                continue;
            }
            if (count($services) >= self::MAX_SERVICES) {
                $truncated = true;
                continue;
            }
            $services[$key] = $service;
        }
        $skipped += $records['skipped'];
        if ($services === [] && $skipped > 0) {
            return ['skipped' => $skipped] + $empty;
        }

        return ['error' => '', 'services' => array_values($services), 'skipped' => $skipped, 'truncated' => $truncated];
    }

    /**
     * Bannières Shodan : un objet JSON par ligne ; une ligne illisible est comptée et ignorée.
     *
     * @return array{services: list<array<string, mixed>>, skipped: int}|null null si aucune ligne n'est une bannière
     */
    private static function shodanRecords(string $content): ?array
    {
        $services = [];
        $skipped = 0;
        $banners = 0;
        foreach (preg_split('/\r?\n/', $content) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            try {
                $banner = json_decode($line, true, self::JSON_DEPTH, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $skipped++;
                continue;
            }
            if (!is_array($banner) || array_is_list($banner) || !array_key_exists('port', $banner)) {
                $skipped++;
                continue;
            }
            $banners++;
            $ip = self::ip($banner['ip_str'] ?? null);
            $port = self::port($banner['port'] ?? null);
            if ($ip === null || $port === null) {
                $skipped++;
                continue;
            }
            $hostnames = array_merge(
                self::strings($banner['hostnames'] ?? null),
                self::strings($banner['domains'] ?? null)
            );
            $vulns = is_array($banner['vulns'] ?? null) ? array_keys($banner['vulns']) : [];
            $product = trim(self::text($banner['product'] ?? null) . ' ' . self::text($banner['version'] ?? null));
            $services[] = [
                'source'      => self::SOURCE_SHODAN,
                'ip'          => $ip,
                'port'        => $port,
                'transport'   => self::transport($banner['transport'] ?? null),
                'service'     => '',
                'product'     => mb_substr($product, 0, 255),
                'hostnames'   => self::hostnames($hostnames),
                'vulns'       => self::vulns($vulns),
                'observed_at' => self::date($banner['timestamp'] ?? null),
            ];
        }

        return $banners === 0 ? null : ['services' => $services, 'skipped' => $skipped];
    }

    /**
     * Hôtes Censys : tableau JSON de résultats ou un seul hôte ; un service par port de l'hôte.
     *
     * @return array{services: list<array<string, mixed>>, skipped: int}|null
     */
    private static function censysRecords(string $content): ?array
    {
        try {
            $decoded = json_decode($content, true, self::JSON_DEPTH, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($decoded)) {
            return null;
        }
        $hosts = array_is_list($decoded) ? $decoded : [$decoded];
        $services = [];
        $skipped = 0;
        $seen = 0;
        foreach ($hosts as $host) {
            if (!is_array($host) || array_is_list($host) || !array_key_exists('ip', $host)) {
                $skipped++;
                continue;
            }
            $seen++;
            $ip = self::ip($host['ip']);
            if ($ip === null || !is_array($host['services'] ?? null)) {
                $skipped++;
                continue;
            }
            $dns = is_array($host['dns'] ?? null) ? $host['dns'] : [];
            $hostnames = self::hostnames(self::strings($dns['names'] ?? null));
            $observedHost = self::date($host['last_updated_at'] ?? null);
            foreach ($host['services'] as $service) {
                $port = is_array($service) ? self::port($service['port'] ?? null) : null;
                if (!is_array($service) || $port === null) {
                    $skipped++;
                    continue;
                }
                $name = self::text($service['extended_service_name'] ?? null);
                if ($name === '') {
                    $name = self::text($service['service_name'] ?? null);
                }
                $services[] = [
                    'source'      => self::SOURCE_CENSYS,
                    'ip'          => $ip,
                    'port'        => $port,
                    'transport'   => self::transport($service['transport_protocol'] ?? null),
                    'service'     => mb_substr($name, 0, 128),
                    'product'     => '',
                    'hostnames'   => $hostnames,
                    'vulns'       => [],
                    'observed_at' => self::date($service['observed_at'] ?? null) ?? $observedHost,
                ];
            }
        }

        return $seen === 0 ? null : ['services' => $services, 'skipped' => $skipped];
    }

    private static function ip(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = strtolower(trim($value));

        return filter_var($value, FILTER_VALIDATE_IP) !== false ? $value : null;
    }

    private static function port(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            return null;
        }
        $port = (int) $value;

        return $port >= 0 && $port <= 65535 ? $port : null;
    }

    private static function transport(mixed $value): string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';

        return in_array($value, ['tcp', 'udp'], true) ? $value : 'tcp';
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value)
            ? trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', (string) $value) ?? '')
            : '';
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private static function hostnames(array $values): array
    {
        $hosts = [];
        foreach ($values as $value) {
            $host = self::normalizeHost($value);
            if ($host !== null) {
                $hosts[$host] = true;
            }
        }

        return array_slice(array_keys($hosts), 0, 20);
    }

    /**
     * @param list<int|string> $values
     * @return list<string>
     */
    private static function vulns(array $values): array
    {
        $ids = [];
        foreach ($values as $value) {
            $value = strtoupper(trim((string) $value));
            if (preg_match('/^CVE-\d{4}-\d{4,7}$/', $value) === 1) {
                $ids[$value] = true;
            }
        }

        return array_slice(array_keys($ids), 0, 50);
    }

    // ------------------------------------------------------------------ Rapprochement.

    /**
     * Verdict d'un sous-domaine : inconnu de l'inventaire (aucun actif, enregistrement DNS,
     * certificat, route Traefik ni sonde), connu mais pas déclaré publié sur Internet dans la
     * matrice des flux, connu et déclaré, ou revu par une personne (hors inventaire assumé).
     *
     * @param array{assets: list<mixed>, records: list<mixed>, certificates: list<mixed>,
     *     traefik: list<mixed>, monitors: list<mixed>, published: bool} $matches
     */
    public static function verdict(array $matches, bool $reviewed): string
    {
        if ($reviewed) {
            return self::VERDICT_REVIEWED;
        }
        $known = $matches['assets'] !== [] || $matches['records'] !== [] || $matches['certificates'] !== []
            || $matches['traefik'] !== [] || $matches['monitors'] !== [] || $matches['published'];
        if (!$known) {
            return self::VERDICT_UNKNOWN;
        }

        return $matches['published'] ? self::VERDICT_KNOWN : self::VERDICT_UNDECLARED;
    }

    /**
     * Nom d'hôte d'une adresse surveillée (https://app.example.org:8443/x) ou d'un nom seul.
     */
    public static function hostOf(string $value): string
    {
        $value = strtolower(trim($value));
        if ($value === '') {
            return '';
        }
        $host = str_contains($value, '://') ? (string) parse_url($value, PHP_URL_HOST) : $value;

        return rtrim(trim($host, '[]'), '.');
    }
}
