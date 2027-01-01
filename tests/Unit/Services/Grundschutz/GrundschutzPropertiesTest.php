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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Grundschutz;

use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Grundschutz\GrundschutzProperties as Properties;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1873 : propriétés du BSI dans un catalogue OSCAL. Exigences, textes et catégories inventés ; seuls les
 * noms et valeurs de propriétés sont ceux de la documentation officielle.
 */
final class GrundschutzPropertiesTest extends TestCase
{
    /**
     * @param array<string, string> $values
     * @return list<array<string, string>>
     */
    private static function props(array $values, string $namespace = Properties::PROP_NAMESPACE . 'x.csv'): array
    {
        $props = [];
        foreach ($values as $name => $value) {
            $props[] = ['name' => $name, 'value' => $value, 'ns' => $namespace];
        }

        return $props;
    }

    /** @param list<array<string, mixed>> $controls */
    private static function catalog(array $controls): string
    {
        return (string) json_encode(['catalog' => [
            'uuid'     => '11111111-1111-4111-8111-111111111111',
            'metadata' => [
                'title' => 'Catalogue inventé', 'last-modified' => '2026-01-01T00:00:00Z', 'version' => '1',
                'oscal-version' => '1.2.3',
            ],
            'groups'   => [[
                'id' => '_g1', 'title' => 'Module inventé', 'props' => [['name' => 'label', 'value' => 'XX']],
                'groups' => [['id' => '_g2', 'title' => 'Thème inventé', 'controls' => $controls]],
            ]],
        ]]);
    }

    public function testCatalogRowsCarryTheProperties(): void
    {
        $parsed = OscalCatalogImport::parse(self::catalog([
            [
                'id' => '_c1', 'title' => 'Exigence une', 'props' => self::props(['sec_level' => 'erhöht']),
                'parts' => [['name' => 'statement', 'prose' => 'Texte.', 'props' => self::props([
                    'modal_verb' => 'SOLLTE', 'target_object_categories' => 'Alpha, Beta,Alpha',
                ])]],
            ],
            [
                'id' => '_c2', 'title' => 'Exigence deux', 'props' => self::props(['sec_level' => 'normal-SdT']),
                'parts' => [['name' => 'statement', 'prose' => 'Texte.', 'props' => self::props([
                    'modal_verb' => 'AUTRE',
                ])]],
            ],
            ['id' => '_c3', 'title' => 'Exigence trois'],
        ]), []);
        $this->assertSame([], $parsed['errors']);
        $fields = static fn (int $index): array => array_intersect_key(
            $parsed['rows'][$index],
            array_flip(Properties::FIELDS)
        );
        $this->assertSame([
            'module' => 'XX Module inventé', 'obligation' => 'should', 'security_level' => 'high',
            'target_categories' => '["Alpha","Beta"]',
        ], $fields(0));
        $this->assertSame([
            'module' => 'XX Module inventé', 'obligation' => '', 'security_level' => 'normal',
            'target_categories' => '',
        ], $fields(1));
        $this->assertSame([], $fields(2));
        $this->assertSame('Thème inventé', $parsed['rows'][0]['theme']);
        $this->assertTrue(Properties::areIn($parsed['rows']));

        $plan = CustomFrameworkSync::plan([7 => [
            'code' => '_c1', 'theme' => 'Thème inventé', 'title' => 'Exigence une', 'description' => 'Texte.',
            'annex_a' => '', 'rank' => 1, 'is_removed' => 0, 'oscal_id' => '_c1',
        ]], [$parsed['rows'][0]]);
        $this->assertSame(CustomFrameworkSync::UPDATE, $plan[0]['action']);
        $this->assertSame(Properties::FIELDS, $plan[0]['changed']);
    }

    public function testOtherPublishersAreIgnored(): void
    {
        $control = json_decode((string) json_encode([
            'props' => self::props(['sec_level' => 'erhöht'], 'https://example.org/ns'),
            'parts' => [['name' => 'guidance', 'props' => self::props(['modal_verb' => 'MUSS'])]],
        ]));
        $this->assertSame([], Properties::read($control, 'M'));
        $this->assertFalse(Properties::areIn([['code' => 'A'], ['obligation' => '', 'security_level' => '']]));
    }

    public function testListsAreStoredAsJson(): void
    {
        $this->assertSame('["a, b","é"]', Properties::encode([' a, b ', '', 'é', 'é', ['x']]));
        $this->assertSame('', Properties::encode(['', ' ']));
        $this->assertSame(['a, b', 'é'], Properties::decode('["a, b","é",3]'));
        $this->assertSame([], Properties::decode('pas du json'));
        $this->assertSame([], Properties::decode(null));
    }
}
