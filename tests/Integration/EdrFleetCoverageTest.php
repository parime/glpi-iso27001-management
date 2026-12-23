<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Computer;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\EdrFleetCoverage;
use GlpiPlugin\Grcmanager\Feature\FeatureRegistry;
use GlpiPlugin\Grcmanager\Install\EndpointComplianceTables;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceConfig;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrFleetRules;
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralConfig;
use GlpiPlugin\Grcmanager\SophosCentralAlert;

/**
 * Issue #850 : couverture EDR du parc, quel que soit l'éditeur (ici Sophos Central et Microsoft
 * Defender for Endpoint), sur une entité de test. Dates fixes, aucun appel réseau.
 */
final class EdrFleetCoverageTest extends GrcmanagerIntegrationTestCase
{
    private int $entityId;

    /** @var array<string, int> */
    private array $computers = [];

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;

        EdrFleetCoverage::reset();
        $this->entityId = $this->createTestEntity(0, 'Couverture EDR 850 ' . random_int(1000, 9999));
        foreach (['PROTEGE-SOPHOS', 'PROTEGE-DEFENDER', 'AGENTS-INACTIFS', 'SANS-AGENT'] as $name) {
            $this->computers[$name] = (int) (new Computer())->add([
                'name'        => 'EDR850-' . $name,
                'entities_id' => $this->entityId,
            ]);
        }

        // Sophos Central : connecteur configuré et déjà lu (secret factice, jamais déchiffré ici).
        \Config::setConfigurationValues(SophosCentralConfig::CONTEXT, [
            SophosCentralConfig::CLIENT_ID_KEY => 'edr-850',
            SophosCentralConfig::SECRET_KEY    => 'secret-factice-850',
            SophosCentralConfig::LAST_RUN_KEY  => (string) json_encode([
                'date'  => '2026-12-20 08:00:00',
                'steps' => [],
            ]),
        ]);
        $DB->delete(SophosCentralAlert::AGENTS_TABLE, ['id' => ['>', 0]]);
        $this->sophos('ep-850-1', $this->computers['PROTEGE-SOPHOS'], 1, '2026-12-20 07:00:00');
        $this->sophos('ep-850-3', $this->computers['AGENTS-INACTIFS'], 0, '2026-10-01 07:00:00');
        // Agent non rapproché : compté dans la source, pas dans le taux.
        $this->sophos('ep-850-x', 0, 1, '2026-12-20 07:00:00');

        $DB->delete(EndpointComplianceTables::TABLE, ['source' => EndpointComplianceConfig::SOURCE_DEFENDER]);
        $this->defender('md-850-2', $this->computers['PROTEGE-DEFENDER'], 'Active', '2026-12-20 06:00:00');
        $this->defender('md-850-3', $this->computers['AGENTS-INACTIFS'], 'Inactive', '2026-11-15 06:00:00');
    }

    private function sophos(string $endpointId, int $computerId, int $active, string $lastSeen): void
    {
        global $DB;

        $DB->insert(SophosCentralAlert::AGENTS_TABLE, [
            'endpoint_id'   => $endpointId,
            'computer_name' => $endpointId,
            'is_active'     => $active,
            'last_seen'     => $lastSeen,
            'computers_id'  => $computerId,
            'entities_id'   => $this->entityId,
        ]);
    }

    private function defender(string $key, int $computerId, string $health, string $lastSync): void
    {
        global $DB;

        $DB->insert(EndpointComplianceTables::TABLE, [
            'source'         => EndpointComplianceConfig::SOURCE_DEFENDER,
            'device_key'     => $key,
            'name'           => $key,
            'computers_id'   => $computerId,
            'entities_id'    => $this->entityId,
            'health_status'  => $health,
            'date_last_sync' => $lastSync,
        ]);
    }

    public function testCoverageCountsAnyActiveAgentAndListsComputersWithoutOrWithInactiveAgents(): void
    {
        $coverage = EdrFleetCoverage::compute([$this->entityId]);

        self::assertNotNull($coverage);
        self::assertContains('sophos', $coverage['ready']);
        self::assertContains('defender', $coverage['ready']);
        self::assertSame(4, $coverage['computers']);
        self::assertSame(2, $coverage['covered']);
        self::assertSame(50.0, $coverage['rate']);
        self::assertSame(1, $coverage['without']);
        self::assertSame(1, $coverage['inactive']);

        $inactive = $coverage['gaps'][$this->computers['AGENTS-INACTIFS']];
        self::assertSame(EdrFleetRules::STATE_INACTIVE, $inactive['state']);
        self::assertSame(['sophos', 'defender'], $inactive['sources']);
        self::assertSame('2026-11-15 06:00:00', $inactive['last_seen']);
        self::assertSame(EdrFleetRules::STATE_NONE, $coverage['gaps'][$this->computers['SANS-AGENT']]['state']);
        self::assertSame(['agents' => 3, 'active' => 2, 'covered' => 1], $coverage['sources']['sophos']);
        self::assertSame(['agents' => 2, 'active' => 1, 'covered' => 1], $coverage['sources']['defender']);
    }

    public function testRiskIndicatorReadsTheSameRateOnItsPerimeter(): void
    {
        self::assertSame(50.0, EdrFleetCoverage::rate([$this->entityId]));
        self::assertNull(EdrFleetCoverage::rate([]));

        $source = FeatureRegistry::riskIndicatorSources()['edr_fleet_coverage'] ?? null;
        self::assertNotNull($source);
        self::assertSame('%', $source['unit']);
        self::assertSame(50.0, ($source['compute'])([$this->entityId]));
    }

    public function testPageAndDashboardCardShowTheCoverageOfTheSessionEntities(): void
    {
        $saved = [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']];
        $_SESSION['glpiactiveentities'] = [$this->entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entityId]);
        try {
            $this->assertPageAndCard();
        } finally {
            [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']] = $saved;
        }
    }

    private function assertPageAndCard(): void
    {
        $data = EdrFleetCoverage::pageData();
        self::assertSame(50.0, $data['summary']['rate']);
        self::assertCount(2, $data['rows']);
        $ids = array_column($data['rows'], 'id');
        self::assertContains($this->computers['AGENTS-INACTIFS'], $ids);
        self::assertContains($this->computers['SANS-AGENT'], $ids);
        self::assertNotContains($this->computers['PROTEGE-SOPHOS'], $ids);
        self::assertNotContains($this->computers['PROTEGE-DEFENDER'], $ids);
        // Les agents inactifs viennent avant les ordinateurs sans agent.
        self::assertSame(EdrFleetRules::STATE_INACTIVE, $data['rows'][0]['state']);

        $html = TemplateRenderer::getInstance()->render('@grcmanager/edr_coverage.html.twig', $data);
        self::assertStringContainsString('id="grc-edr-gaps"', $html);
        self::assertStringContainsString('data-computer="' . $this->computers['SANS-AGENT'] . '"', $html);
        self::assertStringContainsString('data-source="falcon"', $html);

        $card = EdrFleetCoverage::dashboardCard();
        self::assertStringContainsString('edrcoverage.php', $card['url']);
        self::assertSame(50.0, $card['number']);
    }
}
