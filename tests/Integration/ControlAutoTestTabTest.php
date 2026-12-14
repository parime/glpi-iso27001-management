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

use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlAutoTest;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\Services\Control\ControlAutoTestRules as Rules;

/**
 * Issue #1513 (couverture) : onglet « Tests automatiques » d'une mesure (issue #1440). Seuls les
 * indicateurs de l'entité de la mesure et de ses sous-entités sont proposés ; la valeur et le nom
 * d'un indicateur ne sont montrés qu'à qui peut le voir ; l'onglet est fermé sans droit de lecture
 * de la mesure ; le résultat affiché suit le dernier relevé.
 */
final class ControlAutoTestTabTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        AuditTeam::setCisoGroupId(0);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    private function control(): Control
    {
        $control = new Control();
        $this->assertTrue($control->getFromDBByCrit(['code' => 'A.8.24', 'entities_id' => 0]));

        return $control;
    }

    private function kri(string $name, int $entity): RiskIndicator
    {
        $kri = new RiskIndicator();
        $id = (int) $kri->add([
            'name' => $name, 'entities_id' => $entity, 'threshold_warning' => '5', 'threshold_critical' => '10',
        ]);
        if ($id <= 0) {
            global $DB;
            $DB->insert(RiskIndicator::getTable(), [
                'name' => $name, 'entities_id' => $entity, 'threshold_warning' => '5', 'threshold_critical' => '10',
            ]);
            $id = (int) $DB->insertId();
        }
        $this->assertTrue($kri->getFromDB($id));

        return $kri;
    }

    private function render(Control $control): string
    {
        ob_start();
        $shown = ControlAutoTest::displayTabContentForItem($control);
        $html = (string) ob_get_clean();

        return $shown ? $html : '';
    }

    public function testOnlyIndicatorsOfTheEntityOfTheControlAreOffered(): void
    {
        $control = $this->control();
        $mine = $this->kri('PHPU-1513 encrypted laptops', 0);
        $foreign = $this->createTestEntity(0, 'PHPU-1513 autotest foreign');
        $_SESSION['glpiactiveentities'] = [0, $foreign];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0, $foreign]);
        $hidden = $this->kri('PHPU-1513 sibling KRI', $foreign);
        // Indicateur de l'entité de la mesure (racine) : proposé et utilisable.
        $choices = ControlAutoTest::kriChoices($control);
        $this->assertArrayHasKey($mine->getID(), $choices);
        $this->assertSame('PHPU-1513 encrypted laptops', $choices[$mine->getID()]);
        $this->assertTrue(ControlAutoTest::canUseKri($mine->getID(), $control));
        $this->assertFalse(ControlAutoTest::canUseKri(0, $control));

        // Hors des entités de la session : ni proposé ni utilisable.
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        $this->assertArrayNotHasKey($hidden->getID(), ControlAutoTest::kriChoices($control));
        $this->assertFalse(ControlAutoTest::canUseKri($hidden->getID(), $control));
        $this->assertFalse(ControlAutoTest::canViewKri($hidden->getID()));

        // Sans le droit de lire les indicateurs : rien n'est proposé.
        $_SESSION['glpiactiveprofile'][RiskIndicator::$rightname] = 0;
        $this->assertSame([], ControlAutoTest::kriChoices($control));
        $this->assertFalse(ControlAutoTest::canUseKri($mine->getID(), $control));
    }

    public function testTheTabShowsTheLastResultAndHidesTheIndicatorFromWhoCannotSeeIt(): void
    {
        $control = $this->control();
        $kri = $this->kri('PHPU-1513 unpatched servers', 0);
        $kri->recordValue(12, date('Y-m-d'));
        $id = ControlAutoTest::createFor($control, [
            'plugin_grcmanager_riskindicators_id' => $kri->getID(),
            'name'                                => 'PHPU-1513 servers patched',
            'fail_level'                          => Rules::FAIL_RED,
        ]);
        $this->assertGreaterThan(0, $id);
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);

        $this->assertNotSame('', (new ControlAutoTest())->getTabNameForItem($control));
        $this->assertSame('', (new ControlAutoTest())->getTabNameForItem(new Control()));
        $html = $this->render($control);
        $this->assertStringContainsString('PHPU-1513 servers patched', $html);
        $this->assertStringContainsString('PHPU-1513 unpatched servers', $html);
        $this->assertStringContainsString('controlautotest.form.php', $html);
        $this->assertStringContainsString('bg-danger-subtle', $html, 'échec affiché');

        // Personne qui ne voit pas l'indicateur : le test reste visible, ni nom ni valeur du KRI.
        $_SESSION['glpiactiveprofile'][RiskIndicator::$rightname] = 0;
        $hidden = $this->render($control);
        $this->assertStringContainsString('PHPU-1513 servers patched', $hidden);
        $this->assertStringNotContainsString('PHPU-1513 unpatched servers', $hidden);

        // Sans le droit de lire la SoA : onglet fermé.
        $_SESSION['glpiactiveprofile'][Control::$rightname] = 0;
        $this->assertSame('', $this->render($control));
        $this->assertFalse(ControlAutoTest::canView());
        $this->assertSame('', (new ControlAutoTest())->getTabNameForItem($control));
    }

    public function testTheConditionAndTheValueAreReadable(): void
    {
        $this->assertSame('12', ControlAutoTest::formatValue('12.00'));
        $this->assertSame('', ControlAutoTest::formatValue(null));
        $this->assertSame('', ControlAutoTest::formatValue('PHPU-1513'));
        $this->assertStringContainsString('7', ControlAutoTest::conditionText(Rules::FAIL_THRESHOLD, '7'));
        $levels = ControlAutoTest::getFailLevels();
        $this->assertSame($levels[Rules::FAIL_ORANGE], ControlAutoTest::conditionText(Rules::FAIL_ORANGE, null));
        $this->assertSame(
            [Rules::PASSED, Rules::FAILED, Rules::NOT_MEASURED],
            array_keys(ControlAutoTest::getResults())
        );
        $this->assertNotSame([], ControlAutoTest::cronInfo(ControlAutoTest::CRON_NAME));
        $this->assertSame([], ControlAutoTest::cronInfo('phpu-1513'));
        $this->assertFalse(ControlAutoTest::canCreate(), 'un test se crée seulement depuis la mesure');
    }
}
