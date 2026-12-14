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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Config\StartChecklist;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Dashboard;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Navigation\Section\IsmsOrganisationSection;
use GlpiPlugin\Grcmanager\Profile;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskProfiles;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\SoaScoping;
use GlpiPlugin\Grcmanager\SoaVersion;

/**
 * Issue #1531 : ISO 9001 seule (sans le SMSI). La Déclaration d'applicabilité (cadrage,
 * approbations) n'est plus proposée, ses pages sont refusées avec un message, la liste de démarrage
 * ne demande plus de la cadrer, et les libellés « SMSI » deviennent neutres. Les modules communs
 * (risques, mesures) restent. Aucun libellé comparé : seulement des différences entre les deux cas.
 */
final class WithoutIsmsTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ActiveStandards::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ActiveStandards::reset();
    }

    /** @param list<string> $standards */
    private function activate(array $standards): void
    {
        $this->assertTrue(ActiveStandards::save($standards));
    }

    /** @return array{right: string, view: string, section: string, steps: list<string>} */
    private function labels(): array
    {
        $common = array_values(array_filter(
            Profile::getRightsMatrix(),
            static fn (array $row): bool => ($row['field'] ?? '') === Installer::RIGHT_NAME
        ));

        return [
            'right'   => (string) ($common[0]['label'] ?? ''),
            'view'    => Dashboard::getViews()['isms']['label'],
            'section' => IsmsOrganisationSection::title(),
            'steps'   => array_column(StartChecklist::build()['steps'], 'key'),
        ];
    }

    public function testIso9001AloneHidesTheSoaAndNeutralisesTheIsmsLabels(): void
    {
        $this->activate([StandardRules::ISO27001]);
        $isms = $this->labels();
        $this->assertTrue(SoaScoping::canView());
        $this->assertTrue(SoaVersion::canView());
        $this->assertContains('soa_scope', $isms['steps']);
        ActiveStandards::checkFor(SoaScoping::class);

        $this->activate([StandardRules::ISO9001]);
        $quality = $this->labels();
        $this->assertFalse(SoaScoping::canView());
        $this->assertFalse(SoaScoping::canDecide());
        $this->assertFalse(SoaVersion::canView());
        $this->assertNotContains('soa_scope', $quality['steps']);
        foreach (['view', 'section'] as $key) {
            $this->assertNotSame('', $quality[$key], $key);
            $this->assertNotSame($isms[$key], $quality[$key], $key);
        }
        // Issue #1600 : le droit commun porte un nom neutre (réglages du plugin), le même pour toute norme.
        $this->assertSame(ActiveStandards::commonRightLabel(), $quality['right']);
        $this->assertSame($isms['right'], $quality['right']);
        $summary = implode(' ', RiskProfiles::rightsSummary('internal_audit'));
        $this->assertStringContainsString($quality['right'], $summary);

        // Modules communs toujours proposés.
        $this->assertTrue(Control::canView());
        $this->assertTrue(Risk::canView());

        foreach ([SoaScoping::class, SoaVersion::class] as $page) {
            try {
                ActiveStandards::checkFor($page);
                $this->fail($page . ' doit être refusée sans ISO 27001.');
            } catch (AccessDeniedHttpException $exception) {
                $this->assertNotEmpty($exception->getMessageToDisplay());
            }
        }
    }
}
