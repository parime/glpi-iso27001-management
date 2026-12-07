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

namespace GlpiPlugin\Grcmanager\Services\Virtualization;

use Closure;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationRules as Rules;

/**
 * Issue #840 : client en LECTURE SEULE de l'API REST de Proxmox VE.
 *
 * Documentation officielle suivie (aucun champ supposé) :
 * - API viewer : https://pve.proxmox.com/pve-docs/api-viewer/ (schéma apidoc.js) ;
 * - jetons d'API, en-tête « Authorization: PVEAPIToken=USER@REALM!TOKENID=UUID » et réponses
 *   enveloppées dans « data » : https://pve.proxmox.com/wiki/Proxmox_VE_API ;
 * - propriété « smbios1 » d'une VM : https://pve.proxmox.com/pve-docs/qm.conf.5.html ;
 * - rôle en lecture seule PVEAuditor : https://pve.proxmox.com/wiki/User_Management.
 *
 * Appels, tous en GET (liste fermée READ_PATHS, rien d'autre ne peut partir) :
 * - /version (release) ;
 * - /cluster/status (nom du cluster, entrée de type « cluster ») ;
 * - /cluster/resources?type=node (node, status) et ?type=vm (id, vmid, name, node, status, type,
 *   template, hastate) ;
 * - /nodes/{node}/qemu|lxc/{vmid}/config (ostype, smbios1, hostname) ;
 * - /nodes/{node}/qemu|lxc/{vmid}/snapshot (name, snaptime ; « current » désigne l'état courant).
 *
 * Jeton jamais dans l'adresse, un message d'erreur ni un journal. Appels par Http::send() (proxy de
 * GLPI, délai, redirections refusées, adresses internes seulement si l'administrateur les a
 * autorisées) ; certificat auto-signé accepté seulement si l'administrateur a décoché la
 * vérification pour ce serveur. Transport injectable pour les tests.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, bool): HttpResult
 */
final class ProxmoxClient
{
    public const ERROR_CONFIG = 'not_configured';
    public const ERROR_REFUSED = 'path_refused';
    public const ERROR_UNAUTHORIZED = 'unauthorized';
    public const ERROR_FORBIDDEN = 'forbidden';
    public const ERROR_UNREACHABLE = 'unreachable';
    public const ERROR_INTERNAL = 'internal_address';
    public const ERROR_INVALID = 'invalid_response';
    public const ERROR_STATUS = 'http_error';

    /** VM lues au plus (deux appels par VM : configuration et instantanés). */
    public const MAX_VMS = 1500;

    public const TIMEOUT = 30;

    /** Seuls chemins appelés (expressions sur le chemin sans /api2/json ni paramètres). */
    private const READ_PATHS = [
        '#^/version$#',
        '#^/cluster/status$#',
        '#^/cluster/resources$#',
        // Nom de nœud au format « pve-node » de l'API (lettres, chiffres, tirets internes) : ni « .. » ni « / ».
        '#^/nodes/[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?/(qemu|lxc)/\d+/(config|snapshot)$#',
    ];

    /** @var Transport */
    private Closure $transport;

