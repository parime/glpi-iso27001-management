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

namespace GlpiPlugin\Grcmanager\Services\Network;

/**
 * Issue #832, lot 2 : protocole applicatif d'un flux (proposé d'après le port, modifiable), flux
 * chiffré ou non, et sites (lieux GLPI) de la source et de la destination. Sans dépendance à GLPI
 * (testé unitairement).
 *
 * Ports : numéros attribués par l'IANA (registre « Service Name and Transport Protocol Port Number
 * Registry », https://www.iana.org/assignments/service-names-port-numbers/). Chiffrement par défaut :
 * « yes » quand le protocole chiffre toujours (TLS ou SSH), « no » quand il ne chiffre jamais,
 * vide (inconnu, à préciser sur la fiche) quand le chiffrement est une option de la configuration
 * (STARTTLS, TLS facultatif des bases de données, chiffrement SMB 3). Rien n'est deviné : un flux
 * dont le chiffrement est inconnu n'est pas signalé.
 *
 * Les libellés sont traduits par l'appelant (\GlpiPlugin\Grcmanager\NetworkFlowDetail).
 */
final class NetworkFlowDetailRules
{
    /**
     * Protocoles applicatifs : port(s) IANA, chiffrement par défaut (yes, no, vide si optionnel),
     * protocole d'administration (accès à distance à un système ou à un équipement).
     *
     * @var array<string, array{name: string, ports: list<int>, encrypted: string, admin: bool}>
     */
    public const PROTOCOLS = [
        'https'       => ['name' => 'HTTPS', 'ports' => [443], 'encrypted' => 'yes', 'admin' => false],
        'http'        => ['name' => 'HTTP', 'ports' => [80, 8080], 'encrypted' => 'no', 'admin' => false],
        'ssh'         => ['name' => 'SSH / SFTP', 'ports' => [22], 'encrypted' => 'yes', 'admin' => true],
        'telnet'      => ['name' => 'Telnet', 'ports' => [23], 'encrypted' => 'no', 'admin' => true],
        'rdp'         => ['name' => 'RDP', 'ports' => [3389], 'encrypted' => 'yes', 'admin' => true],
        'vnc'         => ['name' => 'VNC', 'ports' => [5900], 'encrypted' => 'no', 'admin' => true],
        'winrm_http'  => ['name' => 'WinRM (HTTP)', 'ports' => [5985], 'encrypted' => 'no', 'admin' => true],
        'winrm_https' => ['name' => 'WinRM (HTTPS)', 'ports' => [5986], 'encrypted' => 'yes', 'admin' => true],
        'snmp'        => ['name' => 'SNMP v1 / v2c', 'ports' => [161, 162], 'encrypted' => 'no', 'admin' => true],
        'snmpv3'      => ['name' => 'SNMPv3', 'ports' => [], 'encrypted' => '', 'admin' => true],
        'smb'         => ['name' => 'SMB / CIFS', 'ports' => [445, 139], 'encrypted' => '', 'admin' => false],
        'ldap'        => ['name' => 'LDAP', 'ports' => [389], 'encrypted' => '', 'admin' => false],
        'ldaps'       => ['name' => 'LDAPS', 'ports' => [636], 'encrypted' => 'yes', 'admin' => false],
        'kerberos'    => ['name' => 'Kerberos', 'ports' => [88], 'encrypted' => 'yes', 'admin' => false],
        'smtp'        => ['name' => 'SMTP', 'ports' => [25], 'encrypted' => '', 'admin' => false],
        'smtps'       => ['name' => 'SMTPS', 'ports' => [465], 'encrypted' => 'yes', 'admin' => false],
        'submission'  => ['name' => 'SMTP submission', 'ports' => [587], 'encrypted' => '', 'admin' => false],
        'imap'        => ['name' => 'IMAP', 'ports' => [143], 'encrypted' => '', 'admin' => false],
        'imaps'       => ['name' => 'IMAPS', 'ports' => [993], 'encrypted' => 'yes', 'admin' => false],
        'pop3'        => ['name' => 'POP3', 'ports' => [110], 'encrypted' => '', 'admin' => false],
        'pop3s'       => ['name' => 'POP3S', 'ports' => [995], 'encrypted' => 'yes', 'admin' => false],
        'dns'         => ['name' => 'DNS', 'ports' => [53], 'encrypted' => 'no', 'admin' => false],
        'dot'         => ['name' => 'DNS over TLS', 'ports' => [853], 'encrypted' => 'yes', 'admin' => false],
        'ntp'         => ['name' => 'NTP', 'ports' => [123], 'encrypted' => 'no', 'admin' => false],
        'ftp'         => ['name' => 'FTP', 'ports' => [21], 'encrypted' => 'no', 'admin' => false],
        'ftps'        => ['name' => 'FTPS', 'ports' => [990], 'encrypted' => 'yes', 'admin' => false],
        'tftp'        => ['name' => 'TFTP', 'ports' => [69], 'encrypted' => 'no', 'admin' => false],
        'syslog'      => ['name' => 'Syslog', 'ports' => [514], 'encrypted' => 'no', 'admin' => false],
        'syslog_tls'  => ['name' => 'Syslog (TLS)', 'ports' => [6514], 'encrypted' => 'yes', 'admin' => false],
        'radius'      => ['name' => 'RADIUS', 'ports' => [1812, 1813], 'encrypted' => '', 'admin' => false],
        'mssql'       => ['name' => 'Microsoft SQL Server', 'ports' => [1433], 'encrypted' => '', 'admin' => false],
        'mysql'       => ['name' => 'MySQL / MariaDB', 'ports' => [3306], 'encrypted' => '', 'admin' => false],
        'postgresql'  => ['name' => 'PostgreSQL', 'ports' => [5432], 'encrypted' => '', 'admin' => false],
        'oracle'      => ['name' => 'Oracle', 'ports' => [1521], 'encrypted' => '', 'admin' => false],
        'nfs'         => ['name' => 'NFS', 'ports' => [2049], 'encrypted' => '', 'admin' => false],
        'iscsi'       => ['name' => 'iSCSI', 'ports' => [3260], 'encrypted' => 'no', 'admin' => false],
        'other'       => ['name' => '', 'ports' => [], 'encrypted' => '', 'admin' => false],
    ];

