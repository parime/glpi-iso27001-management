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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Sbom;

use GlpiPlugin\Grcmanager\Services\Sbom\LicensePolicyRules as Rules;
use GlpiPlugin\Grcmanager\Services\Sbom\SpdxExpression;
use GlpiPlugin\Grcmanager\Services\Sbom\SpdxLicenseList;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1446 : expressions SPDX (spécification 2.3, annexe D) et règles de licence.
 */
final class LicensePolicyRulesTest extends TestCase
{
    public function testEmbeddedListIsTheOfficialOne(): void
    {
        $this->assertMatchesRegularExpression('/^\d+\.\d+(\.\d+)?$/', SpdxLicenseList::version());
        $this->assertSame('MIT', SpdxLicenseList::canonicalLicense('mit'), 'D.2: identifiers are case-insensitive');
        $this->assertSame('Apache-2.0', SpdxLicenseList::canonicalLicense('APACHE-2.0'));
        $this->assertSame('Classpath-exception-2.0', SpdxLicenseList::canonicalException('classpath-exception-2.0'));
        $this->assertNull(SpdxLicenseList::canonicalLicense('Not-A-License-1.0'));
        $this->assertTrue(SpdxLicenseList::isDeprecated('GPL-2.0'), 'Deprecated identifier of the list');
        $this->assertFalse(SpdxLicenseList::isDeprecated('GPL-2.0-only'));
        $this->assertSame('https://spdx.org/licenses/MIT.html', SpdxLicenseList::url('MIT'));
        foreach (SpdxLicenseList::FAMILIES as $family => $ids) {
            foreach ($ids as $id) {
                $this->assertSame($id, SpdxLicenseList::canonicalLicense($id), $family . ': ' . $id);
            }
        }
    }

    public function testParseFollowsAnnexD(): void
    {
        $tree = SpdxExpression::parse('LGPL-2.1-only OR BSD-3-Clause AND MIT');
        $this->assertNotNull($tree);
        // D.4.5 : AND avant OR.
        $this->assertSame('or', $tree['type']);
        $this->assertSame('and', $tree['args'][1]['type']);

        $tree = SpdxExpression::parse('MIT AND (LGPL-2.1-or-later OR BSD-3-Clause)');
        $this->assertNotNull($tree);
        $this->assertSame('and', $tree['type']);
        $this->assertSame('or', $tree['args'][1]['type']);

        $leaf = SpdxExpression::parse('gpl-2.0-or-later WITH bison-exception-2.2');
        $this->assertNotNull($leaf);
        $this->assertSame('GPL-2.0-or-later WITH Bison-exception-2.2', SpdxExpression::leafText($leaf));
        $this->assertTrue($leaf['exception_known']);

        $plus = SpdxExpression::parse('CDDL-1.0+');
        $this->assertNotNull($plus);
        $this->assertTrue($plus['plus']);
        $this->assertSame('CDDL-1.0', $plus['id']);

        $ref = SpdxExpression::parse('DocumentRef-spdx-tool-1.2:LicenseRef-MIT-Style-2');
        $this->assertNotNull($ref);
        $this->assertTrue($ref['ref']);

        foreach (
            [
                '', 'MIT and Apache-2.0', 'MIT AND', '(MIT', 'MIT)', '(MIT OR Apache-2.0) WITH Classpath-exception-2.0',
                'LicenseRef-x WITH Classpath-exception-2.0', 'MIT +', 'Apache 2.0 License', 'AND MIT', 'WITH',
            ] as $invalid
        ) {
            $this->assertNull(SpdxExpression::parse($invalid), 'Not an SPDX expression: ' . $invalid);
        }
        $this->assertNull(SpdxExpression::parse(str_repeat('(', 40) . 'MIT' . str_repeat(')', 40)), 'Depth limit');
    }

    public function testCanonicalKeys(): void
    {
        $this->assertSame('MIT', Rules::canonicalKey(' mit '));
        $this->assertSame(
            'GPL-2.0-only WITH Classpath-exception-2.0',
            Rules::canonicalKey('GPL-2.0-only  WITH classpath-exception-2.0')
        );
        $this->assertSame('LicenseRef-Acme-Proprietary', Rules::canonicalKey('LicenseRef-Acme-Proprietary'));
        $this->assertNull(Rules::canonicalKey('MIT OR Apache-2.0'), 'A rule is about one licence');
        $this->assertNull(Rules::canonicalKey('MIT+'));
        $this->assertNull(Rules::canonicalKey('Unknown-License-9'));
        $this->assertNull(Rules::canonicalKey('MIT WITH Unknown-exception'));

        $parsed = Rules::parseKeys("MIT, apache-2.0\nNope-1.0;MIT");
        $this->assertSame(['MIT', 'Apache-2.0'], $parsed['keys']);
        $this->assertSame(['Nope-1.0'], $parsed['invalid']);
    }

