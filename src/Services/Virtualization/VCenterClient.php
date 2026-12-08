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
 * Issue #840 : client en LECTURE SEULE de l'API REST de vCenter (vSphere Automation API, 7.0 U2 et
 * suivantes, préfixe /api).
 *
 * Documentation officielle suivie (vSphere Automation API 8.0.3, aucun champ supposé) :
 * - POST /api/session (création de session, authentification Basic, 201 + jeton en chaîne JSON,
 *   en-tête « vmware-api-session-id » ensuite) et DELETE /api/session (fermeture, 204) :
 *   https://developer.broadcom.com/xapis/vsphere-automation-api/8.0.3/cis/api/session/post/
 * - GET /api/vcenter/cluster (Cluster.Summary : cluster, name, ha_enabled, drs_enabled) :
 *   https://developer.broadcom.com/xapis/vsphere-automation-api/8.0.3/vcenter/api/vcenter/cluster/get/
 * - GET /api/vcenter/host?clusters= (Host.Summary : host, name, connection_state, power_state) :
 *   https://developer.broadcom.com/xapis/vsphere-automation-api/8.0.3/vcenter/api/vcenter/host/get/
 * - GET /api/vcenter/vm?hosts= (VM.Summary : vm, name, power_state, cpu_count, memory_size_MiB) :
 *   https://developer.broadcom.com/xapis/vsphere-automation-api/8.0.3/vcenter/api/vcenter/vm/get/
 * - GET /api/vcenter/vm/{vm} (VM.Info : guest_OS, name, identity.bios_uuid, power_state) :
 *   https://developer.broadcom.com/xapis/vsphere-automation-api/8.0.3/vcenter/api/vcenter/vm/vm/get/
 * - GET /api/vcenter/vm/{vm}/guest/identity (host_name, ip_address, full_name ; 503 si VMware
 *   Tools ne tourne pas) :
 *   https://developer.broadcom.com/xapis/vsphere-automation-api/8.0.3/vcenter/api/vcenter/vm/vm/guest/identity/get/
 *
 * Les instantanés des VM ne sont pas exposés par cette API REST (aucune opération de liste dans
 * l'index de la vSphere Automation API 8.0.3) : ils restent « non disponibles » pour vCenter.
 *
 * Seules requêtes possibles (liste fermée) : des GET, plus l'ouverture et la fermeture de la
 * session de lecture. Mot de passe jamais dans l'adresse, un message d'erreur ni un journal ; un
 * compte vCenter au rôle « Lecture seule » suffit. Appels par Http::send() ; transport injectable.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, bool): HttpResult
 */
final class VCenterClient
{
    public const ERROR_CONFIG = ProxmoxClient::ERROR_CONFIG;
    public const ERROR_REFUSED = ProxmoxClient::ERROR_REFUSED;
    public const ERROR_UNAUTHORIZED = ProxmoxClient::ERROR_UNAUTHORIZED;
    public const ERROR_FORBIDDEN = ProxmoxClient::ERROR_FORBIDDEN;
    public const ERROR_UNREACHABLE = ProxmoxClient::ERROR_UNREACHABLE;
    public const ERROR_INTERNAL = ProxmoxClient::ERROR_INTERNAL;
    public const ERROR_INVALID = ProxmoxClient::ERROR_INVALID;
    public const ERROR_STATUS = ProxmoxClient::ERROR_STATUS;

    /** VM lues au plus (deux appels par VM : détail et identité du système invité). */
    public const MAX_VMS = 1500;

    public const TIMEOUT = 30;

    private const ID = '[A-Za-z0-9:_.\-]+';

    /** @var Transport */
    private Closure $transport;

    private string $session = '';

    /**
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     */
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $user,
        #[\SensitiveParameter] private readonly string $password,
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

    /** Requête autorisée : GET d'une lecture, ou ouverture et fermeture de la session. */
    public static function isAllowed(string $method, string $path): bool
    {
        if ($path === '/api/session') {
            return in_array($method, ['POST', 'DELETE'], true);
        }
        if ($method !== 'GET') {
            return false;
        }

        return preg_match(
            '#^/api/vcenter/(cluster|host|vm|vm/' . self::ID . '|vm/' . self::ID . '/guest/identity)$#',
            $path
        ) === 1;
    }

