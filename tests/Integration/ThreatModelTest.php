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

use Appliance;
use GlpiPlugin\Grcmanager\ApplicationSecurity;
use GlpiPlugin\Grcmanager\Feature\ThreatModelFeature;
use GlpiPlugin\Grcmanager\Install\ThreatModelTables;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\SecureDevelopment\ThreatModelRules as Rules;
use GlpiPlugin\Grcmanager\ThreatModel;

/**
 * Issue #1688 : analyse des menaces (STRIDE) d'applications fictives, l'une dans l'entité de test
 * (seule entité active), l'autre dans une entité cachée. Aucune assertion sur un libellé traduit.
 */
final class ThreatModelTest extends GrcmanagerIntegrationTestCase
{
    private int $entity;

    private int $hiddenEntity;

    private string $suffix;

    /** @var array<string, int> */
    private array $apps = [];

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->suffix = (string) random_int(1000, 9999);
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo STRIDE ' . $this->suffix);
        $this->hiddenEntity = $this->createTestEntity(0, 'PhpUnitDemo STRIDE cachee ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $_SESSION['glpiactive_entity'] = $this->entity;
        foreach (['portal' => $this->entity, 'hidden' => $this->hiddenEntity] as $key => $entity) {
            $id = (int) (new Appliance())->add(['name' => 'stride-' . $key . $this->suffix, 'entities_id' => $entity]);
            $this->assertGreaterThan(0, $id);
            $this->apps[$key] = $id;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        parent::tearDown();
    }

    /** @return array<string, string> */
    private function threat(string $category, string $status = Rules::STATUS_OPEN, int $risk = 0): array
    {
        return [
            'component'                  => 'API ' . $category,
            'category'                   => $category,
            'description'                => 'Menace ' . $category . ' ' . $this->suffix,
            'mitigation'                 => $status === Rules::STATUS_MITIGATED ? 'Mesure ' . $category : '',
            'status'                     => $status,
            'plugin_grcmanager_risks_id' => (string) $risk,
        ];
    }

    public function testThreatsAreSavedValidatedSortedAndLinkedToVisibleRisksOnly(): void
    {
        $app = $this->apps['portal'];
        $this->assertTrue(ThreatModel::canUseApplication($app));
        $this->assertFalse(ThreatModel::canUseApplication($this->apps['hidden']));

        $visibleRisk = (int) (new Risk())->add([
            'title' => 'PHPU-1688-RISK-' . $this->suffix, 'entities_id' => $this->entity,
        ]);
        // Risk::add() refuse une entité hors de la session : le risque caché est créé pendant que
        // l'entité cachée est active, puis la session revient à la seule entité de test.
        $_SESSION['glpiactiveentities'] = [$this->entity, $this->hiddenEntity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity, $this->hiddenEntity]);
        $hiddenRisk = (int) (new Risk())->add([
            'title' => 'PHPU-1688-HIDDEN-' . $this->suffix, 'entities_id' => $this->hiddenEntity,
        ]);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $this->assertGreaterThan(0, $visibleRisk);
        $this->assertGreaterThan(0, $hiddenRisk);

        $planned = $this->threat(Rules::TAMPERING, Rules::STATUS_PLANNED, $visibleRisk);
        $mitigated = $this->threat(Rules::SPOOFING, Rules::STATUS_MITIGATED, $hiddenRisk);
        $this->assertNull(ThreatModel::saveThreat($app, $planned));
        $this->assertNull(ThreatModel::saveThreat($app, $mitigated));
        // Saisies refusées : catégorie inconnue, mesure en place non décrite.
        $unknown = ['category' => 'phishing'] + $this->threat(Rules::SPOOFING);
        $this->assertNotNull(ThreatModel::saveThreat($app, $unknown));
        $this->assertNotNull(ThreatModel::saveThreat($app, ['mitigation' => ''] + $this->threat(
            Rules::SPOOFING,
            Rules::STATUS_MITIGATED
        )));

        $threats = ThreatModel::threatsFor($app);
        $this->assertSame([Rules::SPOOFING, Rules::TAMPERING], array_column($threats, 'category'));
        $this->assertSame(0, (int) $threats[0]['plugin_grcmanager_risks_id'], 'risque d\'une entité cachée écarté');
        $this->assertSame($visibleRisk, (int) $threats[1]['plugin_grcmanager_risks_id']);

        // Modification et suppression : seulement une menace de cette application.
        $id = (int) $threats[1]['id'];
        $this->assertNotNull(ThreatModel::saveThreat($this->apps['hidden'], $this->threat(Rules::TAMPERING), $id));
        $this->assertNull(ThreatModel::saveThreat($app, $this->threat(Rules::TAMPERING, Rules::STATUS_ACCEPTED), $id));
        $this->assertSame(Rules::STATUS_ACCEPTED, ThreatModel::threatsFor($app)[1]['status']);
        $this->assertFalse(ThreatModel::deleteThreat($this->apps['hidden'], $id));
        $this->assertTrue(ThreatModel::deleteThreat($app, $id));
        $this->assertCount(1, ThreatModel::threatsFor($app));
    }