    public const ENCRYPTED_VALUES = ['yes', 'no'];

    public const CHECK_CLEARTEXT_INTERNET = 'cleartext_internet';
    public const CHECK_CLEARTEXT_ADMIN = 'cleartext_admin';

    public const CHECKS = [self::CHECK_CLEARTEXT_INTERNET, self::CHECK_CLEARTEXT_ADMIN];

    /**
     * Protocole proposé d'après les ports : celui de chaque port listé quand tous désignent le même
     * protocole ; vide pour « tous les ports », une plage ou des ports de protocoles différents.
     */
    public static function suggest(string $ports): string
    {
        if ($ports === '' || $ports === 'any') {
            return '';
        }
        $found = '';
        foreach (explode(',', $ports) as $part) {
            if (!ctype_digit($part)) {
                return '';
            }
            $protocol = self::protocolOfPort((int) $part);
            if ($protocol === '' || ($found !== '' && $found !== $protocol)) {
                return '';
            }
            $found = $protocol;
        }

        return $found;
    }

    private static function protocolOfPort(int $port): string
    {
        foreach (self::PROTOCOLS as $key => $protocol) {
            if (in_array($port, $protocol['ports'], true)) {
                return $key;
            }
        }

        return '';
    }

    /**
     * @param array<mixed> $input
     * @return array{app_protocol: string, is_encrypted: string, source_locations_id: int,
     *     destination_locations_id: int}
     */
    public static function normalize(array $input): array
    {
        $protocol = strtolower(trim((string) ($input['app_protocol'] ?? '')));
        $encrypted = strtolower(trim((string) ($input['is_encrypted'] ?? '')));

        return [
            'app_protocol'             => isset(self::PROTOCOLS[$protocol]) ? $protocol : '',
            'is_encrypted'             => in_array($encrypted, self::ENCRYPTED_VALUES, true) ? $encrypted : '',
            'source_locations_id'      => max(0, (int) ($input['source_locations_id'] ?? 0)),
            'destination_locations_id' => max(0, (int) ($input['destination_locations_id'] ?? 0)),
        ];
    }

