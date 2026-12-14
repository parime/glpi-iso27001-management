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

use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\ReportedRisk;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Risk\ReportedRiskRules as Rules;
use Preference;

/**
 * Issue #1513 (couverture) : signalement d'un risque par le personnel (issue #872). L'auteur voit
 * ses signalements sans jamais voir le registre ; la file de tri et l'onglet du risque restent dans
 * les entités de la session ; un signalement ne peut être rattaché qu'à un risque visible de son
 * entité. Codes et valeurs enregistrées seulement, aucun libellé traduit.
 */
final class ReportedRiskScreensTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function report(string $name, int $usersId = 2): int
    {
        $result = ReportedRisk::submit($usersId, [
            'name' => $name, 'description' => 'PHPU-1513-SIT', 'severity' => 'high',
        ]);
        $this->assertNull($result['error']);

        return $result['id'];
    }

    private function render(callable $display): string
    {
        ob_start();
        $display();

        return (string) ob_get_clean();
    }

    private function restrictTo(int $entity): void
    {
        $_SESSION['glpiactive_entity'] = $entity;
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    public function testTheAuthorSeesTheDecisionButNeverTheRiskRegister(): void
    {
        $riskId = (int) (new Risk())->add([
            'title' => 'PHPU-1513-CONF-REG', 'entities_id' => 0,
        ]);
        $merged = $this->report('PHPU-1513-BADGE-LEFT-ON-DESK');
        $this->assertNull(ReportedRisk::decide($merged, Rules::STATUS_MERGED, '', $riskId)['error']);
        $rejected = $this->report('PHPU-1513-NOISY-PRINTER');
        $this->assertNull(
            ReportedRisk::decide($rejected, Rules::STATUS_REJECTED, 'PHPU-1513-NSEC', 0)['error']
        );

        $this->assertNotSame('', (new ReportedRisk())->getTabNameForItem(new Preference()));
        $html = $this->render(fn () => ReportedRisk::displayTabContentForItem(new Preference()));
        $this->assertStringContainsString('PHPU-1513-BADGE-LEFT-ON-DESK', $html);
        $this->assertStringContainsString('PHPU-1513-NSEC', $html, 'motif du refus montré à l\'auteur');
        $this->assertStringNotContainsString('PHPU-1513-CONF-REG', $html);
        $this->assertStringNotContainsString(Risk::getFormURLWithID($riskId), $html);

        // Un autre utilisateur ne voit pas ces signalements.
        $_SESSION['glpiID'] = 999999;
        $html = $this->render(fn () => ReportedRisk::showMine(999999));
        $this->assertStringNotContainsString('PHPU-1513-BADGE-LEFT-ON-DESK', $html);
    }

    public function testTheQueueAndTheRiskTabStayWithinTheSessionEntities(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513-RPT-NORTH');
        $south = $this->createTestEntity(0, 'PHPU-1513-RPT-SOUTH');
        EntityPerimeter::reset();
        $_SESSION['glpiactive_entity'] = $north;
        $northReport = $this->report('PHPU-1513-NORTH-RPT');
        $_SESSION['glpiactive_entity'] = $south;
        $southReport = $this->report('PHPU-1513-SOUTH-RPT');
        $northRisk = (int) (new Risk())->add(['title' => 'PHPU-1513-NORTH-RSK', 'entities_id' => $north]);
        $southRisk = (int) (new Risk())->add(['title' => 'PHPU-1513-SOUTH-RSK', 'entities_id' => $south]);
        $rootRisk = (int) (new Risk())->add([
            'title' => 'PHPU-1513-GROUP-RSK', 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $closedRisk = (int) (new Risk())->add([
            'title' => 'PHPU-1513-CLOSED-RSK', 'entities_id' => $north, 'status' => 'closed',
        ]);

        // Rattachement possible aux risques de l'entité et aux risques communs, jamais à un risque
        // d'une autre entité ou clos.
        $targets = ReportedRisk::mergeTargets($north);
        $this->assertArrayHasKey($northRisk, $targets);
        $this->assertArrayHasKey($rootRisk, $targets);
        $this->assertArrayNotHasKey($southRisk, $targets);
        $this->assertArrayNotHasKey($closedRisk, $targets);
        $this->assertSame(
            'denied',
            ReportedRisk::decide($northReport, Rules::STATUS_MERGED, '', $southRisk)['error']
        );

        $this->restrictTo($north);
        $ids = array_map('intval', array_column(ReportedRisk::queue(), 'id'));
        $this->assertContains($northReport, $ids);
        $this->assertNotContains($southReport, $ids);
        $this->assertSame('denied', ReportedRisk::decide($southReport, Rules::STATUS_REJECTED, 'x', 0)['error']);
        $html = $this->render(fn () => ReportedRisk::showQueue(''));
        $this->assertStringContainsString('PHPU-1513-NORTH-RPT', $html);
        $this->assertStringNotContainsString('PHPU-1513-SOUTH-RPT', $html);
        $this->assertStringContainsString('PHPU-1513-NORTH-RSK', $html, 'risque proposé au rattachement');

        $this->assertNull(ReportedRisk::decide($northReport, Rules::STATUS_MERGED, '', $northRisk)['error']);
        $risk = new Risk();
        $risk->getFromDB($northRisk);
        $this->assertNotSame('', (new ReportedRisk())->getTabNameForItem($risk));
        $tab = $this->render(fn () => ReportedRisk::displayTabContentForItem($risk));
        $this->assertStringContainsString('PHPU-1513-NORTH-RPT', $tab, 'origine du risque tracée');
        $queue = $this->render(fn () => ReportedRisk::showQueue(Rules::STATUS_MERGED));
        $this->assertStringContainsString(Risk::getFormURLWithID($northRisk), $queue);

        // Risque d'une autre entité : pas d'onglet lisible.
        $other = new Risk();
        $other->getFromDB($southRisk);
        $this->assertFalse(ReportedRisk::displayTabContentForItem($other));

        // Sans le droit sur le registre : ni file ni onglet.
        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = 0;
        $this->assertSame('', (new ReportedRisk())->getTabNameForItem($risk));
        $this->assertFalse(ReportedRisk::displayTabContentForItem($risk));
    }

    public function testEveryCodeHasItsOwnMessageAndStyle(): void
    {
        $codes = [
            Rules::ERROR_NAME_REQUIRED, Rules::ERROR_NAME_TOO_LONG, Rules::ERROR_DESCRIPTION_REQUIRED,
            Rules::ERROR_DESCRIPTION_TOO_LONG, Rules::ERROR_UNKNOWN_DECISION, Rules::ERROR_ALREADY_DECIDED,
            Rules::ERROR_REASON_REQUIRED, Rules::ERROR_REASON_TOO_LONG, Rules::ERROR_RISK_REQUIRED, 'denied',
        ];
        $messages = array_map([ReportedRisk::class, 'errorMessage'], $codes);
        $this->assertCount(count($codes), array_unique($messages));
        $this->assertSame(
            [Rules::STATUS_NEW, Rules::STATUS_ACCEPTED, Rules::STATUS_MERGED, Rules::STATUS_REJECTED],
            array_keys(ReportedRisk::statusStyles())
        );
        $this->assertArrayHasKey(Rules::SEVERITY_UNKNOWN, ReportedRisk::severityStyles());
        $this->assertStringEndsWith('/front/reportedrisk.mine.php', ReportedRisk::getMineAbsoluteURL());
        $refused = ReportedRisk::submit(0, ['name' => 'x', 'description' => 'y']);
        $this->assertSame(['id' => 0, 'error' => 'denied'], $refused, 'auteur inconnu refusé');
    }
}
