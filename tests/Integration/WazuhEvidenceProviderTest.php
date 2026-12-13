<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Computer;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidence;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\Cve\EndpointVulnerabilityRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;

/**
 * Issue #1513 : lecture des tables du plugin Wazuh (pont en lecture seule, issues #368 et #1185),
 * sur des tables de même structure que celles du plugin, créées pour la classe de test quand le
 * plugin n'est pas installé (jamais modifiées s'il l'est : la classe est alors sautée). Vérifie le
 * cloisonnement par entité (un ordinateur d'une entité non active n'est jamais compté ni nommé),
 * la couverture du parc par les agents actifs, le regroupement des vulnérabilités avec la veille et
 * les ordinateurs critiques, les alertes récentes, et la carte du tableau de bord sans les droits.
 */
final class WazuhEvidenceProviderTest extends GrcmanagerIntegrationTestCase
{
    private const AGENTS = 'glpi_plugin_wazuh_wazuhagents';

    /** @var list<string> tables créées par cette classe, supprimées à la fin */
    private static array $created = [];

    /** @var list<string>|null liste des plugins actifs de GLPI, rendue dans tearDown() */
    private ?array $savedActive = null;

    /** @var array{0: mixed, 1: mixed}|null entités actives de la session, rendues dans tearDown() */
    private ?array $savedEntities = null;

    private int $mine = 0;
    private int $first = 0;
    private int $second = 0;
    private int $foreign = 0;
    private string $cveCritical = '';
    private string $cveKnown = '';

    public static function setUpBeforeClass(): void
    {
        global $DB;

        parent::setUpBeforeClass();
        if ($DB->tableExists(self::AGENTS) || \Plugin::isPluginActive(WazuhEvidence::PLUGIN_KEY)) {
            return;
        }
        // Mêmes colonnes que les tables du plugin Wazuh lues par le pont (WazuhEvidence::*_COLUMNS).
        $tables = [
            self::AGENTS => '`name` varchar(255) NOT NULL DEFAULT \'\', `status` varchar(32) NOT NULL DEFAULT \'\',
                `itemtype` varchar(100) NOT NULL DEFAULT \'\', `item_id` int unsigned NOT NULL DEFAULT 0,
                `is_deleted` tinyint NOT NULL DEFAULT 0',
            WazuhEvidence::RELATION_TABLE => '`pluginwazuhagent_id` int unsigned NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT \'\', `items_id` int unsigned NOT NULL DEFAULT 0',
            WazuhEvidence::VULNERABILITY_TABLES[0] => '`name` varchar(255) NOT NULL DEFAULT \'\',
                `computers_id` int unsigned NOT NULL DEFAULT 0, `v_severity` varchar(32) DEFAULT NULL,
                `v_score` decimal(4,1) DEFAULT NULL, `p_name` varchar(255) DEFAULT NULL,
                `p_version` varchar(255) DEFAULT NULL, `is_deleted` tinyint NOT NULL DEFAULT 0,
                `is_discontinue` tinyint NOT NULL DEFAULT 0',
            WazuhEvidence::ALERT_TABLES[0] => '`key` varchar(255) NOT NULL DEFAULT \'\',
                `computers_id` int unsigned NOT NULL DEFAULT 0, `a_name` varchar(255) DEFAULT NULL,
                `rule` text, `source_timestamp` timestamp NULL DEFAULT NULL, `is_deleted` tinyint NOT NULL DEFAULT 0',
        ];
        foreach ($tables as $table => $columns) {
            $DB->doQuery(
                "CREATE TABLE `$table` (`id` int unsigned NOT NULL AUTO_INCREMENT, $columns, PRIMARY KEY (`id`))"
            );
            self::$created[] = $table;
        }
    }