    /**
     * Protocole retenu : celui saisi, sinon celui proposé d'après les ports.
     *
     * @param array<mixed> $detail
     */
    public static function effectiveProtocol(array $detail, string $ports): string
    {
        $detail = self::normalize($detail);

        return $detail['app_protocol'] !== '' ? $detail['app_protocol'] : self::suggest($ports);
    }

    /**
     * Chiffrement retenu : celui saisi, sinon celui du protocole ; vide si inconnu.
     *
     * @param array<mixed> $detail
     */
    public static function effectiveEncryption(array $detail, string $ports): string
    {
        $detail = self::normalize($detail);
        if ($detail['is_encrypted'] !== '') {
            return $detail['is_encrypted'];
        }

        return self::PROTOCOLS[self::effectiveProtocol($detail, $ports)]['encrypted'] ?? '';
    }

    /**
     * Contrôles d'un flux actif : protocole non chiffré publié sur Internet ; protocole
     * d'administration non chiffré (Telnet, VNC, WinRM en HTTP, SNMP v1/v2c...), ou tout protocole
     * non chiffré sur un flux d'administration.
     *
     * @param array<string, mixed> $detail
     * @return list<string>
     */
    public static function checks(string $flowType, string $ports, array $detail): array
    {
        if (self::effectiveEncryption($detail, $ports) !== 'no') {
            return [];
        }
        $checks = [];
        if ($flowType === 'internet_publication') {
            $checks[] = self::CHECK_CLEARTEXT_INTERNET;
        }
        $protocol = self::effectiveProtocol($detail, $ports);
        if ($flowType === 'admin_access' || (self::PROTOCOLS[$protocol]['admin'] ?? false)) {
            $checks[] = self::CHECK_CLEARTEXT_ADMIN;
        }

        return $checks;
    }

    /**
     * Protocole applicatif d'une colonne d'import : clé (« https ») ou nom (« SSH / SFTP »), sans
     * tenir compte de la casse ni de la ponctuation ; vide si inconnu.
     */
    public static function protocolFromText(string $text): string
    {
        $wanted = self::slug($text);
        if ($wanted === '') {
            return '';
        }
        foreach (self::PROTOCOLS as $key => $protocol) {
            $name = $protocol['name'] !== '' ? self::slug($protocol['name']) : '';
            if ($wanted === self::slug($key) || $wanted === $name) {
                return $key;
            }
        }

        return '';
    }

    /** Chiffrement d'une colonne d'import : « yes », « no », ou vide si absent ou illisible. */
    public static function encryptionFromText(string $text): string
    {
        return match (self::slug($text)) {
            'yes', 'oui', 'y', 'o', '1', 'true', 'vrai', 'chiffre', 'encrypted' => 'yes',
            'no', 'non', 'n', '0', 'false', 'faux', 'clair', 'en_clair', 'not_encrypted', 'non_chiffre' => 'no',
            default => '',
        };
    }

    private static function slug(string $text): string
    {
        $text = strtr(strtolower(trim($text)), ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'É' => 'e']);

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $text), '_');
    }

    /**
     * Aucun des deux contrôles n'est bloquant : un port 80 publié ne sert souvent qu'à rediriger vers
     * HTTPS, et l'administration exposée sur Internet est déjà un écart bloquant de la matrice
     * (NetworkFlowRules::CHECK_ADMIN_EXPOSED).
     */
    public static function isBlocking(string $check): bool
    {
        return false;
    }

    /** Flux entre deux sites : les deux lieux sont connus et différents. */
    public static function isInterSite(int $sourceLocation, int $destinationLocation): bool
    {
        return $sourceLocation > 0 && $destinationLocation > 0 && $sourceLocation !== $destinationLocation;
    }
}
