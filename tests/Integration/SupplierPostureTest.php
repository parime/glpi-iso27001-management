<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Config;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\Feature\ControlEvidenceProvider;
use GlpiPlugin\Grcmanager\Feature\FeatureRegistry;
use GlpiPlugin\Grcmanager\Feature\SupplierPostureFeature;
use GlpiPlugin\Grcmanager\Install\SupplierPostureTables;
use GlpiPlugin\Grcmanager\Services\MailDomain\DnsReader;
use GlpiPlugin\Grcmanager\Services\SupplierPosture\PostureProbe;
use GlpiPlugin\Grcmanager\SupplierPosture;
use Supplier;

/**
 * Issue #875 : posture externe passive des fournisseurs. Fournisseur d'une entité de test, lu par un
 * faux serveur DNS et une fausse sonde TLS/RDAP (aucun appel réseau) ; activation, droits, entités,
 * revue périodique avec budget et preuve. Assertions sur des codes, jamais sur des textes.
 */
final class SupplierPostureTest extends GrcmanagerIntegrationTestCase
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
            [SupplierPosture::ENABLED_KEY, SupplierPosture::BUDGET_KEY]
        );
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo posture ' . random_int(1000, 9999));
        $this->useEntity($this->entity);
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, [
            SupplierPosture::ENABLED_KEY => $this->savedConfig[SupplierPosture::ENABLED_KEY] ?? 0,
            SupplierPosture::BUDGET_KEY  => $this->savedConfig[SupplierPosture::BUDGET_KEY] ?? 0,
        ]);
        parent::tearDown();
    }

    private function useEntity(int $entity): void
    {
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiactive_entity'] = $entity;
    }

    private function createSupplier(string $name, string $website = ''): int
    {
        $supplier = new Supplier();
        $id = (int) $supplier->add([
            'name' => $name, 'entities_id' => $this->entity, 'website' => $website,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * Faux serveur DNS.
     *
     * @param array<string, list<string>> $txt
     */
    private static function fakeDns(array $txt, bool $exists = true): DnsReader
    {
        return new class ($txt, $exists) implements DnsReader {
            /**
             * @param array<string, list<string>> $txt
             */
            public function __construct(private readonly array $txt, private readonly bool $exists)
            {
            }

            public function txt(string $name): array
            {
                return $this->txt[$name] ?? [];
            }

            public function mx(string $name): array
            {
                return ['mx.' . $name];
            }

            public function exists(string $name): bool
            {
                return $this->exists;
            }

            public function hasDs(string $name): ?bool
            {
                return null;
            }
        };
    }

    /**
     * Fausse sonde : le domaine nu ne répond pas en TLS, « www. » répond ; RDAP fictif.
     *
     * @param array<string, mixed> $tls
     */
    private static function fakeProbe(array $tls, ?string $expires): PostureProbe
    {
        return new class ($tls, $expires) implements PostureProbe {
            /** @var list<string> */
            public array $hosts = [];

            /**
             * @param array<string, mixed> $tls
             */
            public function __construct(private readonly array $tls, private readonly ?string $expires)
            {
            }

            public function caa(string $domain): array
            {
                return [];
            }

            public function tls(string $host): array
            {
                $this->hosts[] = $host;
                $base = ['host' => $host, 'trusted' => false, 'issuer' => '', 'expires' => null, 'protocol' => ''];
                if (!str_starts_with($host, 'www.')) {
                    return ['status' => 'unreachable'] + $base;
                }

                return $this->tls + ['status' => 'ok'] + $base;
            }

            public function rdap(string $domain): array
            {
                return ['status' => $this->expires === null ? 'unavailable' : 'ok', 'expires' => $this->expires];
            }
        };
    }

    public function testDomainCheckAndViewOfASupplier(): void
    {
        $this->assertTrue((bool) $GLOBALS['DB']->tableExists(SupplierPostureTables::POSTURES));
        $supplierId = $this->createSupplier('PhpUnitDemo fournisseur posture', 'https://www.example.com/');
        SupplierPosture::saveSettings(false, 20);
        $this->assertNull(SupplierPosture::view($supplierId), 'module désactivé : bloc absent');

        SupplierPosture::saveSettings(true, 20);
        $view = SupplierPosture::view($supplierId);
        $this->assertNotNull($view);
        $this->assertSame('', $view['domain']);
        $this->assertSame('example.com', $view['suggestion'], 'tiré du site web du fournisseur');

        $this->assertSame('name', SupplierPosture::saveDomain($supplierId, 'not a domain'));
        $this->assertSame('', SupplierPosture::saveDomain($supplierId, 'https://www.Example.com/contact'));
        $this->assertSame('example.com', SupplierPosture::view($supplierId)['domain']);

        $dns = self::fakeDns([
            'example.com'        => ['v=spf1 +all'],
            '_dmarc.example.com' => ['v=DMARC1; p=none'],
        ]);
        $probe = self::fakeProbe(['trusted' => true, 'issuer' => 'Example CA', 'expires' => '2099-01-01',
            'protocol' => 'TLSv1.1'], date('Y-m-d', strtotime('+10 days')));

        // Désactivée : aucune lecture, ni sur clic ni par la tâche automatique.
        SupplierPosture::saveSettings(false, 20);
        $this->assertSame('disabled', SupplierPosture::checkSupplier($supplierId, $dns, $probe));
        $this->assertSame(0, SupplierPosture::review($dns, $probe));
        $this->assertSame([], $probe->hosts);

        SupplierPosture::saveSettings(true, 20);
        $this->assertTrue(SupplierPosture::isEnabled());
        $this->assertSame('', SupplierPosture::checkSupplier($supplierId, $dns, $probe));
        $this->assertSame(['example.com', 'www.example.com'], $probe->hosts, 'www. essayé ensuite');

        $view = SupplierPosture::view($supplierId);
        $this->assertTrue($view['checked']);
        $this->assertSame('danger', $view['worst']);
        $this->assertSame(
            ['spf_pass_all', 'dmarc_none', 'tls_old_protocol', 'domain_expiring', 'caa_missing'],
            array_column($view['findings'], 'code')
        );
        $checks = array_column($view['checks'], null, 'key');
        $this->assertSame(['spf', 'dmarc', 'mx', 'tls', 'domain', 'caa'], array_keys($checks));
        $this->assertSame('danger', $checks['spf']['color']);
        $this->assertSame('danger', $checks['tls']['color']);
        $this->assertSame('warning', $checks['domain']['color']);

        // Preuve sur A.5.19 à A.5.22 seulement.
        $this->assertNull(SupplierPosture::evidence('A.5.14'));
        $evidence = SupplierPosture::evidence('A.5.21');
        $this->assertNotNull($evidence);
        $this->assertSame('supplier_posture', $evidence['sources'][0]['key']);
        $this->assertContains('danger', array_column($evidence['sources'][0]['badges'], 'color'));

        // Un autre domaine efface la lecture ; un domaine vide retire le suivi.
        $this->assertSame('', SupplierPosture::saveDomain($supplierId, 'example.org'));
        $this->assertFalse(SupplierPosture::view($supplierId)['checked']);
        $this->assertSame('', SupplierPosture::saveDomain($supplierId, ''));
        $this->assertSame('no_domain', SupplierPosture::checkSupplier($supplierId, $dns, $probe));
    }

    public function testPeriodicReviewRespectsTheBudget(): void
    {
        SupplierPosture::saveSettings(true, 1);
        $this->assertSame(1, SupplierPosture::budget());
        $first = $this->createSupplier('PhpUnitDemo posture revue 1');
        $second = $this->createSupplier('PhpUnitDemo posture revue 2');
        $this->assertSame('', SupplierPosture::saveDomain($first, 'example.net'));
        $this->assertSame('', SupplierPosture::saveDomain($second, 'example.org'));

        $dns = self::fakeDns([], false);
        $probe = self::fakeProbe([], null);
        // D'autres domaines dus peuvent exister dans la base : au plus un par exécution, jusqu'aux nôtres.
        for ($run = 0; $run < 50 && !SupplierPosture::view($second)['checked']; $run++) {
            $this->assertLessThanOrEqual(1, SupplierPosture::review($dns, $probe), 'un domaine par exécution');
        }
        $this->assertTrue(SupplierPosture::view($first)['checked']);
        $this->assertTrue(SupplierPosture::view($second)['checked']);
        $this->assertSame(['unresolved'], array_column(SupplierPosture::view($first)['findings'], 'code'));
        $this->assertSame([], $probe->hosts, 'domaine introuvable : ni TLS ni RDAP');

        SupplierPosture::saveSettings(true, 5000);
        $this->assertSame(SupplierPosture::MAX_BUDGET, SupplierPosture::budget());
    }

    public function testRightsAndEntities(): void
    {
        SupplierPosture::saveSettings(true, 20);
        $supplierId = $this->createSupplier('PhpUnitDemo posture droits');
        $this->assertSame('', SupplierPosture::saveDomain($supplierId, 'example.com'));

        $saved = $_SESSION['glpiactiveprofile'][SupplierPosture::RIGHTNAME] ?? 0;
        $_SESSION['glpiactiveprofile'][SupplierPosture::RIGHTNAME] = READ;
        try {
            $this->assertSame('rights', SupplierPosture::saveDomain($supplierId, 'example.org'));
            $this->assertSame(
                'rights',
                SupplierPosture::checkSupplier($supplierId, self::fakeDns([]), self::fakeProbe([], null))
            );
            $view = SupplierPosture::view($supplierId);
            $this->assertNotNull($view, 'la lecture reste possible');
            $this->assertFalse($view['can_manage']);
        } finally {
            $_SESSION['glpiactiveprofile'][SupplierPosture::RIGHTNAME] = $saved;
        }

        $other = $this->createTestEntity(0, 'PhpUnitDemo posture autre ' . random_int(1000, 9999));
        $this->useEntity($other);
        $this->assertNull(SupplierPosture::view($supplierId));
        $this->assertSame('not_found', SupplierPosture::saveDomain($supplierId, 'example.org'));
        $this->assertSame(
            'not_found',
            SupplierPosture::checkSupplier($supplierId, self::fakeDns([]), self::fakeProbe([], null))
        );
    }

    public function testFeatureIsRegistered(): void
    {
        $this->assertContains(
            SupplierPostureFeature::class,
            FeatureRegistry::implementing(ControlEvidenceProvider::class)
        );
    }
}
