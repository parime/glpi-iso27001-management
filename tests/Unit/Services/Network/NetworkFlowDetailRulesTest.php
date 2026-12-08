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

use GlpiPlugin\Grcmanager\Services\Network\NetworkFlowDetailRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #832, lot 2 : protocole applicatif, chiffrement et sites des flux. */
final class NetworkFlowDetailRulesTest extends TestCase
{
    public function testProtocolIsSuggestedFromWellKnownPorts(): void
    {
        $this->assertSame('https', Rules::suggest('443'));
        $this->assertSame('http', Rules::suggest('80,8080'), 'Ports du même protocole.');
        $this->assertSame('snmp', Rules::suggest('161,162'));
        $this->assertSame('', Rules::suggest('80,443'), 'Protocoles différents : rien de proposé.');
        $this->assertSame('', Rules::suggest('8000-8100'), 'Plage : rien de proposé.');
        $this->assertSame('', Rules::suggest('any'));
        $this->assertSame('', Rules::suggest('12345'), 'Port inconnu.');
    }

    public function testEnteredValuesWinOverTheDeducedOnes(): void
    {
        $this->assertSame('telnet', Rules::effectiveProtocol([], '23'));
        $this->assertSame('ssh', Rules::effectiveProtocol(['app_protocol' => 'ssh'], '23'));
        $this->assertSame('no', Rules::effectiveEncryption([], '23'));
        $this->assertSame('yes', Rules::effectiveEncryption(['is_encrypted' => 'yes'], '80'), 'Saisie prioritaire.');
        $this->assertSame('', Rules::effectiveEncryption([], '3306'), 'Chiffrement optionnel : inconnu.');
        $this->assertSame('', Rules::effectiveEncryption([], 'any'));
    }

    public function testNormalizeRejectsUnknownValues(): void
    {
        $this->assertSame([
            'app_protocol'             => '',
            'is_encrypted'             => '',
            'source_locations_id'      => 0,
            'destination_locations_id' => 3,
        ], Rules::normalize([
            'app_protocol'             => '<script>',
            'is_encrypted'             => 'maybe',
            'source_locations_id'      => -4,
            'destination_locations_id' => '3',
        ]));
        $this->assertSame('https', Rules::normalize(['app_protocol' => ' HTTPS '])['app_protocol']);
    }

    public function testCleartextChecks(): void
    {
        $this->assertSame(
            [Rules::CHECK_CLEARTEXT_INTERNET],
            Rules::checks('internet_publication', '80', []),
            'HTTP publié sur Internet.'
        );
        $this->assertSame([], Rules::checks('internet_publication', '443', []));
        $this->assertSame(
            [Rules::CHECK_CLEARTEXT_INTERNET, Rules::CHECK_CLEARTEXT_ADMIN],
            Rules::checks('internet_publication', '23', []),
            'Telnet publié : les deux contrôles.'
        );
        $this->assertSame([Rules::CHECK_CLEARTEXT_ADMIN], Rules::checks('internal', '5900', []), 'VNC interne.');
        $this->assertSame(
            [Rules::CHECK_CLEARTEXT_ADMIN],
            Rules::checks('admin_access', '80', []),
            'Flux d\'administration.'
        );
        $this->assertSame([], Rules::checks('internal', '80', []), 'HTTP interne : pas de contrôle.');
        $this->assertSame([], Rules::checks('internal', '3306', []), 'Chiffrement inconnu : rien de signalé.');
        $this->assertSame(
            [Rules::CHECK_CLEARTEXT_ADMIN],
            Rules::checks('internal', '3306', ['app_protocol' => 'telnet']),
            'Protocole saisi.'
        );
        $this->assertSame([], Rules::checks('admin_access', '23', ['is_encrypted' => 'yes']), 'Chiffrement déclaré.');
        $this->assertFalse(Rules::isBlocking(Rules::CHECK_CLEARTEXT_INTERNET), 'Souvent une simple redirection.');
        $this->assertFalse(Rules::isBlocking(Rules::CHECK_CLEARTEXT_ADMIN));
    }

    public function testImportedColumns(): void
    {
        $this->assertSame('ssh', Rules::protocolFromText('SSH / SFTP'));
        $this->assertSame('https', Rules::protocolFromText('https'));
        $this->assertSame('winrm_https', Rules::protocolFromText('WinRM (HTTPS)'));
        $this->assertSame('', Rules::protocolFromText('gopher'));
        $this->assertSame('yes', Rules::encryptionFromText('Oui'));
        $this->assertSame('no', Rules::encryptionFromText('non'));
        $this->assertSame('', Rules::encryptionFromText(''));
    }

    public function testInterSite(): void
    {
        $this->assertTrue(Rules::isInterSite(1, 2));
        $this->assertFalse(Rules::isInterSite(1, 1));
        $this->assertFalse(Rules::isInterSite(0, 2), 'Site inconnu : pas inter-sites.');
    }
}
