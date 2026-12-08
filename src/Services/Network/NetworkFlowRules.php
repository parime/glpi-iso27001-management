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
 * Issue #144 : règles de la matrice des flux, sans dépendance à GLPI (testées unitairement).
 * Normalisation des saisies (type, protocole, ports) et contrôles automatiques : flux sans
 * justification ou sans propriétaire, flux expiré ou proche de sa date de fin, service
 * d'administration publié sur Internet.
 *
 * Les libellés sont traduits par l'appelant (\GlpiPlugin\Grcmanager\NetworkFlow) : ce service ne porte
 * que les clés.
 */
final class NetworkFlowRules
{
    public const TYPES = [
        'internal',
        'internet_publication',
        'internet_outbound',
        'site_tunnel',
        'partner_tunnel',
        'admin_access',
        'backup',
        // Issue #832 : VPN d'accès à distance (nomades, télétravail).
        'remote_access',
        'other',
    ];
    public const DEFAULT_TYPE = 'internal';

    // Issue #832 : protocoles de VPN (GRE, ESP, WireGuard, OpenVPN, SSL VPN) en plus d'IPsec.
    public const PROTOCOLS = ['tcp', 'udp', 'tcp_udp', 'icmp', 'ipsec', 'esp', 'gre', 'wireguard', 'openvpn', 'sslvpn',
        'any'];
    public const DEFAULT_PROTOCOL = 'tcp';

    /** Jours avant la date de fin pendant lesquels un flux est signalé « bientôt expiré ». */
    public const EXPIRY_WARNING_DAYS = 30;

    /**
     * Ports de services d'administration ou de partage qu'on ne publie pas sur Internet :
     * SSH, Telnet, SMB, RDP, VNC, IPMI, WinRM, bases de données courantes.
     */
    public const ADMIN_PORTS = [22, 23, 135, 139, 445, 623, 1433, 1521, 3306, 3389, 5432, 5900, 5985, 5986];

    public const CHECK_NO_JUSTIFICATION = 'no_justification';
    public const CHECK_NO_OWNER = 'no_owner';
    public const CHECK_EXPIRED = 'expired';
    public const CHECK_EXPIRING = 'expiring';
    public const CHECK_ADMIN_EXPOSED = 'admin_exposed';
    public const CHECK_ANY_PORT_INTERNET = 'any_port_internet';
    public const CHECK_PARTNER_OVERLAP = 'partner_overlap';
    public const CHECK_ANY_PORT_INTERNAL = 'any_port_internal';
    public const CHECK_ADMIN_ZONE_OPEN = 'admin_zone_open';
    public const CHECK_TEMPORARY = 'temporary';
    public const CHECK_ANY_PORT_OUTBOUND = 'any_port_outbound';

    /**
     * Zones d'administration reconnues à leur nom (mot entier, « _ » et « - » comptent comme
     * séparateurs) : réseau de gestion, bastion, cartes de gestion à distance, hyperviseurs.
     * « ADMINISTRATIF » (postes du service administratif) n'en fait pas partie.
     */
    public const ADMIN_ZONE_PATTERN = '/(?<![a-z0-9])(mgmt|management|admin|administration|bastion|ilo|idrac'
        . '|ipmi|bmc|oob|hyperviseur|hypervisor|pve|proxmox|esxi|vcenter|vcsa)(?![a-z0-9])/i';

    /** Règle provisoire d'après son nom ou son commentaire. */
    public const TEMPORARY_PATTERN = '/(?<![a-z0-9])(tmp|temp|temporaire|provisoire|debug|install|installation)'
        . '(?![a-z0-9])/i';

    public static function normalizeType(mixed $value): string
    {
        $value = strtolower(trim((string) $value));
        return in_array($value, self::TYPES, true) ? $value : self::DEFAULT_TYPE;
    }

    public static function normalizeProtocol(mixed $value): string
    {
        return self::knownProtocol((string) $value) ?? self::DEFAULT_PROTOCOL;
    }

