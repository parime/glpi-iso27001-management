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

use Config;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Delegation;
use GlpiPlugin\Grcmanager\Feature\ControlEvidenceProvider;
use GlpiPlugin\Grcmanager\Feature\FeatureRegistry;
use GlpiPlugin\Grcmanager\Feature\IsmsResourceFeature;
use GlpiPlugin\Grcmanager\Install\IsmsResourceTables as Tables;
use GlpiPlugin\Grcmanager\IsmsCommunication;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\IsmsResources;
use GlpiPlugin\Grcmanager\IsmsResourceTab;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\ManagementReviewDossier;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;
use GlpiPlugin\Grcmanager\ResponsibilityVersion;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskFinancialEstimate;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\RiskTreatmentItem;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceSettings;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialEstimateSettings;
use GlpiPlugin\Grcmanager\TrustCenter;
use GlpiPlugin\Grcmanager\WhistleblowChannel;
use GlpiPlugin\Grcmanager\WhistleblowReport;

/**
 * Issue #1865 : ressources du SMSI (7.1). Les montants utilisés (77 123...) sont choisis pour être
 * reconnus dans un rendu ; aucun libellé traduit n'est comparé.
 */
final class IsmsResourcesTest extends GrcmanagerIntegrationTestCase
{
    private const YEAR = 2031;

