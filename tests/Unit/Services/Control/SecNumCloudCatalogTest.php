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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Control;

use GlpiPlugin\Grcmanager\Config\Block\FrameworksNationalBlock;
use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkCatalogMeasures;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudCatalogDefaults as Snc;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1813 : catalogue SecNumCloud v3.2 (ANSSI), perspectives prestataire et client, correspondance
 * avec l'Annexe A et mesures du référentiel. Aucun libellé traduit comparé.
 */
final class SecNumCloudCatalogTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function perspectives(): array
    {
        return ['prestataire' => [Snc::PERSPECTIVE_PROVIDER], 'client' => [Snc::PERSPECTIVE_CUSTOMER]];
    }

    #[DataProvider('perspectives')]
    public function testEveryEntryIsBilingualMappedAndGrouped(string $perspective): void
    {
        $chapters = Snc::chapters($perspective);
        $entries = Snc::entries($perspective);
        self::assertNotEmpty($entries);
        foreach ($entries as $code => $entry) {
            self::assertArrayHasKey($entry['chapter'], $chapters, (string) $code);
            self::assertNotSame('', trim($entry['fr']), "$code fr");
            self::assertNotSame('', trim($entry['en']), "$code en");
            self::assertNotEmpty($entry['annex_a'], (string) $code);
            foreach ($entry['annex_a'] as $annexACode) {
                self::assertArrayHasKey($annexACode, ControlCatalogDefaults::CONTROLS, "$code -> $annexACode");
            }
            foreach ($entry['modules'] as $module) {
                self::assertContains($module, Snc::MODULES, "$code -> $module");
            }
            self::assertStringNotContainsString("\u{2014}", $entry['fr'] . $entry['en'], (string) $code);
        }
        foreach (array_keys($chapters) as $chapter) {
            $used = array_map('strval', array_column($entries, 'chapter'));
            self::assertContains((string) $chapter, $used, "chapitre $chapter vide");
        }
    }

    public function testProviderSectionsFollowTheFramework(): void
    {
        foreach (array_keys(Snc::REQUIREMENTS) as $code) {
            // Numéro de section du référentiel (5.1 à 19.6, 11.2.1...), rangé dans son chapitre.
            self::assertMatchesRegularExpression('/^(\d{1,2})\.\d{1,2}(\.\d)?$/', (string) $code);
            self::assertSame(explode('.', (string) $code)[0], Snc::REQUIREMENTS[$code]['chapter'], (string) $code);
        }
        self::assertArrayHasKey('5.1', Snc::REQUIREMENTS);
        self::assertArrayHasKey('19.6', Snc::REQUIREMENTS);
        self::assertCount(95, Snc::REQUIREMENTS);
        // Protection vis-à-vis du droit extra-européen repérée à part.
        $extraEu = array_keys(array_filter(Snc::REQUIREMENTS, static fn (array $r): bool => !empty($r['extra_eu'])));
        self::assertSame(['5.3', '9.7', '10.6', '19.1', '19.2', '19.6'], array_map('strval', $extraEu));
    }

    public function testCustomerChecksAreJustifiedByTheText(): void
    {
        foreach (Snc::CUSTOMER_CHECKS as $code => $check) {
            self::assertNotEmpty($check['basis'], (string) $code);
            foreach ($check['basis'] as $basis) {
                // Lettre d'une section (« 19.6 a) »), section du chapitre 3 ou lettre de l'annexe 2.
                self::assertMatchesRegularExpression(
                    '/^(\d{1,2}\.\d{1,2}(\.\d)? [a-r]\)|3\.3\.[12]|Annexe 2 [a-i]\))$/',
                    $basis,
                    (string) $code
                );
                if (preg_match('/^(\d{1,2}\.\d{1,2}) /', $basis, $section) === 1 && $section[1] !== '3.3') {
                    self::assertArrayHasKey($section[1], Snc::REQUIREMENTS, "$code -> $basis");
                }
            }
        }
        // Points demandés : qualification, localisation, droit extra-européen, réversibilité.
        foreach (['A2.b', 'A2.c', '19.2', '19.6', '19.1.h', '19.4'] as $code) {
            self::assertArrayHasKey($code, Snc::CUSTOMER_CHECKS);
        }
        self::assertLessThan(count(Snc::REQUIREMENTS), count(Snc::CUSTOMER_CHECKS));
    }

    public function testPerspectiveIsNormalised(): void
    {
        self::assertSame(Snc::PERSPECTIVE_CUSTOMER, Snc::normalizePerspective('customer'));
        self::assertSame(Snc::PERSPECTIVE_PROVIDER, Snc::normalizePerspective('provider'));
        self::assertSame(Snc::PERSPECTIVE_PROVIDER, Snc::normalizePerspective('<script>'));
        self::assertSame(Snc::PERSPECTIVE_PROVIDER, Snc::normalizePerspective(null));
        self::assertSame(Snc::PERSPECTIVE_PROVIDER, Snc::normalizePerspective(['customer']));
        self::assertSame(Snc::REQUIREMENTS, Snc::entries('inconnue'));
    }

    public function testReverseMappingDependsOnThePerspective(): void
    {
        self::assertContains('19.6', Snc::requirementsForControl('A.5.23', Snc::PERSPECTIVE_PROVIDER));
        self::assertContains('A2.b', Snc::requirementsForControl('A.5.19', Snc::PERSPECTIVE_CUSTOMER));
        self::assertNotContains('A2.b', Snc::requirementsForControl('A.5.19', Snc::PERSPECTIVE_PROVIDER));
        self::assertContains('11.2.2', Snc::requirementsForControl('A.7.4', Snc::PERSPECTIVE_PROVIDER));
        self::assertSame([], Snc::requirementsForControl('A.7.4', Snc::PERSPECTIVE_CUSTOMER));
    }

    #[DataProvider('perspectives')]
    public function testCatalogMeasuresFollowThePerspective(string $perspective): void
    {
        $entries = Snc::entries($perspective);
        $measures = FrameworkCatalogMeasures::measures(FrameworkSelection::SECNUMCLOUD, 'en', $perspective);
        self::assertSame(array_map('strval', array_keys($entries)), array_column($measures, 'code'));
        foreach ($measures as $measure) {
            self::assertNotSame('', $measure['title'], $measure['code']);
            self::assertSame($entries[$measure['code']]['annex_a'], $measure['annex_a']);
        }
        // Par défaut : le prestataire.
        self::assertCount(
            count(Snc::REQUIREMENTS),
            FrameworkCatalogMeasures::measures(FrameworkSelection::SECNUMCLOUD, 'en')
        );
    }

    public function testMappingTablesAcceptTheCodesOfBothPerspectives(): void
    {
        $codes = FrameworkCodes::codes(FrameworkSelection::SECNUMCLOUD) ?? [];
        self::assertContains('19.6', $codes);
        self::assertContains('11.2.1', $codes);
        self::assertContains('A2.c', $codes);
        self::assertContains('19.1.h', $codes);
        self::assertSame(count(array_unique($codes)), count($codes));
    }

    public function testOptionalAndInTheAnssiBlock(): void
    {
        self::assertArrayHasKey(FrameworkSelection::SECNUMCLOUD, FrameworkSelection::FRAMEWORKS);
        self::assertContains(FrameworkSelection::SECNUMCLOUD, FrameworkSelection::OPTIONAL);
        $anssi = array_values(array_filter(
            FrameworksNationalBlock::members(),
            static fn (string|array $member): bool => is_array($member) && $member['group'] === 'anssi'
        ));
        self::assertContains(FrameworkSelection::SECNUMCLOUD, $anssi[0]['children'] ?? []);
        self::assertStringStartsWith('https://cyber.gouv.fr/', Snc::SOURCE_URL);
    }
}
