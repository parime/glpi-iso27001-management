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

use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\OscalExport;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Tests\Services\Oscal\OscalSchema;

/**
 * Issue #884 : export OSCAL depuis la base (SoA de l'entité active, tests d'efficacité), chaque
 * document validé contre le schéma JSON officiel du NIST.
 */
final class OscalExportTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->limitTo(0);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function limitTo(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = "'" . $entityId . "'";
        EntityPerimeter::reset();
    }

    /**
     * @return array<string, mixed>
     */
    private function export(string $model): array
    {
        $document = OscalExport::build($model);
        $this->assertIsArray($document, $model);
        $errors = OscalSchema::errors($model, OscalBuilder::encode($document));
        $this->assertSame([], $errors, $model . ' : ' . json_encode($errors, JSON_PRETTY_PRINT));

        return $document[$model];
    }

    /**
     * @return array<string, mixed>
     */
    private function requirement(array $ssp, string $controlId): array
    {
        foreach ($ssp['control-implementation']['implemented-requirements'] as $requirement) {
            if ($requirement['control-id'] === $controlId) {
                return $requirement;
            }
        }
        $this->fail('Mesure absente : ' . $controlId);
    }

    private function control(string $code): Control
    {
        $control = new Control();
        $this->assertTrue($control->getFromDBByCrit(['code' => $code] + EntityPerimeter::controlCriteria()));

        return $control;
    }

    public function testEveryModelIsValidAgainstTheNistSchemas(): void
    {
        $catalog = $this->export(OscalBuilder::MODEL_CATALOG);
        $this->assertSame('iso27001', $catalog['groups'][0]['id']);
        $count = 0;
        foreach ($catalog['groups'][0]['groups'] as $theme) {
            $count += count($theme['controls']);
        }
        $this->assertSame(93, $count);

        $profile = $this->export(OscalBuilder::MODEL_PROFILE);
        $this->assertSame('1.1.3', $profile['metadata']['oscal-version']);

        $ssp = $this->export(OscalBuilder::MODEL_SSP);
        $this->assertCount(93, $ssp['control-implementation']['implemented-requirements']);

        $this->export(OscalBuilder::MODEL_ASSESSMENT_RESULTS);
        $this->assertNull(OscalExport::build('poam'));
    }

    public function testSspCarriesExclusionsAndProfileOnlyKeepsSelectedControls(): void
    {
        global $DB;

        $excluded = $this->control('A.7.4');
        $DB->update(Control::getTable(), [
            'applicability'         => 'no',
            'justification'         => 'Fictitious exclusion justification',
            'exclusion_category'    => 'out_of_scope',
            'compensating_measures' => 'Fictitious compensating measure',
            'residual_risk'         => 'low',
        ], ['id' => $excluded->getID()]);
        $partial = $this->control('A.5.7');
        $DB->update(Control::getTable(), [
            'applicability'         => 'partial',
            'implementation_status' => 'in_progress',
            'justification'         => 'Fictitious partial justification',
        ], ['id' => $partial->getID()]);

        $ssp = $this->export(OscalBuilder::MODEL_SSP);
        $requirement = $this->requirement($ssp, 'a.7.4');
        $component = $requirement['by-components'][0];
        $this->assertSame('not-applicable', $component['implementation-status']['state']);
        $this->assertSame('Fictitious exclusion justification', $component['description']);
        $this->assertStringContainsString(
            'Fictitious compensating measure',
            $component['implementation-status']['remarks']
        );
        $props = array_column($requirement['props'], 'value', 'name');
        $this->assertSame('out_of_scope', $props['exclusion-category']);
        $this->assertSame('low', $props['residual-risk']);
        $this->assertSame(
            'partial',
            $this->requirement($ssp, 'a.5.7')['by-components'][0]['implementation-status']['state']
        );

        $ids = $this->export(OscalBuilder::MODEL_PROFILE)['imports'][0]['include-controls'][0]['with-ids'];
        $this->assertNotContains('a.7.4', $ids);
        $this->assertContains('a.5.7', $ids, 'Partiellement applicable : retenue.');
    }

    public function testAssessmentResultsFollowTheLatestTest(): void
    {
        global $DB;

        $control = $this->control('A.8.13');
        foreach ([['2026-01-10', 'ineffective'], ['2026-06-20', 'effective']] as [$date, $result]) {
            $DB->insert(ControlTest::getTable(), [
                'plugin_grcmanager_controls_id' => $control->getID(),
                'test_date'                     => $date,
                'method'                        => 'technical',
                'result'                        => $result,
                'comment'                       => 'Fictitious restore test <b>' . $date . '</b>',
                'next_test_date'                => '2027-06-20',
            ]);
        }

        $results = $this->export(OscalBuilder::MODEL_ASSESSMENT_RESULTS)['results'][0];
        $finding = null;
        foreach ($results['findings'] as $candidate) {
            if ($candidate['target']['target-id'] === 'a.8.13_obj') {
                $finding = $candidate;
            }
        }
        $this->assertNotNull($finding);
        $this->assertSame('satisfied', $finding['target']['status']['state']);
        $this->assertCount(2, $finding['related-observations']);
        $json = OscalBuilder::encode(['x' => $results]);
        $this->assertStringNotContainsString('<b>', $json, 'Balises échappées dans le JSON.');
    }

    public function testOnlyTheSoaOfTheActiveEntityIsExported(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPUnit OSCAL other entity');
        $DB->insert(Control::getTable(), [
            'entities_id'           => $entity,
            'is_recursive'          => 1,
            'code'                  => 'A.5.1',
            'theme'                 => 'organizational',
            'applicability'         => 'yes',
            'implementation_status' => 'implemented',
            'justification'         => 'Fictitious justification of the other entity',
        ]);
        EntityPerimeter::reset();

        $root = OscalBuilder::encode(['x' => $this->export(OscalBuilder::MODEL_SSP)]);
        $this->assertStringNotContainsString('Fictitious justification of the other entity', $root);

        $this->limitTo($entity);
        $ssp = $this->export(OscalBuilder::MODEL_SSP);
        $this->assertCount(1, $ssp['control-implementation']['implemented-requirements']);
        $this->assertSame('glpi-entity-' . $entity, $ssp['system-characteristics']['system-ids'][0]['id']);
        $this->assertStringContainsString(
            'Fictitious justification of the other entity',
            OscalBuilder::encode(['x' => $ssp])
        );
    }

    public function testMenuNeedsTheRightToReadTheSoa(): void
    {
        $menu = OscalExport::menu([OscalBuilder::MODEL_CATALOG, OscalBuilder::MODEL_SSP, 'unknown']);
        $this->assertCount(2, $menu);
        $this->assertStringEndsWith('front/oscal.export.php?model=catalog', $menu[0]['url']);

        $_SESSION['glpiactiveprofile'][Control::RIGHTNAME] = 0;
        $this->assertSame([], OscalExport::menu([OscalBuilder::MODEL_CATALOG]));
    }
}
