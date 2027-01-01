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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\AvailableStandards;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Navigation\Section\TapaSection;
use GlpiPlugin\Grcmanager\PhysicalSecurityAssessment;
use GlpiPlugin\Grcmanager\PhysicalSecurityTapa;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\SessionRightsRefresh;
use GlpiPlugin\Grcmanager\StandardRights;
use GlpiPlugin\Grcmanager\TapaSites;
use Location;

/**
 * Issue #2057 : normes inactives nommées, menu refait sans reconnexion, entrée TAPA. Données fictives.
 */
final class AvailableStandardsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        ActiveStandards::reset();
        ActiveStandards::save([StandardRules::ISO27001]);
        AvailableStandards::hide(false);
        foreach ([...SectionRights::names(), ...StandardRights::names()] as $right) {
            $_SESSION['glpiactiveprofile'][$right] = ALLSTANDARDRIGHT;
        }
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
        ActiveStandards::reset();
    }

    public function testInactiveStandardsAreNamedAndTheLineCanBeHidden(): void
    {
        $data = AvailableStandards::data();
        $this->assertNotNull($data);
        $this->assertContains(StandardRules::ISO9001, $data['keys']);
        $this->assertNotContains(StandardRules::ISO27001, $data['keys'], 'Norme active.');
        $this->assertStringContainsString('ISO 9001 (', implode(', ', $data['names']));
        $render = static fn (?array $available): string => TemplateRenderer::getInstance()->render(
            '@grcmanager/_available_standards.html.twig',
            ['available' => $available]
        );
        $link = 'href="' . htmlescape($data['config_url']) . '"';
        $this->assertStringContainsString($link, $render($data));

        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ;
        $reader = AvailableStandards::data();
        $this->assertNotNull($reader);
        $this->assertStringNotContainsString($link, $render($reader), 'Pas de bouton sans le droit.');

        AvailableStandards::hide(true);
        $this->assertNull(AvailableStandards::data());
        AvailableStandards::createMissingSetting();
        $this->assertTrue(AvailableStandards::isHidden(), 'Mise à jour : le choix est gardé.');
        $this->assertStringNotContainsString('<div', $render(null));

        AvailableStandards::hide(false);
        ActiveStandards::save(StandardRules::KNOWN);
        $this->assertNull(AvailableStandards::data(), 'Toutes actives.');
    }

    public function testShortNamesKeepALabelWithoutColon(): void
    {
        $this->assertSame('ISO 9001 (qualité)', AvailableStandards::shortName('ISO 9001 : qualité'));
        $this->assertSame('ISO 9001 (quality)', AvailableStandards::shortName('ISO 9001: quality'));
        $this->assertSame('Loi X (mesures, France)', AvailableStandards::shortName('Loi X : mesures (France)'));
        $this->assertSame('TAPA', AvailableStandards::shortName('TAPA'));
    }

    public function testTheMenuIsRebuiltOnlyWhenTheStandardsChange(): void
    {
        global $DB;

        $profile = 4;
        $_SESSION['glpiactiveprofile']['id'] = $profile;
        $now = time();
        SessionRightsRefresh::apply($now);
        $_SESSION['glpimenu'] = ['calculé'];
        SessionRightsRefresh::apply($now + 1);
        $this->assertSame(['calculé'], $_SESSION['glpimenu'], 'Rien n\'a changé : menu gardé.');

        // Norme activée par quelqu'un d'autre : seule la base change.
        $DB->update('glpi_configs', ['value' => StandardRules::encode([
            StandardRules::ISO27001, StandardRules::ISO9001,
        ])], ['context' => ActiveStandards::CONFIG_CONTEXT, 'name' => ActiveStandards::CONFIG_KEY]);
        ActiveStandards::reset();
        SessionRightsRefresh::apply($now + 2);
        $this->assertArrayNotHasKey('glpimenu', $_SESSION);

        // Droit du plugin changé, relu après le délai.
        $_SESSION['glpimenu'] = ['calculé'];
        $DB->update('glpi_profilerights', ['rights' => 0], [
            'profiles_id' => $profile, 'name' => SectionRights::PEOPLE,
        ]);
        SessionRightsRefresh::apply($now + 2 + SessionRightsRefresh::DELAY);
        $this->assertArrayNotHasKey('glpimenu', $_SESSION);
    }

    public function testTapaHasItsOwnMenuEntryWithTheSitesAndTheirCertificate(): void
    {
        $this->assertFalse(TapaSection::enabled());
        $this->assertFalse(TapaSites::canView(), 'Norme inactive.');
        ActiveStandards::save([StandardRules::ISO27001, StandardRules::TAPA]);
        $this->assertTrue(TapaSection::enabled());
        $this->assertIsArray(TapaSites::getMenuContent());

        $assess = function (string $name): PhysicalSecurityAssessment {
            $location = (int) (new Location())->add(['name' => $name, 'entities_id' => 0]);
            $assessment = new PhysicalSecurityAssessment();
            $id = (int) $assessment->add(['locations_id' => $location, 'entities_id' => 0, 'name' => $name]);
            $this->assertTrue($assessment->getFromDB($id));

            return $assessment;
        };
        $certified = $assess('Entrepot Exemple 2057');
        $assess('Bureau Exemple 2057');
        PhysicalSecurityTapa::save($certified, [
            'level' => 'A', 'scheme' => 'single_site', 'certificate_date' => '2026-03-10',
            'certificate_number' => 'FSR-EXEMPLE',
        ]);
        $data = TapaSites::data('2026-06-01');
        $this->assertContains('FSR-EXEMPLE', array_column($data['rows'], 'certificate'));
        $sites = implode(', ', array_column($data['rows'], 'site'));
        $this->assertStringContainsString('Entrepot Exemple 2057', $sites);
        $this->assertStringNotContainsString('Bureau Exemple 2057', $sites, 'Sans niveau : à part.');
        $others = implode(', ', array_column($data['others'], 'site'));
        $this->assertStringContainsString('Bureau Exemple 2057', $others);
        $html = TemplateRenderer::getInstance()->render('@grcmanager/tapa_sites.html.twig', $data);
        $this->assertStringContainsString('FSR-EXEMPLE', $html);
        $empty = TemplateRenderer::getInstance()->render(
            '@grcmanager/tapa_sites.html.twig',
            array_merge($data, ['rows' => [], 'others' => []])
        );
        $this->assertStringContainsString('grc-tapa-empty', $empty);

        $_SESSION['glpiactiveprofile'][StandardRights::TAPA] = 0;
        $this->assertFalse(TapaSites::canView(), 'Sans accès à la norme.');
        $_SESSION['glpiactiveprofile'][StandardRights::TAPA] = READ;
        $_SESSION['glpiactiveprofile'][TapaSites::RIGHTNAME] = 0;
        $this->assertFalse(TapaSites::getMenuContent(), 'Sans droit sur les évaluations.');
    }
}
