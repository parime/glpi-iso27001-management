<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Appliance;
use Computer;
use Config;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\ExternalAttackSurface;
use GlpiPlugin\Grcmanager\Feature\ControlEvidenceProvider;
use GlpiPlugin\Grcmanager\Feature\ExternalAttackSurfaceFeature;
use GlpiPlugin\Grcmanager\Feature\FeatureRegistry;
use GlpiPlugin\Grcmanager\Feature\MenuPagesProvider;
use GlpiPlugin\Grcmanager\Feature\PageHelpProvider;
use GlpiPlugin\Grcmanager\Install\AttackSurfaceTables;
use GlpiPlugin\Grcmanager\NetworkFlow;
use GlpiPlugin\Grcmanager\Services\AttackSurface\AttackSurfaceRules as Rules;
use GlpiPlugin\Grcmanager\Services\AttackSurface\CertificateLogSearch;

/**
 * Issue #856 : surface d'attaque externe passive. Domaine d'une entité de test, recherché par un faux
 * service de transparence des certificats (aucun appel réseau) ; désactivation par défaut, rapprochement
 * avec l'inventaire et la matrice des flux, import Shodan et Censys rejouable sans doublon, profil en
 * lecture seule et cloisonnement par entité. Assertions sur des codes, jamais sur des textes.
 */
final class ExternalAttackSurfaceTest extends GrcmanagerIntegrationTestCase
{
    private int $entity;

    /** @var array<string, mixed> */
    private array $savedSession;

