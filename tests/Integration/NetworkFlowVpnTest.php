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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Install\NetworkFlowVpnTables;
use GlpiPlugin\Grcmanager\NetworkFlow;
use GlpiPlugin\Grcmanager\NetworkFlowVpn;
use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowVpnRules as Rules;

/**
 * Issue #832 : paramètres VPN enregistrés avec le flux, contrôles affichés, politique de
 * cryptographie et preuve sur A.8.24.
 */
final class NetworkFlowVpnTest extends GrcmanagerIntegrationTestCase
{
    public function testVpnParametersAreSavedCheckedAndPurgedWithTheFlow(): void
    {
        NetworkFlowVpn::setPolicy(null);
        $flow = new NetworkFlow();
        $id = (int) $flow->add([
            'flow_type' => 'remote_access', 'source_label' => 'PHPUnit nomades', 'destination_label' => '10.0.0.0/24',
            'protocol' => 'any', 'ports' => '443', 'justification' => 'Remote work', 'users_id' => 2,
            '_vpn' => [
                'present' => 1, 'technology' => 'ipsec', 'auth_method' => 'psk', 'has_mfa' => 0,
                'ike_version' => 'ikev1_aggressive', 'encryption' => ['3des'], 'dh_groups' => ['2'], 'pfs' => 'no',
            ],
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertSame(1, countElementsInTable(NetworkFlowVpnTables::VPNS, ['plugin_grcmanager_networkflows_id' => $id]));
        $flow->getFromDB($id);
        $checks = $flow->getChecks();
        foreach (
            [Rules::CHECK_NO_MFA, Rules::CHECK_PSK_REMOTE, Rules::CHECK_WEAK_CRYPTO, Rules::CHECK_IKEV1_AGGRESSIVE,
                Rules::CHECK_NO_PFS] as $check
        ) {
            $this->assertContains($check, $checks);
        }

        // Correction sur la fiche : plus aucun contrôle VPN.
        $this->assertTrue($flow->update(['id' => $id, '_vpn' => [
            'present' => 1, 'technology' => 'ipsec', 'auth_method' => 'certificate_login', 'has_mfa' => 1,
            'ike_version' => 'ikev2', 'encryption' => ['aes256gcm'], 'dh_groups' => ['19'], 'pfs' => 'yes',
            'lifetime_phase2' => 3600,
        ]]));
        $flow->getFromDB($id);
        $this->assertSame([], array_intersect($flow->getChecks(), Rules::CHECKS));

        ob_start();
        $flow->showForm($id);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('_vpn[technology]', $html);
        $this->assertStringContainsString('_vpn[has_mfa]', $html);

        $evidence = NetworkFlowVpn::evidence('A.8.24');
        $this->assertNotNull($evidence);
        $this->assertSame('network_flow_vpn', $evidence['sources'][0]['key']);
        $this->assertNull(NetworkFlowVpn::evidence('A.5.1'));

        $this->assertTrue($flow->delete(['id' => $id], true));
        $this->assertSame(0, countElementsInTable(NetworkFlowVpnTables::VPNS, ['plugin_grcmanager_networkflows_id' => $id]));
    }

    public function testPolicyIsSavedAndRestoredToTheAnssiValues(): void
    {
        $policy = NetworkFlowVpn::setPolicy(['encryption' => ['aes256gcm'], 'max_lifetime_phase1' => '86400']);
        $this->assertSame(['aes256gcm'], $policy['encryption']);
        $this->assertSame(86400, NetworkFlowVpn::getPolicy()['max_lifetime_phase1']);
        $this->assertFalse(NetworkFlowVpn::isDefaultPolicy());

        NetworkFlowVpn::setPolicy(null);
        $this->assertTrue(NetworkFlowVpn::isDefaultPolicy());
        $this->assertSame(Rules::normalizePolicy(Rules::DEFAULT_POLICY), NetworkFlowVpn::getPolicy());
    }

    public function testFlowWithoutVpnShowsNoVpnBlock(): void
    {
        $flow = new NetworkFlow();
        $id = (int) $flow->add([
            'flow_type' => 'internal', 'source_label' => 'PHPUnit LAN', 'destination_label' => 'PHPUnit DMZ',
            'protocol' => 'tcp', 'ports' => '443',
        ]);
        $this->assertGreaterThan(0, $id);
        ob_start();
        $flow->showForm($id);
        $this->assertStringNotContainsString('_vpn[technology]', (string) ob_get_clean());
        $flow->getFromDB($id);
        $this->assertSame([], array_intersect($flow->getChecks(), Rules::CHECKS));
    }
}
