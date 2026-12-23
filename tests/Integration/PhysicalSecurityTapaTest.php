<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\CustomRequirement;
use GlpiPlugin\Grcmanager\PhysicalSecurityAssessment;
use GlpiPlugin\Grcmanager\PhysicalSecurityTapa;
use GlpiPlugin\Grcmanager\Services\Physical\PhysicalSecurityRules;
use GlpiPlugin\Grcmanager\Services\Physical\TapaRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Location;

/**
 * Issue #1509 : certification TAPA FSR d'un site sur l'évaluation de sécurité physique : réglages,
 * refus de l'auto-certification hors niveau C, reprise à la réévaluation, échéances, référentiel
 * importé, onglet réservé à la norme TAPA active. Sites et certificats fictifs, aucun libellé comparé.
 */
final class PhysicalSecurityTapaTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        ActiveStandards::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::TAPA]));
        $_SESSION['glpiactiveprofile'][StandardRights::TAPA] = READ;
        $_SESSION['glpiactiveprofile'][StandardRights::ISO27001] = READ;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
        ActiveStandards::reset();
    }

    private function assessment(
        int $siteId,
        string $date,
        string $status = PhysicalSecurityRules::STATUS_IN_PROGRESS
    ): PhysicalSecurityAssessment {
        $item = new PhysicalSecurityAssessment();
        $id = (int) $item->add([
            'locations_id' => $siteId, 'entities_id' => 0, 'assessment_date' => $date, 'status' => $status,
        ]);
        $this->assertGreaterThan(0, $id);
        $item->getFromDB($id);

        return $item;
    }

    private function site(): int
    {
        $id = (int) (new Location())->add(['name' => 'Entrepôt fictif TAPA ' . uniqid(), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    public function testTabOnlyWithTheTapaStandard(): void
    {
        $item = $this->assessment($this->site(), '2026-03-02');
        $this->assertArrayHasKey(3, (array) $item->getTabNameForItem($item));

        $_SESSION['glpiactiveprofile'][StandardRights::TAPA] = 0;
        $this->assertFalse(PhysicalSecurityTapa::isAvailable());
        $this->assertArrayNotHasKey(3, (array) $item->getTabNameForItem($item));
        $this->assertFalse(PhysicalSecurityAssessment::displayTabContentForItem($item, 3));

        $_SESSION['glpiactiveprofile'][StandardRights::TAPA] = READ;
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(PhysicalSecurityTapa::isAvailable());
    }

    public function testSaveNormalizesAndRefusesSelfCertificationAboveLevelC(): void
    {
        $item = $this->assessment($this->site(), '2026-03-02');

        $this->assertFalse(PhysicalSecurityTapa::save($item, ['level' => 'A', 'scheme' => TapaRules::SCHEME_SELF]));
        $this->assertNull(PhysicalSecurityTapa::get($item->getID()));

        $this->assertTrue(PhysicalSecurityTapa::save($item, [
            'level' => 'b', 'scheme' => TapaRules::SCHEME_SINGLE_SITE, 'standard_version' => ' FSR  2023 ',
            'certificate_date' => '2026-03-15', 'certificate_number' => 'CERT-FICTIF-01',
            'plugin_grcmanager_customframeworks_id' => 999999,
        ]));
        $row = PhysicalSecurityTapa::get($item->getID());
        $this->assertSame('B', $row['level']);
        $this->assertSame('FSR 2023', $row['standard_version']);
        $this->assertSame('2026-03-15', $row['certificate_date']);
        $this->assertSame(0, (int) $row['plugin_grcmanager_customframeworks_id']);

        // Seconde saisie : mise à jour de la même ligne.
        $this->assertTrue(PhysicalSecurityTapa::save($item, ['level' => 'C', 'scheme' => TapaRules::SCHEME_SELF]));
        $this->assertSame(1, countElementsInTable(PhysicalSecurityTapa::TABLE, [
            PhysicalSecurityAssessment::FK => $item->getID(),
        ]));
        $this->assertNull(PhysicalSecurityTapa::get($item->getID())['certificate_date']);
    }

    public function testReassessmentTakesOverAndPurgeRemoves(): void
    {
        $site = $this->site();
        $first = $this->assessment($site, '2026-03-20', PhysicalSecurityRules::STATUS_COMPLETED);
        $this->assertTrue(PhysicalSecurityTapa::save($first, [
            'level' => 'A', 'scheme' => TapaRules::SCHEME_MULTI_SITE, 'certificate_date' => '2026-03-15',
            'certificate_number' => 'CERT-FICTIF-02',
        ]));
        $second = $this->assessment($site, '2027-03-25');

        $copy = PhysicalSecurityTapa::get($second->getID());
        $this->assertSame('A', $copy['level']);
        $this->assertSame('CERT-FICTIF-02', $copy['certificate_number']);

        $this->assertTrue($second->delete(['id' => $second->getID()], true));
        $this->assertNull(PhysicalSecurityTapa::get($second->getID()));
        $this->assertNotNull(PhysicalSecurityTapa::get($first->getID()));
    }

    public function testPresentComputesDeadlinesFromCompletedAssessments(): void
    {
        $site = $this->site();
        $item = $this->assessment($site, '2027-03-30', PhysicalSecurityRules::STATUS_COMPLETED);
        $this->assessment($site, '2028-03-20');
        $this->assertTrue(PhysicalSecurityTapa::save($item, [
            'level' => 'C', 'scheme' => TapaRules::SCHEME_SELF, 'certificate_date' => '2026-03-15',
        ]));

        $tapa = PhysicalSecurityTapa::present($item, '2028-05-01');

        $this->assertSame('2029-03-15', $tapa['expiry_date']);
        $this->assertSame(['2027-03-30'], PhysicalSecurityTapa::completedAssessmentDates($item));
        // 1er anniversaire couvert par l'évaluation terminée ; le 2e, évaluation en cours seulement.
        $this->assertSame(
            [TapaRules::STATE_DONE, TapaRules::STATE_OVERDUE],
            array_slice(array_column($tapa['milestones'], 'state'), 0, 2)
        );
        $this->assertSame(2, $tapa['next']['number']);
        $this->assertSame([], $tapa['warnings']);
    }

    public function testFrameworkSummaryAndRendering(): void
    {
        $framework = new CustomFramework();
        $frameworkId = (int) $framework->add(['name' => 'Exigences FSR fictives ' . uniqid()]);
        $this->assertGreaterThan(0, $frameworkId);
        foreach (['FSR-FICTIF-1' => CustomRequirement::STATUS_COMPLIANT, 'FSR-FICTIF-2' => ''] as $code => $status) {
            $this->assertGreaterThan(0, (int) (new CustomRequirement())->add([
                'plugin_grcmanager_customframeworks_id' => $frameworkId, 'code' => $code,
                'title' => 'Exigence fictive ' . $code, 'status' => $status,
            ]));
        }
        $item = $this->assessment($this->site(), '2026-03-02');
        $this->assertTrue(PhysicalSecurityTapa::save($item, [
            'level' => 'B', 'scheme' => TapaRules::SCHEME_SINGLE_SITE, 'certificate_number' => 'CERT-FICTIF-03',
            'plugin_grcmanager_customframeworks_id' => $frameworkId,
        ]));

        $tapa = PhysicalSecurityTapa::present($item, '2026-12-22');
        $this->assertSame($frameworkId, $tapa['framework_id']);
        $this->assertSame(2, $tapa['framework']['total']);
        $this->assertSame([], $tapa['milestones']);

        ob_start();
        PhysicalSecurityTapa::showForAssessment($item);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('id="grc-physical-tapa-form"', $html);
        $this->assertStringContainsString('id="grc-physical-tapa-framework"', $html);
        $this->assertStringContainsString('id="grc-physical-tapa-no-date"', $html);
        $this->assertStringContainsString('CERT-FICTIF-03', $html);
        $this->assertStringNotContainsString('grc-physical-tapa-warning', $html);
    }

    public function testFrameworkCountsOnlyTheRequirementsOfTheTargetLevel(): void
    {
        $frameworkId = (int) (new CustomFramework())->add(['name' => 'Exigences FSR fictives par niveau ' . uniqid()]);
        $this->assertGreaterThan(0, $frameworkId);
        foreach (['FSR-NIV-1' => 'A B C', 'FSR-NIV-2' => 'A', 'FSR-NIV-3' => ''] as $code => $levels) {
            $this->assertGreaterThan(0, (int) (new CustomRequirement())->add([
                'plugin_grcmanager_customframeworks_id' => $frameworkId, 'code' => $code,
                'title' => 'Exigence fictive ' . $code, 'levels' => $levels,
            ]));
        }
        $item = $this->assessment($this->site(), '2026-03-02');

        $this->assertTrue(PhysicalSecurityTapa::save($item, [
            'level' => 'B', 'plugin_grcmanager_customframeworks_id' => $frameworkId,
        ]));
        $framework = PhysicalSecurityTapa::present($item, '2026-12-22')['framework'];
        $this->assertSame(2, $framework['total']);
        $this->assertSame(3, $framework['all']);

        $this->assertTrue(PhysicalSecurityTapa::save($item, [
            'level' => 'A', 'plugin_grcmanager_customframeworks_id' => $frameworkId,
        ]));
        $this->assertSame(3, PhysicalSecurityTapa::present($item, '2026-12-22')['framework']['total']);

        ob_start();
        PhysicalSecurityTapa::showForAssessment($item);
        $this->assertStringNotContainsString('grc-physical-tapa-level-filter', (string) ob_get_clean());
        $this->assertTrue(PhysicalSecurityTapa::save($item, [
            'level' => 'C', 'plugin_grcmanager_customframeworks_id' => $frameworkId,
        ]));
        ob_start();
        PhysicalSecurityTapa::showForAssessment($item);
        $this->assertStringContainsString('grc-physical-tapa-level-filter', (string) ob_get_clean());
    }
}