    /**
     * @param string $baseUrl adresse du serveur, déjà normalisée (VirtualizationRules::normalizeBaseUrl())
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     */
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $tokenId,
        #[\SensitiveParameter] private readonly string $secret,
        private readonly bool $verifyTls = true,
        ?Closure $transport = null
    ) {
        $this->transport = $transport ?? static function (
            string $method,
            string $url,
            array $headers,
            bool $verifyTls
        ): array {
            $error = null;
            $response = Http::send($method, $url, $headers, $error, self::TIMEOUT, null, $verifyTls);

            return $response + ['error' => (string) $error];
        };
    }

    public static function isReadPath(string $path): bool
    {
        foreach (self::READ_PATHS as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Un appel GET ; renvoie le contenu de « data ».
     *
     * @param array<string, string> $query
     * @return array{data: mixed, error: string}
     */
    public function get(string $path, array $query = []): array
    {
        if (!self::isReadPath($path)) {
            return ['data' => null, 'error' => self::ERROR_REFUSED];
        }
        if ($this->baseUrl === '' || $this->tokenId === '' || $this->secret === '') {
            return ['data' => null, 'error' => self::ERROR_CONFIG];
        }
        $url = $this->baseUrl . '/api2/json' . $path . ($query !== [] ? '?' . http_build_query($query) : '');
        $result = ($this->transport)('GET', $url, [
            'Accept'        => 'application/json',
            'Authorization' => 'PVEAPIToken=' . $this->tokenId . '=' . $this->secret,
        ], $this->verifyTls);
        $status = (int) $result['status'];
        if ($status === 0) {
            $transportError = (string) ($result['error'] ?? '');

            return ['data' => null, 'error' => str_starts_with($transportError, Http::ERROR_INTERNAL)
                || str_starts_with($transportError, Http::ERROR_GLPI_CONTEXT)
                ? self::ERROR_INTERNAL : self::ERROR_UNREACHABLE];
        }
        if ($status === 401) {
            return ['data' => null, 'error' => self::ERROR_UNAUTHORIZED];
        }
        if ($status === 403) {
            return ['data' => null, 'error' => self::ERROR_FORBIDDEN];
        }
        if ($status < 200 || $status >= 300) {
            return ['data' => null, 'error' => self::ERROR_STATUS];
        }
        $decoded = json_decode($result['body'], true);
        if (!is_array($decoded) || !array_key_exists('data', $decoded)) {
            return ['data' => null, 'error' => self::ERROR_INVALID];
        }

        return ['data' => $decoded['data'], 'error' => ''];
    }

    /**
     * Essai de la connexion (« Tester la connexion ») : version, puis liste des nœuds pour éprouver
     * le jeton. Rien n'est enregistré.
     *
     * @return array{version: string, error: string}
     */
    public function test(): array
    {
        $version = $this->get('/version');
        if ($version['error'] !== '') {
            return ['version' => '', 'error' => $version['error']];
        }
        $release = is_array($version['data']) ? (string) ($version['data']['release'] ?? '') : '';
        $nodes = $this->get('/cluster/resources', ['type' => 'node']);

        return ['version' => $release, 'error' => $nodes['error']];
    }

    /**
     * Lecture complète : hôtes (nœuds) et VM (qemu et lxc), avec système invité, identifiant SMBIOS,
     * haute disponibilité et instantanés. complete = false en cas d'erreur : rien n'est alors
     * remplacé par l'appelant.
     *
     * @return array{version: string, hosts: list<array<string, mixed>>, vms: list<array<string, mixed>>,
     *     truncated: bool, complete: bool, error: string}
     */
    public function fetch(): array
    {
        $out = ['version' => '', 'hosts' => [], 'vms' => [], 'truncated' => false, 'complete' => false, 'error' => ''];
        $version = $this->get('/version');
        if ($version['error'] !== '') {
            return ['error' => $version['error']] + $out;
        }
        $out['version'] = is_array($version['data']) ? (string) ($version['data']['release'] ?? '') : '';

        // Nom du cluster (Sys.Audit) : un nœud seul n'a pas d'entrée « cluster », un refus n'arrête rien.
        $cluster = '';
        $status = $this->get('/cluster/status');
        if ($status['error'] === '' && is_array($status['data'])) {
            foreach ($status['data'] as $entry) {
                if (is_array($entry) && ($entry['type'] ?? '') === 'cluster') {
                    $cluster = (string) ($entry['name'] ?? '');
                }
            }
        }

        $nodes = $this->get('/cluster/resources', ['type' => 'node']);
        if ($nodes['error'] !== '' || !is_array($nodes['data'])) {
            return ['error' => $nodes['error'] !== '' ? $nodes['error'] : self::ERROR_INVALID] + $out;
        }
        foreach ($nodes['data'] as $node) {
            if (!is_array($node) || ($node['type'] ?? '') !== 'node' || (string) ($node['node'] ?? '') === '') {
                continue;
            }
            $out['hosts'][] = [
                'key'        => (string) $node['node'],
                'name'       => (string) $node['node'],
                'cluster'    => $cluster,
                'state'      => (string) ($node['status'] ?? ''),
                'ha_enabled' => null,
            ];
        }

        $resources = $this->get('/cluster/resources', ['type' => 'vm']);
        if ($resources['error'] !== '' || !is_array($resources['data'])) {
            return ['error' => $resources['error'] !== '' ? $resources['error'] : self::ERROR_INVALID] + $out;
        }
        foreach ($resources['data'] as $resource) {
            if (!is_array($resource)) {
                continue;
            }
            $type = (string) ($resource['type'] ?? '');
            $node = (string) ($resource['node'] ?? '');
            $vmid = (int) ($resource['vmid'] ?? 0);
            if (!in_array($type, ['qemu', 'lxc'], true) || $node === '' || $vmid <= 0) {
                continue;
            }
            if (count($out['vms']) >= self::MAX_VMS) {
                $out['truncated'] = true;
                break;
            }
            $vm = $this->vm($type, $node, $vmid, $resource, $cluster);
            if ($vm['error'] !== '') {
                return ['error' => $vm['error']] + $out;
            }
            unset($vm['error']);
            $out['vms'][] = $vm;
        }

        return ['complete' => true] + $out;
    }

    /**
     * Configuration et instantanés d'une VM.
     *
     * @param array<string, mixed> $resource
     * @return array<string, mixed>
     */
    private function vm(string $type, string $node, int $vmid, array $resource, string $cluster): array
    {
        $base = '/nodes/' . $node . '/' . $type . '/' . $vmid;
        $config = $this->get($base . '/config');
        if ($config['error'] !== '') {
            return ['error' => $config['error']];
        }
        $conf = is_array($config['data']) ? $config['data'] : [];
        $snapshots = $this->get($base . '/snapshot');
        if ($snapshots['error'] !== '') {
            return ['error' => $snapshots['error']];
        }
        $count = 0;
        $oldest = null;
        foreach (is_array($snapshots['data']) ? $snapshots['data'] : [] as $snapshot) {
            // « current » désigne l'état courant de la VM, pas un instantané.
            if (!is_array($snapshot) || (string) ($snapshot['name'] ?? '') === 'current') {
                continue;
            }
            $count++;
            $time = (int) ($snapshot['snaptime'] ?? 0);
            if ($time > 0) {
                $oldest = $oldest === null ? $time : min($oldest, $time);
            }
        }
        $name = (string) ($resource['name'] ?? '');

        return [
            'key'             => $type . '/' . $vmid,
            'name'            => $name !== '' ? $name : (string) $vmid,
            'type'            => $type,
            'host'            => $node,
            'cluster'         => $cluster,
            'power'           => Rules::powerState((string) ($resource['status'] ?? '')),
            'os'              => Rules::proxmoxOsLabel((string) ($conf['ostype'] ?? '')),
            'uuid'            => Rules::smbiosUuid((string) ($conf['smbios1'] ?? '')),
            'hostname'        => (string) ($conf['hostname'] ?? ''),
            'ips'             => [],
            'is_template'     => !empty($resource['template']),
            'ha'              => Rules::proxmoxHa((string) ($resource['hastate'] ?? '')),
            'ha_state'        => (string) ($resource['hastate'] ?? ''),
            'snapshot_count'  => $count,
            'snapshot_oldest' => $oldest,
            'error'           => '',
        ];
    }
}
