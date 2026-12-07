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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Network;

use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowRules;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowVpnRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #832 : paramètres VPN, politique de cryptographie et contrôles. */
final class NetworkFlowVpnRulesTest extends TestCase
{
    /** Tunnel IPsec conforme aux recommandations ANSSI (politique par défaut). */
    private const GOOD_IPSEC = [
        'technology'      => 'ipsec',
        'auth_method'     => 'certificate',
        'ike_version'     => 'ikev2',
        'encryption'      => ['aes256gcm'],
        'integrity'       => [],
        'dh_groups'       => [19],
        'pfs'             => 'yes',
        'lifetime_phase1' => 28800,
        'lifetime_phase2' => 3600,
    ];

    public function testRemoteAccessTypeAndVpnProtocolsAreKnown(): void
    {
        $this->assertSame('remote_access', NetworkFlowRules::normalizeType('REMOTE_ACCESS'));
        foreach (['gre', 'esp', 'wireguard', 'openvpn', 'sslvpn'] as $protocol) {
            $this->assertSame($protocol, NetworkFlowRules::knownProtocol($protocol));
        }
        $this->assertSame('sslvpn', NetworkFlowRules::knownProtocol('SSL VPN'));
        $this->assertSame('wireguard', NetworkFlowRules::knownProtocol('wg'));
        $this->assertSame('ipsec', NetworkFlowRules::knownProtocol('ike'));
        $this->assertSame('ipsec', Rules::technologyFromProtocol('esp'));
        $this->assertSame('', Rules::technologyFromProtocol('tcp'));
    }

    public function testNormalizeKeepsOnlyKnownValues(): void
    {
        $vpn = Rules::normalize([
            'technology'      => 'quantum',
            'auth_method'     => 'psk',
            'has_mfa'         => '1',
            'ike_version'     => 'ikev3',
            'encryption'      => 'aes256gcm, DES,rot13',
            'integrity'       => ['sha1', 'sha256', 'sha256'],
            'dh_groups'       => ['2', '19', '99'],
            'pfs'             => 'maybe',
            'lifetime_phase1' => '-5',
            'lifetime_phase2' => '99999999',
            'tls_versions'    => 'tls12,tls13',
            'tls_ciphers'     => "ECDHE\n-AES",
        ]);
        $this->assertSame('', $vpn['technology']);
        $this->assertSame('psk', $vpn['auth_method']);
        $this->assertSame(1, $vpn['has_mfa']);
        $this->assertSame('', $vpn['ike_version']);
        $this->assertSame(['aes256gcm', 'des'], $vpn['encryption']);
        $this->assertSame(['sha256', 'sha1'], $vpn['integrity']);
        $this->assertSame([2, 19], $vpn['dh_groups']);
        $this->assertSame('', $vpn['pfs']);
        $this->assertSame(0, $vpn['lifetime_phase1']);
        $this->assertSame(Rules::MAX_LIFETIME, $vpn['lifetime_phase2']);
        $this->assertSame(['tls13', 'tls12'], $vpn['tls_versions']);
        $this->assertSame('ECDHE -AES', $vpn['tls_ciphers']);

        $row = Rules::toRow($vpn);
        $this->assertSame('aes256gcm,des', $row['encryption']);
        $this->assertSame('2,19', $row['dh_groups']);
        $this->assertSame($vpn, Rules::normalize($row), 'Aller-retour par les colonnes de la table.');
    }

    public function testDefaultPolicyFollowsTheAnssiNotes(): void
    {
        $policy = Rules::normalizePolicy(null);
        $this->assertSame(['ikev2'], $policy['ike_versions'], 'IPsec R8.');
        $this->assertSame(3600, $policy['max_lifetime_phase2'], 'IPsec R13.');
        $this->assertSame(0, $policy['max_lifetime_phase1'], 'Aucune valeur ANSSI pour la phase 1.');
        $this->assertSame(['tls13', 'tls12'], $policy['tls_versions'], 'TLS R3.');
        foreach ([1, 2, 5, 22, 31] as $group) {
            $this->assertNotContains($group, $policy['dh_groups']);
        }
        foreach ([14, 15, 19, 29] as $group) {
            $this->assertContains($group, $policy['dh_groups'], 'Groupes cités par IPsec R16.');
        }
        foreach (['des', '3des', 'null'] as $weak) {
            $this->assertNotContains($weak, $policy['encryption']);
        }
        $this->assertSame([], Rules::checks('site_tunnel', 'any', self::GOOD_IPSEC, $policy));
    }

