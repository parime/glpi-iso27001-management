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

namespace GlpiPlugin\Grcmanager;

use Config;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\NetworkFlowVpnTables;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowRules;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowVpnRules as Rules;
use Html;
use Log;
use Session;

/**
 * Issue #832 : paramètres VPN des flux de la matrice des flux (VPN d'accès à distance, paramètres
 * cryptographiques des tunnels) et politique de cryptographie (algorithmes autorisés, durées de vie
 * maximales). Les règles et les sources ANSSI des valeurs par défaut sont dans NetworkFlowVpnRules.
 *
 * Les paramètres se saisissent sur la fiche du flux (exploitation), la politique dans l'onglet
 * « Parc » de la configuration du plugin (réglage). Rien n'est jamais modifié sur un équipement.
 * Mêmes droits que la matrice des flux.
 */
final class NetworkFlowVpn
{
    /** Clé de configuration (contexte plugin:grcmanager) de la politique de cryptographie, en JSON. */
    public const POLICY_KEY = 'network_flow_crypto_policy';

    /** Mesures dont la fiche porte la preuve : cryptographie, sécurité des services réseau. */
    public const CONTROLS = ['A.8.24', 'A.8.21'];

    /** @var array<int, array<string, mixed>>|null paramètres par flux, lus une fois par requête */
    private static ?array $cache = null;

    /** @var array<string, mixed>|null */
    private static ?array $policyCache = null;

    // ------------------------------------------------------------------ Politique de cryptographie.