    public function testNormalizePolicy(): void
    {
        $policy = Rules::normalizePolicy([
            'default' => 'bogus',
            'rules'   => [
                'mit' => Rules::ALLOWED, 'GPL-3.0-only' => Rules::FORBIDDEN, 'x' => Rules::ALLOWED,
                'BSD-3-Clause' => 'maybe',
            ],
        ]);
        $this->assertSame(Rules::REVIEW, $policy['default']);
        $this->assertSame(['GPL-3.0-only' => Rules::FORBIDDEN, 'MIT' => Rules::ALLOWED], $policy['rules']);
        $this->assertSame(['default' => Rules::REVIEW, 'rules' => []], Rules::normalizePolicy(null));
    }

    public function testEvaluate(): void
    {
        $policy = Rules::normalizePolicy([
            'default' => Rules::REVIEW,
            'rules'   => [
                'MIT'                                       => Rules::ALLOWED,
                'Apache-2.0'                                => Rules::ALLOWED,
                'GPL-2.0-only'                              => Rules::FORBIDDEN,
                'GPL-2.0-only WITH Classpath-exception-2.0' => Rules::ALLOWED,
                'AGPL-3.0-only'                             => Rules::FORBIDDEN,
                'LicenseRef-Acme'                           => Rules::ALLOWED,
            ],
        ]);
        $status = static fn (string $licenses): string => Rules::evaluate($licenses, $policy)['status'];

        $this->assertSame(Rules::ALLOWED, $status('MIT'));
        $this->assertSame(Rules::ALLOWED, $status('mit'));
        $this->assertSame(Rules::REVIEW, $status('BSD-3-Clause'), 'No rule: default status');
        $this->assertSame(Rules::FORBIDDEN, $status('MIT AND AGPL-3.0-only'), 'AND: both apply');
        $this->assertSame(Rules::ALLOWED, $status('MIT OR AGPL-3.0-only'), 'OR: the organisation chooses');
        $this->assertSame(Rules::FORBIDDEN, $status('AGPL-3.0-only OR GPL-2.0-only'));
        $this->assertSame(Rules::REVIEW, $status('AGPL-3.0-only OR BSD-3-Clause'));
        $this->assertSame(Rules::ALLOWED, $status('GPL-2.0-only WITH Classpath-exception-2.0'), 'Rule of the pair');
        $this->assertSame(Rules::FORBIDDEN, $status('GPL-2.0-only WITH Bison-exception-2.2'), 'Rule of the licence');
        $this->assertSame(Rules::FORBIDDEN, $status('GPL-2.0-only+'), '"+" follows the named licence');
        $this->assertSame(Rules::ALLOWED, $status('LicenseRef-acme'));
        $this->assertSame(Rules::FORBIDDEN, $status('MIT, AGPL-3.0-only'), 'Several CycloneDX entries: each applies');
        $this->assertSame(Rules::NONE, $status(''));
        $this->assertSame(Rules::NONE, $status(' , '));

        $invalid = Rules::evaluate('MIT and Apache-2.0', $policy);
        $this->assertSame(Rules::REVIEW, $invalid['status'], 'An unreadable expression is never allowed');
        $this->assertTrue($invalid['invalid']);

        $result = Rules::evaluate('(MIT OR GPL-2.0) AND Unknown-1.0', $policy);
        $texts = array_column($result['licenses'], null, 'text');
        $this->assertTrue($texts['MIT']['rule']);
        $this->assertTrue($texts['GPL-2.0']['deprecated']);
        $this->assertFalse($texts['Unknown-1.0']['known']);
        $this->assertSame(Rules::REVIEW, $result['status']);
    }

    public function testCounts(): void
    {
        $this->assertSame(
            ['allowed' => 1, 'review' => 0, 'forbidden' => 2, 'none' => 1, 'waived' => 1, 'total' => 5],
            Rules::counts([Rules::FORBIDDEN, Rules::ALLOWED, Rules::FORBIDDEN, Rules::NONE, Rules::WAIVED])
        );
    }
}
