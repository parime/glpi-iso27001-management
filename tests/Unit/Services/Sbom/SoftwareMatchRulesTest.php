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

use GlpiPlugin\Grcmanager\Services\Sbom\SoftwareMatchRules as Rules;
use PHPUnit\Framework\TestCase;

final class SoftwareMatchRulesTest extends TestCase
{
    /** @return list<array{id: int, name: string, manufacturer: string}> */
    private static function park(): array
    {
        return [
            ['id' => 1, 'name' => 'Acme ERP', 'manufacturer' => 'Example Supplier'],
            ['id' => 2, 'name' => 'Acme-ERP', 'manufacturer' => 'Other Vendor'],
            ['id' => 3, 'name' => 'Log4j', 'manufacturer' => ''],
            ['id' => 4, 'name' => 'Viewer', 'manufacturer' => ''],
            ['id' => 5, 'name' => 'Viewer', 'manufacturer' => ''],
        ];
    }

    /**
     * @param array<string, string> $product
     * @return array{status: string, method: string, softwares_id: int, candidates: list<int>}
     */
    private static function match(array $product, array $versions = []): array
    {
        return Rules::match(
            $product + ['name' => '', 'version' => '', 'purl' => '', 'cpe' => '', 'supplier' => ''],
            self::park(),
            ['apache:log4j' => ['Log4j']],
            ['log4j' => 7],
            $versions
        );
    }

    public function testCpeGoesThroughTheAliasesOfTheVulnerabilityWatch(): void
    {
        $result = self::match(['name' => 'log4j-core', 'cpe' => 'cpe:2.3:a:apache:log4j:2.14.1:*:*:*:*:*:*:*']);

        $this->assertSame(Rules::STATUS_MATCHED, $result['status']);
        $this->assertSame(Rules::METHOD_CPE, $result['method']);
        $this->assertSame(3, $result['softwares_id']);
    }

    public function testPurlNameAndNamespaceResolveTwoHomonyms(): void
    {
        $result = self::match(['name' => 'ERP', 'purl' => 'pkg:generic/example-supplier/acme-erp@4.2']);

        $this->assertSame(Rules::STATUS_MATCHED, $result['status'], 'The namespace is the supplier');
        $this->assertSame(Rules::METHOD_PURL, $result['method']);
        $this->assertSame(1, $result['softwares_id']);
        $this->assertSame([1, 2], $result['candidates']);
    }

    public function testNameIsTheLastResort(): void
    {
        $result = self::match(['name' => 'acme erp', 'supplier' => 'Other Vendor']);

        $this->assertSame(Rules::STATUS_MATCHED, $result['status']);
        $this->assertSame(Rules::METHOD_NAME, $result['method']);
        $this->assertSame(2, $result['softwares_id']);
    }

    public function testSeveralCandidatesStayAmbiguousUnlessTheVersionDecides(): void
    {
        $ambiguous = self::match(['name' => 'Viewer', 'version' => '2.0']);
        $this->assertSame(Rules::STATUS_AMBIGUOUS, $ambiguous['status']);
        $this->assertSame(0, $ambiguous['softwares_id']);
        $this->assertSame([4, 5], $ambiguous['candidates']);

        $decided = self::match(['name' => 'Viewer', 'version' => 'v2.0'], [4 => ['1.0'], 5 => ['2.0']]);
        $this->assertSame(Rules::STATUS_MATCHED, $decided['status']);
        $this->assertSame(5, $decided['softwares_id']);
    }

    public function testNothingFound(): void
    {
        $result = self::match(['name' => 'Unknown product', 'purl' => 'pkg:npm/unknown@1.0']);

        $this->assertSame(Rules::STATUS_NOT_FOUND, $result['status']);
        $this->assertSame([], $result['candidates']);
    }

    public function testHelpers(): void
    {
        $this->assertSame('acmeerp', Rules::normalize(' Acme-ERP '));
        $this->assertSame(
            ['namespace' => 'org.apache', 'name' => 'log4j-core'],
            Rules::purlParts('pkg:maven/org.apache/log4j-core@2.1')
        );
        $this->assertSame(['namespace' => '@scope', 'name' => 'a'], Rules::purlParts('pkg:npm/%40scope/a@1'));
        $this->assertNull(Rules::purlParts('pkg:npm'));
        $this->assertSame('pkg:generic/x/erp', Rules::productKey('ERP', 'pkg:generic/x/erp@4.2'));
        $this->assertSame('acmeerp', Rules::productKey('Acme ERP', ''));
        $this->assertSame(12, Rules::versionId('V4.2', [11 => '4.1', 12 => '4.2']));
        $this->assertSame(0, Rules::versionId('', [11 => '']));
    }
}