    /** @var array<string, mixed> */
    private array $savedSession = [];
    private int $entity = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->entity = $this->createTestEntity(0, 'PHPUNIT ressources');
        // Une seule entité : les chiffres ne dépendent pas des données de l'instance.
        $this->scope([$this->entity]);
        $this->right(IsmsResources::BUDGET_RIGHT, READ | UPDATE);
        FinancialEstimateSettings::save(true, 'EUR');
        IsmsResourceSettings::save(1, 200);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        parent::tearDown();
        RiskTreatmentItem::clearCache();
        FinancialEstimateSettings::reset();
    }

    /** @param list<int> $entities */
    private function scope(array $entities): void
    {
        $_SESSION['glpiactive_entity'] = $entities[0];
        $_SESSION['glpiactiveentities'] = $entities;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
    }

    private function right(string $name, int $value): void
    {
        $_SESSION['glpiactiveprofile'][$name] = $value;
    }

    private function risk(string $title, ?int $entity = null): Risk
    {
        $risk = new Risk();
        $id = (int) $risk->add([
            'title' => $title, 'entities_id' => $entity ?? $this->entity, 'probability' => 'probable',
            'impact' => 'high', 'category' => 'technical', 'treatment' => 'mitigate',
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($risk->getFromDB($id));

        return $risk;
    }

    /** @param array<string, mixed> $input */
    private function action(Risk $risk, array $input = []): int
    {
        $id = (int) (new RiskTreatmentAction())->add($input + [
            'plugin_grcmanager_risks_id' => $risk->getID(),
            'description'                => 'PHPUNIT action',
            'status'                     => 'planned',
            'due_date'                   => self::YEAR . '-05-10',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function control(): Control
    {
        global $DB;

        $DB->insert(Control::getTable(), [
            'code' => 'A.8.13', 'theme' => 'technological', 'entities_id' => $this->entity, 'is_recursive' => 0,
        ]);
        $control = new Control();
        $this->assertTrue($control->getFromDB((int) $DB->insertId()));

        return $control;
    }

    private static function money(float $amount): string
    {
        return FinancialEstimateSettings::format($amount);
    }

    public function testInstallationCreatesTheTablesAndTheRight(): void
    {
        global $DB;

        $this->assertTrue($DB->tableExists(Tables::BUDGETS));
        $this->assertTrue($DB->tableExists(Tables::RESOURCES));
        $this->assertGreaterThan(
            0,
            countElementsInTable('glpi_profilerights', ['name' => IsmsResources::BUDGET_RIGHT])
        );
        $this->assertContains(
            IsmsResourceFeature::class,
            FeatureRegistry::implementing(ControlEvidenceProvider::class)
        );
        // La page suit les exigences, dans le même onglet replié ; la barre reste à 7 onglets au plus.
        $pages = Sections::pages(ContextItem::class);
        $keys = array_keys($pages);
        $position = array_search(IsmsRequirement::class, $keys, true);
        $this->assertSame(0, $position);
        $this->assertContains(IsmsResources::class, $keys);
        $this->assertSame(
            $pages[IsmsRequirement::class]['tab_group'],
            $pages[IsmsResources::class]['tab_group']
        );
        $this->assertSectionBarFits();
        // Les obligations partagent l'onglet des exigences ; la page de confiance les suit toujours.
        $this->assertSame(
            $pages[IsmsRequirement::class]['tab_group'],
            $pages[ComplianceObligation::class]['tab_group']
        );
        $this->assertGreaterThan(
            array_search(ComplianceObligation::class, $keys, true),
            array_search(TrustCenter::class, $keys, true)
        );
        // Les décisions déléguées suivent la matrice et son approbation, avant le plan de communication.
        $this->assertSame($pages[ResponsibilityActivity::class]['tab_group'], $pages[Delegation::class]['tab_group']);
        $this->assertGreaterThan(
            array_search(ResponsibilityVersion::MENU_KEY, $keys, true),
            array_search(Delegation::class, $keys, true)
        );
        $this->assertGreaterThan(
            array_search(Delegation::class, $keys, true),
            array_search(IsmsCommunication::class, $keys, true)
        );
        $this->assertSame(
            IsmsResources::getSearchURL(),
            IsmsRequirement::getLinkedModule('7.1')['url'] ?? null
        );
    }

    public function testBudgetCostsAndBreakdowns(): void
    {
        $this->assertTrue(IsmsResources::saveEnvelope([
            'fiscal_year' => self::YEAR, 'budget' => '10000', 'internal_fte' => '0.5', 'contractor_fte' => '',
            'comment' => 'PHPUNIT',
        ]));
        $risk = $this->risk('PHPUNIT-RES-1');
        $funded = $this->action($risk);
        $requested = $this->action($risk);
        $uncosted = $this->action($risk);
        $undated = $this->action($risk, ['due_date' => null]);
        $this->assertTrue(IsmsResourceTab::saveRisk($risk, ['resource' => [
            $funded    => [
                'planned' => '4000', 'actual' => '1500', 'effort' => '12.5', 'year' => '', 'funded' => '1',
            ],
            $requested => ['planned' => '900', 'actual' => '', 'effort' => '3', 'year' => ''],
        ]]));
        // Le coût prévu reste dans l'action (même valeur que l'estimation financière).
        $action = new RiskTreatmentAction();
        $this->assertTrue($action->getFromDB($funded));
        $this->assertSame(4000.0, (float) $action->fields['cost']);
        $control = $this->control();
        $this->assertTrue(IsmsResourceTab::saveControl($control, ['resource' => ['new' => [
            'planned' => '2000', 'actual' => '500', 'effort' => '90', 'year' => (string) self::YEAR, 'funded' => '1',
        ]]]));

        $data = IsmsResources::overview(self::YEAR);
        $amounts = $data['summary']['amounts'];
        $this->assertSame(self::money(10000), $amounts['budget']);
        $this->assertSame(self::money(2000), $amounts['spent']);
        $this->assertSame(self::money(4000), $amounts['committed']);
        $this->assertSame(self::money(4000), $amounts['remaining']);
        $this->assertSame(self::money(900), $amounts['requested']);
        $this->assertSame(60, $amounts['percent']);
        $this->assertTrue($amounts['requests_fit']);
        // 0,5 ETP x 200 jours = 100 jours pour 105,5 jours prévus.
        $this->assertSame('100', $data['summary']['capacity_days']);
        $this->assertTrue($data['summary']['overload']);
        $this->assertSame(1, $data['summary']['uncosted']);
        $this->assertSame(1, $data['summary']['unfunded']);
        $this->assertCount(1, $data['by_risk']);
        $this->assertSame(self::money(4900), $data['by_risk'][0]['planned']);
        $this->assertCount(1, $data['by_control']);
        $themes = array_column($data['by_theme'], 'spent', 'code');
        $this->assertSame(self::money(500), $themes['A.8']);
        $this->assertSame(self::money(0), $themes['A.5']);
        $this->assertSame(3, $data['todo']['total'], 'à financer, à chiffrer, sans exercice');
        $this->assertSame([false, false, true], array_column($data['todo']['rows'], 'undated'));
        $this->assertGreaterThan(0, $uncosted + $undated);

        // Action terminée : plus rien n'est engagé, seul le réel compte.
        $this->assertTrue($action->update(['id' => $funded, 'status' => 'done']));
        $amounts = IsmsResources::overview(self::YEAR)['summary']['amounts'];
        $this->assertSame(self::money(1500), $amounts['committed']);
    }

    public function testCostPerPointUsesTheResidualScore(): void
    {
        $risk = $this->risk('PHPUNIT-RES-2');
        $this->assertTrue($risk->update([
            'id' => $risk->getID(), 'residual_probability' => 'rare', 'residual_impact' => 'low',
        ]));
        $this->assertTrue($risk->getFromDB($risk->getID()));
        $drop = (float) $risk->fields['computed_score'] - (float) $risk->fields['residual_score'];
        $this->assertGreaterThan(0.0, $drop);
        $id = $this->action($risk);
        $planned = (string) (100 * $drop);
        $this->assertTrue(IsmsResourceTab::saveRisk($risk, ['resource' => [$id => ['planned' => $planned]]]));
        $this->assertSame(self::money(100), IsmsResources::overview(self::YEAR)['by_risk'][0]['per_point']);
    }

    public function testProjectCostsAreReadNotCopiedAndNeverCountedTwice(): void
    {
        global $DB;

        $DB->insert('glpi_projects', [
            'name' => 'PHPUNIT projet', 'entities_id' => $this->entity, 'is_recursive' => 0,
            'plan_start_date' => (self::YEAR + 1) . '-02-01 00:00:00',
        ]);
        $projectId = (int) $DB->insertId();
        foreach (['-02-01' => 600, '-03-01' => 400] as $day => $cost) {
            $DB->insert('glpi_projectcosts', [
                'projects_id' => $projectId, 'name' => 'PHPUNIT', 'begin_date' => self::YEAR . $day, 'cost' => $cost,
                'entities_id' => $this->entity,
            ]);
        }
        $DB->insert('glpi_projectcosts', [
            'projects_id' => $projectId, 'name' => 'PHPUNIT', 'begin_date' => (self::YEAR + 1) . '-01-05', 'cost' => 50,
            'entities_id' => $this->entity,
        ]);
        // Coût sans date : exercice du début du projet.
        $DB->insert('glpi_projectcosts', [
            'projects_id' => $projectId, 'name' => 'PHPUNIT', 'cost' => 10, 'entities_id' => $this->entity,
        ]);
        $ids = [];
        $risks = [$this->risk('PHPUNIT-RES-3'), $this->risk('PHPUNIT-RES-4')];
        foreach ($risks as $risk) {
            $ids[] = $id = $this->action($risk);
            $DB->update(
                RiskTreatmentAction::getTable(),
                ['itemtype' => \Project::class, 'items_id' => $projectId],
                ['id' => $id]
            );
            // Un coût réel forgé sur une action liée à un projet n'est pas gardé.
            $this->assertTrue(IsmsResourceTab::saveRisk($risk, ['resource' => [
                $id => ['planned' => '700', 'actual' => '9999', 'funded' => '1'],
            ]]));
        }
        $this->assertSame(0, countElementsInTable(Tables::RESOURCES, [
            'items_id' => $ids, 'itemtype' => RiskTreatmentAction::class, ['NOT' => ['actual_cost' => null]],
        ]));
        $amounts = IsmsResources::overview(self::YEAR)['summary']['amounts'];
        $this->assertSame(self::money(1000), $amounts['spent']);
        // 1 400 prévus - 1 000 dépensés dans l'exercice - 60 dans le suivant.
        $this->assertSame(self::money(340), $amounts['committed']);
        $this->assertSame(
            self::money(60),
            IsmsResources::overview(self::YEAR + 1)['summary']['amounts']['spent']
        );
        // Même part dans l'onglet du risque que dans la page.
        $this->assertSame('530', IsmsResourceTab::riskData($risks[0])['rows'][0]['actual']);
        // Projet hors des entités de la session : ses coûts ne sont pas lus.
        $elsewhere = $this->createTestEntity(0, 'PHPUNIT autre');
        $DB->update('glpi_projects', ['entities_id' => $elsewhere], ['id' => $projectId]);
        RiskTreatmentItem::clearCache();
        $this->scope([$this->entity]);
        $this->assertSame(self::money(0), IsmsResources::overview(self::YEAR)['summary']['amounts']['spent']);
    }

    public function testNothingLeaksWithoutTheBudgetRight(): void
    {
        $this->assertTrue(IsmsResources::saveEnvelope(
            ['fiscal_year' => self::YEAR, 'budget' => '77123', 'comment' => 'accord 77123']
        ));
        $risk = $this->risk('PHPUNIT-RES-5');
        $id = $this->action($risk);
        $this->assertTrue(IsmsResourceTab::saveRisk($risk, ['resource' => [
            $id => ['planned' => '77123', 'actual' => '77123', 'effort' => '4'],
        ]]));
        $control = $this->control();
        $this->assertTrue(IsmsResourceTab::saveControl($control, ['resource' => ['new' => [
            'planned' => '77123', 'year' => (string) self::YEAR,
        ]]]));
        $dump = static fn (): string => (string) json_encode([
            IsmsResources::overview(self::YEAR), IsmsResources::envelopeForm(self::YEAR),
            IsmsResourceTab::riskData($risk), IsmsResourceTab::controlData($control),
            RiskFinancialEstimate::tabData($risk),
            IsmsResources::managementReviewSummary(self::YEAR . '-12-31', true),
        ]);
        $formatted = trim((string) json_encode(self::money(77123)), '"');
        $this->assertStringContainsString('77123', $dump());
        $this->assertStringContainsString($formatted, $dump());

        $this->right(IsmsResources::BUDGET_RIGHT, 0);
        $this->assertStringNotContainsString('77123', $dump());
        $this->assertStringNotContainsString($formatted, $dump());
        $this->assertNull(IsmsResources::overview(self::YEAR)['summary']['amounts']);
        $this->assertSame('4', IsmsResourceTab::riskData($risk)['rows'][0]['effort']);
        $fields = ['id' => $id, 'cost' => '77123'];
        RiskTreatmentAction::unsetUndisclosedFields($fields);
        $this->assertArrayNotHasKey('cost', $fields);

        // Et rien ne se modifie : ni l'enveloppe, ni le coût de l'action, même forgé.
        $this->assertFalse(IsmsResources::saveEnvelope(['fiscal_year' => self::YEAR, 'budget' => '1']));
        $this->assertFalse(IsmsResourceTab::canEdit($risk));
        $this->assertFalse(IsmsResourceTab::canEdit($control));
        $action = new RiskTreatmentAction();
        $this->assertTrue($action->update(['id' => $id, 'cost' => '1']));
        $this->assertTrue(RiskFinancialEstimate::save($risk, [
            'action_cost' => [$id => '1'], 'action_share' => [$id => '40'],
        ]));
        $this->assertTrue($action->getFromDB($id));
        $this->assertSame(77123.0, (float) $action->fields['cost']);
        $this->assertSame(40.0, (float) $action->fields['reduction_share']);
    }

    public function testEditingNeedsTheRightOnTheItemToo(): void
    {
        $risk = $this->risk('PHPUNIT-RES-6');
        $control = $this->control();
        $this->assertTrue(IsmsResourceTab::canEdit($risk));
        $this->assertTrue(IsmsResourceTab::canEdit($control));
        $this->right(Risk::RIGHTNAME, READ);
        $this->right(Control::RIGHTNAME, READ);
        $this->right(SectionRights::ORGANISATION, READ);
        $this->assertFalse(IsmsResourceTab::canEdit($risk));
        $this->assertFalse(IsmsResourceTab::canEdit($control));
        $this->assertFalse(IsmsResources::canEditEnvelope());
        // Sans la lecture des risques, la page garde les totaux sans nommer un risque.
        $this->right(Risk::RIGHTNAME, 0);
        $data = IsmsResources::overview(self::YEAR);
        $this->assertNull($data['by_risk']);
        $this->assertNull($data['todo']);
        $this->right(SectionRights::ORGANISATION, 0);
        $this->assertFalse(IsmsResources::canView());
        $this->assertNull(IsmsResources::clauseEvidence('7.1'));
    }

    public function testOtherEntitiesAreNotCounted(): void
    {
        $risk = $this->risk('PHPUNIT-RES-7');
        $id = $this->action($risk);
        $this->assertTrue(IsmsResourceTab::saveRisk($risk, ['resource' => [
            $id => ['planned' => '10', 'actual' => '10'],
        ]]));
        $this->assertTrue(IsmsResources::saveEnvelope(['fiscal_year' => self::YEAR, 'budget' => '100']));
        $control = $this->control();
        $this->assertTrue(IsmsResourceTab::saveControl($control, ['resource' => ['new' => [
            'planned' => '5', 'year' => (string) self::YEAR,
        ]]]));
        $row = array_key_first(array_column(IsmsResourceTab::controlData($control)['rows'], null, 'id'));

        $other = $this->createTestEntity(0, 'PHPUNIT soeur');
        $this->scope([$other]);
        $data = IsmsResources::overview(self::YEAR);
        $this->assertFalse($data['summary']['budget_defined']);
        $this->assertSame(0, $data['summary']['count']);
        $this->assertSame([], IsmsResourceTab::controlData($control)['rows']);
        $this->assertFalse(IsmsResourceTab::removeControlRow($control, (int) $row));

        $this->scope([$this->entity]);
        $this->assertTrue(IsmsResourceTab::removeControlRow($control, (int) $row));
    }

    public function testControlRowsAreCheckedAllOrNothing(): void
    {
        $control = $this->control();
        $new = static fn (int $year, string $planned): array => ['resource' => ['new' => [
            'planned' => $planned, 'year' => (string) $year,
        ]]];
        $this->assertTrue(IsmsResourceTab::saveControl($control, $new(self::YEAR, '10')));
        $this->assertFalse(IsmsResourceTab::saveControl($control, $new(self::YEAR, '20')), 'exercice déjà saisi');
        $this->assertFalse(IsmsResourceTab::saveControl($control, $new(self::YEAR + 1, '-3')));
        $this->assertTrue(IsmsResourceTab::saveControl($control, $new(self::YEAR + 1, '30')));
        $rows = array_column(IsmsResourceTab::controlData($control)['rows'], 'id', 'year');
        $this->assertCount(2, $rows);
        // Deux lignes peuvent échanger leur exercice.
        $this->assertTrue(IsmsResourceTab::saveControl($control, ['resource' => [
            $rows[self::YEAR]     => ['planned' => '10', 'year' => (string) (self::YEAR + 1)],
            $rows[self::YEAR + 1] => ['planned' => '30', 'year' => (string) self::YEAR],
        ]]));
        $this->assertSame(
            [self::YEAR + 1 => '10', self::YEAR => '30'],
            array_column(IsmsResourceTab::controlData($control)['rows'], 'planned', 'year')
        );
        // Une ligne vide n'est pas créée.
        $this->assertTrue(IsmsResourceTab::saveControl($control, $new(self::YEAR + 2, '')));
        $this->assertCount(2, IsmsResourceTab::controlData($control)['rows']);
    }

    public function testResourcesFollowAndLeaveWithTheirItem(): void
    {
        $risk = $this->risk('PHPUNIT-RES-8');
        $kept = $this->action($risk);
        $purged = $this->action($risk);
        $this->assertTrue(IsmsResourceTab::saveRisk($risk, ['resource' => [
            $kept => ['effort' => '1'], $purged => ['effort' => '2'],
        ]]));
        $count = static fn (int $id): int => countElementsInTable(
            Tables::RESOURCES,
            ['itemtype' => RiskTreatmentAction::class, 'items_id' => $id]
        );
        $other = $this->createTestEntity(0, 'PHPUNIT déplacement');
        RiskTreatmentAction::followRisk($risk->getID(), $other, 0);
        $this->assertSame(1, countElementsInTable(Tables::RESOURCES, [
            'itemtype' => RiskTreatmentAction::class, 'items_id' => $kept, 'entities_id' => $other,
        ]));
        $this->assertTrue((new RiskTreatmentAction())->delete(['id' => $purged], true));
        $this->assertSame([1, 0], [$count($kept), $count($purged)]);
        $this->assertTrue($risk->delete(['id' => $risk->getID()], true));
        $this->assertSame(0, $count($kept));
    }

    public function testManagementReviewDossierAmountsOnlyOnRequestAndWithTheRight(): void
    {
        $this->assertTrue(IsmsResources::saveEnvelope(['fiscal_year' => self::YEAR, 'budget' => '77123']));
        $review = new ManagementReview();
        $this->assertGreaterThan(0, (int) $review->add([
            'title' => 'PHPUNIT revue', 'entities_id' => $this->entity, 'review_date' => self::YEAR . '-12-01',
        ]));
        $section = static function (bool $amounts) use ($review): array {
            $data = ManagementReviewDossier::collect($review, self::YEAR . '-01-01', self::YEAR . '-12-01', $amounts);

            return array_column($data['sections'], null, 'key')['resources'];
        };
        $this->assertTrue($section(false)['included']);
        $this->assertTrue($section(false)['data']['budget_defined']);
        $this->assertNull($section(false)['data']['amounts']);
        $this->assertSame(self::money(77123), $section(true)['data']['amounts']['budget']);
        $this->assertTrue(ManagementReviewDossier::canReadPart('resources.amounts'));
        $this->right(IsmsResources::BUDGET_RIGHT, 0);
        $this->assertNull($section(true)['data']['amounts']);
        $this->assertFalse(ManagementReviewDossier::canReadPart('resources.amounts'));
        $this->assertTrue(ManagementReviewDossier::canReadPart('resources'));
    }

    public function testFiscalYearSetting(): void
    {
        IsmsResourceSettings::save('4', '215');
        $this->assertSame(4, IsmsResourceSettings::startMonth());
        $this->assertSame(215, IsmsResourceSettings::workingDays());
        // Échéance de février : exercice commencé en avril de l'année précédente.
        $this->assertSame(
            self::YEAR - 1,
            IsmsResources::actionYear(['due_date' => self::YEAR . '-02-10'], null)
        );
        $this->assertSame(
            self::YEAR,
            IsmsResources::actionYear(['due_date' => self::YEAR . '-02-10'], ['fiscal_year' => self::YEAR])
        );
    }

    /**
     * Barre de la rubrique, page principale comprise, avec le centre de confiance et les alertes
     * internes activés : 7 onglets au plus.
     */
    private function assertSectionBarFits(): void
    {
        $keys = [TrustCenter::ENABLED_KEY, WhistleblowChannel::ENABLED_KEY];
        $saved = Config::getConfigurationValues(TrustCenter::CONFIG_CONTEXT, $keys) + array_fill_keys($keys, 0);
        try {
            Config::setConfigurationValues(TrustCenter::CONFIG_CONTEXT, array_fill_keys($keys, 1));
            Sections::reset();
            $pages = Sections::pages(ContextItem::class);
            $this->assertTrue($pages[TrustCenter::class]['active']);
            $this->assertTrue($pages[WhistleblowReport::class]['active']);
            $this->assertLessThanOrEqual(Sections::MAX_PAGES, Sections::tabCount(ContextItem::class) + 1);
        } finally {
            Config::setConfigurationValues(TrustCenter::CONFIG_CONTEXT, $saved);
            Sections::reset();
        }
    }
}
