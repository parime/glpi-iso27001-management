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

use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskAppetite;
use GlpiPlugin\Grcmanager\Services\Risk\RiskAppetiteRules;

/**
 * Couverture : arbre de la page d'appétence au risque (front/riskappetite.php). Une ligne par
 * famille de risques, l'appétence propre ou héritée, l'approbateur, et le décompte des risques
 * ouverts des entités de la session selon leur position (dans l'appétence, au-dessus, au-delà de la
 * tolérance). Les risques clos et ceux des autres entités ne comptent pas. Aucune assertion sur un
 * texte traduit.
 */
final class RiskAppetiteTreeTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $this->session = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'] ?? '',
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'] ?? 0,
        ];
        $DB->delete(RiskAppetite::getTable(), ['id' => ['>', 0]]);
        RiskAppetite::clearCache();
        $_SESSION['glpi_currenttime'] ??= date('Y-m-d H:i:s');
    }

    protected function tearDown(): void
    {
        global $DB;

        foreach ($this->session as $key => $value) {
            $_SESSION[$key] = $value;
        }
        $DB->delete(RiskAppetite::getTable(), ['id' => ['>', 0]]);
        RiskAppetite::clearCache();
        parent::tearDown();
    }

    /** @param array<string, mixed> $extra */
    private function risk(int $entity, string $probability, string $impact, array $extra = []): int
    {
        $id = (int) (new Risk())->add($extra + [
            'title' => 'Risque fictif arbre ' . bin2hex(random_bytes(3)), 'category' => 'technical',
            'probability' => $probability, 'impact' => $impact, 'entities_id' => $entity,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, mixed>
     */
    private static function familyRow(array $rows, string $family): array
    {
        foreach ($rows as $row) {
            if ($row['family'] === $family && $row['id'] === 0) {
                return $row;
            }
        }

        return [];
    }

    public function testTreeCountsTheOpenRisksOfTheSessionEntitiesByPosition(): void
    {
        $inside = $this->createTestEntity(0, 'PHPUnit arbre appetence ' . bin2hex(random_bytes(3)));
        $outside = $this->createTestEntity(0, 'PHPUnit arbre ailleurs ' . bin2hex(random_bytes(3)));
        RiskAppetite::save(['technical' => [
            'appetite_level' => 'medium', 'tolerance_level' => 'high', 'statement' => 'Seuil fictif',
        ]]);
        $this->risk($outside, 'certain', 'critical');

        $_SESSION['glpiactiveentities'] = [$inside];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$inside]);
        $_SESSION['glpiactive_entity'] = $inside;
        // Base : risques récursifs déjà présents dans les entités parentes.
        $before = self::familyRow(RiskAppetite::treeRows(), 'technical');
        $this->risk($inside, 'certain', 'critical');
        $this->risk($inside, 'rare', 'low');
        $closed = $this->risk($inside, 'certain', 'critical');
        $this->assertTrue((new Risk())->update(['id' => $closed, 'status' => 'closed']));
        $rows = RiskAppetite::treeRows();

        $families = array_unique(array_column($rows, 'family'));
        $this->assertSame(array_keys(Risk::getCategories()), array_values($families));
        $technical = self::familyRow($rows, 'technical');
        $this->assertSame(0, $technical['depth']);
        $this->assertSame('', $technical['code'], 'Une famille n\'a pas de code.');
        $this->assertSame('medium', $technical['appetite']);
        $this->assertSame('high', $technical['tolerance']);
        $this->assertSame('medium', $technical['effective_appetite']);
        $this->assertSame('high', $technical['effective_tolerance']);
        $this->assertSame('', $technical['inherited_from'], 'Appétence propre, rien d\'hérité.');
        $this->assertNotSame('', $technical['approver']);
        $this->assertNotSame('', $technical['approved']);
        $this->assertFalse($technical['custom_family']);
        $delta = static fn (string $key): int => $technical[$key] - $before[$key];
        $this->assertSame(2, $delta('count_total'), 'Le risque clos et celui de l\'autre entité ne comptent pas.');
        $this->assertSame(1, $delta('count_tolerance'));
        $this->assertSame(1, $delta('count_within'));
        $this->assertSame(0, $delta('count_above'));

        // Famille sans appétence : rien de propre ni d'approuvé, aucun risque.
        $people = self::familyRow($rows, 'people');
        $this->assertSame('', $people['appetite']);
        $this->assertSame('', $people['tolerance']);
        $this->assertSame('', $people['statement']);
        $this->assertSame('', $people['approver']);
        $this->assertFalse($people['by_direction']);
        $this->assertSame('', $people['effective_appetite']);
    }

    public function testToleranceFallsBackToTheAppetite(): void
    {
        RiskAppetite::save(['process' => ['appetite_level' => 'low', 'tolerance_level' => '']]);
        $process = self::familyRow(RiskAppetite::treeRows(), 'process');
        $this->assertSame('low', $process['appetite']);
        $this->assertSame('low', $process['effective_tolerance']);
        $this->assertSame(RiskAppetiteRules::ABOVE_TOLERANCE, RiskAppetite::positionFor('process', 'critical'));
    }

    public function testLevelBadges(): void
    {
        $this->assertSame('bg-red-lt', RiskAppetite::levelBadgeData('critical')['class']);
        $this->assertSame('ti-alert-triangle', RiskAppetite::levelBadgeData('high')['icon']);
        $this->assertNull(RiskAppetite::levelBadgeData('low')['icon']);
        $this->assertSame('bg-green-lt', RiskAppetite::levelBadgeData('low')['class']);
        $unknown = RiskAppetite::levelBadgeData('odd');
        $this->assertSame('bg-secondary-lt', $unknown['class']);
        $this->assertSame('odd', $unknown['label'], 'Niveau inconnu affiché tel quel.');
        $this->assertNotSame('', RiskAppetite::levelBadgeData('medium')['label']);
        $this->assertStringEndsWith('riskappetite.php', RiskAppetite::getSearchURL());
    }
}
