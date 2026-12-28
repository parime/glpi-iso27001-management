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

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\UsFederal;

use GlpiPlugin\Grcmanager\Services\Oscal\OscalProfileImport;
use GlpiPlugin\Grcmanager\Services\UsFederal\Nist80053Catalog as Catalog;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1885 : lignes de base du NIST SP 800-53B et lecture du catalogue importé.
 */
final class Nist80053CatalogTest extends TestCase
{
    /** @return list<array<string, mixed>> exigences importées, au format de CustomFramework */
    private static function rows(string $baseline = Catalog::HIGH): array
    {
        return array_map(static fn (string $id): array => [
            'oscal_id' => $id, 'code' => $id, 'title' => 'T ' . $id, 'description' => 'D ' . $id,
            'is_removed' => 0, 'profile_selection' => '',
        ], Catalog::baseline($baseline));
    }

    public function testBaselinesHaveTheOfficialSizeAndContainEachOther(): void
    {
        $low = Catalog::baseline(Catalog::LOW);
        $moderate = Catalog::baseline(Catalog::MODERATE);
        $high = Catalog::baseline(Catalog::HIGH);
        $this->assertCount(149, $low);
        $this->assertCount(287, $moderate);
        $this->assertCount(370, $high);
        $this->assertSame($high, array_values(array_unique($high)));
        $this->assertSame([], array_diff($low, $moderate));
        $this->assertSame([], array_diff($moderate, $high));
        $this->assertSame([], Catalog::baseline(Catalog::PROFILE));
        foreach ($high as $id) {
            $this->assertMatchesRegularExpression('/^[a-z]{2}-\d{1,2}(\.\d{1,2})?$/', $id);
            $this->assertArrayHasKey(substr($id, 0, 2), Catalog::FAMILIES);
        }
        // Repères lus dans les profils officiels.
        $this->assertContains('ac-2', $low);
        $this->assertNotContains('ac-2.1', $low);
        $this->assertContains('ac-2.1', $moderate);
        $this->assertNotContains('ac-2.11', $moderate);
        $this->assertContains('ac-2.11', $high);
    }

    public function testNumbersFitTheAssessmentTable(): void
    {
        $this->assertSame('AC-2', Catalog::number('ac-2'));
        $this->assertSame('AC-2(11)', Catalog::number('ac-2.11'));
        foreach (Catalog::baseline(Catalog::HIGH) as $id) {
            $this->assertLessThanOrEqual(16, strlen(Catalog::number($id)));
        }
    }

    public function testControlIsRecognisedByItsOscalIdOrItsCode(): void
    {
        foreach (
            [
                [['oscal_id' => 'ac-2.1', 'code' => 'x'], 'ac-2.1'],
                [['oscal_id' => '', 'code' => 'AC-2(1)'], 'ac-2.1'],
                [['code' => ' AC-02(01) '], 'ac-2.1'],
                [['code' => 'AC-10'], 'ac-10'],
                [['code' => 'ZZ-1'], ''],
                [['code' => 'A.5.1'], ''],
                [['code' => '3.1.1'], ''],
                [[], ''],
            ] as [$row, $id]
        ) {
            $this->assertSame($id, Catalog::idOf($row));
        }
    }

    public function testOnlyRevisionFiveIsAccepted(): void
    {
        $rows = self::rows(Catalog::LOW);
        $this->assertTrue(Catalog::isCatalog($rows));
        $this->assertFalse(Catalog::isCatalog(array_slice($rows, 0, 50)));
        $withoutSupplyChain = array_filter($rows, static fn (array $row): bool => $row['code'] !== 'sr-1');
        $this->assertFalse(Catalog::isCatalog(array_values($withoutSupplyChain)));
        $this->assertFalse(Catalog::isCatalog([]));
    }

    public function testSelectionFollowsTheBaselineAndTellsWhatIsMissing(): void
    {
        $rows = self::rows();
        $selection = Catalog::select($rows, Catalog::LOW);
        $this->assertCount(149, $selection['items']);
        $this->assertSame([], $selection['missing']);
        $this->assertSame('T ac-2', $selection['items']['AC-2']['title']);
        $this->assertSame('ac', $selection['items']['AC-2']['family']);
        $this->assertContains('PR.AA', $selection['items']['AC-2']['csf']);

        // Fichier incomplet, et mesure retirée du référentiel à une mise à jour.
        $rows[0]['is_removed'] = 1;
        $selection = Catalog::select($rows, Catalog::LOW);
        $this->assertSame(['AC-1'], $selection['missing']);
        $this->assertArrayNotHasKey('AC-1', $selection['items']);

        $rows[1]['profile_selection'] = OscalProfileImport::SELECTED;
        $selection = Catalog::select($rows, Catalog::PROFILE);
        $this->assertSame(['AC-2'], array_keys($selection['items']));
        $this->assertSame([], $selection['missing']);
    }

    public function testUnknownBaselineFallsBackToModerate(): void
    {
        $this->assertSame(Catalog::HIGH, Catalog::normalizeBaseline('high'));
        foreach ([null, '', 'x', ['low'], 3] as $value) {
            $this->assertSame(Catalog::MODERATE, Catalog::normalizeBaseline($value));
        }
    }
}
