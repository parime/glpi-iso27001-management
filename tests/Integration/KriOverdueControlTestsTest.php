<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\RiskIndicator;

/**
 * Suite de l'issue #1585 : la source KRI « tests d'efficacité en retard » est mesurée sur le
 * périmètre du KRI (entité et sous-entités), sans dépendre de la session, et n'est plus globale.
 * Issue #1607 : SoA héritée d'une entité mère, et pas de donnée sans SoA visible.
 * Aucune assertion ne dépend de la langue.
 */
final class KriOverdueControlTestsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $sessionEntities = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity'] as $key) {
            $this->sessionEntities[$key] = $_SESSION[$key] ?? null;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->sessionEntities as $key => $value) {
            if ($value === null) {
                unset($_SESSION[$key]);
            } else {
                $_SESSION[$key] = $value;
            }
        }
        EntityPerimeter::reset();
        parent::tearDown();
    }

    /**
     * Mesure fictive de la SoA de l'entité, avec un dernier test dont la prochaine échéance est donnée.
     */
    private function testedControl(
        int $entityId,
        string $code,
        string $nextTest,
        string $applicability = 'yes',
        int $recursive = 0
    ): int {
        global $DB;

        $DB->insert(Control::getTable(), [
            'entities_id'           => $entityId,
            'is_recursive'          => $recursive,
            'code'                  => $code,
            'theme'                 => 'organizational',
            'applicability'         => $applicability,
            'implementation_status' => 'implemented',
        ]);
        $controlId = (int) $DB->insertId();
        $DB->insert(ControlTest::getTable(), [
            'plugin_grcmanager_controls_id' => $controlId,
            'test_date'                     => date('Y-m-d', strtotime('-2 years')),
            'next_test_date'                => $nextTest,
            'result'                        => 'effective',
        ]);

        return $controlId;
    }

    public function testOverdueControlTestsFollowTheKriPerimeter(): void
    {
        $this->assertFalse(RiskIndicator::sourceDefinitions()['overdue_control_tests']['global']);

        $parent = $this->createTestEntity(0, 'PHPUnit KRI tests mère ' . random_int(1000, 9999));
        $child = $this->createTestEntity($parent, 'PHPUnit KRI tests fille ' . random_int(1000, 9999));
        $overdue = date('Y-m-d', strtotime('-1 month'));
        $this->testedControl($parent, 'A.5.1', $overdue);
        $this->testedControl($child, 'A.5.1', $overdue);
        // Échéance future, ou mesure non applicable : jamais comptée.
        $this->testedControl($child, 'A.5.2', date('Y-m-d', strtotime('+6 months')));
        $this->testedControl($child, 'A.5.3', $overdue, 'no');
        EntityPerimeter::reset();

        $this->assertSame(2, RiskIndicator::overdueControlTests(RiskIndicator::perimeter($parent)));
        $this->assertSame(1, RiskIndicator::overdueControlTests(RiskIndicator::perimeter($child)));
        $this->assertNull(RiskIndicator::overdueControlTests([]));
        $this->assertSame([], ControlTest::scheduleIn([]));

        // Sans session (tâche planifiée) : chaque KRI mesure son propre périmètre.
        unset($_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']);
        foreach ([$parent => 2.0, $child => 1.0] as $entityId => $expected) {
            $kri = new RiskIndicator();
            $kri->fields = ['source' => 'overdue_control_tests', 'entities_id' => $entityId];
            $this->assertSame($expected, $kri->computeSourceValue());
        }
    }

    /**
     * Issue #1607 : une sous-entité sans SoA propre suit la SoA de sa mère (mesures récursives) ;
     * sans mesure visible de cette SoA, pas de donnée plutôt qu'un 0 rassurant.
     */
    public function testChildWithoutOwnSoaFollowsTheInheritedSoa(): void
    {
        $parent = $this->createTestEntity(0, 'PHPUnit KRI SoA mère ' . random_int(1000, 9999));
        $child = $this->createTestEntity($parent, 'PHPUnit KRI SoA fille ' . random_int(1000, 9999));
        $overdue = date('Y-m-d', strtotime('-1 month'));
        $this->testedControl($parent, 'A.5.1', $overdue, 'yes', 1);
        $this->testedControl($parent, 'A.5.2', date('Y-m-d', strtotime('+6 months')), 'yes', 1);
        // Mesure non récursive de la mère : invisible depuis la fille, jamais comptée pour elle.
        $this->testedControl($parent, 'A.5.3', $overdue);
        EntityPerimeter::reset();

        $this->assertFalse(EntityPerimeter::hasOwnSoa($child));
        $this->assertSame(2, RiskIndicator::overdueControlTests(RiskIndicator::perimeter($parent)));
        $this->assertSame(1, RiskIndicator::overdueControlTests(RiskIndicator::perimeter($child)));

        // Sans session (tâche planifiée) : même valeur pour le KRI de la fille.
        unset($_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']);
        $kri = new RiskIndicator();
        $kri->fields = ['source' => 'overdue_control_tests', 'entities_id' => $child];
        $this->assertSame(1.0, $kri->computeSourceValue());
    }

    public function testNoVisibleInheritedSoaGivesNoValue(): void
    {
        $parent = $this->createTestEntity(0, 'PHPUnit KRI SoA privée ' . random_int(1000, 9999));
        $child = $this->createTestEntity($parent, 'PHPUnit KRI SoA vide ' . random_int(1000, 9999));
        $this->testedControl($parent, 'A.5.1', date('Y-m-d', strtotime('-1 month')));
        EntityPerimeter::reset();

        $this->assertSame(1, RiskIndicator::overdueControlTests(RiskIndicator::perimeter($parent)));
        $this->assertNull(RiskIndicator::overdueControlTests(RiskIndicator::perimeter($child)));

        unset($_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']);
        $kri = new RiskIndicator();
        $kri->fields = ['source' => 'overdue_control_tests', 'entities_id' => $child];
        $this->assertNull($kri->computeSourceValue());
        $this->assertFalse($kri->measure());
    }

    public function testDashboardScheduleStillFollowsTheSessionEntities(): void
    {
        $entity = $this->createTestEntity(0, 'PHPUnit KRI tests carte ' . random_int(1000, 9999));
        $controlId = $this->testedControl($entity, 'A.5.1', date('Y-m-d', strtotime('-1 month')));
        EntityPerimeter::reset();

        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = (string) $entity;
        $this->assertSame([$controlId], array_map(
            static fn (array $entry): int => (int) $entry['control']['id'],
            ControlTest::getSchedule()
        ));
    }
}
