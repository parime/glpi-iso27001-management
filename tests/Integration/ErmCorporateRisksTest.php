<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\RiskCommitteeReport;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\Services\Risk\ErmRiskProvider;
use GlpiPlugin\Grcmanager\Services\Risk\ErmRiskSummary;
use GlpiPlugin\Grcmanager\Services\Risk\RiskCommitteeRules;
use GlpiPlugin\Grcmanager\Tests\Integration\Fake\FakeErmRisk;

/**
 * Issue #1198 : risques d'entreprise du plugin ERM dans le rapport au comité. Lecture seule, par la
 * classe du plugin et ses droits (canView(), puis canViewItem() de chaque risque), uniquement si le
 * plugin est actif. Aucun libellé comparé.
 */
final class ErmCorporateRisksTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FakeErmRisk::resetFake();
        ErmRiskProvider::$riskClass = FakeErmRisk::class;
        ErmRiskProvider::$forceActive = true;
        $today = date('Y-m-d');
        FakeErmRisk::$rows = [
            ['id' => 1, 'code' => 'ERM-1', 'name' => 'Rupture fictive de la chaîne logistique',
                'status' => 'identified',
                'residual_level' => 'critical', 'residual_score' => 20, 'users_id' => 7, 'causes' => 'Texte fictif',
                'review_date' => null, 'acceptance_valid_until' => null, 'date_creation' => $today . ' 08:00:00'],
            ['id' => 2, 'code' => 'ERM-2', 'name' => 'Risque fictif de change', 'status' => 'in_treatment',
                'residual_level' => 'medium', 'residual_score' => 6, 'users_id' => 7, 'causes' => '',
                'review_date' => '2000-01-01', 'acceptance_valid_until' => null,
                'date_creation' => '2020-01-01 08:00:00'],
            ['id' => 3, 'code' => 'ERM-3', 'name' => 'Risque fictif caché', 'status' => 'identified',
                'hidden' => true,
                'residual_level' => 'critical', 'residual_score' => 25, 'users_id' => 8, 'causes' => '',
                'review_date' => null, 'acceptance_valid_until' => null, 'date_creation' => '2020-01-01 08:00:00'],
            ['id' => 4, 'code' => 'ERM-4', 'name' => 'Risque fictif accepté', 'status' => 'accepted',
                'residual_level' => 'low', 'residual_score' => 2, 'users_id' => 7, 'causes' => '',
                'review_date' => null, 'acceptance_valid_until' => '2000-01-01',
                'date_creation' => '2020-01-01 08:00:00'],
        ];
    }

    protected function tearDown(): void
    {
        ErmRiskProvider::$riskClass = null;
        ErmRiskProvider::$forceActive = null;
        FakeErmRisk::resetFake();
        parent::tearDown();
    }

    public function testNothingWhenThePluginIsInactiveOrAbsent(): void
    {
        ErmRiskProvider::$forceActive = false;
        $this->assertNull(ErmRiskProvider::riskClass());
        $this->assertNull(ErmRiskProvider::visibleRisks([0]));

        ErmRiskProvider::$forceActive = true;
        ErmRiskProvider::$riskClass = 'GlpiPlugin\\Erm\\ClasseInexistante';
        $this->assertNull(ErmRiskProvider::riskClass());

        // Le vrai plugin ERM n'est pas installé sur l'instance de test.
        ErmRiskProvider::$riskClass = null;
        ErmRiskProvider::$forceActive = null;
        $this->assertNull(ErmRiskProvider::report([0], date('Y-m-d'), null));
    }

    public function testNothingWithoutTheReadRightOfThePlugin(): void
    {
        FakeErmRisk::$canView = false;
        $this->assertNull(ErmRiskProvider::riskClass());
        $this->assertNull(ErmRiskProvider::report([0], date('Y-m-d'), null));
    }

    public function testNothingWhenTheReadFails(): void
    {
        FakeErmRisk::$fail = true;
        $this->assertNull(ErmRiskProvider::visibleRisks([0]));
    }

    public function testOnlyVisibleRisksOfThePerimeterWithTheReportFieldsOnly(): void
    {
        $rows = ErmRiskProvider::visibleRisks([0, 5]);

        $this->assertSame(['entities_id' => [0, 5], 'is_deleted' => 0], FakeErmRisk::$lastCriteria);
        $this->assertSame([1, 2, 4], array_column((array) $rows, 'id'));
        foreach ((array) $rows as $row) {
            $this->assertSame([], array_diff(array_keys($row), ErmRiskSummary::FIELDS));
        }
    }

    public function testCommitteeReportOfTheCurrentQuarter(): void
    {
        $today = date('Y-m-d');
        $quarter = RiskCommitteeRules::quarterOf($today);
        $report = RiskCommitteeReport::report(0, $quarter, $today);
        $erm = $report['erm_risks'];

        $this->assertIsArray($erm);
        $this->assertSame(2, $erm['open']);
        $this->assertSame(1, $erm['by_level']['critical']);
        $this->assertSame(1, $erm['by_level']['medium']);
        $this->assertSame(1, $erm['identified']);
        $this->assertSame(1, $erm['accepted']);
        $this->assertSame(1, $erm['acceptance_expired']);
        $this->assertSame(1, $erm['review_overdue']);
        $this->assertSame([1, 2], array_column($erm['top'], 'id'));
        $this->assertSame(FakeErmRisk::getFormURLWithID(1), $erm['top'][0]['url']);
        $this->assertSame(FakeErmRisk::getSearchURL(), $erm['list_url']);
        $this->assertFalse($report['erm_past_quarter']);

        $page = TemplateRenderer::getInstance()->render('@grcmanager/risk_committee_report.html.twig', $report + [
            'quarters' => [$quarter => $report['quarter_label']], 'page_url' => '/', 'pdf_url' => '/',
            'pptx_url' => '/', 'kri_url' => '/', 'risk_url' => '/',
        ]);
        $this->assertStringContainsString('id="grc-committee-erm-risks"', $page);
        $this->assertStringContainsString(FakeErmRisk::getFormURLWithID(2), $page);
        $this->assertStringNotContainsString('ERM-3', $page);

        $pdf = TemplateRenderer::getInstance()->render('@grcmanager/pdf/risk_committee_report.html.twig', $report + [
            'report_title' => 'Rapport', 'generated_at_label' => '', 'perimeter' => '',
        ]);
        $this->assertStringContainsString('ERM-1', $pdf);
        $this->assertStringNotContainsString('ERM-3', $pdf);
    }

    public function testPastQuarterShowsNoCorporateRisk(): void
    {
        $today = date('Y-m-d');
        $past = RiskCommitteeRules::previousQuarter(RiskCommitteeRules::quarterOf($today));
        $report = RiskCommitteeReport::report(0, $past, $today);

        $this->assertNull($report['erm_risks']);
        $this->assertTrue($report['erm_past_quarter']);
    }

    public function testPerimeterOfTheReportIsTheEntityAndItsSubEntities(): void
    {
        $today = date('Y-m-d');
        RiskCommitteeReport::report(0, RiskCommitteeRules::quarterOf($today), $today);

        $this->assertSame(RiskIndicator::perimeter(0), FakeErmRisk::$lastCriteria['entities_id']);
    }
}