    public function testTheTabShowsTheAnalysisAndTheReviewIsDated(): void
    {
        $app = $this->apps['portal'];
        $this->assertNull(ThreatModel::saveThreat($app, $this->threat(Rules::DENIAL_OF_SERVICE)));
        $this->assertSame(Rules::REVIEW_NEVER, ThreatModel::tabData($app)['review_state']);

        $this->assertTrue(ThreatModel::recordReview($app, 'Revue annuelle ' . $this->suffix));
        $data = ThreatModel::tabData($app);
        $this->assertSame(Rules::REVIEW_OK, $data['review_state']);
        $this->assertCount(1, $data['reviews']);
        $this->assertSame(1, $data['reviews'][0]['threats']);
        $this->assertSame(1, $data['reviews'][0]['open']);
        $this->assertSame(1, $data['summary']['by_category'][Rules::DENIAL_OF_SERVICE]);

        $appliance = new Appliance();
        $this->assertTrue($appliance->getFromDB($app));
        $this->assertNotSame('', (new ThreatModel())->getTabNameForItem($appliance));
        ob_start();
        $this->assertTrue(ThreatModel::displayTabContentForItem($appliance));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-threat-model', $html);
        $this->assertStringContainsString('Menace denial_of_service ' . $this->suffix, $html);
        $this->assertStringContainsString('Revue annuelle ' . $this->suffix, $html);
        $this->assertStringContainsString(Rules::SOURCE_URL, $html);

        // Application d'une entité cachée : pas d'onglet.
        $hidden = new Appliance();
        $this->assertTrue($hidden->getFromDB($this->apps['hidden']));
        $this->assertFalse(ThreatModel::displayTabContentForItem($hidden));
    }

    public function testEvidenceRightsAndPurge(): void
    {
        $app = $this->apps['portal'];
        // L'application entre dans le registre du développement sécurisé.
        $sheet = ['framework' => 'owasp_asvs', 'environments_separated' => 'yes'];
        $this->assertNull(ApplicationSecurity::saveFor($app, $sheet));
        $this->assertNull(ThreatModel::saveThreat($app, $this->threat(Rules::REPUDIATION)));
        $this->assertTrue(ThreatModel::recordReview($app, ''));

        foreach (ThreatModel::CONTROL_CODES as $code) {
            $evidence = ThreatModelFeature::controlEvidence($code);
            $this->assertNotNull($evidence, $code);
            $this->assertSame(1, $evidence['applications']);
            $this->assertSame(1, $evidence['analysed']);
            $this->assertSame(1, $evidence['reviewed']);
            $this->assertSame(1, $evidence['open_threats']);
        }
        $this->assertNull(ThreatModelFeature::controlEvidence('A.8.28'));

        // En lecture seule : onglet lisible, sans formulaire.
        $plugin = $_SESSION['glpiactiveprofile'][SectionRights::ASSET] ?? 0;
        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = READ;
        try {
            $this->assertTrue(ThreatModel::canView());
            $data = ThreatModel::tabData($app);
            $this->assertFalse($data['can_create']);
            $this->assertFalse($data['can_update']);
            $this->assertFalse($data['can_purge']);
        } finally {
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = $plugin;
        }
        // Sans lecture des applications : rien n'est visible.
        $right = $_SESSION['glpiactiveprofile']['appliance'];
        $_SESSION['glpiactiveprofile']['appliance'] = 0;
        try {
            $this->assertFalse(ThreatModel::canView());
            $this->assertNull(ThreatModelFeature::controlEvidence('A.8.27'));
        } finally {
            $_SESSION['glpiactiveprofile']['appliance'] = $right;
        }

        // Application supprimée définitivement (rappel de purge de hook.php) : son analyse disparaît.
        $appliance = new Appliance();
        $this->assertTrue($appliance->getFromDB($app));
        ThreatModel::forgetItem($appliance);
        $this->assertSame(0, countElementsInTable(ThreatModelTables::THREATS, ['appliances_id' => $app]));
        $this->assertSame(0, countElementsInTable(ThreatModelTables::REVIEWS, ['appliances_id' => $app]));
    }