    /**
     * @return array{encryption: list<string>, integrity: list<string>, dh_groups: list<int>,
     *     ike_versions: list<string>, tls_versions: list<string>, max_lifetime_phase1: int,
     *     max_lifetime_phase2: int}
     */
    public static function getPolicy(): array
    {
        if (self::$policyCache === null) {
            $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::POLICY_KEY]);
            $stored = json_decode((string) ($values[self::POLICY_KEY] ?? ''), true);
            self::$policyCache = Rules::normalizePolicy(is_array($stored) ? $stored : null);
        }

        /** @var array{encryption: list<string>, integrity: list<string>, dh_groups: list<int>,
         *     ike_versions: list<string>, tls_versions: list<string>, max_lifetime_phase1: int,
         *     max_lifetime_phase2: int} */
        return self::$policyCache;
    }

    /**
     * @param array<mixed>|null $policy valeurs soumises ; null : retour aux valeurs ANSSI
     * @return array<string, mixed> politique enregistrée
     */
    public static function setPolicy(?array $policy): array
    {
        $policy = Rules::normalizePolicy($policy);
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::POLICY_KEY => json_encode($policy)]);
        self::$policyCache = $policy;

        return $policy;
    }

    public static function isDefaultPolicy(): bool
    {
        return self::getPolicy() === Rules::normalizePolicy(Rules::DEFAULT_POLICY);
    }

    public static function canManagePolicy(): bool
    {
        return (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)
            && (bool) Session::haveRight(NetworkFlow::RIGHTNAME, UPDATE);
    }

    // ------------------------------------------------------------------ Paramètres des flux.

    /**
     * Paramètres d'un flux (forme de NetworkFlowVpnRules::normalize()), vides s'il n'en a pas.
     *
     * @return array<string, mixed>
     */
    public static function forFlow(int $flowId): array
    {
        if (self::$cache === null) {
            global $DB;

            self::$cache = [];
            foreach ($DB->request(['FROM' => NetworkFlowVpnTables::VPNS]) as $row) {
                self::$cache[(int) $row['plugin_grcmanager_networkflows_id']] = Rules::normalize($row);
            }
        }

        return self::$cache[$flowId] ?? Rules::normalize([]);
    }

    /**
     * Enregistre les paramètres soumis d'un flux (formulaire ou import) ; une note est ajoutée à
     * l'historique du flux quand ils changent.
     *
     * @param array<mixed> $input
     */
    public static function save(int $flowId, array $input): void
    {
        global $DB;

        if ($flowId <= 0) {
            return;
        }
        $before = Rules::toRow(self::forFlow($flowId));
        $after = Rules::toRow($input);
        if ($before === $after) {
            return;
        }
        $DB->updateOrInsert(
            NetworkFlowVpnTables::VPNS,
            $after + ['date_mod' => Session::getCurrentTime() ?? date('Y-m-d H:i:s')],
            ['plugin_grcmanager_networkflows_id' => $flowId]
        );
        self::$cache = null;
        Log::history($flowId, NetworkFlow::class, [
            0,
            '',
            __('VPN parameters updated', 'grcmanager'),
        ], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }

    public static function delete(int $flowId): void
    {
        global $DB;

        $DB->delete(NetworkFlowVpnTables::VPNS, ['plugin_grcmanager_networkflows_id' => $flowId]);
        self::$cache = null;
    }

    /**
     * Contrôles VPN d'un flux actif (ligne de la table des flux).
     *
     * @param array<string, mixed> $flow
     * @return list<string>
     */
    public static function checks(array $flow): array
    {
        if (isset($flow['is_active']) && (int) $flow['is_active'] === 0) {
            return [];
        }
        $type = NetworkFlowRules::normalizeType($flow['flow_type'] ?? '');
        $protocol = (string) ($flow['protocol'] ?? '');
        $vpn = self::forFlow((int) ($flow['id'] ?? 0));
        if (!Rules::applies($type, $protocol, $vpn)) {
            return [];
        }

        return Rules::checks($type, $protocol, $vpn, self::getPolicy());
    }

    public static function getCheckLabel(string $check): string
    {
        return match ($check) {
            Rules::CHECK_NO_MFA           => __('User VPN without MFA', 'grcmanager'),
            Rules::CHECK_PSK_REMOTE       => __('Shared key on a remote access VPN', 'grcmanager'),
            Rules::CHECK_WEAK_CRYPTO      => __('Weak or obsolete VPN algorithm', 'grcmanager'),
            Rules::CHECK_NOT_ALLOWED      => __('VPN parameter outside the cryptography policy', 'grcmanager'),
            Rules::CHECK_IKEV1_AGGRESSIVE => __('IKEv1 aggressive mode', 'grcmanager'),
            Rules::CHECK_NO_PFS           => __('No perfect forward secrecy (PFS)', 'grcmanager'),
            Rules::CHECK_LIFETIME         => __('VPN key lifetime too long', 'grcmanager'),
            default                       => $check,
        };
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    public static function technologies(): array
    {
        return [
            'ipsec'     => 'IPsec',
            'wireguard' => 'WireGuard',
            'openvpn'   => 'OpenVPN',
            'sslvpn'    => __('SSL VPN', 'grcmanager'),
            'gre'       => __('GRE (no encryption)', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function authMethods(): array
    {
        return [
            'certificate'       => __('Certificate', 'grcmanager'),
            'login'             => __('Login and password (EAP, XAuth, RADIUS, LDAP)', 'grcmanager'),
            'certificate_login' => __('Certificate and login', 'grcmanager'),
            'psk'               => __('Shared key (PSK)', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function ikeVersions(): array
    {
        return [
            'ikev2'            => 'IKEv2',
            'ikev1_main'       => sprintf(__('%s, main mode', 'grcmanager'), 'IKEv1'),
            'ikev1_aggressive' => sprintf(__('%s, aggressive mode', 'grcmanager'), 'IKEv1'),
        ];
    }

    /** @return array<string, string> */
    public static function encryptionChoices(): array
    {
        $choices = Rules::ENCRYPTION;
        $choices['null'] = __('NULL (no encryption)', 'grcmanager');

        return $choices;
    }

    /** @return array<string, string> */
    public static function integrityChoices(): array
    {
        return Rules::INTEGRITY;
    }

    /** @return array<int, string> */
    public static function dhChoices(): array
    {
        $choices = [];
        foreach (Rules::DH_GROUPS as $group => $size) {
            $choices[$group] = $group . ' - ' . $size;
        }

        return $choices;
    }

    /** @return array<string, string> */
    public static function tlsChoices(): array
    {
        $choices = [];
        foreach (Rules::TLS_VERSIONS as $key) {
            $choices[$key] = Rules::tlsLabel($key);
        }

        return $choices;
    }

    /** @return array<string, string> */
    public static function pfsChoices(): array
    {
        return ['yes' => __('Yes'), 'no' => __('No')];
    }

    // ------------------------------------------------------------------ Fiche du flux.

    /**
     * Variables du bloc VPN de la fiche du flux.
     *
     * @param array<string, mixed> $fields champs du flux
     * @return array<string, mixed>
     */
    public static function formData(array $fields, bool $isNew): array
    {
        $flowId = (int) ($fields['id'] ?? 0);
        $vpn = $isNew ? Rules::normalize([]) : self::forFlow($flowId);
        $type = NetworkFlowRules::normalizeType($fields['flow_type'] ?? '');
        $protocol = (string) ($fields['protocol'] ?? '');
        $technology = $vpn['technology'] !== '' ? $vpn['technology'] : Rules::technologyFromProtocol($protocol);
        $policy = self::getPolicy();

        return [
            // Bloc montré pour un nouveau flux et pour un flux qui est (ou décrit) un VPN.
            'show'          => $isNew || Rules::applies($type, $protocol, $vpn),
            'show_remote'   => $isNew || $type === 'remote_access',
            'values'        => $vpn,
            'technology'    => $technology,
            'technologies'  => self::technologies(),
            'auth_methods'  => self::authMethods(),
            'ike_versions'  => self::ikeVersions(),
            'encryption'    => self::encryptionChoices(),
            'integrity'     => self::integrityChoices(),
            'dh_groups'     => self::dhChoices(),
            'tls_versions'  => self::tlsChoices(),
            'pfs_choices'   => self::pfsChoices(),
            'weak'          => $isNew ? [] : Rules::weakAlgorithms($vpn),
            'not_allowed'   => $isNew ? [] : Rules::notAllowed($vpn, $policy),
            'max_lifetime'  => Rules::MAX_LIFETIME,
        ];
    }

    // ------------------------------------------------------------------ Preuve.

    /**
     * Synthèse des VPN actifs des entités de la session : nombre, paramètres renseignés, écarts.
     *
     * @return array{total: int, documented: int, crypto_gaps: int, remote: int, remote_no_mfa: int}
     */
    public static function summary(): array
    {
        global $DB;

        $summary = ['total' => 0, 'documented' => 0, 'crypto_gaps' => 0, 'remote' => 0, 'remote_no_mfa' => 0];
        $flows = [
            'FROM'  => NetworkFlow::getTable(),
            'WHERE' => array_merge(['is_active' => 1], EntityPerimeter::criteria(NetworkFlow::getTable())),
        ];
        $cryptoChecks = array_diff(Rules::CHECKS, [Rules::CHECK_NO_MFA, Rules::CHECK_PSK_REMOTE]);
        foreach ($DB->request($flows) as $row) {
            $type = NetworkFlowRules::normalizeType($row['flow_type']);
            $vpn = self::forFlow((int) $row['id']);
            if (!Rules::applies($type, (string) $row['protocol'], $vpn)) {
                continue;
            }
            $summary['total']++;
            if ($vpn['technology'] !== '' || $vpn['encryption'] !== [] || $vpn['tls_versions'] !== []) {
                $summary['documented']++;
            }
            $checks = self::checks($row);
            if (array_intersect($checks, $cryptoChecks) !== []) {
                $summary['crypto_gaps']++;
            }
            if ($type === 'remote_access') {
                $summary['remote']++;
                if (in_array(Rules::CHECK_NO_MFA, $checks, true)) {
                    $summary['remote_no_mfa']++;
                }
            }
        }

        return $summary;
    }

    /**
     * Preuve des mesures A.8.24 et A.8.21 : VPN décrits dans la matrice des flux, paramètres
     * renseignés, écarts à la politique de cryptographie, VPN d'accès à distance sans MFA. Null si
     * la mesure n'est pas concernée, sans droit, ou sans VPN décrit.
     *
     * @return array{sources: list<array<string, mixed>>}|null
     */
    public static function evidence(string $code): ?array
    {
        if (!in_array($code, self::CONTROLS, true) || !(bool) NetworkFlow::canView()) {
            return null;
        }
        $summary = self::summary();
        if ($summary['total'] === 0) {
            return null;
        }
        $badges = [
            [
                'color' => 'primary',
                'icon'  => 'ti ti-lock-square',
                'text'  => sprintf(
                    __('%1$d VPN described, %2$d with their cryptographic parameters', 'grcmanager'),
                    $summary['total'],
                    $summary['documented']
                ),
            ],
            [
                'color' => $summary['crypto_gaps'] > 0 ? 'danger' : 'success',
                'icon'  => 'ti ti-key',
                'text'  => sprintf(
                    __('%d outside the cryptography policy', 'grcmanager'),
                    $summary['crypto_gaps']
                ),
            ],
        ];
        if ($summary['remote'] > 0) {
            $badges[] = [
                'color' => $summary['remote_no_mfa'] > 0 ? 'warning' : 'success',
                'icon'  => 'ti ti-device-mobile-message',
                'text'  => sprintf(
                    __('%1$d remote access VPN, %2$d without MFA', 'grcmanager'),
                    $summary['remote'],
                    $summary['remote_no_mfa']
                ),
            ];
        }

        return ['sources' => [[
            'key'    => 'network_flow_vpn',
            'icon'   => 'ti ti-lock-square',
            'label'  => __('VPN of the network flow matrix', 'grcmanager'),
            'badges' => $badges,
            'note'   => sprintf(
                __('Cryptography policy: %1$s, checked on %2$s.', 'grcmanager'),
                self::isDefaultPolicy()
                    ? __('ANSSI recommendations (default values)', 'grcmanager')
                    : __('adapted by the organisation', 'grcmanager'),
                Html::convDateTime(Session::getCurrentTime() ?? date('Y-m-d H:i:s'))
            ),
            'url'    => NetworkFlow::getSearchURL(),
            'link'   => __('View the network flows', 'grcmanager'),
        ]]];
    }
}