    public static function tearDownAfterClass(): void
    {
        global $DB;

        foreach (self::$created as $table) {
            $DB->doQuery("DROP TABLE IF EXISTS `$table`");
        }
        self::$created = [];
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (self::$created === []) {
            $this->markTestSkipped('Le plugin Wazuh est installé sur cette instance : tables non modifiées.');
        }
        $this->setWazuhActive(true);

        global $DB;

        $this->savedEntities = [
            $_SESSION['glpiactiveentities'] ?? null,
            $_SESSION['glpiactiveentities_string'] ?? null,
        ];
        $suffix = bin2hex(random_bytes(3));
        $this->mine = $this->createTestEntity(0, 'PHPUnit Wazuh ' . $suffix);
        $other = $this->createTestEntity(0, 'PHPUnit Wazuh autre ' . $suffix);
        // Seule la première entité est active : l'autre est hors du périmètre de l'utilisateur.
        $_SESSION['glpiactiveentities'] = [$this->mine];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->mine]);

        $this->first = $this->computer('PHPUnit-wazuh-1-' . $suffix, $this->mine);
        $this->second = $this->computer('PHPUnit-wazuh-2-' . $suffix, $this->mine);
        $this->foreign = $this->computer('PHPUnit-wazuh-x-' . $suffix, $other);

        // Agents : actif rattaché directement, actif rattaché par la table des liens, déconnecté,
        // supprimé, et actif sur l'ordinateur d'une autre entité.
        $agent = fn (string $status, int $computer, int $deleted = 0): int => $this->insert(self::AGENTS, [
            'name' => 'agent', 'status' => $status, 'itemtype' => $computer > 0 ? Computer::class : '',
            'item_id' => $computer, 'is_deleted' => $deleted,
        ]);
        $agent('active', $this->first);
        $linked = $agent('active', 0);
        $agent('disconnected', $this->second);
        $agent('active', $this->second, 1);
        $agent('active', $this->foreign);
        $this->insert(WazuhEvidence::RELATION_TABLE, [
            'pluginwazuhagent_id' => $linked, 'itemtype' => Computer::class, 'items_id' => $this->second,
        ]);

        $this->cveCritical = 'CVE-2099-' . random_int(100000, 999999);
        $this->cveKnown = 'CVE-2099-' . random_int(100000, 999999);
        $finding = fn (string $cve, int $computer, ?float $score, string $severity, array $extra = []): int
            => $this->insert(WazuhEvidence::VULNERABILITY_TABLES[0], $extra + [
                'name' => $cve, 'computers_id' => $computer, 'v_score' => $score, 'v_severity' => $severity,
                'p_name' => 'openssl', 'p_version' => '3.0.1',
            ]);
        $finding($this->cveCritical, $this->first, 9.8, 'Critical');
        $finding($this->cveCritical, $this->second, 9.8, 'Critical', ['p_version' => '3.0.2']);
        $finding($this->cveKnown, $this->first, 5.0, 'Medium');
        $finding('CVE-2099-0000001', $this->first, 9.9, 'Critical', ['is_deleted' => 1]);
        $finding('CVE-2099-0000002', $this->first, 9.9, 'Critical', ['is_discontinue' => 1]);
        $finding('CVE-2099-0000003', $this->foreign, 10.0, 'Critical');
        // Signal d'exploitation déjà connu de la veille (catalogue KEV).
        $DB->insert(ParkVulnerabilitySync::SIGNALS_TABLE, ['cve_id' => $this->cveCritical, 'is_kev' => 1]);
    }

    protected function tearDown(): void
    {
        if ($this->savedEntities !== null) {
            // Les entités de test disparaissent avec le rollback : la session retrouve les siennes.
            [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']] = $this->savedEntities;
            $this->savedEntities = null;
        }
        if ($this->savedActive !== null) {
            $this->setWazuhActive(false);
        }
        parent::tearDown();
    }

    public function testCoverageCountsActiveAgentsOnVisibleComputersOnly(): void
    {
        self::assertTrue(WazuhEvidenceProvider::isAvailable());
        self::assertSame(self::AGENTS, WazuhEvidenceProvider::agentTable());
        self::assertSame([$this->first => true, $this->second => true], WazuhEvidenceProvider::visibleComputerIds());

        $coverage = WazuhEvidenceProvider::fetchCoverage();
        self::assertNotNull($coverage);
        // Agents non supprimés (4), dont 3 actifs ; l'ordinateur de l'autre entité n'est pas compté.
        self::assertSame(4, $coverage['agents']);
        self::assertSame(3, $coverage['active']);
        self::assertSame(2, $coverage['covered']);
        self::assertSame(2, $coverage['computers']);
        self::assertSame(100.0, $coverage['rate']);
    }

    public function testVulnerabilitiesAreGroupedWithTheWatchAndNamedOnlyForVisibleComputers(): void
    {
        $result = WazuhEvidenceProvider::fetchVulnerabilities([$this->cveKnown => true]);
        self::assertNotNull($result);
        // CVE déjà listée par la veille : seulement le nombre d'ordinateurs.
        self::assertSame([$this->cveKnown => 1], $result['also']);
        self::assertCount(1, $result['only']);
        $row = $result['only'][0];
        self::assertSame($this->cveCritical, $row['cve_id']);
        self::assertSame(2, $row['machines']);
        self::assertSame(['openssl 3.0.1', 'openssl 3.0.2'], $row['packages']);
        self::assertTrue($row['is_kev']);
        self::assertTrue($row['priority']);
        self::assertSame(
            [Computer::getFormURLWithID($this->first), Computer::getFormURLWithID($this->second)],
            array_column($result['computers'][$this->cveCritical], 'url')
        );
        self::assertSame(2, $result['critical_total']);
        self::assertSame([[$this->cveCritical], [$this->cveCritical]], array_column($result['critical'], 'cves'));
        self::assertStringNotContainsString('PHPUnit-wazuh-x-', (string) json_encode($result));

        // Couple ordinateur et CVE déjà suivi : n'est plus répété dans « only ».
        $tracked = [EndpointVulnerabilityRules::key($this->first, $this->cveCritical) => true];
        $result = WazuhEvidenceProvider::fetchVulnerabilities([], $tracked);
        self::assertNotNull($result);
        $byCve = array_column($result['only'], 'machines', 'cve_id');
        self::assertSame(1, $byCve[$this->cveCritical]);
        self::assertSame(1, $byCve[$this->cveKnown]);
        self::assertSame(2, $result['critical_total']);

        self::assertSame(
            [EndpointVulnerabilityRules::key($this->first, $this->cveCritical) => true,
                EndpointVulnerabilityRules::key($this->first, $this->cveKnown) => true],
            WazuhEvidenceProvider::findingKeys([$this->first])
        );

        // Sans la lecture des ordinateurs : les nombres restent, sans nom ni lien.
        $saved = $_SESSION['glpiactiveprofile'][Computer::$rightname] ?? 0;
        $_SESSION['glpiactiveprofile'][Computer::$rightname] = 0;
        try {
            $result = WazuhEvidenceProvider::fetchVulnerabilities([]);
            self::assertNotNull($result);
            self::assertSame([], $result['computers']);
            self::assertSame([], $result['critical']);
            self::assertSame(2, $result['critical_total']);
        } finally {
            $_SESSION['glpiactiveprofile'][Computer::$rightname] = $saved;
        }
    }

    public function testCriticalComputersPerPerimeterAndDashboardCard(): void
    {
        self::assertSame(2.0, WazuhEvidenceProvider::untreatedCriticalComputers([$this->mine]));
        self::assertSame(0.0, WazuhEvidenceProvider::untreatedCriticalComputers([]));
        self::assertSame(2, WazuhEvidenceProvider::untreatedCriticalVisible());

        $card = WazuhEvidenceProvider::criticalComputersCard(['label' => 'phpunit']);
        self::assertSame(2, $card['number']);
        self::assertSame('phpunit', $card['label']);
        self::assertStringContainsString('#grc-wazuh-critical', $card['url']);

        // Tableau de bord partagé : sans le droit sur les vulnérabilités du parc, rien n'est montré.
        $saved = $_SESSION['glpiactiveprofile'][ParkVulnerability::RIGHTNAME] ?? 0;
        $_SESSION['glpiactiveprofile'][ParkVulnerability::RIGHTNAME] = 0;
        try {
            $card = WazuhEvidenceProvider::criticalComputersCard();
            self::assertSame(0, $card['number']);
            self::assertSame('', $card['url']);
        } finally {
            $_SESSION['glpiactiveprofile'][ParkVulnerability::RIGHTNAME] = $saved;
        }
    }

    public function testRecentAlertsAndAlertReview(): void
    {
        $now = $this->freezeClock();
        $rule = static fn (int $level, string $id, array $mitre = []): string => (string) json_encode(
            ['level' => $level, 'description' => 'phpunit rule ' . $id, 'id' => $id]
                + ($mitre === [] ? [] : ['mitre' => ['id' => $mitre]])
        );
        $alert = fn (int $computer, string $date, string $json, int $deleted = 0): int
            => $this->insert(WazuhEvidence::ALERT_TABLES[0], [
                'key' => 'k-' . bin2hex(random_bytes(4)), 'computers_id' => $computer, 'a_name' => 'agent-1',
                'rule' => $json, 'source_timestamp' => $date, 'is_deleted' => $deleted,
            ]);
        $alert($this->first, date('Y-m-d H:i:s', $now - 3600), $rule(12, '5710', ['T1110', 'bad', 'T1078.001']));
        $alert($this->first, date('Y-m-d H:i:s', $now - 7200), $rule(5, '5501'));
        $alert($this->first, date('Y-m-d H:i:s', $now - 60 * 86400), $rule(15, '100'));
        $alert($this->first, date('Y-m-d H:i:s', $now - 60), $rule(15, '101'), 1);
        $alert($this->foreign, date('Y-m-d H:i:s', $now - 60), $rule(15, '102'));
        $since = date('Y-m-d H:i:s', $now - 30 * 86400);

        $alerts = WazuhEvidenceProvider::fetchRecentAlerts([$this->first], $since);
        self::assertNotNull($alerts);
        self::assertSame(['5710', '5501'], array_column($alerts, 'rule_id'));
        self::assertSame(['high', 'low'], array_column($alerts, 'severity'));
        self::assertSame([], WazuhEvidenceProvider::fetchRecentAlerts([], $since));

        $review = WazuhEvidenceProvider::fetchReviewAlerts([$this->first], $since);
        self::assertNotNull($review);
        self::assertSame(['5710', '5501'], array_column($review, 'rule_id'));
        self::assertSame(['T1110', 'T1078.001'], $review[0]['techniques']);
        self::assertSame('agent-1', $review[0]['agent']);
        self::assertSame([], WazuhEvidenceProvider::fetchReviewAlerts([], $since));
        self::assertStringContainsString((string) $this->first, WazuhEvidenceProvider::alertsTabUrl($this->first));
    }

    public function testWithoutThePluginEverythingIsSilent(): void
    {
        $this->setWazuhActive(false);
        $this->savedActive = null;
        self::assertNull(WazuhEvidenceProvider::agentTable());
        self::assertNull(WazuhEvidenceProvider::fetchCoverage());
        self::assertNull(WazuhEvidenceProvider::fetchVulnerabilities([]));
        self::assertSame([], WazuhEvidenceProvider::findingKeys([$this->first]));
        self::assertNull(WazuhEvidenceProvider::untreatedCriticalComputers([$this->mine]));
        self::assertNull(WazuhEvidenceProvider::fetchRecentAlerts([$this->first], '2000-01-01 00:00:00'));
        self::assertNull(WazuhEvidenceProvider::fetchReviewAlerts([$this->first], '2000-01-01 00:00:00'));
        self::assertSame(0, WazuhEvidenceProvider::criticalComputersCard()['number']);
    }

    /** Ajoute ou retire « wazuh » de la liste des plugins actifs de GLPI (propriété privée du cœur). */
    private function setWazuhActive(bool $active): void
    {
        $property = new \ReflectionProperty(\Plugin::class, 'activated_plugins');
        if ($active) {
            $this->savedActive = $property->getValue();
            $property->setValue(null, array_merge($this->savedActive, [WazuhEvidence::PLUGIN_KEY]));
        } else {
            $property->setValue(null, $this->savedActive ?? array_values(array_diff(
                (array) $property->getValue(),
                [WazuhEvidence::PLUGIN_KEY]
            )));
        }
    }

    private function computer(string $name, int $entity): int
    {
        return $this->insert(Computer::getTable(), ['name' => $name, 'entities_id' => $entity]);
    }

    /** @param array<string, mixed> $row */
    private function insert(string $table, array $row): int
    {
        global $DB;

        $DB->insert($table, $row);

        return (int) $DB->insertId();
    }
}