    /** Protocole reconnu (alias compris), ou null s'il est inconnu. */
    public static function knownProtocol(string $value): ?string
    {
        $value = strtolower(str_replace(['/', ' ', '+'], '_', trim($value)));
        $aliases = ['tcp_udp' => 'tcp_udp', 'udp_tcp' => 'tcp_udp', 'both' => 'tcp_udp', '*' => 'any', 'all' => 'any',
            'ip' => 'any', 'ike' => 'ipsec', 'ssl_vpn' => 'sslvpn', 'ssl-vpn' => 'sslvpn', 'wg' => 'wireguard'];
        $value = $aliases[$value] ?? $value;

        return in_array($value, self::PROTOCOLS, true) ? $value : null;
    }

    /**
     * Issue #909 : champs qu'une autre page (bouton « Proposer le flux » de l'inventaire Docker)
     * peut proposer dans l'adresse d'un nouveau flux. Liste fermée : tout autre paramètre est ignoré.
     */
    public const PREFILL_FIELDS = [
        'flow_type',
        'name',
        'source_label',
        'destination_itemtype',
        'destination_items_id',
        'destination_label',
        'protocol',
        'ports',
    ];

    /** Longueur des colonnes texte (VARCHAR 255) pré-remplies. */
    public const PREFILL_TEXT_LENGTH = 255;

    /**
     * Issue #909 : valeurs proposées dans l'adresse, validées comme à l'enregistrement. Seuls les
     * champs de PREFILL_FIELDS sont lus ; un type ou un protocole inconnu, des ports invalides ou un
     * texte vide sont écartés (le champ garde sa valeur par défaut). Le type d'actif de destination
     * est seulement contrôlé dans sa forme : l'appelant vérifie qu'il est proposé et que l'actif est
     * visible. Les textes ne sont pas échappés ici : le gabarit Twig les échappe à l'affichage.
     *
     * @param array<mixed> $query
     * @return array<string, string|int>
     */
    public static function prefill(array $query): array
    {
        $values = [];
        foreach (['name', 'source_label', 'destination_label'] as $field) {
            $text = self::prefillText($query[$field] ?? null);
            if ($text !== '') {
                $values[$field] = $text;
            }
        }
        $type = $query['flow_type'] ?? null;
        if (is_string($type) && in_array(strtolower(trim($type)), self::TYPES, true)) {
            $values['flow_type'] = strtolower(trim($type));
        }
        $protocol = $query['protocol'] ?? null;
        if (is_string($protocol)) {
            $known = self::knownProtocol($protocol);
            if ($known !== null) {
                $values['protocol'] = $known;
            }
        }
        $ports = $query['ports'] ?? null;
        if (is_string($ports) || is_int($ports)) {
            $normalized = self::normalizePorts($ports);
            if ($normalized !== null && $normalized !== 'any') {
                $values['ports'] = $normalized;
            }
        }
        $itemtype = $query['destination_itemtype'] ?? null;
        $itemsId = $query['destination_items_id'] ?? null;
        if (
            is_string($itemtype) && preg_match('/^[A-Za-z][A-Za-z0-9_\\\\]{0,254}$/', $itemtype) === 1
            && (is_string($itemsId) || is_int($itemsId)) && preg_match('/^[1-9]\d{0,9}$/', (string) $itemsId) === 1
        ) {
            $values['destination_itemtype'] = $itemtype;
            $values['destination_items_id'] = (int) $itemsId;
        }

        return $values;
    }