    /** @var array<string, mixed> */
    private array $savedConfig;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->savedConfig = Config::getConfigurationValues(
            AuditTeam::CONFIG_CONTEXT,
            [ExternalAttackSurface::ENABLED_KEY, ExternalAttackSurface::BUDGET_KEY]
        );
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo surface ' . random_int(1000, 9999));
        $this->useEntity($this->entity);
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, [
            ExternalAttackSurface::ENABLED_KEY => $this->savedConfig[ExternalAttackSurface::ENABLED_KEY] ?? 0,
            ExternalAttackSurface::BUDGET_KEY  => $this->savedConfig[ExternalAttackSurface::BUDGET_KEY] ?? 0,
        ]);
        parent::tearDown();
    }

    private function useEntity(int $entity): void
    {
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiactive_entity'] = $entity;
    }

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/fixtures/attack-surface/' . $name);
    }

    /**
     * Faux service de transparence des certificats : réponse fixée, domaines demandés retenus.
     */
    private static function fakeService(int $status, string $body): CertificateLogSearch
    {
        return new class ($status, $body) implements CertificateLogSearch {
            /** @var list<string> */
            public array $asked = [];

            public function __construct(private readonly int $status, private readonly string $body)
            {
            }

            public function search(string $domain): array
            {
                $this->asked[] = $domain;

                return [
                    'status' => $this->status,
                    'body'   => $this->body,
                    'error'  => $this->status === 200 ? null : 'http_status: HTTP ' . $this->status,
                ];
            }
        };
    }

    private function watchedDomain(bool $active = true): int
    {
        $this->assertSame('', ExternalAttackSurface::addDomain('Example.Test'));
        $id = (int) (ExternalAttackSurface::domains()[0]['id'] ?? 0);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue(ExternalAttackSurface::setDomainActive($id, $active));

        return $id;
    }

    /** @return array<string, array<string, mixed>> */
    private static function hostsByName(): array
    {
        $hosts = [];
        foreach (ExternalAttackSurface::overview()['hosts'] as $host) {
            $hosts[$host['hostname']] = $host;
        }

        return $hosts;
    }

    public function testDisabledByDefaultSendsNothing(): void
    {
        ExternalAttackSurface::saveSettings(false, 5);
        $id = $this->watchedDomain();
        $service = self::fakeService(200, self::fixture('crtsh-example-test.json'));

        $this->assertSame('disabled', ExternalAttackSurface::search($id, $service));
        $this->assertSame(0, ExternalAttackSurface::review($service));
        $this->assertSame([], $service->asked, 'aucune requête quand la fonction est désactivée');

        // Fonction activée, domaine désactivé : toujours rien.
        ExternalAttackSurface::saveSettings(true, 5);
        $this->assertTrue(ExternalAttackSurface::setDomainActive($id, false));
        $this->assertSame('disabled', ExternalAttackSurface::search($id, $service));
        $this->assertSame([], $service->asked);

        $this->assertSame('duplicate', ExternalAttackSurface::addDomain('example.test'));
        $this->assertSame('name', ExternalAttackSurface::addDomain('https://example.test/'));
    }

    public function testSearchIsMatchedWithTheInventory(): void
    {
        global $DB;

        ExternalAttackSurface::saveSettings(true, 5);
        $id = $this->watchedDomain();
        $computer = (int) (new Computer())->add(['name' => 'vpn.example.test', 'entities_id' => $this->entity]);
        $this->assertGreaterThan(0, $computer);
        $appliance = (int) (new Appliance())->add(['name' => 'www.example.test', 'entities_id' => $this->entity]);
        $this->assertGreaterThan(0, $appliance);
        $DB->insert(NetworkFlow::getTable(), [
            'name'                 => 'PhpUnitDemo publication VPN',
            'flow_type'            => 'internet_publication',
            'destination_itemtype' => Computer::class,
            'destination_items_id' => $computer,
            'ports'                => '443',
            'is_active'            => 1,
        ]);

        $service = self::fakeService(200, self::fixture('crtsh-example-test.json'));
        $this->assertSame(Rules::STATUS_OK, ExternalAttackSurface::search($id, $service));
        $this->assertSame(['example.test'], $service->asked, 'seul le domaine est envoyé');

        $hosts = self::hostsByName();
        $names = array_keys($hosts);
        sort($names);
        $this->assertSame(
            ['example.test', 'old-intranet.example.test', 'vpn.example.test', 'www.example.test'],
            $names,
            'adresses e-mail, noms avec espaces, adresses IP et autres domaines ignorés'
        );
        // Les inconnus de l'inventaire d'abord.
        $this->assertSame(Rules::VERDICT_UNKNOWN, array_values($hosts)[0]['verdict']);
        $this->assertSame(Rules::VERDICT_KNOWN, $hosts['vpn.example.test']['verdict']);
        $this->assertSame(Rules::VERDICT_UNDECLARED, $hosts['www.example.test']['verdict']);
        $this->assertSame(Rules::VERDICT_UNKNOWN, $hosts['old-intranet.example.test']['verdict']);
        $this->assertTrue($hosts['old-intranet.example.test']['cert_expired']);
        $this->assertSame([Rules::SOURCE_CT], $hosts['vpn.example.test']['sources']);

        // Recherche relancée : aucun doublon.
        $this->assertSame(Rules::STATUS_OK, ExternalAttackSurface::search($id, $service));
        $this->assertSame(4, countElementsInTable(AttackSurfaceTables::HOSTS, ['entities_id' => $this->entity]));

        // Revue d'un nom inconnu, puis retour.
        $oldId = (int) $hosts['old-intranet.example.test']['id'];
        $this->assertTrue(ExternalAttackSurface::setReviewed($oldId, true, 'PhpUnitDemo retiré'));
        $this->assertSame(Rules::VERDICT_REVIEWED, self::hostsByName()['old-intranet.example.test']['verdict']);
        $this->assertTrue(ExternalAttackSurface::setReviewed($oldId, false));
        $this->assertSame(Rules::VERDICT_UNKNOWN, self::hostsByName()['old-intranet.example.test']['verdict']);

        $summary = ExternalAttackSurface::overview()['summary'];
        $this->assertSame(2, $summary['unknown']);
        $evidence = ExternalAttackSurface::evidence('A.5.9');
        $this->assertNotNull($evidence);
        $this->assertSame('attack_surface', $evidence['sources'][0]['key']);
        $this->assertNull(ExternalAttackSurface::evidence('A.5.1'));
    }

    public function testUnavailableServiceIsReported(): void
    {
        ExternalAttackSurface::saveSettings(true, 5);
        $id = $this->watchedDomain();
        $this->assertSame(Rules::STATUS_UNAVAILABLE, ExternalAttackSurface::search($id, self::fakeService(502, '')));
        $this->assertSame(
            Rules::STATUS_INVALID,
            ExternalAttackSurface::search($id, self::fakeService(200, '<html>maintenance</html>'))
        );
        $domain = ExternalAttackSurface::domains()[0];
        $this->assertSame(Rules::STATUS_INVALID, $domain['last_status']);
        $this->assertNotNull($domain['last_check']);
        $this->assertSame(0, countElementsInTable(AttackSurfaceTables::HOSTS, ['entities_id' => $this->entity]));
    }

    public function testPeriodicReviewRespectsTheBudget(): void
    {
        ExternalAttackSurface::saveSettings(true, 1);
        $this->assertSame(1, ExternalAttackSurface::budget());
        $id = $this->watchedDomain();
        $service = self::fakeService(200, '[]');
        // D'autres domaines dus peuvent exister dans la base : au plus un par exécution, jusqu'au nôtre.
        for ($run = 0; $run < 50 && ExternalAttackSurface::domains()[0]['last_check'] === null; $run++) {
            $this->assertLessThanOrEqual(1, ExternalAttackSurface::review($service), 'un domaine par exécution');
        }
        $this->assertSame($id, (int) ExternalAttackSurface::domains()[0]['id']);
        $this->assertSame(Rules::STATUS_OK, ExternalAttackSurface::domains()[0]['last_status']);

        ExternalAttackSurface::saveSettings(true, 5000);
        $this->assertSame(ExternalAttackSurface::MAX_BUDGET, ExternalAttackSurface::budget());
    }

    public function testImportIsReplayedWithoutDuplicates(): void
    {
        $this->watchedDomain(false);
        $first = ExternalAttackSurface::import(Rules::SOURCE_SHODAN, self::fixture('shodan-example-test.json'));
        $this->assertSame('', $first['error']);
        $this->assertSame([3, 0, 1], [$first['created'], $first['updated'], $first['skipped']]);
        $again = ExternalAttackSurface::import(Rules::SOURCE_SHODAN, (string) gzencode(
            self::fixture('shodan-example-test.json')
        ));
        $this->assertSame([0, 3], [$again['created'], $again['updated']]);
        $censys = ExternalAttackSurface::import(Rules::SOURCE_CENSYS, self::fixture('censys-hosts-example-test.json'));
        $this->assertSame(3, $censys['created']);
        $this->assertSame(6, countElementsInTable(AttackSurfaceTables::SERVICES, ['entities_id' => $this->entity]));

        // Noms du domaine surveillé ajoutés aux noms découverts, sans requête vers un service.
        $hosts = self::hostsByName();
        $this->assertArrayHasKey('forgotten.example.test', $hosts);
        $this->assertSame([Rules::SOURCE_CENSYS, Rules::SOURCE_SHODAN], $hosts['vpn.example.test']['sources']);
        $this->assertSame(Rules::VERDICT_UNKNOWN, $hosts['forgotten.example.test']['verdict']);

        $services = ExternalAttackSurface::overview()['services'];
        $this->assertSame([], $services[0]['assets'], 'adresse inconnue de l\'inventaire');

        $this->assertSame('format', ExternalAttackSurface::import(Rules::SOURCE_CENSYS, '{not json')['error']);
        $this->assertSame('source', ExternalAttackSurface::import('nessus', '[]')['error']);
        $this->assertSame(3, ExternalAttackSurface::clearImport(Rules::SOURCE_SHODAN));
        $this->assertSame(3, countElementsInTable(AttackSurfaceTables::SERVICES, ['entities_id' => $this->entity]));
    }

    public function testReadOnlyProfileWritesNothing(): void
    {
        ExternalAttackSurface::saveSettings(true, 5);
        $id = $this->watchedDomain();
        $this->assertSame('', ExternalAttackSurface::import(
            Rules::SOURCE_SHODAN,
            self::fixture('shodan-example-test.json')
        )['error']);
        $hostId = (int) array_values(self::hostsByName())[0]['id'];
        $count = static fn (): array => array_map(
            static fn (string $table): int => countElementsInTable($table, []),
            [AttackSurfaceTables::DOMAINS, AttackSurfaceTables::HOSTS, AttackSurfaceTables::SERVICES]
        );
        $before = $count();

        $saved = $_SESSION['glpiactiveprofile'][ExternalAttackSurface::RIGHTNAME] ?? 0;
        $_SESSION['glpiactiveprofile'][ExternalAttackSurface::RIGHTNAME] = READ;
        try {
            $service = self::fakeService(200, self::fixture('crtsh-example-test.json'));
            $this->assertTrue(ExternalAttackSurface::canView());
            $this->assertFalse(ExternalAttackSurface::canManage());
            $this->assertSame('', ExternalAttackSurface::search($id, $service));
            $this->assertSame([], $service->asked);
            $this->assertSame(
                'rights',
                ExternalAttackSurface::import(Rules::SOURCE_SHODAN, self::fixture('shodan-example-test.json'))['error']
            );
            $this->assertFalse(ExternalAttackSurface::setReviewed($hostId, true));
            $this->assertSame(0, ExternalAttackSurface::clearImport(Rules::SOURCE_SHODAN));
            $this->assertNotSame([], ExternalAttackSurface::overview()['hosts'], 'la lecture reste possible');
        } finally {
            $_SESSION['glpiactiveprofile'][ExternalAttackSurface::RIGHTNAME] = $saved;
        }
        $this->assertSame($before, $count(), "rien n'est écrit en lecture seule");
    }

    public function testEntitiesAreSeparated(): void
    {
        ExternalAttackSurface::saveSettings(true, 5);
        $id = $this->watchedDomain();
        $this->assertSame('', ExternalAttackSurface::import(
            Rules::SOURCE_SHODAN,
            self::fixture('shodan-example-test.json')
        )['error']);
        $hostId = (int) array_values(self::hostsByName())[0]['id'];

        $other = $this->createTestEntity(0, 'PhpUnitDemo surface autre ' . random_int(1000, 9999));
        $this->useEntity($other);
        $this->assertSame([], ExternalAttackSurface::domains());
        $this->assertSame([], ExternalAttackSurface::overview()['hosts']);
        $this->assertSame([], ExternalAttackSurface::overview()['services']);
        $this->assertSame('', ExternalAttackSurface::search($id, self::fakeService(200, '[]')));
        $this->assertFalse(ExternalAttackSurface::setReviewed($hostId, true));
        $this->assertFalse(ExternalAttackSurface::setDomainActive($id, false));
        $this->assertFalse(ExternalAttackSurface::deleteDomain($id));
    }

    public function testFeatureIsRegistered(): void
    {
        foreach ([MenuPagesProvider::class, PageHelpProvider::class, ControlEvidenceProvider::class] as $interface) {
            $this->assertContains(ExternalAttackSurfaceFeature::class, FeatureRegistry::implementing($interface));
        }
    }
}
