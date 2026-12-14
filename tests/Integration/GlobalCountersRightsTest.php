<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\RiskIndicator;
use ReflectionMethod;

/**
 * Issue #1585 : compteurs qui couvraient plus que ce que la personne peut voir.
 * - La source KRI « actions correctives en retard » est mesurée sur le périmètre du KRI (entité et
 *   sous-entités), sans dépendre de la session, et n'est plus une source globale.
 * - Les contrôles de cohérence ne comptent dans le total d'une règle que les lignes lisibles.
 * Aucune assertion ne dépend de la langue.
 */
final class GlobalCountersRightsTest extends GrcmanagerIntegrationTestCase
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
        parent::tearDown();
    }

    private function overdueNonconformity(int $entityId, string $title): int
    {
        global $DB;

        // Insertion directe : seul l'état « en retard » compte ici, pas le circuit de la fiche.
        $DB->insert(Nonconformity::getTable(), [
            'title'       => $title,
            'entities_id' => $entityId,
            'status'      => 'open',
            'due_date'    => date('Y-m-d', strtotime('-10 days')),
        ]);

        return (int) $DB->insertId();
    }

    public function testOverdueCorrectiveActionsFollowTheKriPerimeter(): void
    {
        $this->assertFalse(RiskIndicator::sourceDefinitions()['overdue_corrective_actions']['global']);

        $parent = $this->createTestEntity(0, 'PHPUnit 1585 mère ' . random_int(1000, 9999));
        $child = $this->createTestEntity($parent, 'PHPUnit 1585 fille ' . random_int(1000, 9999));
        $sibling = $this->createTestEntity(0, 'PHPUnit 1585 soeur ' . random_int(1000, 9999));
        $this->overdueNonconformity($parent, 'PHPUnit 1585 mère');
        $this->overdueNonconformity($child, 'PHPUnit 1585 fille');
        $this->overdueNonconformity($sibling, 'PHPUnit 1585 soeur');
        // Close ou sans échéance passée : jamais comptée.
        $closed = $this->overdueNonconformity($child, 'PHPUnit 1585 close');
        global $DB;
        $DB->update(Nonconformity::getTable(), ['status' => 'closed'], ['id' => $closed]);

        $this->assertSame(2, RiskIndicator::overdueCorrectiveActions(RiskIndicator::perimeter($parent)));
        $this->assertSame(1, RiskIndicator::overdueCorrectiveActions(RiskIndicator::perimeter($child)));
        $this->assertSame(1, RiskIndicator::overdueCorrectiveActions(RiskIndicator::perimeter($sibling)));
        $this->assertSame(0, RiskIndicator::overdueCorrectiveActions([]));

        // Le KRI mesure son périmètre, quelles que soient les entités de la session.
        $_SESSION['glpiactiveentities'] = [$sibling];
        $_SESSION['glpiactiveentities_string'] = (string) $sibling;
        $kri = new RiskIndicator();
        $kri->fields = ['source' => 'overdue_corrective_actions', 'entities_id' => $parent];
        $this->assertSame(2.0, $kri->computeSourceValue());
    }

    public function testConsistencyTotalsCountOnlyReadableRows(): void
    {
        $visible = $this->createTestEntity(0, 'PHPUnit 1585 visible ' . random_int(1000, 9999));
        $hidden = $this->createTestEntity(0, 'PHPUnit 1585 cachée ' . random_int(1000, 9999));
        $_SESSION['glpiactiveentities'] = [$visible];
        $_SESSION['glpiactiveentities_string'] = (string) $visible;

        $rows = [
            ['id' => $this->overdueNonconformity($visible, 'PHPUnit 1585 lisible'), 'entities_id' => $visible,
                'is_recursive' => 0, 'title' => 'PHPUnit 1585 lisible'],
            ['id' => $this->overdueNonconformity($hidden, 'PHPUnit 1585 illisible'), 'entities_id' => $hidden,
                'is_recursive' => 0, 'title' => 'PHPUnit 1585 illisible'],
        ];
        $collect = new ReflectionMethod(ConsistencyCheck::class, 'collect');
        $result = $collect->invoke(
            null,
            Nonconformity::class,
            $rows,
            static fn (array $row): bool => true,
            static fn (array $row): ?string => 'gap',
            static fn (array $row): string => (string) $row['title']
        );

        $this->assertSame(1, $result['total']);
        $this->assertSame([$rows[0]['id']], array_column($result['gaps'], 'id'));
    }
}
