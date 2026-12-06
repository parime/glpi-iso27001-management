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

namespace GlpiPlugin\Grcmanager\Services\SupplierPosture;

use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #875 : sonde passive réelle.
 *
 * - CAA : résolveur du serveur GLPI (dns_get_record), comme les autres questions DNS (#855).
 * - TLS : poignée de main sur le port 443 du nom, pour lire le certificat présenté (émetteur,
 *   expiration) et le protocole négocié ; aucune requête HTTP n'est envoyée, aucun autre port n'est
 *   essayé. L'adresse est d'abord contrôlée par la politique des connexions sortantes du plugin
 *   (Http::checkUrl : adresses internes refusées sauf réglage contraire) et la connexion est
 *   épinglée sur l'adresse contrôlée.
 * - RDAP : par le point de passage HTTP du plugin (Http), avec l'annuaire de l'IANA (RFC 9224,
 *   https://data.iana.org/rdap/dns.json) puis la requête « domain » du serveur désigné
 *   (RFC 9082, section 3.1.3 ; réponse RFC 9083).
 */
final class SystemPostureProbe implements PostureProbe
{
    /** Délai de la poignée de main TLS (secondes). */
    private const TIMEOUT = 5;

    /** Annuaire des serveurs RDAP des domaines (RFC 9224). */
    public const RDAP_BOOTSTRAP = 'https://data.iana.org/rdap/dns.json';

    /** @var array<string, mixed>|null annuaire lu une fois par sonde (une exécution) */
    private ?array $bootstrap = null;

    /** Questions réseau posées par cette sonde (budget de la tâche automatique). */
    public int $requests = 0;

    public function caa(string $domain): array
    {
        if (!defined('DNS_CAA')) {
            return [];
        }
        $this->requests++;
        $records = @dns_get_record($domain, DNS_CAA);
        $values = [];
        foreach (is_array($records) ? $records : [] as $record) {
            if (is_array($record) && isset($record['tag'])) {
                $values[] = trim((string) $record['tag'] . ' ' . (string) ($record['value'] ?? ''));
            }
        }

        return $values;
    }

    public function tls(string $host): array
    {
        $result = [
            'status' => 'unreachable', 'host' => $host, 'trusted' => false, 'issuer' => '', 'expires' => null,
            'protocol' => '',
        ];
        if (!function_exists('openssl_x509_parse')) {
            return ['status' => 'unavailable'] + $result;
        }
        $pinned = null;
        $refusal = Http::checkUrl('https://' . $host . '/', true, null, $pinned);
        if ($refusal === Http::ERROR_INTERNAL) {
            return ['status' => 'internal'] + $result;
        }
        if ($refusal !== null) {
            return $result;
        }
        $target = $pinned ?? $host;
        if (str_contains($target, ':')) {
            $target = '[' . $target . ']';
        }
        // Première poignée de main sans vérification : lire le certificat même s'il n'est pas reconnu.
        $socket = $this->connect($target, $host, false);
        if ($socket === null) {
            return $result;
        }
        $params = stream_context_get_params($socket);
        $meta = stream_get_meta_data($socket);
        fclose($socket);
        $certificate = $params['options']['ssl']['peer_certificate'] ?? null;
        $parsed = $certificate instanceof \OpenSSLCertificate ? openssl_x509_parse($certificate) : false;
        $crypto = $meta['crypto'] ?? [];
        if (!is_array($parsed)) {
            return $result;
        }
        // Seconde poignée de main avec vérification de la chaîne et du nom.
        $verified = $this->connect($target, $host, true);
        if ($verified !== null) {
            fclose($verified);
        }
        $validTo = (int) ($parsed['validTo_time_t'] ?? 0);

        return [
            'status'   => 'ok',
            'host'     => $host,
            'trusted'  => $verified !== null,
            'issuer'   => SupplierPostureRules::issuer($parsed),
            'expires'  => $validTo > 0 ? gmdate('Y-m-d', $validTo) : null,
            'protocol' => is_array($crypto) ? (string) ($crypto['protocol'] ?? '') : '',
        ];
    }

    public function rdap(string $domain): array
    {
        $unavailable = ['status' => 'unavailable', 'expires' => null];
        if ($this->bootstrap === null) {
            $this->requests++;
            $error = null;
            $response = Http::request(self::RDAP_BOOTSTRAP, ['Accept' => 'application/json'], $error);
            $decoded = $error === null ? json_decode($response['body'], true) : null;
            $this->bootstrap = is_array($decoded) ? $decoded : [];
        }
        $base = SupplierPostureRules::rdapBaseUrl($this->bootstrap, $domain);
        if ($base === null) {
            return $unavailable;
        }
        $this->requests++;
        $error = null;
        $response = Http::request($base . 'domain/' . rawurlencode($domain), [
            // Type de média de RDAP (RFC 7480, section 4.2).
            'Accept' => 'application/rdap+json, application/json',
        ], $error);
        if ($response['status'] === 404) {
            return ['status' => 'not_found', 'expires' => null];
        }
        $decoded = $error === null ? json_decode($response['body'], true) : null;
        if (!is_array($decoded)) {
            return $unavailable;
        }
        $expires = SupplierPostureRules::rdapExpiration($decoded);

        return ['status' => $expires !== null ? 'ok' : 'unavailable', 'expires' => $expires];
    }

    /**
     * @return resource|null
     */
    private function connect(string $target, string $host, bool $verify)
    {
        $this->requests++;
        $context = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer'       => $verify,
            'verify_peer_name'  => $verify,
            'allow_self_signed' => false,
            'peer_name'         => $host,
            'SNI_enabled'       => true,
        ]]);
        $socket = @stream_socket_client(
            'ssl://' . $target . ':443',
            $errno,
            $error,
            self::TIMEOUT,
            STREAM_CLIENT_CONNECT,
            $context
        );

        return is_resource($socket) ? $socket : null;
    }
}
