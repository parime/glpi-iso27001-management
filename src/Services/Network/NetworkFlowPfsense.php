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
 * Issue #144, phase 2 : règles de filtrage d'une sauvegarde pfSense (config.xml, Diagnostics >
 * Backup & Restore) converties en lignes d'import de la matrice des flux, même forme que
 * NetworkFlowCsv::parse(). Seules les règles actives qui autorisent un flux (« pass ») sont
 * reprises ; les alias d'hôtes, de réseaux et de ports sont résolus. Aucune justification ni
 * aucun propriétaire n'est déduit : ils restent à renseigner dans la matrice.
 *
 * Phase 3 : zones nommées d'après les interfaces, interface côté Internet choisie à l'import,
 * « tout sauf les réseaux privés » lu comme Internet, règles identiques fusionnées.
 *
 * Étape 4 : une règle créée par une redirection NAT (port forward) est une publication sur
 * Internet quelle que soit sa source ; une redirection qui laisse passer le trafic sans règle de
 * filtrage (« Pass ») donne son propre flux. Chaque phase 2 IPsec active donne un flux inter-sites
 * (réseau local → réseau distant) et un réseau distant qui chevauche une interface du pare-feu est
 * signalé. Les règles de l'interface IPsec (enc0) sont des flux inter-sites.
 *
 * Issue #832 : paramètres cryptographiques de chaque tunnel IPsec, repris dans la fiche du flux
 * (contrôles de la politique de cryptographie) : version d'IKE et mode de la phase 1, chiffrement,
 * intégrité et groupes Diffie-Hellman des phases 1 et 2, PFS (groupe de la phase 2), durées de vie,
 * méthode d'authentification. Une phase 1 « mobile » (clients nomades) donne un VPN d'accès à
 * distance au lieu d'un tunnel. Champs documentés par Netgate (réglages des phases 1 et 2 :
 * https://docs.netgate.com/pfsense/en/latest/vpn/ipsec/configure-p1.html et
 * https://docs.netgate.com/pfsense/en/latest/vpn/ipsec/configure-p2.html ; sauvegarde config.xml :
 * https://docs.netgate.com/pfsense/en/latest/backup/index.html), noms des balises et valeurs tels
 * que pfSense les écrit dans config.xml (sources officielles : src/usr/local/www/vpn_ipsec_phase1.php,
 * vpn_ipsec_phase2.php et src/etc/inc/ipsec.inc de https://github.com/pfsense/pfsense). Ancienne
 * forme (un seul algorithme directement sous phase1) comprise. Issue #832, lot 2 : chaque serveur
 * OpenVPN actif donne un tunnel ou un VPN d'accès à distance (voir openVpnFlow()).
 *
 * Sécurité : une sauvegarde complète contient tous les secrets du pare-feu. Seules les sections
 * interfaces, gateways (nom et interface), aliases (nom, type, adresses), filter, nat (port
 * forward), ipsec/phase2 (réseaux, mode, description, algorithmes, groupe PFS, durée de vie) et
 * ipsec/phase1 (identifiant, état, version d'IKE, mode, algorithmes, durée de vie et nom de la
 * méthode d'authentification ; jamais la clé ni les certificats) et openvpn/openvpn-server (mode,
 * port, réseaux, description, algorithmes ; jamais shared_key ni tls) sont lues ; la présence de secrets
 * est seulement signalée, aucune valeur n'en est reprise.
 */
final class NetworkFlowPfsense
{
    /** Balises de secrets d'une sauvegarde complète : leur présence (non vide) est signalée. */
    private const SECRET_TAGS = 'pre-shared-key|prv|bcrypt-hash|radius_secret|varusersmotpinitsecret'
        . '|varuserspassword|accountkey|encryption_password|privatekey|password|ipsecpsk|tls|authorizedkeys';

    /** Issue #832 : source d'un VPN d'accès à distance IPsec (phase 1 « mobile »). */
    public const MOBILE_CLIENTS = 'Clients VPN IPsec (nomades)';

    /** Issue #832 : source d'un VPN d'accès à distance OpenVPN (serveur en mode d'accès à distance). */
    public const OPENVPN_CLIENTS = 'Clients OpenVPN (nomades)';

    /** Destination « tout » (passerelle par défaut redirigée dans le tunnel), comme dans la matrice. */
    public const ALL_NETWORKS = 'Tous';

    /** Plages privées (RFC 1918) : « tout sauf elles » désigne Internet. */
    // Issue #1498 : plages normalisées servant au classement des règles, aucun hôte contacté.
    private const PRIVATE_RANGES = [
        ['10.0.0.0', 8], // NOSONAR : plage privée RFC 1918
        ['172.16.0.0', 12], // NOSONAR : plage privée RFC 1918
        ['192.168.0.0', 16], // NOSONAR : plage privée RFC 1918
    ];

    /**
     * @param string $outside interface côté Internet (clé pfSense : wan, lan, optN) ; vide : déduite
     *     de la passerelle par défaut, sinon « wan »
     * @return array{rows: list<array{line: int, name: string, flow_type: string, source_label: string,
     *     destination_label: string, protocol: string, ports: string, justification: string, owner: string,
     *     date_end: ?string, vpn?: array<string, mixed>}>, errors: list<array{line: int, message: string}>,
     *     interfaces: array<string, string>, outside: string, secrets: bool, merged: int, nat: int,
     *     tunnels: int, openvpn: int, overlaps: list<array{tunnel: string, remote: string, interface: string}>}
     */
    public static function parse(string $content, string $outside = ''): array
    {
        $empty = [
            'rows' => [], 'errors' => [], 'interfaces' => [], 'outside' => 'wan', 'secrets' => false, 'merged' => 0,
            'nat' => 0, 'tunnels' => 0, 'openvpn' => 0, 'overlaps' => [],
        ];
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($content, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false || $xml->getName() !== 'pfsense') {
            return ['errors' => [['line' => 1, 'message' => 'not_pfsense']]] + $empty;
        }

        $zones = self::zones($xml);
        $outside = strtolower($outside);
        if (!isset($zones[$outside])) {
            $outside = self::defaultOutside($xml, $zones);
        }

        $aliases = [];
        foreach ($xml->aliases->alias ?? [] as $alias) {
            $aliases[(string) $alias->name] = [
                'type'    => (string) $alias->type,
                'address' => trim((string) $alias->address),
            ];
        }

        // Redirections NAT actives, par identifiant de la règle de filtrage qu'elles ont créée.
        $natRules = [];
        $natPass = [];
        foreach ($xml->nat->rule ?? [] as $nat) {
            if (isset($nat->disabled) || isset($nat->nordr)) {
                continue;
            }
            $associated = trim((string) $nat->{'associated-rule-id'});
            if ($associated === 'pass') {
                $natPass[] = $nat;
            } elseif ($associated !== '') {
                $natRules[$associated] = strtolower((string) $nat->interface);
            }
        }

        $rows = [];
        $seen = [];
        $merged = 0;
        $errors = [];
        $number = 0;
        $add = static function (
            int $line,
            string $name,
            string $flowType,
            string $source,
            string $destination,
            string $protocol,
            string $ports
        ) use (
            &$rows,
            &$seen,
            &$merged
        ): void {
            // La même règle saisie plusieurs fois ne donne qu'un flux.
            $key = implode("\0", [$flowType, $source, $destination, $protocol, $ports]);
            if (isset($seen[$key])) {
                $merged++;
                return;
            }
            $seen[$key] = true;
            $rows[] = [
                'line'              => $line,
                'name'              => $name,
                'flow_type'         => $flowType,
                'source_label'      => $source,
                'destination_label' => $destination,
                'protocol'          => $protocol,
                'ports'             => $ports,
                'justification'     => '',
                'owner'             => '',
                'date_end'          => null,
            ];
        };

        foreach ($xml->filter->rule ?? [] as $rule) {
            $number++;
            if ((string) $rule->type !== 'pass' || isset($rule->disabled)) {
                continue;
            }
            $interface = strtolower((string) $rule->interface);
            $source = self::endpoint($rule->source, $aliases, $zones);
            $destination = self::endpoint($rule->destination, $aliases, $zones);
            $ports = self::ports((string) ($rule->destination->port ?? ''), $aliases);
            if ($ports === null) {
                $errors[] = ['line' => $number, 'message' => 'invalid_ports'];
                continue;
            }
            $protocol = NetworkFlowRules::normalizeProtocol((string) ($rule->protocol ?? '') ?: 'any');
            $description = trim((string) $rule->descr);
            $natInterface = $natRules[trim((string) $rule->{'associated-rule-id'})] ?? null;
            $flowType = match (true) {
                $natInterface !== null && $natInterface === $outside => 'internet_publication',
                $interface === 'enc0' => 'site_tunnel',
                default => self::flowType($interface === $outside, $source, $destination),
            };
            // « any » : Internet du côté extérieur du pare-feu, « Tous » sinon.
            $source = $source === 'any' ? ($interface === $outside ? 'Internet' : 'Tous') : $source;
            $destination = $destination === 'any'
                ? ($flowType === 'internet_outbound' ? 'Internet' : 'Tous')
                : $destination;
            $add(
                $number,
                $description !== ''
                    ? $description
                    : sprintf('pfSense %s : %s → %s', self::interfaceName($interface, $zones), $source, $destination),
                $flowType,
                $source,
                $destination,
                $protocol,
                $ports
            );
        }
        if ($number === 0) {
            $errors[] = ['line' => 1, 'message' => 'no_rule'];
        }

        // Redirections « Pass » : pas de règle de filtrage, la redirection seule ouvre le flux. Elles
        // sont numérotées à la suite des règles de filtrage.
        foreach ($natPass as $nat) {
            $number++;
            $interface = strtolower((string) $nat->interface);
            $ports = self::ports(
                trim((string) $nat->{'local-port'}) !== ''
                    ? (string) $nat->{'local-port'}
                    : (string) ($nat->destination->port ?? ''),
                $aliases
            );
            if ($ports === null) {
                $errors[] = ['line' => $number, 'message' => 'invalid_ports'];
                continue;
            }
            $source = self::endpoint($nat->source, $aliases, $zones);
            $onOutside = $interface === $outside;
            $source = $source === 'any' ? ($onOutside ? 'Internet' : 'Tous') : $source;
            $destination = self::addressLabel(trim((string) $nat->target), $aliases);
            if ($destination === '') {
                $errors[] = ['line' => $number, 'message' => 'missing_endpoint'];
                continue;
            }
            $description = trim((string) $nat->descr);
            $add(
                $number,
                $description !== ''
                    ? $description
                    : sprintf(
                        'pfSense NAT %s : %s → %s',
                        self::interfaceName($interface, $zones),
                        $source,
                        $destination
                    ),
                $onOutside ? 'internet_publication' : 'internal',
                $source,
                $destination,
                NetworkFlowRules::normalizeProtocol((string) ($nat->protocol ?? '') ?: 'any'),
                $ports
            );
        }

        // Tunnels IPsec : phase 2 active d'une phase 1 active, mode tunnel (réseaux des deux côtés).
        $disabledPhase1 = [];
        $phase1Vpn = [];
        $mobilePhase1 = [];
        foreach ($xml->ipsec->phase1 ?? [] as $phase1) {
            if (isset($phase1->disabled)) {
                $disabledPhase1[(string) $phase1->ikeid] = true;
            }
            // Issue #832 : paramètres de la phase 1 (jamais la clé) ; phase 1 des clients nomades.
            $phase1Vpn[(string) $phase1->ikeid] = self::phase1Vpn($phase1);
            if (isset($phase1->mobile)) {
                $mobilePhase1[(string) $phase1->ikeid] = true;
            }
        }
        $tunnels = 0;
        $overlaps = [];
        foreach ($xml->ipsec->phase2 ?? [] as $phase2) {
            $number++;
            $mode = (string) $phase2->mode;
            $ikeid = (string) $phase2->ikeid;
            if (
                isset($phase2->disabled) || isset($disabledPhase1[$ikeid])
                || !in_array($mode, ['tunnel', 'tunnel6'], true)
            ) {
                continue;
            }
            $vpn = self::phase2Vpn($phase2, $phase1Vpn[$ikeid] ?? []);
            $local = self::tunnelNetwork($phase2->localid, $zones);
            // Issue #832 : clients nomades (phase 1 « mobile ») : VPN d'accès à distance vers le réseau local.
            $mobile = isset($mobilePhase1[$ikeid]) || isset($phase2->mobile);
            $remote = $mobile ? self::MOBILE_CLIENTS : self::tunnelNetwork($phase2->remoteid, $zones);
            if ($local === '' || $remote === '') {
                $errors[] = ['line' => $number, 'message' => 'missing_endpoint'];
                continue;
            }
            $tunnels++;
            $description = trim((string) $phase2->descr);
            $count = count($rows);
            if ($mobile) {
                $name = $description !== '' ? $description : sprintf('IPsec : %s → %s', $remote, $local);
                $add($number, $name, 'remote_access', $remote, $local, 'any', 'any');
            } else {
                $name = $description !== '' ? $description : sprintf('IPsec : %s → %s', $local, $remote);
                $add($number, $name, 'site_tunnel', $local, $remote, 'any', 'any');
            }
            if (count($rows) > $count) {
                $rows[count($rows) - 1]['vpn'] = $vpn;
            }
            if ($mobile) {
                continue;
            }
            // Réseau distant qui chevauche un réseau du pare-feu : injoignable sans NAT.
            foreach (NetworkFlowRules::extractNetworks($remote) as $remoteNetwork) {
                foreach ($zones as $zone) {
                    $zoneNetwork = NetworkFlowRules::extractNetworks($zone['network'])[0] ?? null;
                    if ($zoneNetwork !== null && NetworkFlowRules::networksOverlap($remoteNetwork, $zoneNetwork)) {
                        $overlaps[] = ['tunnel' => $name, 'remote' => $remote, 'interface' => $zone['name']
                            . ' (' . $zone['network'] . ')'];
                    }
                }
            }
        }

        // Issue #832 : serveurs OpenVPN actifs (openvpn/openvpn-server), numérotés après les tunnels IPsec.
        $openvpn = 0;
        foreach ($xml->openvpn->{'openvpn-server'} ?? [] as $server) {
            $number++;
            if (isset($server->disable)) {
                continue;
            }
            $flow = self::openVpnFlow($server, $zones);
            if ($flow === null) {
                $errors[] = ['line' => $number, 'message' => 'missing_endpoint'];
                continue;
            }
            $openvpn++;
            $count = count($rows);
            $add(
                $number,
                $flow['name'],
                $flow['type'],
                $flow['source'],
                $flow['destination'],
                'openvpn',
                $flow['port']
            );
            if (count($rows) > $count) {
                $rows[count($rows) - 1]['vpn'] = $flow['vpn'];
            }
        }

        return [
            'rows'       => $rows,
            'errors'     => $errors,
            'interfaces' => array_map(static fn (array $zone): string => $zone['name'], $zones),
            'outside'    => $outside,
            'secrets'    => self::containsSecrets($content),
            'merged'     => $merged,
            'nat'        => count($natRules) + count($natPass),
            'tunnels'    => $tunnels,
            'openvpn'    => $openvpn,
            'overlaps'   => array_values(array_unique($overlaps, SORT_REGULAR)),
        ];
    }

    /**
     * Issue #832 : paramètres d'une phase 1 (forme de NetworkFlowVpnRules::normalize()), sans la
     * clé ni les certificats. Algorithmes de la forme actuelle (encryption/item) et de l'ancienne
     * (un seul algorithme directement sous phase1).
     *
     * @return array<string, mixed>
     */
    private static function phase1Vpn(\SimpleXMLElement $phase1): array
    {
        $items = [];
        foreach ($phase1->encryption->item ?? [] as $item) {
            $items[] = $item;
        }
        if ($items === [] && isset($phase1->{'encryption-algorithm'})) {
            $items[] = $phase1;
        }
        $encryption = [];
        $integrity = [];
        $groups = [];
        foreach ($items as $item) {
            $encryption[] = self::encryptionKey($item->{'encryption-algorithm'} ?? null);
            $integrity[] = self::integrityKey((string) ($item->{'hash-algorithm'} ?? ''));
            $groups[] = (int) ($item->dhgroup ?? 0);
        }
        $ikeType = strtolower(trim((string) $phase1->iketype));
        $ike = match (true) {
            $ikeType === 'ikev2' => 'ikev2',
            // Valeur absente : IKEv1, comme l'interface de pfSense (vpn_ipsec_phase1.php) ; « auto » : inconnue.
            $ikeType === 'ikev1' || $ikeType === '' => strtolower(trim((string) $phase1->mode)) === 'aggressive'
                ? 'ikev1_aggressive' : 'ikev1_main',
            default => '',
        };
        $auth = match (strtolower(trim((string) $phase1->authentication_method))) {
            'pre_shared_key', 'xauth_psk_server'      => 'psk',
            'cert', 'pkcs11', 'eap-tls'               => 'certificate',
            'hybrid_cert_server', 'xauth_cert_server' => 'certificate_login',
            'eap-radius', 'eap-mschapv2'              => 'login',
            default                                   => '',
        };

        return [
            'technology'      => 'ipsec',
            'ike_version'     => $ike,
            'auth_method'     => $auth,
            'encryption'      => $encryption,
            'integrity'       => $integrity,
            'dh_groups'       => $groups,
            'lifetime_phase1' => (int) trim((string) $phase1->lifetime),
        ];
    }

    /**
     * Issue #832 : paramètres d'une phase 2 ajoutés à ceux de sa phase 1. Groupe PFS « 0 » : PFS
     * désactivée ; absent : inconnu.
     *
     * @param array<string, mixed> $phase1
     * @return array<string, mixed>
     */
    private static function phase2Vpn(\SimpleXMLElement $phase2, array $phase1): array
    {
        $vpn = $phase1 + ['technology' => 'ipsec', 'encryption' => [], 'integrity' => [], 'dh_groups' => []];
        foreach ($phase2->{'encryption-algorithm-option'} ?? [] as $option) {
            $vpn['encryption'][] = self::encryptionKey($option);
        }
        foreach ($phase2->{'hash-algorithm-option'} ?? [] as $hash) {
            $vpn['integrity'][] = self::integrityKey((string) $hash);
        }
        if (isset($phase2->pfsgroup)) {
            $pfs = (int) trim((string) $phase2->pfsgroup);
            $vpn['pfs'] = $pfs > 0 ? 'yes' : 'no';
            if ($pfs > 0) {
                $vpn['dh_groups'][] = $pfs;
            }
        }
        $vpn['lifetime_phase2'] = (int) trim((string) $phase2->lifetime);

        return NetworkFlowVpnRules::normalize($vpn);
    }

    /**
     * Issue #832 : flux d'un serveur OpenVPN de la sauvegarde. Modes « peer to peer » (p2p_tls,
     * p2p_shared_key) : tunnel entre sites, du réseau local vers le réseau distant. Modes d'accès à
     * distance (server_tls, server_user, server_tls_user) : VPN d'accès à distance, des clients
     * (réseau du tunnel) vers le réseau local, ou vers tout si la passerelle par défaut est
     * redirigée. Balises et valeurs de src/usr/local/www/vpn_openvpn_server.php et
     * src/etc/inc/openvpn.inc (https://github.com/pfsense/pfsense), réglages documentés par Netgate
     * (https://docs.netgate.com/pfsense/en/latest/vpn/openvpn/configure-server.html,
     * configure-server-tunnel.html et configure-server-crypto.html). La clé partagée et la clé TLS
     * (balises shared_key et tls) ne sont jamais lues ; pfSense n'enregistre pas de version minimale
     * de TLS dans cette section : elle reste à saisir sur la fiche.
     *
     * @param array<string, array{name: string, ip: string, network: string}> $zones
     * @return array{name: string, type: string, source: string, destination: string, port: string,
     *     vpn: array<string, mixed>}|null null si une extrémité manque
     */
    private static function openVpnFlow(\SimpleXMLElement $server, array $zones): ?array
    {
        $mode = strtolower(trim((string) $server->mode));
        $local = self::networkList((string) $server->local_network);
        $tunnel = self::networkList((string) $server->tunnel_network);
        if (str_starts_with($mode, 'p2p_')) {
            $type = 'site_tunnel';
            $source = $local;
            $destination = self::networkList((string) $server->remote_network);
        } else {
            $type = 'remote_access';
            $source = self::OPENVPN_CLIENTS . ($tunnel !== '' ? ' (' . $tunnel . ')' : '');
            $destination = isset($server->gwredir) ? self::ALL_NETWORKS : $local;
        }
        if ($source === '' || $destination === '') {
            return null;
        }
        $port = trim((string) $server->local_port);
        $description = trim((string) $server->description);
        $name = $description !== '' ? $description : sprintf('OpenVPN : %s → %s', $source, $destination);
        $ciphers = array_filter(array_map('trim', explode(',', (string) $server->data_ciphers)));
        $ciphers[] = trim((string) $server->data_ciphers_fallback);
        $encryption = [];
        foreach ($ciphers as $cipher) {
            $key = self::openVpnCipher($cipher);
            if ($key !== '' && !in_array($key, $encryption, true)) {
                $encryption[] = $key;
            }
        }
        $digest = (string) preg_replace('/[^a-z0-9]/', '', strtolower(trim((string) $server->digest)));

        return [
            'name'        => $name,
            'type'        => $type,
            'source'      => $source,
            'destination' => $destination,
            'port'        => ctype_digit($port) && (int) $port > 0 && (int) $port <= 65535 ? $port : '1194',
            'vpn'         => NetworkFlowVpnRules::normalize([
                'technology'  => 'openvpn',
                'auth_method' => match ($mode) {
                    'p2p_shared_key'          => 'psk',
                    'p2p_tls', 'server_tls'   => 'certificate',
                    'server_user'             => 'login',
                    'server_tls_user'         => 'certificate_login',
                    default                   => '',
                },
                'encryption'  => $encryption,
                'integrity'   => $digest !== '' && $digest !== 'none' ? [$digest] : [],
            ]),
        ];
    }

    /** Liste de réseaux OpenVPN (« 10.0.0.0/24, 10.0.1.0/24 ») : CIDR valides, séparés par « , ». */
    private static function networkList(string $value): string
    {
        $networks = [];
        foreach (explode(',', $value) as $network) {
            $network = trim($network);
            if ($network !== '' && NetworkFlowRules::extractNetworks($network) !== []) {
                $networks[] = $network;
            }
        }

        return implode(', ', $networks);
    }

    /** Algorithme de chiffrement OpenVPN (nom OpenSSL) vers une clé de NetworkFlowVpnRules. */
    private static function openVpnCipher(string $cipher): string
    {
        $cipher = strtoupper(trim($cipher));
        if (preg_match('/^AES-(128|192|256)-(GCM|CBC)$/', $cipher, $m) === 1) {
            return 'aes' . $m[1] . strtolower($m[2]);
        }

        return match ($cipher) {
            'CHACHA20-POLY1305' => 'chacha20poly1305',
            'BF-CBC'            => 'blowfish',
            'DES-EDE3-CBC'      => '3des',
            'DES-CBC'           => 'des',
            default             => '',
        };
    }

    /** Algorithme de chiffrement pfSense (nom et longueur de clé) vers une clé de NetworkFlowVpnRules. */
    private static function encryptionKey(?\SimpleXMLElement $algorithm): string
    {
        if ($algorithm === null) {
            return '';
        }
        $name = strtolower(trim((string) $algorithm->name));
        $keylen = trim((string) $algorithm->keylen);
        if ($name === 'aes') {
            return in_array($keylen, ['128', '192', '256'], true) ? 'aes' . $keylen . 'cbc' : '';
        }

        // aes128gcm, aes192gcm, aes256gcm, chacha20poly1305 ; anciennes versions : 3des, blowfish, des.
        return $name;
    }

    /** Intégrité pfSense (« sha256 » en phase 1, « hmac_sha256 » en phase 2) vers une clé connue. */
    private static function integrityKey(string $hash): string
    {
        return (string) preg_replace('/^hmac_/', '', strtolower(trim($hash)));
    }

    /**
     * Ports pfSense (« 80 », « 8000:8080 » ou alias de ports) normalisés, null s'ils sont invalides.
     *
     * @param array<string, array{type: string, address: string}> $aliases
     */
    private static function ports(string $input, array $aliases): ?string
    {
        $input = trim($input);
        if (isset($aliases[$input]) && $aliases[$input]['type'] === 'port') {
            $input = $aliases[$input]['address'];
        }

        return NetworkFlowRules::normalizePorts(str_replace(':', '-', $input));
    }

    /**
     * Adresse ou alias résolu : « SRV_WEB (192.0.2.10) ».
     *
     * @param array<string, array{type: string, address: string}> $aliases
     */
    private static function addressLabel(string $address, array $aliases): string
    {
        return isset($aliases[$address]) && $aliases[$address]['address'] !== ''
            ? $address . ' (' . str_replace(' ', ', ', $aliases[$address]['address']) . ')'
            : $address;
    }

    /**
     * Réseau d'un côté d'une phase 2 : réseau ou adresse saisis, ou réseau d'une interface.
     *
     * @param array<string, array{name: string, ip: string, network: string}> $zones
     */
    private static function tunnelNetwork(?\SimpleXMLElement $side, array $zones): string
    {
        if ($side === null) {
            return '';
        }
        $type = strtolower((string) $side->type);
        $address = trim((string) $side->address);
        $bits = trim((string) $side->netbits);
        if ($type === 'network' && filter_var($address, FILTER_VALIDATE_IP) !== false && ctype_digit($bits)) {
            return $address . '/' . $bits;
        }
        if ($type === 'address' && filter_var($address, FILTER_VALIDATE_IP) !== false) {
            return $address;
        }
        if (isset($zones[$type]) && $zones[$type]['network'] !== '') {
            return $zones[$type]['name'] . ' (' . $zones[$type]['network'] . ')';
        }

        return '';
    }

    /**
     * Interfaces de la sauvegarde : nom (description, sinon clé en majuscules) et réseau IPv4.
     *
     * @return array<string, array{name: string, ip: string, network: string}>
     */
    private static function zones(\SimpleXMLElement $xml): array
    {
        $zones = [];
        foreach ($xml->interfaces->children() ?? [] as $key => $interface) {
            $key = strtolower((string) $key);
            if (preg_match('/^(wan|lan|opt\d+)$/', $key) !== 1) {
                continue;
            }
            $description = trim((string) $interface->descr);
            $ip = trim((string) $interface->ipaddr);
            $bits = (int) $interface->subnet;
            $network = '';
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && $bits >= 0 && $bits <= 32) {
                $mask = $bits === 0 ? 0 : (-1 << (32 - $bits)) & 0xFFFFFFFF;
                $network = long2ip((int) ip2long($ip) & $mask) . '/' . $bits;
            } else {
                $ip = '';
            }
            $zones[$key] = [
                'name'    => $description !== '' ? $description : strtoupper($key),
                'ip'      => $ip,
                'network' => $network,
            ];
        }
        if (!isset($zones['wan'])) {
            $zones['wan'] = ['name' => 'WAN', 'ip' => '', 'network' => ''];
        }

        return $zones;
    }

    /**
     * Interface portant la passerelle par défaut (IPv4), sinon la première interface avec une
     * passerelle, sinon « wan ».
     *
     * @param array<string, array{name: string, ip: string, network: string}> $zones
     */
    private static function defaultOutside(\SimpleXMLElement $xml, array $zones): string
    {
        $default = trim((string) ($xml->gateways->defaultgw4 ?? ''));
        foreach ($xml->gateways->gateway_item ?? [] as $gateway) {
            $interface = strtolower((string) $gateway->interface);
            if ($default !== '' && (string) $gateway->name === $default && isset($zones[$interface])) {
                return $interface;
            }
        }
        foreach ($xml->interfaces->children() ?? [] as $key => $interface) {
            if (trim((string) $interface->gateway) !== '' && isset($zones[strtolower((string) $key)])) {
                return strtolower((string) $key);
            }
        }

        return 'wan';
    }

    /**
     * @param array<string, array{name: string, ip: string, network: string}> $zones
     */
    private static function interfaceName(string $interface, array $zones): string
    {
        return match (true) {
            isset($zones[$interface]) => $zones[$interface]['name'],
            $interface === 'openvpn'  => 'OpenVPN',
            $interface === 'enc0'     => 'IPsec',
            default                   => strtoupper($interface),
        };
    }

    /**
     * « any », réseau ou adresse d'une interface (nommés d'après sa description), adresse ou alias
     * résolu, avec « non » devant une négation ; « tout sauf les réseaux privés » donne « Internet ».
     *
     * @param array<string, array{type: string, address: string}> $aliases
     * @param array<string, array{name: string, ip: string, network: string}> $zones
     */
    private static function endpoint(?\SimpleXMLElement $side, array $aliases, array $zones): string
    {
        if ($side === null || isset($side->any)) {
            return 'any';
        }
        if (isset($side->network)) {
            $network = strtolower((string) $side->network);
            if (preg_match('/^(wan|lan|opt\d+)ip$/', $network, $m) === 1) {
                $zone = $zones[$m[1]] ?? null;
                $label = $zone !== null && $zone['name'] !== strtoupper($m[1])
                    ? 'IP ' . $zone['name'] . ($zone['ip'] !== '' ? ' (' . $zone['ip'] . ')' : '')
                    : 'IP ' . strtoupper($m[1]);
            } elseif (preg_match('/^(wan|lan|opt\d+)$/', $network) === 1) {
                $zone = $zones[$network] ?? null;
                $label = $zone !== null && $zone['name'] !== strtoupper($network)
                    ? $zone['name'] . ($zone['network'] !== '' ? ' (' . $zone['network'] . ')' : '')
                    : 'Réseau ' . strtoupper($network);
            } else {
                $label = $network;
            }
        } else {
            $address = (string) ($side->address ?? '');
            $resolved = isset($aliases[$address]) ? $aliases[$address]['address'] : $address;
            if (isset($side->not) && self::isPrivateOnly($resolved)) {
                return 'Internet';
            }
            $label = self::addressLabel($address, $aliases);
        }
        if (isset($side->not)) {
            $label = 'non ' . $label;
        }

        return $label;
    }

    /**
     * Toutes les adresses ou réseaux IPv4 de la liste sont dans les plages privées.
     */
    private static function isPrivateOnly(string $addresses): bool
    {
        $items = preg_split('/\s+/', trim($addresses)) ?: [];
        if ($items === [] || $items === ['']) {
            return false;
        }
        foreach ($items as $item) {
            [$ip, $bits] = array_pad(explode('/', $item, 2), 2, '32');
            $valid = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
            if (!$valid || !ctype_digit($bits) || (int) $bits > 32) {
                return false;
            }
            $inside = false;
            foreach (self::PRIVATE_RANGES as [$range, $rangeBits]) {
                $mask = (-1 << (32 - $rangeBits)) & 0xFFFFFFFF;
                if ((int) $bits >= $rangeBits && ((int) ip2long($ip) & $mask) === ((int) ip2long($range) & $mask)) {
                    $inside = true;
                    break;
                }
            }
            if (!$inside) {
                return false;
            }
        }

        return true;
    }

    /**
     * Règle sur l'interface extérieure depuis n'importe où : publication sur Internet ; ailleurs,
     * vers n'importe où ou vers Internet : accès à Internet ; sinon flux interne.
     */
    private static function flowType(bool $onOutside, string $source, string $destination): string
    {
        if ($onOutside && ($source === 'any' || $source === 'Internet')) {
            return 'internet_publication';
        }
        if (!$onOutside && ($destination === 'any' || $destination === 'Internet')) {
            return 'internet_outbound';
        }

        return 'internal';
    }

    /**
     * Le fichier contient au moins une balise de secret non vide (sauvegarde complète).
     */
    public static function containsSecrets(string $content): bool
    {
        return preg_match('#<(' . self::SECRET_TAGS . ')>\s*(?:<!\[CDATA\[)?\s*[^<\s\]]#', $content) === 1;
    }
}
