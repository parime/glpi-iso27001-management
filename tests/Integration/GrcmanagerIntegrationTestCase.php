<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Base class for the integration suite (real GLPI Kernel boot, real DB: see
 * tests/integration-bootstrap.php). Each test runs inside a transaction rolled back in tearDown,
 * ported unchanged from the absorbed glpi-security-incidents plugin's own
 * `SecurityIncidentsTestCase` (ROADMAP.md "Version 2.0"), same pattern as the sibling plugin
 * assetsign-glpi's own `AssetsignTestCase` (same author). Not an absolute safety net (a query that
 * implicitly commits, e.g. DDL, would escape the rollback): never run against a production
 * database.
 */
abstract class GrcmanagerIntegrationTestCase extends TestCase
{
    /** Issue #1400 : horloge de session figée par freezeClock(), rendue dans tearDown(). */
    private bool $clockFrozen = false;

    private ?string $savedClock = null;

    protected function setUp(): void
    {
        parent::setUp();

        global $DB;
        $DB->beginTransaction();

        // Issue #1978 : GLPI pose l'heure de session une fois, au démarrage du processus. Passé minuit,
        // le code lisait encore la veille alors que les tests dataient leurs données du jour. Chaque
        // test repart de l'heure courante, comme chaque requête web.
        $_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s');

        // tests/integration-bootstrap.php simulates no real session - $_SESSION stays empty.
        // Without native GLPI rights, CommonDBTM::can() always fails, even for a legitimate test.
        // Reproduces the Super-Admin profile's own rights (profiles_id = 4 on a fresh install)
        // rather than enumerating every right this suite happens to touch.
        if (!isset($_SESSION['glpiactiveprofile'])) {
            $_SESSION['glpiactiveprofile'] = ['interface' => 'central'];
            foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['profiles_id' => 4]]) as $row) {
                $_SESSION['glpiactiveprofile'][$row['name']] = (int) $row['rights'];
            }
        }
        // Issue #536 : entité active des créations (audits, non-conformités...), comme une session réelle.
        $_SESSION['glpiactive_entity'] ??= 0;
        $_SESSION['glpiactiveentities'] ??= [0];
        // Issue #536, lot 3 : chaîne au format de GLPI ('0', '12'), que la recherche insère telle quelle
        // dans IN (...) ; une forme sans guillemets extérieurs laissée par un test précédent casse la
        // recherche des registres qui ont une entité.
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
        // Posée par Session::loadEntity() dans toute session réelle. Absente, GLPI cherche les ancêtres
        // de l'entité « » et la recherche d'un registre récursif contient « IN () » : SearchPageTest
        // échouait lancé seul et ne passait qu'après un test qui avait laissé cette clé.
        $_SESSION['glpiparententities'] ??= [0];
        $_SESSION['glpiID'] ??= 2; // native "glpi" super-admin account.
        $_SESSION['glpiname'] ??= 'glpi';
    }

    protected function tearDown(): void
    {
        if ($this->clockFrozen) {
            if ($this->savedClock === null) {
                unset($_SESSION['glpi_currenttime']);
            } else {
                $_SESSION['glpi_currenttime'] = $this->savedClock;
            }
            $this->clockFrozen = false;
        }

        global $DB;
        $DB->rollBack();

        parent::tearDown();
    }

    /**
     * Jour de l'horloge de session (celle que lit le code), décalé au besoin (« +30 days »). Les dates
     * d'un test en dérivent : elles restent justes même si minuit passe pendant le test.
     */
    protected function today(string $shift = 'now'): string
    {
        return date('Y-m-d', (int) strtotime($shift, (int) strtotime((string) $_SESSION['glpi_currenttime'])));
    }

    /**
     * Issue #1400 : fige l'heure courante de la session ($_SESSION['glpi_currenttime']), seule
     * horloge lue par le code (ZabbixMonitoring::read(), UptimeKumaMonitoring::read()...), et la
     * renvoie pour que le test bâtisse ses données sur le même instant. Sans cela, un test qui date
     * ses données avec time() diverge du code dès qu'un test précédent a laissé une heure de session
     * plus ancienne (posée une seule fois pour tout le processus) : passé une heure pleine, la
     * fenêtre des heures complètes n'est plus la même (88,89 au lieu de 90).
     *
     * La variable d'environnement GRCMANAGER_TEST_NOW (par exemple « 2026-01-15 09:59:59 ») simule
     * un autre instant, pour vérifier un test juste avant ou juste après une heure pleine.
     */
    protected function freezeClock(?int $at = null): int
    {
        if (!$this->clockFrozen) {
            $this->savedClock = $_SESSION['glpi_currenttime'] ?? null;
            $this->clockFrozen = true;
        }
        if ($at === null) {
            $simulated = getenv('GRCMANAGER_TEST_NOW');
            $at = is_string($simulated) && $simulated !== '' ? (int) strtotime($simulated) : time();
        }
        $_SESSION['glpi_currenttime'] = date('Y-m-d H:i:s', $at);

        return $at;
    }

    /**
     * Liste d'entités au format de session de GLPI : '0', '12'.
     *
     * @param array<mixed> $entities
     */
    protected static function entitiesString(array $entities): string
    {
        return "'" . implode("', '", array_map('intval', $entities)) . "'";
    }

    protected function createTestEntity(int $parentId, string $name): int
    {
        global $DB;

        static $nextId = null;
        if ($nextId === null) {
            $nextId = random_int(500000, 599999);
        }
        $id = $nextId++;

        $DB->insert('glpi_entities', [
            'id'              => $id,
            'name'            => $name,
            'completename'    => $name,
            'entities_id'     => $parentId,
            'level'           => 1,
            'ancestors_cache' => json_encode([0]),
        ]);

        $_SESSION['glpiactiveentities'][] = $id;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);

        return $id;
    }

    protected function createTestUser(string $firstname, string $realname, array $extra = []): int
    {
        return (int) (new \User())->add(array_merge([
            'name'      => strtolower($firstname) . '.' . strtolower($realname) . '.' . random_int(100000, 999999),
            'firstname' => $firstname,
            'realname'  => $realname,
        ], $extra));
    }
}