    /** Issue #1701 : risque créé depuis une menace, puis rapport PDF de l'analyse. */
    public function testARiskIsCreatedFromAThreatAndTheReportListsTheAnalysis(): void
    {
        $app = $this->apps['portal'];
        $this->assertNull(ThreatModel::saveThreat($app, $this->threat(Rules::INFORMATION_DISCLOSURE)));
        $this->assertNull(ThreatModel::saveThreat($app, $this->threat(Rules::SPOOFING, Rules::STATUS_MITIGATED)));
        $threats = ThreatModel::threatsFor($app);
        $disclosure = (int) $threats[1]['id'];

        // Menace d'une autre application : refusée, aucun risque créé.
        $this->assertIsString(ThreatModel::createRisk($this->apps['hidden'], $disclosure));

        $riskId = ThreatModel::createRisk($app, $disclosure);
        $this->assertIsInt($riskId);
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($riskId));
        $this->assertSame($this->entity, (int) $risk->fields['entities_id']);
        $this->assertSame('technical', $risk->fields['category']);
        $this->assertStringContainsString('stride-portal' . $this->suffix, (string) $risk->fields['title']);
        $this->assertStringContainsString('API ' . Rules::INFORMATION_DISCLOSURE, (string) $risk->fields['title']);
        $this->assertStringContainsString(
            'Menace ' . Rules::INFORMATION_DISCLOSURE . ' ' . $this->suffix,
            (string) $risk->fields['description']
        );
        $this->assertSame($riskId, (int) ThreatModel::threatsFor($app)[1]['plugin_grcmanager_risks_id']);
        // Déjà liée : pas de second risque.
        $this->assertIsString(ThreatModel::createRisk($app, $disclosure));

        // Sans droit de créer un risque : refus, bouton masqué.
        $right = $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] ?? 0;
        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = READ;
        try {
            $this->assertFalse(ThreatModel::canCreateRisk());
            $this->assertFalse(ThreatModel::tabData($app)['can_add_risk']);
            $this->assertIsString(ThreatModel::createRisk($app, (int) $threats[0]['id']));
        } finally {
            $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = $right;
        }
        $this->assertTrue(ThreatModel::tabData($app)['can_add_risk']);

        $this->assertTrue(ThreatModel::recordReview($app, 'Revue PDF ' . $this->suffix));
        $html = ThreatModel::renderPdf($app);
        $this->assertStringContainsString('stride-portal' . $this->suffix, $html);
        $this->assertStringContainsString('Menace ' . Rules::SPOOFING . ' ' . $this->suffix, $html);
        $this->assertStringContainsString('Mesure ' . Rules::SPOOFING, $html);
        $this->assertStringContainsString('Revue PDF ' . $this->suffix, $html);
        $this->assertSame($risk->fields['title'], ThreatModel::tabData($app)['threats'][1]['risk_name']);
        $this->assertStringContainsString(Rules::SOURCE_URL, $html);
        $this->assertStringContainsString('A.8.25', $html);
        $this->assertStringEndsWith('/front/threatmodel.pdf.php?appliances_id=' . $app, ThreatModel::getPdfURL($app));
    }
}
