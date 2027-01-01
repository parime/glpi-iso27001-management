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

use GlpiPlugin\Grcmanager\EnergyAction;
use GlpiPlugin\Grcmanager\EnergyIndicator;
use GlpiPlugin\Grcmanager\EnergyUse;
use GlpiPlugin\Grcmanager\NumberInput;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\ObjectiveMeasurement;
use GlpiPlugin\Grcmanager\QrqcBoard;
use GlpiPlugin\Grcmanager\RiskIndicator;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Nombres saisis dans un champ texte : « 12,5 » était enregistré 12 (cible et mesures d'un objectif)
 * et une saisie illisible effaçait la valeur sans rien dire (seuils d'un KRI, énergie, environnement).
 */
final class NumberInputTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testCommaAndThousandsAreKept(): void
    {
        $clean = NumberInput::clean(
            ['a' => '12,5', 'b' => "1\u{202F}250,75", 'c' => ' 3.25 ', 'd' => '', 'e' => null, 'f' => 7, 'other' => 'x'],
            array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f', 'absent'], 'champ')
        );
        $this->assertSame(
            ['a' => 12.5, 'b' => 1250.75, 'c' => 3.25, 'd' => null, 'e' => null, 'f' => 7.0, 'other' => 'x'],
            $clean
        );
        $this->assertSame([], $_SESSION['MESSAGE_AFTER_REDIRECT']);
    }

    public function testObjectiveKeepsItsDecimals(): void
    {
        $objective = new Objective();
        $id = (int) $objective->add(['title' => 'PHPUnit virgule', 'target_value' => '12,5', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $objective->getFromDB($id);
        $this->assertEqualsWithDelta(12.5, (float) $objective->fields['target_value'], 0.001);

        $this->assertTrue($objective->update(['id' => $id, 'target_value' => '98,7']));
        $objective->getFromDB($id);
        $this->assertEqualsWithDelta(98.7, (float) $objective->fields['target_value'], 0.001);

        $measure = new ObjectiveMeasurement();
        $measureId = (int) $measure->add([
            'plugin_grcmanager_objectives_id' => $id, 'value' => '97,25', 'measurement_date' => '2026-01-10',
        ]);
        $this->assertGreaterThan(0, $measureId);
        $measure->getFromDB($measureId);
        $this->assertEqualsWithDelta(97.25, (float) $measure->fields['value'], 0.001);

        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $this->assertFalse((new ObjectiveMeasurement())->add([
            'plugin_grcmanager_objectives_id' => $id, 'value' => 'environ 90',
        ]));
        $this->assertNotEmpty($_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
    }

    /**
     * @return array<string, array{class-string<\CommonDBTM>, array<string, mixed>, string}>
     */
    public static function unreadable(): array
    {
        return [
            'objectif'     => [Objective::class, ['title' => 'PHPUnit'], 'target_value'],
            'KRI orange'   => [RiskIndicator::class, ['name' => 'PHPUnit'], 'threshold_warning'],
            'KRI rouge'    => [RiskIndicator::class, ['name' => 'PHPUnit'], 'threshold_critical'],
            'usage'        => [EnergyUse::class, ['name' => 'PHPUnit'], 'annual_consumption'],
            'action'       => [EnergyAction::class, ['name' => 'PHPUnit'], 'expected_savings'],
            'indicateur'   => [EnergyIndicator::class, ['name' => 'PHPUnit'], 'target_value'],
            'tableau QRQC' => [QrqcBoard::class, ['name' => 'PHPUnit', 'work_unit' => 'Atelier'], 'perf_target'],
        ];
    }

    /**
     * @param class-string<\CommonDBTM> $class
     * @param array<string, mixed> $input
     */
    #[DataProvider('unreadable')]
    public function testUnreadableNumberIsRefusedWithAMessage(string $class, array $input, string $field): void
    {
        $this->assertFalse((new $class())->prepareInputForAdd($input + [$field => '12 kWh', 'entities_id' => 0]));
        $messages = $_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? [];
        $this->assertCount(1, $messages, 'un seul message, qui nomme le champ');

        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $clean = (new $class())->prepareInputForAdd($input + [$field => '12,5', 'entities_id' => 0]);
        $this->assertIsArray($clean);
        $this->assertSame(12.5, $clean[$field]);
    }
}
