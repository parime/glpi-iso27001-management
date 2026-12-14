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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Access;

use GlpiPlugin\Grcmanager\Services\Access\UpnDomainRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1544 : domaines UPN autorisés pour le suivi MFA d'Entra ID.
 */
final class UpnDomainRulesTest extends TestCase
{
    public function testParseNormalisesAndReportsInvalidEntries(): void
    {
        $parsed = UpnDomainRules::parse(" Contoso.COM, @fabrikam.fr;contoso.com\nnot a domain\n\n-bad-.fr x");
        $this->assertSame(['contoso.com', 'fabrikam.fr'], $parsed['domains']);
        $this->assertSame(['not', 'a', 'domain', '-bad-.fr', 'x'], $parsed['invalid']);
        $this->assertSame(['domains' => [], 'invalid' => []], UpnDomainRules::parse('   '));
        $this->assertSame(['filiale.contoso.co.uk'], UpnDomainRules::parse('filiale.contoso.co.uk')['domains']);
    }

    public function testEmptyListKeepsEveryAccount(): void
    {
        $this->assertTrue(UpnDomainRules::allows('alice@autre.com', []));
        $this->assertTrue(UpnDomainRules::allows('sans-arobase', []));
    }

    public function testCaseIsIgnored(): void
    {
        $this->assertTrue(UpnDomainRules::allows('Alice.Martin@CONTOSO.com', ['contoso.com']));
        $this->assertSame('contoso.com', UpnDomainRules::domainOf('Alice@Contoso.Com '));
    }

    public function testSubdomainsAndLookAlikesAreRefused(): void
    {
        $domains = ['contoso.com'];
        $this->assertFalse(UpnDomainRules::allows('bob@filiale.contoso.com', $domains));
        $this->assertFalse(UpnDomainRules::allows('bob@contoso.com.evil.net', $domains));
        $this->assertFalse(UpnDomainRules::allows('bob@notcontoso.com', $domains));
        $this->assertFalse(UpnDomainRules::allows('contoso.com', $domains));
        // Le dernier @ compte : un compte invité (#EXT#) garde le domaine du locataire.
        $this->assertTrue(UpnDomainRules::allows('bob_partenaire.fr#EXT#@contoso.com', $domains));
        $this->assertTrue(UpnDomainRules::allows('bob@filiale.contoso.com', ['contoso.com', 'filiale.contoso.com']));
    }

    public function testFilterKeepsOnlyAllowedRowsAndCountsTheOthers(): void
    {
        $rows = [
            ['account' => 'a@contoso.com'],
            ['account' => 'b@fabrikam.fr'],
            ['account' => 'c@CONTOSO.COM'],
        ];
        $this->assertSame(
            ['rows' => [$rows[0], $rows[2]], 'excluded' => 1],
            UpnDomainRules::filter($rows, ['contoso.com'])
        );
        $this->assertSame(['rows' => $rows, 'excluded' => 0], UpnDomainRules::filter($rows, []));
    }
}