    /**
     * @param array<string, string> $query
     * @return array{status: int, data: mixed, error: string}
     */
    private function request(string $method, string $path, array $query = []): array
    {
        if (!self::isAllowed($method, $path)) {
            return ['status' => 0, 'data' => null, 'error' => self::ERROR_REFUSED];
        }
        $headers = ['Accept' => 'application/json'];
        if ($path === '/api/session' && $method === 'POST') {
            $headers['Authorization'] = 'Basic ' . base64_encode($this->user . ':' . $this->password);
        } else {
            $headers['vmware-api-session-id'] = $this->session;
        }
        $url = $this->baseUrl . $path . ($query !== [] ? '?' . http_build_query($query) : '');
        $result = ($this->transport)($method, $url, $headers, $this->verifyTls);
        $status = (int) $result['status'];
        if ($status === 0) {
            $transportError = (string) ($result['error'] ?? '');

            return ['status' => 0, 'data' => null, 'error' => str_starts_with($transportError, Http::ERROR_INTERNAL)
                || str_starts_with($transportError, Http::ERROR_GLPI_CONTEXT)
                ? self::ERROR_INTERNAL : self::ERROR_UNREACHABLE];
        }
        $error = match (true) {
            $status === 401                  => self::ERROR_UNAUTHORIZED,
            $status === 403                  => self::ERROR_FORBIDDEN,
            $status < 200 || $status >= 300  => self::ERROR_STATUS,
            default                          => '',
        };
        if ($error !== '') {
            return ['status' => $status, 'data' => null, 'error' => $error];
        }
        if ($status === 204 || trim($result['body']) === '') {
            return ['status' => $status, 'data' => null, 'error' => ''];
        }
        $data = json_decode($result['body'], true);
        if ($data === null) {
            return ['status' => $status, 'data' => null, 'error' => self::ERROR_INVALID];
        }

        return ['status' => $status, 'data' => $data, 'error' => ''];
    }

    /** Ouvre la session de lecture ; code d'erreur ou chaîne vide. */
    private function login(): string
    {
        if ($this->baseUrl === '' || $this->user === '' || $this->password === '') {
            return self::ERROR_CONFIG;
        }
        $answer = $this->request('POST', '/api/session');
        if ($answer['error'] !== '') {
            return $answer['error'];
        }
        if (!is_string($answer['data']) || $answer['data'] === '') {
            return self::ERROR_INVALID;
        }
        $this->session = $answer['data'];

        return '';
    }

    /** Ferme la session de lecture (sans effet sur l'inventaire de vCenter). */
    private function logout(): void
    {
        if ($this->session !== '') {
            $this->request('DELETE', '/api/session');
            $this->session = '';
        }
    }

    /**
     * Essai de la connexion : session, liste des clusters, fermeture. Rien n'est enregistré.
     *
     * @return array{error: string}
     */
    public function test(): array
    {
        $error = $this->login();
        if ($error !== '') {
            return ['error' => $error];
        }
        $clusters = $this->request('GET', '/api/vcenter/cluster');
        $this->logout();

        return ['error' => $clusters['error']];
    }

    /**
     * Lecture complète : clusters (haute disponibilité), hôtes, VM et leur hôte, système invité,
     * identifiant SMBIOS (bios_uuid), nom et adresse vus par VMware Tools.
     *
     * @return array{version: string, hosts: list<array<string, mixed>>, vms: list<array<string, mixed>>,
     *     truncated: bool, complete: bool, error: string}
     */
    public function fetch(): array
    {
        $out = ['version' => '', 'hosts' => [], 'vms' => [], 'truncated' => false, 'complete' => false, 'error' => ''];
        $error = $this->login();
        if ($error !== '') {
            return ['error' => $error] + $out;
        }
        try {
            return $this->read($out);
        } finally {
            $this->logout();
        }
    }

