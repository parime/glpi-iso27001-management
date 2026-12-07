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
 * Issue #832 : paramètres cryptographiques des VPN de la matrice des flux (tunnels site à site,
 * tunnels vers un partenaire, VPN d'accès à distance) et politique de cryptographie, sans
 * dépendance à GLPI (testés unitairement). Le plugin documente et signale : aucun paramètre n'est
 * jamais modifié sur un équipement.
 *
 * Sources des valeurs par défaut (aucune autre) :
 * - ANSSI, « Recommandations de sécurité relatives à IPsec pour la protection des flux réseau »,
 *   note technique DAT-NT-003/ANSSI/SDE/NP, version 1.1 du 3 août 2015,
 *   https://messervices.cyber.gouv.fr/guides/recommandations-de-securite-relatives-ipsec :
 *   R8 (IKE version 2), R9 (clé pré-partagée fortement déconseillée), R12 (PFS en phase 2),
 *   R13 (renouvellement des clés, « par exemple toutes les heures »), R14 (MD5 et DES fortement
 *   déconseillés), R15 (3DES et SHA-1 déconseillés, AES-128 ou AES-256 et SHA-2 à préférer),
 *   R16 (groupes DH 1 et 2 d'une taille non acceptable ; groupes MODP plus grands comme 14 et 15,
 *   ou courbes elliptiques d'au moins 256 bits comme 19 ou 29).
 * - ANSSI, « Recommandations de sécurité relatives à TLS », SDE-NT-35/ANSSI/SDE/NP, version 1.2
 *   du 26 mars 2020, https://messervices.cyber.gouv.fr/guides/recommandations-de-securite-relatives-tls :
 *   R3 (privilégier TLS 1.3, accepter TLS 1.2) et R4 (ne pas utiliser SSLv2, SSLv3, TLS 1.0 et
 *   TLS 1.1), pour OpenVPN et les VPN SSL.
 * - WireGuard : algorithmes fixés par le protocole (https://www.wireguard.com/protocol/),
 *   aucun paramètre cryptographique à choisir, donc aucun contrôle.
 *
 * Les libellés sont traduits par l'appelant (\GlpiPlugin\Grcmanager\NetworkFlowVpn) : ce service ne
 * porte que les clés.
 */
final class NetworkFlowVpnRules
{
    /** Technologies de VPN ; « gre » n'apporte aucun chiffrement. */
    public const TECHNOLOGIES = ['ipsec', 'wireguard', 'openvpn', 'sslvpn', 'gre'];

    /** Protocole de la matrice qui désigne une technologie de VPN (proposée par défaut). */
    public const PROTOCOL_TECHNOLOGY = [
        'ipsec'     => 'ipsec',
        'esp'       => 'ipsec',
        'wireguard' => 'wireguard',
        'openvpn'   => 'openvpn',
        'sslvpn'    => 'sslvpn',
        'gre'       => 'gre',
    ];

    /** Types de flux pour lesquels les paramètres VPN ont un sens. */
    public const VPN_FLOW_TYPES = ['site_tunnel', 'partner_tunnel', 'remote_access'];

    /** Clés des algorithmes de chiffrement (noms d'algorithmes, non traduits). */
    public const ENCRYPTION = [
        'aes128gcm'        => 'AES-128-GCM',
        'aes192gcm'        => 'AES-192-GCM',
        'aes256gcm'        => 'AES-256-GCM',
        'aes128cbc'        => 'AES-128-CBC',
        'aes192cbc'        => 'AES-192-CBC',
        'aes256cbc'        => 'AES-256-CBC',
        'chacha20poly1305' => 'ChaCha20-Poly1305',
        '3des'             => '3DES',
        'des'              => 'DES',
        'blowfish'         => 'Blowfish',
        'null'             => 'NULL',
    ];

    public const INTEGRITY = [
        'sha256'  => 'SHA-256',
        'sha384'  => 'SHA-384',
        'sha512'  => 'SHA-512',
        'sha1'    => 'SHA-1',
        'md5'     => 'MD5',
        'aesxcbc' => 'AES-XCBC',
    ];

    /** Groupes Diffie-Hellman (numéros IANA) et leur taille. */
    public const DH_GROUPS = [
        1  => 'MODP 768',
        2  => 'MODP 1024',
        5  => 'MODP 1536',
        14 => 'MODP 2048',
        15 => 'MODP 3072',
        16 => 'MODP 4096',
        17 => 'MODP 6144',
        18 => 'MODP 8192',
        19 => 'ECP 256 (NIST)',
        20 => 'ECP 384 (NIST)',
        21 => 'ECP 521 (NIST)',
        22 => 'MODP 1024 (sub 160)',
        23 => 'MODP 2048 (sub 224)',
        24 => 'MODP 2048 (sub 256)',
        25 => 'ECP 192 (NIST)',
        26 => 'ECP 224 (NIST)',
        27 => 'ECP 224 (Brainpool)',
        28 => 'ECP 256 (Brainpool)',
        29 => 'ECP 384 (Brainpool)',
        30 => 'ECP 512 (Brainpool)',
        31 => 'Curve25519',
        32 => 'Curve448',
    ];

    public const IKE_VERSIONS = ['ikev2', 'ikev1_main', 'ikev1_aggressive'];

    public const TLS_VERSIONS = ['tls13', 'tls12', 'tls11', 'tls10', 'sslv3'];

    /** Authentification : clé partagée, certificat, identifiant (EAP, XAuth, RADIUS...), les deux. */
    public const AUTH_METHODS = ['psk', 'certificate', 'login', 'certificate_login'];

    public const PFS_VALUES = ['yes', 'no'];

    /**
     * Algorithmes nommés faibles par l'ANSSI, signalés quelle que soit la politique : DES et MD5
     * (IPsec R14), 3DES et SHA-1 (IPsec R15), groupes DH 1 et 2 (IPsec R16), SSLv3, TLS 1.0 et
     * TLS 1.1 (TLS R4).
     */
    public const WEAK_ENCRYPTION = ['des', '3des'];
    public const WEAK_INTEGRITY = ['md5', 'sha1'];
    public const WEAK_DH_GROUPS = [1, 2];
    public const WEAK_TLS = ['sslv3', 'tls10', 'tls11'];

    /**
     * Politique par défaut, tirée des recommandations ANSSI citées en tête de classe :
     * - chiffrement : AES-128 et AES-256 (R15), en CBC ou GCM ;
     * - intégrité : SHA-2 proposés par les équipements, SHA-256, SHA-384, SHA-512 (R15) ;
     * - groupes DH : MODP d'au moins 2048 bits (14 à 18, R16 « comme les groupes 14 et 15 ») et
     *   courbes elliptiques d'au moins 256 bits (19, 20, 21, 28, 29, 30, 32 ; R16 « comme 19 ou
     *   29 »). Curve25519 (31, 255 bits) et les groupes 22 à 27 n'y sont pas : la note ne les cite
     *   pas, l'administrateur peut les ajouter ;
     * - IKE : version 2 seulement (R8) ;
     * - TLS : 1.2 et 1.3 (TLS R3) ;
     * - durée de vie de la phase 2 : une heure (R13, « par exemple toutes les heures ») ; la note ne
     *   donne aucune valeur pour la phase 1, d'où 0 (pas de contrôle).
     */
    public const DEFAULT_POLICY = [
        'encryption'         => ['aes128gcm', 'aes256gcm', 'aes128cbc', 'aes256cbc'],
        'integrity'          => ['sha256', 'sha384', 'sha512'],
        'dh_groups'          => [14, 15, 16, 17, 18, 19, 20, 21, 28, 29, 30, 32],
        'ike_versions'       => ['ikev2'],
        'tls_versions'       => ['tls13', 'tls12'],
        'max_lifetime_phase1' => 0,
        'max_lifetime_phase2' => 3600,
    ];

    /** Durée de vie maximale saisissable (secondes) : une semaine. */
    public const MAX_LIFETIME = 604800;

    public const CHECK_NO_MFA = 'vpn_no_mfa';
    public const CHECK_PSK_REMOTE = 'vpn_psk_remote';
    public const CHECK_WEAK_CRYPTO = 'vpn_weak_crypto';
    public const CHECK_NOT_ALLOWED = 'vpn_not_allowed';
    public const CHECK_IKEV1_AGGRESSIVE = 'vpn_ikev1_aggressive';
    public const CHECK_NO_PFS = 'vpn_no_pfs';
    public const CHECK_LIFETIME = 'vpn_lifetime';

    public const CHECKS = [
        self::CHECK_NO_MFA,
        self::CHECK_PSK_REMOTE,
        self::CHECK_WEAK_CRYPTO,
        self::CHECK_NOT_ALLOWED,
        self::CHECK_IKEV1_AGGRESSIVE,
        self::CHECK_NO_PFS,
        self::CHECK_LIFETIME,
    ];

    /** Technologie proposée d'après le protocole du flux, vide si ce n'est pas un protocole de VPN. */
    public static function technologyFromProtocol(string $protocol): string
    {
        return self::PROTOCOL_TECHNOLOGY[$protocol] ?? '';
    }

    /**
     * Paramètres saisis ou importés ramenés à une forme canonique : listes dédoublonnées de clés
     * connues (les valeurs inconnues sont écartées), durées entières bornées.
     *
     * @param array<mixed> $input
     * @return array{technology: string, groups_id: int, auth_method: string, has_mfa: int,
     *     ike_version: string, encryption: list<string>, integrity: list<string>, dh_groups: list<int>,
     *     pfs: string, lifetime_phase1: int, lifetime_phase2: int, tls_versions: list<string>,
     *     tls_ciphers: string}
     */
    public static function normalize(array $input): array
    {
        $technology = (string) ($input['technology'] ?? '');
        $ike = (string) ($input['ike_version'] ?? '');
        $auth = (string) ($input['auth_method'] ?? '');
        $pfs = (string) ($input['pfs'] ?? '');
        $ciphers = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($input['tls_ciphers'] ?? '')));

        return [
            'technology'      => in_array($technology, self::TECHNOLOGIES, true) ? $technology : '',
            'groups_id'       => max(0, (int) ($input['groups_id'] ?? 0)),
            'auth_method'     => in_array($auth, self::AUTH_METHODS, true) ? $auth : '',
            'has_mfa'         => (int) (bool) ($input['has_mfa'] ?? 0),
            'ike_version'     => in_array($ike, self::IKE_VERSIONS, true) ? $ike : '',
            'encryption'      => self::keys($input['encryption'] ?? [], array_keys(self::ENCRYPTION)),
            'integrity'       => self::keys($input['integrity'] ?? [], array_keys(self::INTEGRITY)),
            'dh_groups'       => self::groups($input['dh_groups'] ?? []),
            'pfs'             => in_array($pfs, self::PFS_VALUES, true) ? $pfs : '',
            'lifetime_phase1' => self::lifetime($input['lifetime_phase1'] ?? 0),
            'lifetime_phase2' => self::lifetime($input['lifetime_phase2'] ?? 0),
            'tls_versions'    => self::keys($input['tls_versions'] ?? [], self::TLS_VERSIONS),
            'tls_ciphers'     => mb_substr($ciphers, 0, 255),
        ];
    }

    /**
     * Politique enregistrée (ou soumise) ramenée à une forme canonique ; une politique absente ou
     * illisible donne la politique par défaut.
     *
     * @param mixed $policy
     * @return array{encryption: list<string>, integrity: list<string>, dh_groups: list<int>,
     *     ike_versions: list<string>, tls_versions: list<string>, max_lifetime_phase1: int,
     *     max_lifetime_phase2: int}
     */
    public static function normalizePolicy(mixed $policy): array
    {
        if (!is_array($policy)) {
            $policy = self::DEFAULT_POLICY;
        }
        $policy += self::DEFAULT_POLICY;

        return [
            'encryption'          => self::keys($policy['encryption'], array_keys(self::ENCRYPTION)),
            'integrity'           => self::keys($policy['integrity'], array_keys(self::INTEGRITY)),
            'dh_groups'           => self::groups($policy['dh_groups']),
            'ike_versions'        => self::keys($policy['ike_versions'], self::IKE_VERSIONS),
            'tls_versions'        => self::keys($policy['tls_versions'], self::TLS_VERSIONS),
            'max_lifetime_phase1' => self::lifetime($policy['max_lifetime_phase1']),
            'max_lifetime_phase2' => self::lifetime($policy['max_lifetime_phase2']),
        ];
    }

    /**
     * Liste « a,b,c » (colonne de la table) ou tableau vers une liste de clés connues, dans l'ordre
     * du vocabulaire.
     *
     * @param list<string> $known
     * @return list<string>
     */
    public static function keys(mixed $value, array $known): array
    {
        $values = is_array($value) ? $value : explode(',', (string) $value);
        $values = array_map(static fn ($v): string => strtolower(trim((string) $v)), $values);

        return array_values(array_filter($known, static fn (string $key): bool => in_array($key, $values, true)));
    }

    /**
     * @return list<int>
     */
    public static function groups(mixed $value): array
    {
        $values = is_array($value) ? $value : explode(',', (string) $value);
        $values = array_map(static fn ($v): int => (int) trim((string) $v), $values);
        $groups = array_values(array_filter(
            array_keys(self::DH_GROUPS),
            static fn (int $group): bool => in_array($group, $values, true)
        ));

        return $groups;
    }

    private static function lifetime(mixed $value): int
    {
        $value = (int) $value;

        return $value < 0 ? 0 : min($value, self::MAX_LIFETIME);
    }

    /**
     * Les paramètres cryptographiques ont-ils un sens pour ce flux ? Oui pour un type de VPN ou un
     * protocole de VPN, ou dès qu'une technologie est renseignée.
     *
     * @param array<string, mixed> $vpn
     */
    public static function applies(string $flowType, string $protocol, array $vpn): bool
    {
        return in_array($flowType, self::VPN_FLOW_TYPES, true)
            || self::technologyFromProtocol($protocol) !== ''
            || (string) ($vpn['technology'] ?? '') !== '';
    }

    /**
     * Contrôles d'un flux actif décrit comme VPN.
     *
     * @param array<string, mixed> $vpn paramètres (voir normalize()), vides si aucun n'est saisi
     * @param array<string, mixed> $policy politique (voir normalizePolicy())
     * @return list<string> clés CHECK_*
     */
    public static function checks(string $flowType, string $protocol, array $vpn, array $policy): array
    {
        $vpn = self::normalize($vpn);
        $policy = self::normalizePolicy($policy);
        $checks = [];
        if ($flowType === 'remote_access') {
            if ($vpn['has_mfa'] === 0) {
                $checks[] = self::CHECK_NO_MFA;
            }
            if ($vpn['auth_method'] === 'psk') {
                $checks[] = self::CHECK_PSK_REMOTE;
            }
        }
        $technology = $vpn['technology'] !== '' ? $vpn['technology'] : self::technologyFromProtocol($protocol);
        // WireGuard : algorithmes fixés par le protocole ; GRE : aucun chiffrement à évaluer.
        if (in_array($technology, ['wireguard', 'gre'], true)) {
            return $checks;
        }

        if (self::weakAlgorithms($vpn) !== []) {
            $checks[] = self::CHECK_WEAK_CRYPTO;
        }
        if (self::notAllowed($vpn, $policy) !== []) {
            $checks[] = self::CHECK_NOT_ALLOWED;
        }
        if ($vpn['ike_version'] === 'ikev1_aggressive') {
            $checks[] = self::CHECK_IKEV1_AGGRESSIVE;
        }
        if ($vpn['pfs'] === 'no' && in_array($technology, ['ipsec', ''], true)) {
            $checks[] = self::CHECK_NO_PFS;
        }
        $tooLong = static fn (int $value, int $max): bool => $max > 0 && $value > $max;
        if (
            $tooLong($vpn['lifetime_phase1'], $policy['max_lifetime_phase1'])
            || $tooLong($vpn['lifetime_phase2'], $policy['max_lifetime_phase2'])
        ) {
            $checks[] = self::CHECK_LIFETIME;
        }

        return $checks;
    }

    /**
     * Algorithmes nommés faibles par l'ANSSI parmi les paramètres (noms affichables).
     *
     * @param array<string, mixed> $vpn
     * @return list<string>
     */
    public static function weakAlgorithms(array $vpn): array
    {
        $vpn = self::normalize($vpn);
        $weak = [];
        foreach (array_intersect($vpn['encryption'], self::WEAK_ENCRYPTION) as $key) {
            $weak[] = self::ENCRYPTION[$key];
        }
        foreach (array_intersect($vpn['integrity'], self::WEAK_INTEGRITY) as $key) {
            $weak[] = self::INTEGRITY[$key];
        }
        foreach (array_intersect($vpn['dh_groups'], self::WEAK_DH_GROUPS) as $group) {
            $weak[] = 'DH ' . $group;
        }
        foreach (array_intersect($vpn['tls_versions'], self::WEAK_TLS) as $key) {
            $weak[] = self::tlsLabel($key);
        }

        return array_values($weak);
    }

    /**
     * Paramètres hors de la politique de cryptographie, sans ceux déjà signalés comme faibles
     * (noms affichables).
     *
     * @param array<string, mixed> $vpn
     * @param array<string, mixed> $policy
     * @return list<string>
     */
    public static function notAllowed(array $vpn, array $policy): array
    {
        $vpn = self::normalize($vpn);
        $policy = self::normalizePolicy($policy);
        $out = [];
        foreach (array_diff($vpn['encryption'], $policy['encryption'], self::WEAK_ENCRYPTION) as $key) {
            $out[] = self::ENCRYPTION[$key];
        }
        foreach (array_diff($vpn['integrity'], $policy['integrity'], self::WEAK_INTEGRITY) as $key) {
            $out[] = self::INTEGRITY[$key];
        }
        foreach (array_diff($vpn['dh_groups'], $policy['dh_groups'], self::WEAK_DH_GROUPS) as $group) {
            $out[] = 'DH ' . $group;
        }
        if ($vpn['ike_version'] !== '' && !in_array($vpn['ike_version'], $policy['ike_versions'], true)) {
            $out[] = self::ikeLabel($vpn['ike_version']);
        }
        foreach (array_diff($vpn['tls_versions'], $policy['tls_versions'], self::WEAK_TLS) as $key) {
            $out[] = self::tlsLabel($key);
        }

        return array_values($out);
    }

    /** Version d'IKE (nom technique, non traduit ; le mode de l'IKEv1 est traduit par l'appelant). */
    public static function ikeLabel(string $key): string
    {
        return $key === 'ikev2' ? 'IKEv2' : 'IKEv1';
    }

    public static function tlsLabel(string $key): string
    {
        return match ($key) {
            'tls13' => 'TLS 1.3',
            'tls12' => 'TLS 1.2',
            'tls11' => 'TLS 1.1',
            'tls10' => 'TLS 1.0',
            'sslv3' => 'SSLv3',
            default => $key,
        };
    }

    /** Contrôles qui empêchent de présenter le VPN comme maîtrisé (les autres sont des alertes). */
    public static function isBlocking(string $check): bool
    {
        return in_array($check, [self::CHECK_NO_MFA, self::CHECK_WEAK_CRYPTO, self::CHECK_IKEV1_AGGRESSIVE], true);
    }

    /**
     * Paramètres canoniques vers les colonnes de la table (listes jointes par des virgules).
     *
     * @param array<string, mixed> $vpn
     * @return array<string, string|int>
     */
    public static function toRow(array $vpn): array
    {
        $vpn = self::normalize($vpn);

        return [
            'technology'      => $vpn['technology'],
            'groups_id'       => $vpn['groups_id'],
            'auth_method'     => $vpn['auth_method'],
            'has_mfa'         => $vpn['has_mfa'],
            'ike_version'     => $vpn['ike_version'],
            'encryption'      => implode(',', $vpn['encryption']),
            'integrity'       => implode(',', $vpn['integrity']),
            'dh_groups'       => implode(',', $vpn['dh_groups']),
            'pfs'             => $vpn['pfs'],
            'lifetime_phase1' => $vpn['lifetime_phase1'],
            'lifetime_phase2' => $vpn['lifetime_phase2'],
            'tls_versions'    => implode(',', $vpn['tls_versions']),
            'tls_ciphers'     => $vpn['tls_ciphers'],
        ];
    }
}
