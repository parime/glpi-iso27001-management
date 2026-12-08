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

use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\CustomRequirement;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalProfileImport;

/**
 * Issue #1382 : catalogue OSCAL fictif à la structure de l'exemple du NIST (tests/fixtures/oscal)
 * importé en référentiel personnalisé, puis profil de démonstration officiel appliqué : sélection, statuts proposés,
 * justification existante conservée, paramètres repris, réapplication sans changement.
 */
final class OscalProfileImportTest extends GrcmanagerIntegrationTestCase
{
    protected function tearDown(): void
    {
        FrameworkConfig::save(array_keys(FrameworkSelection::FRAMEWORKS));
        FrameworkConfig::reset();

        parent::tearDown();
    }

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/fixtures/oscal/' . $name);
    }

    public function testCatalogThenProfile(): void
    {
        $framework = new CustomFramework();
        $id = (int) $framework->add(['name' => 'PHPUnit OSCAL basic catalog', 'version' => '1']);
        $this->assertGreaterThan(0, $id);
        $parsed = OscalCatalogImport::parse(self::fixture('fictitious_catalog.json'), CustomFramework::annexACodes());
        $this->assertSame([], $parsed['errors']);
        CustomFramework::applyPlan(
            $id,
            CustomFrameworkSync::plan(CustomFramework::getExistingForSync($id), $parsed['rows'])
        );
        $requirements = array_column(CustomFramework::getRequirements($id), null, 'oscal_id');
        $this->assertArrayHasKey('s2.1.1', $requirements);

        // Justification déjà écrite sur une mesure que le profil exclut : elle reste.
        $requirement = new CustomRequirement();
        $requirement->update(['id' => (int) $requirements['s2.1.1']['id'], 'comment' => 'Kept justification']);

        $profile = OscalProfileImport::parse(self::fixture('basic_select_with_id_profile.json'));
        $this->assertSame([], $profile['errors']);
        $plan = CustomFramework::applyProfile($id, $profile);
        $this->assertNotNull($plan);

        $after = array_column(CustomFramework::getRequirements($id), null, 'oscal_id');
        $this->assertSame(OscalProfileImport::SELECTED, $after['s1.1.1']['profile_selection']);
        $this->assertSame(CustomRequirement::STATUS_NONE, $after['s1.1.1']['status']);
        $this->assertSame(OscalProfileImport::EXCLUDED, $after['s2.1.2']['profile_selection']);
        $this->assertSame(CustomRequirement::STATUS_NOT_APPLICABLE, $after['s2.1.2']['status']);
        $this->assertSame(CustomRequirement::STATUS_NOT_APPLICABLE, $after['s2.1.1']['status']);
        $this->assertSame('Kept justification', $after['s2.1.1']['comment']);
        $this->assertSame(
            ['s1.1.1-prm_2' => ['label' => 'a duration (maximum 30 minutes)', 'value' => '']],
            OscalProfileImport::decode((string) $after['s1.1.1']['profile_values'])
        );
        $framework->getFromDB($id);
        $this->assertSame($profile['title'], $framework->fields['profile_title']);
        $this->assertNotEmpty($framework->fields['date_profile']);

        // Même profil : rien ne change.
        $again = CustomFramework::applyProfile($id, $profile);
        $this->assertNotNull($again);
        $this->assertSame(0, $again['summary']['changed']);

        // Profil sans aucune mesure du référentiel : rien n'est fait.
        $foreign = OscalProfileImport::parse(self::fixture('NIST_SP-800-53_rev5_LOW-baseline_profile.json'));
        $this->assertNull(CustomFramework::applyProfile($id, $foreign));
        $unchanged = array_column(CustomFramework::getRequirements($id), null, 'oscal_id');
        $this->assertSame(OscalProfileImport::SELECTED, $unchanged['s1.1.1']['profile_selection']);
    }
}
