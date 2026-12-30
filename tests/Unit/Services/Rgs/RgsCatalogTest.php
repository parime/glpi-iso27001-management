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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Rgs;

use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Ii901\Ii901Catalog;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Rgs\RgsCatalog as Catalog;
use GlpiPlugin\Grcmanager\Services\Rgs\RgsRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1882 : catalogue et règles du registre RGS 2.0.
 */
final class RgsCatalogTest extends TestCase
{
    /** Numérotation du corps du RGS 2.0, chapitre par chapitre, relevée sur le document. */
    private const CHAPTERS = [
        'chap1' => ['Chap. 1'],
        'chap2' => ['2.1', '2.2', '2.3', '2.4', '2.5'],
        'chap3' => ['3.1', '3.2 a', '3.2 a.1', '3.2 a.2', '3.2 a.3', '3.2 b', '3.2 c'],
        'chap4' => ['Chap. 4'],
        'chap5' => ['5.1', '5.2'],
        'chap6' => ['6.1', '6.2', '6.3', '6.4'],
        'chap7' => [
            '7.1 a', '7.1 b', '7.1 c', '7.2', '7.3', '7.4', '7.5', '7.6', '7.7', '7.8', '7.9', '7.10', '7.11',
            '7.12', '7.13',
        ],
    ];

    public function testCatalogFollowsTheNumberingOfTheText(): void
    {
        $chapters = [];
        foreach (array_keys(Catalog::rules()) as $code) {
            $chapters[Catalog::themeOf($code)][] = $code;
            $this->assertSame(0, Catalog::objective($code));
        }
        $this->assertSame(self::CHAPTERS, $chapters);
        $this->assertSame(array_keys(self::CHAPTERS), array_keys(Catalog::THEMES));
        $this->assertSame(array_merge(...array_values(self::CHAPTERS)), Rules::codes(Rules::PROFILE_ALL));
        $this->assertSame(array_keys(Catalog::rules()), FrameworkCodes::codes(FrameworkSelection::RGS));
        $this->assertContains(FrameworkSelection::RGS, FrameworkSelection::OPTIONAL);
    }

    public function testEveryEntryHasItsOwnTitleAndKnownControls(): void
    {
        $titles = [];
        foreach (Catalog::rules() as $code => $rule) {
            foreach (['fr', 'en'] as $language) {
                $title = Catalog::title($code, $language);
                $this->assertNotSame('', $title, $code);
                $this->assertStringNotContainsString("\u{2014}", $title, $code);
                $titles[] = $title;
            }
            $this->assertNotSame([], $rule['annex_a'], $code);
            foreach ($rule['annex_a'] as $control) {
                $this->assertArrayHasKey($control, ControlCatalogDefaults::CONTROLS, $code);
                $this->assertContains($code, Catalog::rulesForControl($control));
            }
            $this->assertNotSame('', Catalog::themeTitle(Catalog::themeOf($code), 'fr'), $code);
        }
        $this->assertSame($titles, array_values(array_unique($titles)));
    }

    public function testCataloguesDoNotMix(): void
    {
        $this->assertCount(35, Catalog::rules());
        $this->assertCount(196, Ii901Catalog::rules());
        $this->assertSame('', Catalog::title('Art. 5'));
        $this->assertSame('', Ii901Catalog::title('2.4'));
        $this->assertSame('RGS 2.0', Catalog::sources()['law']);
        $this->assertArrayHasKey('legal_url', Catalog::sources());
        $this->assertArrayNotHasKey('legal_url', Ii901Catalog::sources());
    }

    public function testOnlyTheKnownProfileIsAccepted(): void
    {
        $this->assertSame(Rules::PROFILE_ALL, Rules::normalizeProfile('all'));
        foreach (['restricted', '', null, ['all']] as $value) {
            $this->assertSame('', Rules::normalizeProfile($value));
        }
        $this->assertSame([], Rules::codes('restricted'));
        $rows = Rules::inProfile([['code' => '7.10'], ['code' => 'Art. 5'], ['code' => '2.4']], Rules::PROFILE_ALL);
        $this->assertSame(['2.4', '7.10'], array_column($rows, 'code'));
        $this->assertSame(2, Rules::summary($rows, '2020-06-01')['applicable']);
    }

    public function testNeighboursShareAnAnnexAControl(): void
    {
        $related = Catalog::neighbours('7.12', SecNumCloudCatalogDefaults::PERSPECTIVE_PROVIDER);
        $this->assertNotSame([], $related[FrameworkSelection::ANSSI]);
        $this->assertSame([], Catalog::neighbours('9.9', SecNumCloudCatalogDefaults::PERSPECTIVE_PROVIDER));
    }
}
