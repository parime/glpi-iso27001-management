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

namespace GlpiPlugin\Grcmanager\Tests\Integration\Targeted;

use Appliance;
use CommonDBTM;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\BusinessProcessLink;
use GlpiPlugin\Grcmanager\BusinessProcessRecovery;
use GlpiPlugin\Grcmanager\BusinessProcessRisk;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Tests\Integration\GrcmanagerIntegrationTestCase;

/**
 * Issue #1692 : liens d'un processus métier (éléments dont il dépend, risques, processus amont,
 * tests de reprise). Ils n'ont pas de formulaire propre : ils s'affichent dans les onglets du
 * processus. Pour chacun : un lien valide, l'onglet qui l'affiche, puis une règle métier (choix
 * obligatoire, doublon signalé, boucle refusée, durée mesurée, élément du processus). Données
 * fictives, dates fixes, aucun libellé comparé.
 */
final class BusinessProcessLinksTargetedTest extends GrcmanagerIntegrationTestCase
{
    use TargetedHelpers;

    private const FK = 'plugin_grcmanager_businessprocesses_id';

    private function process(string $name): BusinessProcess
    {
        $process = new BusinessProcess();
        $this->create($process, ['name' => $name, 'entities_id' => 0, 'rto_hours' => 4]);

        return $process;
    }

    /** @param class-string<CommonDBTM> $class */
    private function tab(string $class, BusinessProcess $process, int $tabnum = 1): string
    {
        ob_start();
        try {
            $this->assertTrue($class::displayTabContentForItem($process, $tabnum), $class);
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    private function warningCount(): int
    {
        return count($_SESSION['MESSAGE_AFTER_REDIRECT'][WARNING] ?? []);
    }

    /** Doublon : refusé, signalé par un avertissement. */
    private function assertDuplicateWarned(callable $call, string $why): void
    {
        $before = $this->warningCount();
        $this->assertFalse($call(), $why);
        $this->assertGreaterThan($before, $this->warningCount(), $why . ' : avertissement attendu');
    }

    public function testItemLinkNeedsAKnownItemAndIsUnique(): void
    {
        $process = $this->process('PHPUnit 1692 processus elements');
        $this->assertSavedFormRenders($process);
        $applianceId = $this->create(new Appliance(), ['name' => 'PHPUnit 1692 application', 'entities_id' => 0]);
        $input = [self::FK => (int) $process->getID(), 'itemtype' => Appliance::class, 'items_id' => $applianceId];

        $this->assertRefused(
            static fn () => (new BusinessProcessItem())->add(['itemtype' => 'PHPUnitUnknownItemtype'] + $input),
            'Item type outside the linkable types'
        );
        $link = new BusinessProcessItem();
        $linkId = $this->create($link, $input + ['comment' => 'PHPUnit 1692 role']);
        $this->assertDuplicateWarned(
            static fn () => (new BusinessProcessItem())->add($input),
            'Item linked twice to the process'
        );
        // Seul le rôle se modifie.
        $this->assertTrue($link->update(['id' => $linkId, 'items_id' => 999999, 'comment' => 'PHPUnit 1692 bis']));
        $this->assertTrue($link->getFromDB($linkId));
        $this->assertSame($applianceId, (int) $link->fields['items_id']);

        $this->assertStringContainsString('PHPUnit 1692 application', $this->tab(BusinessProcessItem::class, $process));
    }

    public function testRiskLinkNeedsARiskAndIsUnique(): void
    {
        $process = $this->process('PHPUnit 1692 processus risques');
        $riskId = $this->create(new Risk(), ['title' => 'PHPUnit 1692 risque lie', 'entities_id' => 0]);
        $input = [self::FK => (int) $process->getID(), 'plugin_grcmanager_risks_id' => $riskId];

        $this->assertRefused(
            static fn () => (new BusinessProcessRisk())->add([self::FK => (int) $process->getID()]),
            'Risk link without a risk'
        );
        $this->create(new BusinessProcessRisk(), $input);
        $this->assertDuplicateWarned(
            static fn () => (new BusinessProcessRisk())->add($input),
            'Risk linked twice to the process'
        );

        $this->assertStringContainsString('PHPUnit 1692 risque lie', $this->tab(BusinessProcessRisk::class, $process));
    }

    public function testProcessLinkRefusesALoopAndADuplicate(): void
    {
        $downstream = $this->process('PHPUnit 1692 processus aval');
        $upstream = $this->process('PHPUnit 1692 processus amont');
        $input = [
            self::FK => (int) $downstream->getID(),
            BusinessProcessLink::UPSTREAM_FIELD => (int) $upstream->getID(),
        ];

        $this->assertRefused(
            static fn () => (new BusinessProcessLink())->add([self::FK => (int) $downstream->getID()]),
            'Process link without an upstream process'
        );
        $this->create(new BusinessProcessLink(), $input);
        $this->assertDuplicateWarned(
            static fn () => (new BusinessProcessLink())->add($input),
            'Process linked twice'
        );
        $this->assertRefused(
            static fn () => (new BusinessProcessLink())->add([
                self::FK => (int) $upstream->getID(), BusinessProcessLink::UPSTREAM_FIELD => (int) $downstream->getID(),
            ]),
            'Link creating a loop'
        );

        $this->assertStringContainsString(
            'PHPUnit 1692 processus amont',
            $this->tab(BusinessProcessLink::class, $downstream)
        );
    }

    public function testRecoveryTestNeedsAMeasuredTimeAndAnItemOfTheProcess(): void
    {
        $process = $this->process('PHPUnit 1692 processus reprise');
        $applianceId = $this->create(new Appliance(), [
            'name' => 'PHPUnit 1692 application reprise', 'entities_id' => 0,
        ]);
        $strangerId = $this->create(new Appliance(), ['name' => 'PHPUnit 1692 application tierce', 'entities_id' => 0]);
        $this->create(new BusinessProcessItem(), [
            self::FK => (int) $process->getID(), 'itemtype' => Appliance::class, 'items_id' => $applianceId,
        ]);
        $base = [self::FK => (int) $process->getID(), 'test_date' => '2026-03-10'];

        $this->assertRefused(
            static fn () => (new BusinessProcessRecovery())->add($base + ['measured_minutes' => 0]),
            'Recovery test without a measured time'
        );
        $this->assertFalse(
            (new BusinessProcessRecovery())->add($base + [
                'measured_minutes' => 30, 'asset' => Appliance::class . ':' . $strangerId,
            ]),
            'Recovery test on an item the process does not depend on'
        );
        $recovery = new BusinessProcessRecovery();
        $id = $this->create($recovery, $base + [
            'measured_minutes' => 90, 'asset' => Appliance::class . ':' . $applianceId,
            'comment' => 'PHPUnit 1692 test de reprise',
        ]);
        $this->assertSame(Appliance::class, $recovery->fields['itemtype']);
        $this->assertSame($applianceId, (int) $recovery->fields['items_id']);
        $this->assertSame('2026-03-10', $recovery->fields['test_date']);
        $this->assertFalse(
            $recovery->update(['id' => $id, 'measured_minutes' => 5]),
            'A measured test is not rewritten'
        );

        $this->assertStringContainsString(
            'PHPUnit 1692 test de reprise',
            $this->tab(BusinessProcessRecovery::class, $process)
        );
    }
}
