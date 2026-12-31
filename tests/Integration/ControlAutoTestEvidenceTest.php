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

use Document;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlAutoTest;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\EvidencePack;
use GlpiPlugin\Grcmanager\Install\ControlAutoTestTables;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\RiskResidualSuggestion;
use GlpiPlugin\Grcmanager\Services\Control\ControlAutoTestRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\ResidualSuggestionRules;
use GlpiPlugin\Grcmanager\Services\Risk\ResidualSuggestionSettings;

/**
 * Issue #2012 : historique d'un test automatique archivé en preuve, test d'efficacité proposé mais
 * jamais enregistré seul, retour au vert, prise en compte dans le risque résiduel proposé.
 */
final class ControlAutoTestEvidenceTest extends GrcmanagerIntegrationTestCase
{
    private const KRI_NAME = 'PHPU-2012 fictive indicator';

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        \Config::setConfigurationValues('plugin:grcmanager', [
            ResidualSuggestionSettings::ENABLED_KEY   => '1',
            ResidualSuggestionSettings::MAX_STEPS_KEY => '2',
        ]);
        ResidualSuggestionSettings::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
        ResidualSuggestionSettings::reset();
    }

    private function control(): Control
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => Control::getTable(),
            'WHERE' => ['code' => 'A.8.24', 'entities_id' => 0],
            'LIMIT' => 1,
        ])->current();
        $this->assertNotNull($row);
        $DB->update(Control::getTable(), [
            'applicability' => 'yes', 'implementation_status' => 'verified',
        ], ['id' => $row['id']]);
        $control = new Control();
        $this->assertTrue($control->getFromDB((int) $row['id']));

        return $control;
    }

    private function autoTest(Control $control, float $value): ControlAutoTest
    {
        $kri = new RiskIndicator();
        $kriId = (int) $kri->add([
            'name' => self::KRI_NAME, 'entities_id' => 0, 'threshold_warning' => '5', 'threshold_critical' => '10',
        ]);
        $this->assertTrue($kri->getFromDB($kriId));
        $kri->recordValue($value, date('Y-m-d'));
        $id = ControlAutoTest::createFor($control, [
            'plugin_grcmanager_riskindicators_id' => $kriId,
            'name'                                => 'PHPU-2012 fictive test',
            'fail_level'                          => Rules::FAIL_RED,
        ]);
        $test = new ControlAutoTest();
        $this->assertTrue($test->getFromDB($id));

        return $test;
    }

    public function testTheHistoryIsArchivedOnceAndJoinsTheEvidencePack(): void
    {
        global $DB;

        $control = $this->control();
        $test = $this->autoTest($control, 1);
        $this->assertSame(0, $test->archivedDocument());
        $first = $test->archiveHistory();
        $this->assertTrue($first['created']);
        $this->assertTrue(Evidence::isDocumentLinked(Control::class, $control->getID(), $first['id']));
        $this->assertSame(
            ['itemtype' => Control::class, 'items_id' => $control->getID()],
            RestrictedDocument::sourceOf($first['id'])
        );
        $document = new Document();
        $this->assertTrue($document->getFromDB($first['id']));
        $this->assertStringNotContainsString(self::KRI_NAME, (string) $document->fields['name']);
        $this->assertStringNotContainsString(
            self::KRI_NAME,
            $test->renderHistory($control, ControlAutoTest::evidenceHistory($test->getID()))
        );
        $this->assertSame(['id' => $first['id'], 'created' => false], $test->archiveHistory(), 'Sans doublon.');

        $found = json_encode(EvidencePack::collect(0));
        $this->assertStringContainsString('"' . $document->fields['name'] . '"', stripslashes((string) $found));

        // Un nouveau relevé donne un nouvel historique.
        $DB->insert(ControlAutoTestTables::RESULTS, [
            'plugin_grcmanager_controlautotests_id' => $test->getID(), 'check_date' => $this->today('-1 day'),
            'result' => Rules::FAILED, 'fail_level' => Rules::FAIL_RED, 'is_automatic' => 1,
        ]);
        $second = $test->archiveHistory();
        $this->assertTrue($second['created']);
        $this->assertNotSame($first['id'], $second['id']);
    }

    public function testArchivingNeedsTheRightToChangeTheControl(): void
    {
        $control = $this->control();
        $test = $this->autoTest($control, 1);
        $documents = countElementsInTable(Document::getTable());
        $_SESSION['glpiactiveprofile'][Control::$rightname] = READ;
        $this->assertFalse(ControlAutoTest::canArchive($control));
        $this->assertSame(['id' => 0, 'created' => false], $test->archiveHistory());
        $this->assertSame($documents, countElementsInTable(Document::getTable()));
    }

    public function testTheEffectivenessTestIsOnlyProposed(): void
    {
        $control = $this->control();
        $before = countElementsInTable(ControlTest::getTable());
        $test = $this->autoTest($control, 12);
        $archived = $test->archiveHistory();
        $proposal = $test->effectivenessProposal();
        $this->assertNotNull($proposal);
        $this->assertSame('ineffective', $proposal['result']);
        $this->assertSame($archived['id'], $proposal['documents_id']);
        $this->assertStringNotContainsString(self::KRI_NAME, $proposal['comment']);

        ob_start();
        ControlAutoTest::displayTabContentForItem($control);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('name="archive_history"', $html);
        $this->assertStringContainsString('controltest.form.php', $html);
        $this->assertSame($before, countElementsInTable(ControlTest::getTable()), 'Rien enregistré sans clic.');
    }

    public function testBackToGreenIsInstalledDisabled(): void
    {
        global $DB;

        $rows = array_values(iterator_to_array($DB->request([
            'FROM'  => 'glpi_notifications',
            'WHERE' => ['itemtype' => Control::class, 'event' => ControlAutoTest::EVENT_RECOVERED],
        ]), false));
        $this->assertCount(1, $rows);
        $this->assertSame(0, (int) $rows[0]['is_active']);
    }

    public function testAutomatedTestsLimitTheSuggestionWithoutChangingTheRisk(): void
    {
        global $DB;

        $control = $this->control();
        $risk = new Risk();
        $riskId = (int) $risk->add([
            'title' => 'PHPU-2012 fictive risk', 'category' => 'technical', 'probability' => 'certain',
            'impact' => 'medium', 'treatment' => 'mitigate', 'users_id' => (int) $_SESSION['glpiID'],
        ]);
        $this->assertGreaterThan(0, $riskId);
        $DB->insert('glpi_plugin_grcmanager_controls_risks', [
            'plugin_grcmanager_controls_id' => $control->getID(), 'plugin_grcmanager_risks_id' => $riskId,
        ]);
        $risk->getFromDB($riskId);
        $before = $risk->fields;
        $without = RiskResidualSuggestion::compute($risk->fields);
        $this->assertSame(1.0, $without['coverage']);

        $test = $this->autoTest($control, 12);
        $with = RiskResidualSuggestion::compute($risk->fields);
        $this->assertSame(0.0, (float) $with['coverage']);
        $this->assertSame(ResidualSuggestionRules::LIMIT_AUTO_TEST, $with['controls'][0]['limited_by']);
        $this->assertSame(1, $with['controls'][0]['auto_tests']['total']);
        $this->assertFalse($with['alert'], 'Un test automatique ne déclare pas la mesure en échec.');

        ob_start();
        RiskResidualSuggestion::displayTabContentForItem($risk);
        $this->assertStringContainsString('data-grc-auto-tests="0/1"', (string) ob_get_clean());

        $DB->update(ControlAutoTest::getTable(), ['is_active' => 0], ['id' => $test->getID()]);
        $this->assertSame(1.0, RiskResidualSuggestion::compute($risk->fields)['coverage'], 'En pause : ignoré.');
        $risk->getFromDB($riskId);
        $this->assertSame($before, $risk->fields, 'Le risque ne change jamais seul.');
    }
}
