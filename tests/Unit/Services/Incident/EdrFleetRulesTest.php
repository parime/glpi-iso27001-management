<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Incident;

use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrFleetRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #850 : couverture EDR du parc, toutes sources confondues.
 */
final class EdrFleetRulesTest extends TestCase
{
    /**
     * @return list<array{source: string, computers_id: int, active: bool, last_seen: string|null}>
     */
    private static function agents(): array
    {
        return [
            // Poste 1 : agent SentinelOne actif.
            ['source' => 'sentinelone', 'computers_id' => 1, 'active' => true, 'last_seen' => '2026-12-20 08:00:00'],
            // Poste 2 : agent Sophos inactif, mais agent Falcon actif : couvert.
            ['source' => 'sophos', 'computers_id' => 2, 'active' => false, 'last_seen' => '2026-10-01 08:00:00'],
            ['source' => 'falcon', 'computers_id' => 2, 'active' => true, 'last_seen' => '2026-12-21 08:00:00'],
            // Poste 3 : deux agents inactifs : écart « agent inactif », dernier contact le plus récent.
            ['source' => 'eset', 'computers_id' => 3, 'active' => false, 'last_seen' => '2026-09-01 08:00:00'],
            ['source' => 'defender', 'computers_id' => 3, 'active' => false, 'last_seen' => '2026-11-15 08:00:00'],
            // Agent non rapproché et agent d'un ordinateur hors du parc visible : ignorés du taux.
            ['source' => 'falcon', 'computers_id' => 0, 'active' => true, 'last_seen' => null],
            ['source' => 'sentinelone', 'computers_id' => 99, 'active' => true, 'last_seen' => null],
        ];
    }

    public function testComputersAreCoveredByAnyActiveAgentWhateverTheVendor(): void
    {
        // Poste 4 : aucun agent.
        $result = EdrFleetRules::evaluate([1 => true, 2 => true, 3 => true, 4 => true], self::agents());

        self::assertSame(4, $result['computers']);
        self::assertSame(2, $result['covered']);
        self::assertSame(50.0, $result['rate']);
        self::assertSame(1, $result['without']);
        self::assertSame(1, $result['inactive']);
        self::assertSame([3, 4], array_keys($result['gaps']));
        self::assertSame(EdrFleetRules::STATE_INACTIVE, $result['gaps'][3]['state']);
        self::assertSame(['eset', 'defender'], $result['gaps'][3]['sources']);
        self::assertSame('2026-11-15 08:00:00', $result['gaps'][3]['last_seen']);
        self::assertSame(
            ['state' => EdrFleetRules::STATE_NONE, 'sources' => [], 'last_seen' => null],
            $result['gaps'][4]
        );
    }

    public function testSourcesCountTheirAgentsAndTheVisibleComputersTheyCover(): void
    {
        $sources = EdrFleetRules::evaluate([1 => true, 2 => true, 3 => true], self::agents())['sources'];

        self::assertSame(['agents' => 2, 'active' => 2, 'covered' => 1], $sources['sentinelone']);
        self::assertSame(['agents' => 2, 'active' => 2, 'covered' => 1], $sources['falcon']);
        self::assertSame(['agents' => 1, 'active' => 0, 'covered' => 0], $sources['sophos']);
        self::assertSame(['agents' => 1, 'active' => 0, 'covered' => 0], $sources['defender']);
    }

    public function testRateIsNullWithoutComputersAndRoundedToOneDecimal(): void
    {
        self::assertNull(EdrFleetRules::evaluate([], self::agents())['rate']);
        self::assertNull(EdrFleetRules::rate(0, 0));
        self::assertSame(66.7, EdrFleetRules::rate(2, 3));
        self::assertSame(100.0, EdrFleetRules::rate(3, 3));
    }

    public function testGapsListInactiveAgentsFirstThenComputersWithoutAgentWithinTheLimit(): void
    {
        $gaps = [
            5 => ['state' => EdrFleetRules::STATE_NONE, 'sources' => [], 'last_seen' => null],
            7 => ['state' => EdrFleetRules::STATE_INACTIVE, 'sources' => ['eset'], 'last_seen' => null],
            2 => ['state' => EdrFleetRules::STATE_NONE, 'sources' => [], 'last_seen' => null],
            9 => ['state' => EdrFleetRules::STATE_INACTIVE, 'sources' => ['sophos'], 'last_seen' => null],
        ];

        self::assertSame([7, 9, 2, 5], array_keys(EdrFleetRules::ordered($gaps, 10)));
        self::assertSame([7, 9], array_keys(EdrFleetRules::ordered($gaps, 2)));
        self::assertSame([], EdrFleetRules::ordered($gaps, 0));
    }
}