    /**
     * @param array{version: string, hosts: list<array<string, mixed>>, vms: list<array<string, mixed>>,
     *     truncated: bool, complete: bool, error: string} $out
     * @return array{version: string, hosts: list<array<string, mixed>>, vms: list<array<string, mixed>>,
     *     truncated: bool, complete: bool, error: string}
     */
    private function read(array $out): array
    {
        $clusters = $this->request('GET', '/api/vcenter/cluster');
        if ($clusters['error'] !== '' || !is_array($clusters['data'])) {
            return ['error' => $clusters['error'] !== '' ? $clusters['error'] : self::ERROR_INVALID] + $out;
        }
        $hosts = $this->request('GET', '/api/vcenter/host');
        if ($hosts['error'] !== '' || !is_array($hosts['data'])) {
            return ['error' => $hosts['error'] !== '' ? $hosts['error'] : self::ERROR_INVALID] + $out;
        }
        // Cluster de chaque hôte : hôtes filtrés par cluster.
        $hostCluster = [];
        foreach ($clusters['data'] as $cluster) {
            if (!is_array($cluster) || (string) ($cluster['cluster'] ?? '') === '') {
                continue;
            }
            $members = $this->request('GET', '/api/vcenter/host', ['clusters' => (string) $cluster['cluster']]);
            if ($members['error'] !== '') {
                return ['error' => $members['error']] + $out;
            }
            foreach (is_array($members['data']) ? $members['data'] : [] as $member) {
                if (is_array($member) && (string) ($member['host'] ?? '') !== '') {
                    $hostCluster[(string) $member['host']] = [
                        'name' => (string) ($cluster['name'] ?? ''),
                        'ha'   => isset($cluster['ha_enabled']) ? (bool) $cluster['ha_enabled'] : null,
                    ];
                }
            }
        }
        $hostNames = [];
        foreach ($hosts['data'] as $host) {
            $id = is_array($host) ? (string) ($host['host'] ?? '') : '';
            if ($id === '') {
                continue;
            }
            $hostNames[$id] = (string) ($host['name'] ?? $id);
            $out['hosts'][] = [
                'key'        => $id,
                'name'       => $hostNames[$id],
                'cluster'    => $hostCluster[$id]['name'] ?? '',
                'state'      => strtolower((string) ($host['connection_state'] ?? '')),
                'ha_enabled' => $hostCluster[$id]['ha'] ?? null,
            ];
        }

        // VM de chaque hôte (filtre « hosts »).
        foreach (array_keys($hostNames) as $hostId) {
            $vms = $this->request('GET', '/api/vcenter/vm', ['hosts' => $hostId]);
            if ($vms['error'] !== '') {
                return ['error' => $vms['error']] + $out;
            }
            foreach (is_array($vms['data']) ? $vms['data'] : [] as $summary) {
                $id = is_array($summary) ? (string) ($summary['vm'] ?? '') : '';
                if ($id === '') {
                    continue;
                }
                if (count($out['vms']) >= self::MAX_VMS) {
                    $out['truncated'] = true;
                    break 2;
                }
                $vm = $this->vm($id, $summary, $hostNames[$hostId], $hostCluster[$hostId] ?? null);
                if ($vm['error'] !== '') {
                    return ['error' => $vm['error']] + $out;
                }
                unset($vm['error']);
                $out['vms'][] = $vm;
            }
        }

        return ['complete' => true] + $out;
    }

    /**
     * Détail et identité du système invité d'une VM.
     *
     * @param array<string, mixed> $summary
     * @param array{name: string, ha: ?bool}|null $cluster
     * @return array<string, mixed>
     */
    private function vm(string $id, array $summary, string $host, ?array $cluster): array
    {
        $info = $this->request('GET', '/api/vcenter/vm/' . $id);
        if ($info['error'] !== '') {
            return ['error' => $info['error']];
        }
        $detail = is_array($info['data']) ? $info['data'] : [];
        $identity = is_array($detail['identity'] ?? null) ? $detail['identity'] : [];
        $power = Rules::powerState((string) ($summary['power_state'] ?? ($detail['power_state'] ?? '')));
        $os = (string) ($detail['guest_OS'] ?? '');
        $hostname = '';
        $ips = [];
        if ($power === 'running') {
            // 503 : VMware Tools ne tourne pas ou n'a rien fourni ; 404 : VM disparue. Non bloquant.
            $guest = $this->request('GET', '/api/vcenter/vm/' . $id . '/guest/identity');
            if ($guest['error'] === '' && is_array($guest['data'])) {
                $hostname = (string) ($guest['data']['host_name'] ?? '');
                if ((string) ($guest['data']['ip_address'] ?? '') !== '') {
                    $ips[] = (string) $guest['data']['ip_address'];
                }
                $full = $guest['data']['full_name'] ?? null;
                if (is_array($full) && (string) ($full['default_message'] ?? '') !== '') {
                    $os = (string) $full['default_message'];
                }
            } elseif (in_array($guest['error'], [self::ERROR_UNAUTHORIZED, self::ERROR_UNREACHABLE], true)) {
                return ['error' => $guest['error']];
            }
        }
        $name = (string) ($summary['name'] ?? ($detail['name'] ?? ''));
        $clusterName = $cluster['name'] ?? '';

        return [
            'key'             => $id,
            'name'            => $name !== '' ? $name : $id,
            'type'            => 'vmware',
            'host'            => $host,
            'cluster'         => $clusterName,
            'power'           => $power,
            'os'              => $os,
            'uuid'            => Rules::normalizeUuid((string) ($identity['bios_uuid'] ?? '')),
            'hostname'        => $hostname,
            'ips'             => $ips,
            'is_template'     => false,
            'ha'              => Rules::vcenterHa($clusterName, $cluster['ha'] ?? null),
            'ha_state'        => '',
            // Instantanés non exposés par l'API REST de vCenter.
            'snapshot_count'  => null,
            'snapshot_oldest' => null,
            'error'           => '',
        ];
    }
}
