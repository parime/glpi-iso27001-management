<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

namespace GlpiPlugin\Grcmanager\Tests\Services\Mcp;

use GlpiPlugin\Grcmanager\Services\Mcp\McpRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #876 : règles du serveur MCP (Origin, jeton, curseur, réglages, débit).
 */
final class McpRulesTest extends TestCase
{
    public function testOriginIsComparedToTheConfiguredAddressOnly(): void
    {
        $allowed = [McpRules::origin('https://glpi.example.com/glpi')];
        $this->assertSame('https://glpi.example.com', $allowed[0]);
        $this->assertTrue(McpRules::originAllowed(null, $allowed), 'Client hors navigateur : pas d\'Origin.');
        $this->assertTrue(McpRules::originAllowed('https://GLPI.example.com:443', $allowed));
        $this->assertFalse(McpRules::originAllowed('https://evil.example.net', $allowed));
        $this->assertFalse(McpRules::originAllowed('http://glpi.example.com', $allowed), 'Autre schéma.');
        $this->assertFalse(McpRules::originAllowed('https://glpi.example.com:8443', $allowed), 'Autre port.');
        $this->assertFalse(McpRules::originAllowed('null', $allowed));
        $this->assertFalse(McpRules::originAllowed('', $allowed));
        $this->assertNull(McpRules::origin('javascript:alert(1)'));
    }

    public function testBearerTokenComesOnlyFromTheHeader(): void
    {
        $token = McpRules::formatToken(12, str_repeat('ab', 32));
        $this->assertSame($token, McpRules::bearer('Bearer ' . $token));
        $this->assertSame($token, McpRules::bearer('bearer ' . $token));
        $this->assertNull(McpRules::bearer(null));
        $this->assertNull(McpRules::bearer('Basic Z2xwaTpnbHBp'));
        $this->assertNull(McpRules::bearer('Bearer'));
        $this->assertNull(McpRules::bearer("Bearer a\nb"));
        $this->assertSame(['id' => 12, 'secret' => str_repeat('ab', 32)], McpRules::parseToken($token));
        $this->assertNull(McpRules::parseToken('glpigrc_0_' . str_repeat('ab', 32)));
        $this->assertNull(McpRules::parseToken('glpigrc_12_' . str_repeat('AB', 32)));
        $this->assertNull(McpRules::parseToken('12.' . str_repeat('ab', 32)), 'Jeton du calendrier refusé.');
        $this->assertSame(64, strlen(McpRules::hashSecret('x')));
    }

    public function testHeaderValues(): void
    {
        $this->assertSame('tools', McpRules::decodeHeaderValue('tools'));
        $this->assertSame('Hello, 世界', McpRules::decodeHeaderValue('=?base64?SGVsbG8sIOS4lueVjA==?='));
        $this->assertNull(McpRules::decodeHeaderValue('=?base64?***?='));
        $this->assertNull(McpRules::decodeHeaderValue("a\r\nb"));
    }

    public function testCursorRoundTripAndRejection(): void
    {
        $cursor = McpRules::encodeCursor(1234);
        $this->assertSame(1234, McpRules::decodeCursor($cursor));
        $this->assertNull(McpRules::decodeCursor('abc'));
        $this->assertNull(McpRules::decodeCursor(McpRules::encodeCursor(0)));
        $this->assertNull(McpRules::decodeCursor(rtrim(base64_encode('grc:1 OR 1=1'), '=')));
    }

    public function testScopesAndBounds(): void
    {
        $this->assertSame(McpRules::DEFAULT_SCOPES, McpRules::decodeScopes(null));
        $this->assertNotContains(McpRules::SCOPE_INCIDENTS, McpRules::DEFAULT_SCOPES, 'Incidents : choix explicite.');
        $this->assertSame([], McpRules::decodeScopes('[]'));
        $this->assertSame([], McpRules::decodeScopes('{abîmé'), 'Réglage illisible : rien n\'est exposé.');
        $this->assertSame([], McpRules::decodeScopes('"risks"'));
        $this->assertSame(['risks', 'incidents'], McpRules::decodeScopes('["incidents","users","risks"]'));
        $this->assertSame(60, McpRules::bounded('x', 60, 1, 600));
        $this->assertSame(600, McpRules::bounded(10000, 60, 1, 600));
        $this->assertSame(1, McpRules::bounded(-5, 60, 1, 600));
    }

    public function testFixedWindowThrottle(): void
    {
        $first = McpRules::throttle(null, '2026-01-10 10:00:00', 2, 60);
        $this->assertTrue($first['allowed']);
        $second = McpRules::throttle($first, '2026-01-10 10:00:10', 2, 60);
        $this->assertTrue($second['allowed']);
        $third = McpRules::throttle($second, '2026-01-10 10:00:20', 2, 60);
        $this->assertFalse($third['allowed']);
        $this->assertSame(40, $third['retry_after']);
        $this->assertTrue(McpRules::throttle($third, '2026-01-10 10:01:00', 2, 60)['allowed'], 'Nouvelle fenêtre.');
    }

    public function testTheNameOfTheLinkedIncidentLeavesEveryText(): void
    {
        $texts = [
            'title'       => 'Fix CVE-2026-12345 (incident "Panne (site A)")',
            'description' => "Plan for CVE-2026-12345, incident \"panne (site a)\".\n\nVendor text.",
            'root_cause'  => 'Panne (site A) : patch missing',
            'correction'  => 'Nothing to hide',
        ];
        $masked = McpRules::maskIncidentName($texts, 'Panne (site A)', 'CVE-2026-12345');
        $this->assertStringNotContainsStringIgnoringCase('site a', implode(' ', $masked));
        $this->assertStringContainsString(McpRules::HIDDEN_INCIDENT, $masked['title']);
        $this->assertStringContainsString('Vendor text.', $masked['description']);
        $this->assertSame('Nothing to hide', $masked['correction']);

        // Incident renommé ou supprimé : le nom écrit dans la fiche n'est plus connu.
        foreach (['', 'Another name'] as $name) {
            $masked = McpRules::maskIncidentName($texts, $name, 'CVE-2026-12345');
            $this->assertSame('CVE-2026-12345', $masked['title']);
            $this->assertSame('Vendor text.', $masked['description']);
        }

        // Sans CVE, le texte n'est pas celui que GRC Manager compose : seul le nom est retiré.
        $free = ['title' => 'Pannes, a review', 'description' => 'Panne: to review'];
        $this->assertSame(
            ['title' => 'Pannes, a review', 'description' => McpRules::HIDDEN_INCIDENT . ': to review'],
            McpRules::maskIncidentName($free, 'Panne', '')
        );
        $this->assertSame($free, McpRules::maskIncidentName($free, '', ''));
    }
}
