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

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification;

/**
 * Registres sensibles (risques, risques fournisseurs, plans de traitement, analyse d'impact, effet
 * domino, vulnérabilités du parc, matrice des flux) : droit dédié, aucune donnée de ces registres
 * dans les écrans, cartes et e-mails accessibles avec le seul droit général du SMSI.
 */
final class SensitiveRegistersTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;

    private function withoutSensitiveRight(callable $test): void
    {
        // Issue #1481 : les risques et les risques fournisseurs ont le droit de leur rubrique, retiré
        // avec les registres sensibles.
        $saved = $_SESSION['glpiactiveprofile'];
        $_SESSION['glpiactiveprofile'][Installer::SENSITIVE_RIGHT] = 0;
        $_SESSION['glpiactiveprofile'][SectionRights::RISK] = 0;
        $_SESSION['glpiactiveprofile'][SectionRights::SUPPLIER] = 0;
        try {
            $test();
        } finally {
            $_SESSION['glpiactiveprofile'] = $saved;
        }
    }

    public function testSensitiveRegistersHaveTheirOwnRight(): void
    {
        foreach (
            [
                \GlpiPlugin\Grcmanager\ParkVulnerability::class, \GlpiPlugin\Grcmanager\NetworkFlow::class,
            ] as $class
        ) {
            $this->assertSame(Installer::SENSITIVE_RIGHT, constant($class . '::RIGHTNAME'), $class);
        }
        // Issue #1481 : le registre des risques et ses analyses ont le droit de la rubrique « Risques ».
        foreach (
            [
                \GlpiPlugin\Grcmanager\Risk::class, \GlpiPlugin\Grcmanager\RiskTreatmentAction::class,
                \GlpiPlugin\Grcmanager\ImpactAnalysis::class, \GlpiPlugin\Grcmanager\CausalLink::class,
            ] as $class
        ) {
            $this->assertSame(SectionRights::RISK, constant($class . '::RIGHTNAME'), $class);
        }
        $this->assertSame(SectionRights::SUPPLIER, \GlpiPlugin\Grcmanager\SupplierRisk::RIGHTNAME);
        $this->assertSame(SectionRights::CONTROL, \GlpiPlugin\Grcmanager\Control::RIGHTNAME);
        $this->withoutSensitiveRight(function (): void {
            $this->assertFalse(\GlpiPlugin\Grcmanager\ImpactAnalysis::canView());
            $this->assertFalse(\GlpiPlugin\Grcmanager\NetworkFlow::canView());
        });
        $this->withoutSensitiveRight(function (): void {
            $this->assertFalse(\GlpiPlugin\Grcmanager\Risk::canView());
            $this->assertTrue(\GlpiPlugin\Grcmanager\Control::canView());
        });
    }

    public function testControlFormNeitherShowsNorChangesRiskLinksWithoutTheRight(): void
    {
        $riskId = (int) (new \GlpiPlugin\Grcmanager\Risk())->add(['title' => 'Risque tres sensible']);
        global $DB;

        $control = new \GlpiPlugin\Grcmanager\Control();
        $row = $DB->request(['SELECT' => 'id', 'FROM' => $control->getTable(), 'LIMIT' => 1])->current();
        $controlId = (int) $row['id'];
        $this->assertTrue($control->getFromDB($controlId));
        $control->update(['id' => $controlId, 'linked_risks' => [$riskId]]);
        $this->assertSame([$riskId], \GlpiPlugin\Grcmanager\Control::getLinkedRiskIds($controlId));

        $this->withoutSensitiveRight(function () use ($control, $controlId): void {
            ob_start();
            $control->showForm($controlId);
            $html = (string) ob_get_clean();
            $this->assertStringNotContainsString('Risque tres sensible', $html);
            $this->assertStringNotContainsString('name="linked_risks', $html);

            // Formulaire forgé : les liens existants ne bougent pas.
            $control->update(['id' => $controlId, 'linked_risks' => []]);
        });
        $this->assertSame([$riskId], \GlpiPlugin\Grcmanager\Control::getLinkedRiskIds($controlId));
    }

    public function testRiskDashboardCardsAreEmptyWithoutTheRight(): void
    {
        (new \GlpiPlugin\Grcmanager\Risk())->add(['title' => 'Risque compte', 'status' => 'identified']);
        $this->assertTrue(SecuredDashboardCards::isSensitiveCard('openRisksCount'));
        $this->assertTrue(SecuredDashboardCards::isSensitiveCard('supplierRisksByLevel'));
        $this->assertTrue(SecuredDashboardCards::isSensitiveCard('monthlyTrend'));
        $this->assertFalse(SecuredDashboardCards::isSensitiveCard('soaReviewedCount'));
        // Issue #1481 : cartes des risques sous le droit de leur rubrique, pas celles des fournisseurs.
        foreach (['openRisksCount', 'monthlyTrend', 'overdueTreatmentActionsCount', 'riskIndicatorsTrend'] as $card) {
            $this->assertTrue(SecuredDashboardCards::isRiskCard($card), $card);
        }
        foreach (['supplierRisksByLevel', 'suppliersWithHighRiskCount', 'soaReviewedCount'] as $card) {
            $this->assertFalse(SecuredDashboardCards::isRiskCard($card), $card);
        }

        $this->withoutSensitiveRight(function (): void {
            $this->assertSame(0, SecuredDashboardCards::openRisksCount()['number']);
        });
    }

    public function testNotificationsCarryNoRiskDetailByDefault(): void
    {
        $this->assertTrue(SensitiveNotification::isMinimal());
        $riskId = (int) (new \GlpiPlugin\Grcmanager\Risk())->add([
            'title' => 'Faille du VPN', 'category' => 'technical', 'risk_level' => 'critical',
        ]);
        $risk = new \GlpiPlugin\Grcmanager\Risk();
        $this->assertTrue($risk->getFromDB($riskId));

        $target = new \GlpiPlugin\Grcmanager\NotificationTargetRisk(0, 'review_due', $risk);
        $target->addDataForTemplate('review_due');
        $this->assertSame(sprintf('Risk no. %d', $riskId), $target->data['##risk.title##']);
        $this->assertSame('', $target->data['##risk.risklevel##']);
        $this->assertStringNotContainsString('Faille du VPN', implode(' ', array_map('strval', $target->data)));

        SensitiveNotification::setMinimal(false);
        $target = new \GlpiPlugin\Grcmanager\NotificationTargetRisk(0, 'review_due', $risk);
        $target->addDataForTemplate('review_due');
        $this->assertSame('Faille du VPN', $target->data['##risk.title##']);
    }
}
