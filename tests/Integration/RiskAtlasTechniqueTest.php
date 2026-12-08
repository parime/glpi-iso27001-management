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
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskAtlasTechnique;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Risk\MitreAtlas;

/**
 * Issue #880 : techniques MITRE ATLAS rattachées aux risques, invisibles tant que le catalogue
 * n'est pas activé.
 */
final class RiskAtlasTechniqueTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FrameworkConfig::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        FrameworkConfig::reset();
    }

    private function enable(bool $enabled): void
    {
        FrameworkConfig::setEnabled(FrameworkSelection::MITRE_ATLAS, $enabled);
        FrameworkConfig::reset();
    }

    private function createRisk(string $title): Risk
    {
        $risk = new Risk();
        $id = (int) $risk->add(['title' => $title, 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $risk->getFromDB($id);

        return $risk;
    }

    public function testDisabledByDefaultAndHiddenEverywhere(): void
    {
        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::enabled(), [FrameworkSelection::MITRE_ATLAS])));
        FrameworkConfig::reset();
        $risk = $this->createRisk('PHPUnit ATLAS desactive');

        $this->assertFalse(RiskAtlasTechnique::isEnabled());
        $this->assertFalse(RiskAtlasTechnique::canView());
        $this->assertSame('', (new RiskAtlasTechnique())->getTabNameForItem($risk));
        $this->assertFalse(RiskAtlasTechnique::canEditRisk($risk->getID()));
        $this->assertFalse(RiskAtlasTechnique::addFromInput($risk->getID(), 'AML.T0051'));
        $this->assertSame(0, countElementsInTable(RiskAtlasTechnique::getTable(), [
            'plugin_grcmanager_risks_id' => $risk->getID(),
        ]));
    }

    public function testLinkFromListFreeInputAndName(): void
    {
        $this->enable(true);
        $risk = $this->createRisk('PHPUnit ATLAS assistant');
        $riskId = $risk->getID();

        $this->assertTrue(RiskAtlasTechnique::addFromInput($riskId, 'AML.T0051|AML.TA0005', 'assistant interne'));
        $this->assertTrue(RiskAtlasTechnique::addFromInput($riskId, 'aml.t0020'));
        $this->assertTrue(RiskAtlasTechnique::addFromInput($riskId, 'LLM Prompt Injection: Direct'));
        // Déjà rattachée, inconnue, technique ATT&CK : rien n'est ajouté.
        $this->assertFalse(RiskAtlasTechnique::addFromInput($riskId, 'AML.T0051'));
        $this->assertFalse(RiskAtlasTechnique::addFromInput($riskId, 'AML.T9999'));
        $this->assertFalse(RiskAtlasTechnique::addFromInput($riskId, 'T1566'));

        $rows = (new RiskAtlasTechnique())->find(['plugin_grcmanager_risks_id' => $riskId], ['technique ASC']);
        $this->assertSame(['AML.T0020', 'AML.T0051', 'AML.T0051.000'], array_values(array_column($rows, 'technique')));
        $this->assertNotSame('', (new RiskAtlasTechnique())->getTabNameForItem($risk));

        $counts = RiskAtlasTechnique::countsByTechnique();
        $this->assertSame(1, $counts['AML.T0051']);
    }

    public function testDirectAddRefusesAnUnknownTechnique(): void
    {
        $this->enable(true);
        $risk = $this->createRisk('PHPUnit ATLAS inconnue');

        $this->assertFalse((new RiskAtlasTechnique())->add([
            'plugin_grcmanager_risks_id' => $risk->getID(),
            'technique'                  => 'AML.T9999',
        ]));
    }

    public function testOnlyTheCommentCanChange(): void
    {
        $this->enable(true);
        $risk = $this->createRisk('PHPUnit ATLAS commentaire');
        RiskAtlasTechnique::addFromInput($risk->getID(), 'AML.T0051');
        $row = new RiskAtlasTechnique();
        $this->assertTrue($row->getFromDBByCrit(['plugin_grcmanager_risks_id' => $risk->getID()]));

        $row->update(['id' => $row->getID(), 'comment' => 'documents piégés', 'technique' => 'AML.T0020']);
        $row->getFromDB($row->getID());
        $this->assertSame('documents piégés', $row->fields['comment']);
        $this->assertSame('AML.T0051', $row->fields['technique']);
    }

    public function testTabShowsOfficialMitigationsAndIndicativeControls(): void
    {
        global $DB;

        $this->enable(true);
        $risk = $this->createRisk('PHPUnit ATLAS mesures');
        RiskAtlasTechnique::addFromInput($risk->getID(), 'AML.T0051');

        // A.8.26 est proposée par plusieurs atténuations de l'injection de prompt (AML.M0020, AML.M0033).
        $control = new Control();
        $this->assertTrue($control->getFromDBByCrit(['code' => 'A.8.26', 'entities_id' => 0]));
        $DB->insert('glpi_plugin_grcmanager_controls_risks', [
            'plugin_grcmanager_controls_id' => $control->getID(),
            'plugin_grcmanager_risks_id'    => $risk->getID(),
        ]);

        $data = RiskAtlasTechnique::tabData($risk);
        $this->assertCount(1, $data['rows']);
        $this->assertSame('AML.T0051', $data['rows'][0]['id']);
        $this->assertSame(
            array_column(MitreAtlas::mitigationsFor('AML.T0051'), 'id'),
            array_column($data['rows'][0]['mitigations'], 'id')
        );
        $suggested = array_column($data['suggested'], null, 'code');
        $this->assertArrayHasKey('A.8.26', $suggested);
        $this->assertTrue($suggested['A.8.26']['linked']);
        $this->assertContains('AML.M0020', $suggested['A.8.26']['mitigations']);
        $this->assertNotSame([], $suggested['A.8.26']['why']);
        $this->assertStringContainsString('Apache', $data['notice']);
    }

    public function testCatalogViewFollowsTheMatrix(): void
    {
        $this->enable(true);
        $data = RiskAtlasTechnique::catalogData([]);

        $this->assertSame(array_keys(MitreAtlas::tactics()), array_column($data['tactics'], 'id'));
        $this->assertCount(count(MitreAtlas::mitigations()), $data['mitigations']);
        $byId = [];
        foreach ($data['tactics'] as $tactic) {
            foreach ($tactic['techniques'] as $technique) {
                $byId[$technique['id']] = $technique;
            }
        }
        $this->assertArrayHasKey('AML.T0051', $byId);
        $this->assertContains('AML.T0051.000', array_column($byId['AML.T0051']['children'], 'id'));
        $this->assertArrayNotHasKey('AML.T0051.000', $byId);
    }
}
