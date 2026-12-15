<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Audit\ProgrammeReport;

/**
 * Issue #1553 : le rapport PDF « Programme d'audit interne et CAPA » ne reprend les non-conformités,
 * les actions correctives et leurs compteurs qu'avec le droit de la rubrique « Non-conformités et
 * amélioration ». Aucune assertion ne dépend de la langue : seuls les titres (données du test) et
 * les clés des données du gabarit sont vérifiés.
 */
final class AuditProgrammeReportRightsTest extends GrcmanagerIntegrationTestCase
{
    private const AUDIT_TITLE = 'PHPUnit 1553 audit interne';
    private const FINDING_TITLE = 'PHPUnit 1553 non-conformite confidentielle';

    /** @var array<string, mixed> */
    private array $savedProfile = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        $this->assertGreaterThan(0, (int) (new Audit())->add([
            'title'        => self::AUDIT_TITLE,
            'users_id'     => 2,
            'status'       => 'planned',
            'planned_date' => '2027-03-15',
            'entities_id'  => 0,
        ]));
        $this->assertGreaterThan(0, (int) (new Nonconformity())->add([
            'title'        => self::FINDING_TITLE,
            'finding_type' => 'nonconformity',
            'severity'     => 'major',
            'users_id'     => 2,
            'due_date'     => '2027-04-01',
            'entities_id'  => 0,
        ]));
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    private static function titles(array $data, string $key): array
    {
        return array_column($data[$key], 'title');
    }

    public function testFindingsAndCapaCountersWithTheImprovementRight(): void
    {
        $_SESSION['glpiactiveprofile'][SectionRights::AUDIT] = READ;
        $_SESSION['glpiactiveprofile'][SectionRights::IMPROVEMENT] = READ;

        $data = ProgrammeReport::data();
        $this->assertTrue($data['show_capa']);
        $this->assertContains(self::AUDIT_TITLE, self::titles($data, 'audits'));
        $this->assertContains(self::FINDING_TITLE, self::titles($data, 'findings'));
        $this->assertArrayHasKey('number', $data['open_nonconformities']);
        $this->assertGreaterThanOrEqual(1, $data['open_nonconformities']['number']);
        $this->assertArrayHasKey('number', $data['overdue_capa']);
        $this->assertSame(count($data['audits']), $data['total_audits']);
    }

    public function testNoFindingNorCapaCounterWithoutTheImprovementRight(): void
    {
        $_SESSION['glpiactiveprofile'][SectionRights::AUDIT] = READ;
        $_SESSION['glpiactiveprofile'][SectionRights::IMPROVEMENT] = 0;

        $data = ProgrammeReport::data();
        $this->assertFalse($data['show_capa']);
        $this->assertSame([], $data['findings']);
        $this->assertArrayNotHasKey('open_nonconformities', $data);
        $this->assertArrayNotHasKey('overdue_capa', $data);
        // Les audits, eux, restent dans le rapport.
        $this->assertContains(self::AUDIT_TITLE, self::titles($data, 'audits'));
    }
}