    public function testWeakAlgorithmsAndPolicyGapsAreReportedSeparately(): void
    {
        $vpn = ['encryption' => ['3des', 'aes192cbc'], 'integrity' => ['md5'], 'dh_groups' => [2, 5],
            'technology' => 'ipsec', 'ike_version' => 'ikev1_main', 'tls_versions' => ['tls10']];
        $this->assertSame(['3DES', 'MD5', 'DH 2', 'TLS 1.0'], Rules::weakAlgorithms($vpn));
        $this->assertSame(['AES-192-CBC', 'DH 5', 'IKEv1'], Rules::notAllowed($vpn, Rules::DEFAULT_POLICY));

        $checks = Rules::checks('site_tunnel', 'any', $vpn, Rules::DEFAULT_POLICY);
        $this->assertContains(Rules::CHECK_WEAK_CRYPTO, $checks);
        $this->assertContains(Rules::CHECK_NOT_ALLOWED, $checks);
        $this->assertTrue(Rules::isBlocking(Rules::CHECK_WEAK_CRYPTO));
        $this->assertFalse(Rules::isBlocking(Rules::CHECK_NOT_ALLOWED));

        // Une politique élargie par l'organisation fait disparaître l'écart, pas la faiblesse.
        $policy = Rules::DEFAULT_POLICY;
        $policy['encryption'][] = 'aes192cbc';
        $policy['dh_groups'][] = 5;
        $policy['ike_versions'][] = 'ikev1_main';
        $policy['encryption'][] = '3des';
        $checks = Rules::checks('site_tunnel', 'any', $vpn, $policy);
        $this->assertNotContains(Rules::CHECK_NOT_ALLOWED, $checks);
        $this->assertContains(Rules::CHECK_WEAK_CRYPTO, $checks);
    }

    public function testAggressiveModeNoPfsAndLifetimeAreReported(): void
    {
        $vpn = ['ike_version' => 'ikev1_aggressive', 'pfs' => 'no', 'lifetime_phase2' => 28800] + self::GOOD_IPSEC;
        $checks = Rules::checks('partner_tunnel', 'any', $vpn, Rules::DEFAULT_POLICY);
        $this->assertContains(Rules::CHECK_IKEV1_AGGRESSIVE, $checks);
        $this->assertContains(Rules::CHECK_NO_PFS, $checks);
        $this->assertContains(Rules::CHECK_LIFETIME, $checks);

        // Seuil de la phase 1 réglé par l'organisation ; 0 : pas de contrôle.
        $policy = ['max_lifetime_phase1' => 3600] + Rules::DEFAULT_POLICY;
        $this->assertContains(Rules::CHECK_LIFETIME, Rules::checks('site_tunnel', 'any', self::GOOD_IPSEC, $policy));
        $policy = ['max_lifetime_phase2' => 0] + Rules::DEFAULT_POLICY;
        $vpn = ['lifetime_phase2' => 28800] + self::GOOD_IPSEC;
        $this->assertNotContains(Rules::CHECK_LIFETIME, Rules::checks('site_tunnel', 'any', $vpn, $policy));
    }

    public function testRemoteAccessWithoutMfaOrWithSharedKey(): void
    {
        $checks = Rules::checks('remote_access', 'any', [], Rules::DEFAULT_POLICY);
        $this->assertSame([Rules::CHECK_NO_MFA], $checks, 'MFA non déclarée : signalée.');

        $vpn = ['auth_method' => 'psk', 'has_mfa' => 1] + self::GOOD_IPSEC;
        $policy = Rules::DEFAULT_POLICY;
        $this->assertSame([Rules::CHECK_PSK_REMOTE], Rules::checks('remote_access', 'any', $vpn, $policy));
        $this->assertSame([], Rules::checks('site_tunnel', 'any', $vpn, $policy), 'Accès distant seulement.');
    }

    public function testWireguardAndGreHaveNoCryptographicCheck(): void
    {
        $vpn = ['encryption' => ['des'], 'pfs' => 'no'];
        $this->assertSame([], Rules::checks('site_tunnel', 'wireguard', $vpn, Rules::DEFAULT_POLICY));
        $this->assertSame([], Rules::checks('site_tunnel', 'gre', $vpn, Rules::DEFAULT_POLICY));
        $this->assertSame(
            [Rules::CHECK_NO_MFA],
            Rules::checks('remote_access', 'any', ['technology' => 'wireguard'], Rules::DEFAULT_POLICY)
        );
        // OpenVPN : pas de PFS IPsec, mais les versions de TLS sont contrôlées.
        $vpn = ['technology' => 'openvpn', 'pfs' => 'no', 'tls_versions' => ['tls12', 'tls13']];
        $this->assertSame([], Rules::checks('site_tunnel', 'any', $vpn, Rules::DEFAULT_POLICY));
    }

    public function testAppliesToVpnTypesProtocolsOrDeclaredTechnology(): void
    {
        $this->assertTrue(Rules::applies('remote_access', 'tcp', []));
        $this->assertTrue(Rules::applies('internal', 'gre', []));
        $this->assertTrue(Rules::applies('other', 'any', ['technology' => 'openvpn']));
        $this->assertFalse(Rules::applies('internal', 'tcp', []));
    }
}