    /** Texte d'une ligne : caractères de contrôle retirés, espaces resserrés, longueur de la colonne. */
    private static function prefillText(mixed $value): string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            return '';
        }
        $value = trim((string) preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $value));

        return mb_substr($value, 0, self::PREFILL_TEXT_LENGTH);
    }

    /**
     * Ports saisis (« 443 », « 80, 443 », « 8000-8100 », « any ») ramenés à une forme canonique
     * « 80,443,8000-8100 », ou null si la saisie est invalide. Vide ou « any » : tous les ports.
     */
    public static function normalizePorts(mixed $value): ?string
    {
        $value = strtolower(trim((string) $value));
        if ($value === '' || in_array($value, ['any', '*', 'all', 'tous'], true)) {
            return 'any';
        }
        $parts = [];
        foreach (preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (preg_match('/^(\d{1,5})(?:-(\d{1,5}))?$/', $part, $m) !== 1) {
                return null;
            }
            $from = (int) $m[1];
            $to = isset($m[2]) ? (int) $m[2] : $from;
            if ($from < 1 || $to > 65535 || $to < $from) {
                return null;
            }
            $parts[] = $from === $to ? (string) $from : $from . '-' . $to;
        }
        $parts = array_values(array_unique($parts));
        return $parts === [] ? 'any' : implode(',', $parts);
    }

    /**
     * Le port fait-il partie de la liste canonique (« any » couvre tout) ?
     */
    public static function portsInclude(string $ports, int $port): bool
    {
        if ($ports === 'any') {
            return true;
        }
        foreach (explode(',', $ports) as $part) {
            [$from, $to] = array_map('intval', array_pad(explode('-', $part), 2, $part));
            if ($port >= $from && $port <= $to) {
                return true;
            }
        }
        return false;
    }

    /**
     * Contrôles automatiques d'un flux actif.
     *
     * @param array{flow_type?: mixed, ports?: mixed, justification?: mixed, users_id?: mixed,
     *     date_end?: mixed, is_active?: mixed, source_label?: mixed, destination_label?: mixed, name?: mixed,
     *     comment?: mixed} $flow
     * @param list<string> $internalNetworks réseaux internes (« 10.0.0.0/16 »), voir partnerOverlaps()
     * @return list<string> clés CHECK_*
     */
    public static function checks(array $flow, string $today, array $internalNetworks = []): array
    {
        if (isset($flow['is_active']) && (int) $flow['is_active'] === 0) {
            return [];
        }
        $checks = [];
        if (trim(strip_tags((string) ($flow['justification'] ?? ''))) === '') {
            $checks[] = self::CHECK_NO_JUSTIFICATION;
        }
        if ((int) ($flow['users_id'] ?? 0) <= 0) {
            $checks[] = self::CHECK_NO_OWNER;
        }
        $end = substr((string) ($flow['date_end'] ?? ''), 0, 10);
        if ($end !== '' && $end !== '0000-00-00') {
            if ($end < $today) {
                $checks[] = self::CHECK_EXPIRED;
            } elseif ($end <= date('Y-m-d', (int) strtotime($today . ' +' . self::EXPIRY_WARNING_DAYS . ' days'))) {
                $checks[] = self::CHECK_EXPIRING;
            }
        }
        if (self::normalizeType($flow['flow_type'] ?? '') === 'internet_publication') {
            $ports = self::normalizePorts($flow['ports'] ?? '') ?? 'any';
            if ($ports === 'any') {
                $checks[] = self::CHECK_ANY_PORT_INTERNET;
            } elseif (self::exposedAdminPorts($ports) !== []) {
                $checks[] = self::CHECK_ADMIN_EXPOSED;
            }
        }
        if (self::partnerOverlaps($flow, $internalNetworks) !== []) {
            $checks[] = self::CHECK_PARTNER_OVERLAP;
        }
        // Issue #144, phase 3 : tous les ports ouverts entre zones de l'organisation ; vers une zone
        // d'administration, c'est un accès complet à l'infrastructure.
        $type = self::normalizeType($flow['flow_type'] ?? '');
        if (
            !in_array($type, ['internet_publication', 'internet_outbound'], true)
            && (self::normalizePorts($flow['ports'] ?? '') ?? 'any') === 'any'
        ) {
            $checks[] = preg_match(self::ADMIN_ZONE_PATTERN, (string) ($flow['destination_label'] ?? '')) === 1
                ? self::CHECK_ADMIN_ZONE_OPEN
                : self::CHECK_ANY_PORT_INTERNAL;
        }
        // Sortie vers Internet sans port précis : tout protocole peut sortir (exfiltration, tunnel).
        if ($type === 'internet_outbound' && (self::normalizePorts($flow['ports'] ?? '') ?? 'any') === 'any') {
            $checks[] = self::CHECK_ANY_PORT_OUTBOUND;
        }
        if (preg_match(self::TEMPORARY_PATTERN, ($flow['name'] ?? '') . ' ' . ($flow['comment'] ?? '')) === 1) {
            $checks[] = self::CHECK_TEMPORARY;
        }
        return $checks;
    }

    /**
     * Issue #144 : tunnel vers un partenaire dont un réseau (adresse ou plage CIDR écrite dans la
     * source ou la destination) chevauche un réseau interne. Les deux côtés ne pourraient pas se
     * joindre sans traduction d'adresses (NAT).
     *
     * @param list<string> $internalNetworks
     * @return list<string> réseaux internes en conflit
     */
    public static function partnerOverlaps(array $flow, array $internalNetworks): array
    {
        if ($internalNetworks === [] || self::normalizeType($flow['flow_type'] ?? '') !== 'partner_tunnel') {
            return [];
        }
        $label = (string) ($flow['source_label'] ?? '') . ' ' . (string) ($flow['destination_label'] ?? '');
        $conflicts = [];
        foreach (self::extractNetworks($label) as $partner) {
            foreach ($internalNetworks as $internal) {
                $range = self::extractNetworks($internal)[0] ?? null;
                if ($range !== null && self::networksOverlap($partner, $range)) {
                    $conflicts[] = $internal;
                }
            }
        }

        return array_values(array_unique($conflicts));
    }

    /**
     * Adresses IPv4 et plages CIDR d'un texte libre (une adresse seule vaut /32).
     *
     * @return list<array{0: int, 1: int}> [adresse réseau, longueur du préfixe]
     */
    public static function extractNetworks(string $text): array
    {
        preg_match_all('/\b(\d{1,3}(?:\.\d{1,3}){3})(?:\/(\d{1,2}))?\b/', $text, $matches, PREG_SET_ORDER);
        $networks = [];
        foreach ($matches as $m) {
            $address = ip2long($m[1]);
            $prefix = isset($m[2]) ? (int) $m[2] : 32;
            if ($address === false || $prefix > 32) {
                continue;
            }
            $mask = $prefix === 0 ? 0 : (~0 << (32 - $prefix)) & 0xFFFFFFFF;
            $networks[] = [$address & $mask, $prefix];
        }

        return $networks;
    }

    /**
     * @param array{0: int, 1: int} $a
     * @param array{0: int, 1: int} $b
     */
    public static function networksOverlap(array $a, array $b): bool
    {
        $prefix = min($a[1], $b[1]);
        $mask = $prefix === 0 ? 0 : (~0 << (32 - $prefix)) & 0xFFFFFFFF;

        return ($a[0] & $mask) === ($b[0] & $mask);
    }

    /**
     * @return list<int>
     */
    public static function exposedAdminPorts(string $ports): array
    {
        $exposed = static fn (int $port): bool => self::portsInclude($ports, $port);
        return array_values(array_filter(self::ADMIN_PORTS, $exposed));
    }

    /**
     * Les contrôles qui empêchent de présenter le flux comme maîtrisé (les autres sont des alertes).
     */
    public static function isBlocking(string $check): bool
    {
        return in_array($check, [self::CHECK_NO_JUSTIFICATION, self::CHECK_EXPIRED, self::CHECK_ADMIN_EXPOSED,
            self::CHECK_ANY_PORT_INTERNET, self::CHECK_PARTNER_OVERLAP, self::CHECK_ADMIN_ZONE_OPEN], true);
    }
}
