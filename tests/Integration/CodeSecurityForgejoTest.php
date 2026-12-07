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

use Appliance;
use GlpiPlugin\Grcmanager\ApplicationSecurity;
use GlpiPlugin\Grcmanager\CodeSecurity;
use GlpiPlugin\Grcmanager\Install\CodeSecurityTables;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityClient;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityConfig;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityRules as Rules;

/**
 * Issue #1106 : tickets de sécurité lus dans un faux serveur Forgejo (aucun appel réseau), pour une
 * application fictive de l'entité de test. Lecture rejouable sans doublon, échec qui garde la lecture
 * précédente, réglages (jeton chiffré, étiquettes) et colonne issue_scan.
 */
final class CodeSecurityForgejoTest extends GrcmanagerIntegrationTestCase
{
    private const SERVER = 'https://forgejo.example.test';

    private int $entity;

    private string $suffix;

    private int $appliance;

    /** @var array<string, mixed> */
    private array $savedSession;

    /** @var list<string> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        CodeSecurity::reset();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->suffix = (string) random_int(1000, 9999);
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo Forgejo ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $_SESSION['glpiactive_entity'] = $this->entity;

        $this->appliance = (int) (new Appliance())->add([
            'name' => 'forgejo-' . $this->suffix, 'entities_id' => $this->entity,
        ]);
        $this->assertGreaterThan(0, $this->appliance);
        $this->assertNull(ApplicationSecurity::saveFor($this->appliance, [
            'repository_url' => self::SERVER . '/demo/shop' . $this->suffix . '.git', 'environments_separated' => 'yes',
        ]));
        $saved = CodeSecurityConfig::save('', '', false, '', '', false, false, self::SERVER, '', false, '');
        $this->assertTrue($saved['saved']);
    }

    protected function tearDown(): void
    {
        CodeSecurityConfig::save('', '', false, '', '', false, false, '', '', true, '');
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        CodeSecurity::reset();
        parent::tearDown();
    }

    private static function token(): string
    {
        return implode('-', ['jeton', 'fictif', 'forgejo']);
    }

    /**
     * Faux Forgejo : le dépôt, un ticket de sécurité ouvert depuis 100 jours et un ticket ordinaire
     * (renvoyé quand l'étiquette demandée n'existe pas sur le dépôt). $status : code de toutes les
     * réponses (200 : réponses normales).
     */
    private function client(int $status = 200): CodeSecurityClient
    {
        $s = $this->suffix;
        $now = (int) strtotime($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
        $repo = '/api/v1/repos/demo/shop' . $s;
        $answers = [
            $repo             => (string) json_encode(['full_name' => 'demo/shop' . $s, 'has_issues' => true]),
            $repo . '/issues' => (string) json_encode([
                [
                    'number' => 7, 'state' => 'open', 'title' => 'Update example-lib (CVE-2026-1106) ' . $s,
                    'html_url' => self::SERVER . '/demo/shop' . $s . '/issues/7', 'pull_request' => null,
                    'created_at' => gmdate('Y-m-d\TH:i:s\Z', $now - 100 * 86400),
                    'labels' => [['name' => 'Kind/Security'], ['name' => 'Priority/Critical']],
                ],
                [
                    'number' => 8, 'state' => 'open', 'title' => 'Typo ' . $s, 'pull_request' => null,
                    'html_url' => self::SERVER . '/demo/shop' . $s . '/issues/8',
                    'created_at' => gmdate('Y-m-d\TH:i:s\Z', $now), 'labels' => [['name' => 'Kind/Documentation']],
                ],
            ]),
        ];
        $this->calls = [];

        return new CodeSecurityClient(
            CodeSecurityClient::GITHUB_API,
            '',
            '',
            '',
            function (string $method, string $url, array $headers) use ($answers, $status): array {
                $path = (string) parse_url($url, PHP_URL_PATH);
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                $this->calls[] = $method . ' ' . $path;
                $this->assertSame('token ' . self::token(), $headers['Authorization']);
                if ($status !== 200) {
                    return ['status' => $status, 'body' => '{}', 'retry_after' => 0];
                }
                // Une seule page de tickets.
                $body = ($query['page'] ?? '1') === '1' ? ($answers[$path] ?? null) : '[]';

                return $body === null
                    ? ['status' => 404, 'body' => '{}', 'retry_after' => 0]
                    : ['status' => 200, 'body' => $body, 'retry_after' => 0];
            },
            self::SERVER,
            self::token(),
            Rules::DEFAULT_SECURITY_LABELS
        );
    }

    public function testTableHasTheIssueColumn(): void
    {
        global $DB;

        $this->assertTrue($DB->fieldExists(CodeSecurityTables::REPOSITORIES, 'issue_scan'));
    }

    public function testReadStoresTheSecurityIssuesWithoutDuplicates(): void
    {
        $result = CodeSecurity::read($this->client());
        $this->assertSame('', $result['error']);
        $this->assertSame(1, $result['repositories']);
        $this->assertSame(1, $result['alerts']);
        foreach ($this->calls as $call) {
            $this->assertStringStartsWith('GET /api/v1/repos/demo/shop' . $this->suffix, $call);
        }

        // Relancée, la lecture remplace les tickets sans doublon.
        CodeSecurity::read($this->client());
        $this->assertSame(1, countElementsInTable(CodeSecurityTables::ALERTS, ['appliances_id' => $this->appliance]));
        $this->assertSame(1, countElementsInTable(
            CodeSecurityTables::REPOSITORIES,
            ['appliances_id' => $this->appliance]
        ));

        $data = CodeSecurity::pageData();
        $repo = null;
        foreach ($data['repositories'] as $row) {
            if ((int) $row['appliances_id'] === $this->appliance) {
                $repo = $row;
            }
        }
        $this->assertNotNull($repo);
        $this->assertSame(Rules::PROVIDER_FORGEJO, $repo['provider']);
        $this->assertSame('demo/shop' . $this->suffix, $repo['repository']);
        $this->assertSame(Rules::SCAN_OK, $repo['issue_scan']);
        $this->assertSame(Rules::SCAN_UNAVAILABLE, $repo['dependency_scan']);
        $this->assertSame(1, $repo['counts'][Rules::CATEGORY_ISSUE]);

        $alert = $data['alerts'][0];
        $this->assertSame(Rules::CATEGORY_ISSUE, $alert['category']);
        $this->assertSame(Rules::CRITICAL, $alert['severity']);
        $this->assertSame('CVE-2026-1106', $alert['reference']);
        // Critique depuis 100 jours : au-delà du délai de la politique.
        $this->assertTrue($alert['overdue']);
        $this->assertSame(1, $data['summary']['categories'][Rules::CATEGORY_ISSUE]);
        $this->assertArrayHasKey(Rules::PROVIDER_FORGEJO, $data['providers']);
        $this->assertArrayHasKey(Rules::CATEGORY_ISSUE, $data['categories']);
        $this->assertStringNotContainsString(self::token(), (string) json_encode($data));
    }

    public function testFailedReadKeepsThePreviousIssues(): void
    {
        CodeSecurity::read($this->client());
        $result = CodeSecurity::read($this->client(401));
        $this->assertSame(CodeSecurityClient::ERROR_UNAUTHORIZED, $result['error']);
        $this->assertSame(1, countElementsInTable(CodeSecurityTables::ALERTS, ['appliances_id' => $this->appliance]));
    }

    public function testDisplayingThePageAndTheTabWritesNothing(): void
    {
        CodeSecurity::read($this->client());
        CodeSecurity::reset();
        $before = [
            countElementsInTable(CodeSecurityTables::ALERTS),
            countElementsInTable(CodeSecurityTables::REPOSITORIES),
            countElementsInTable('glpi_configs', ['context' => CodeSecurityConfig::CONTEXT]),
        ];
        ob_start();
        CodeSecurity::showPage();
        $appliance = new Appliance();
        $this->assertTrue($appliance->getFromDB($this->appliance));
        CodeSecurity::displayTabContentForItem($appliance);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Update example-lib (CVE-2026-1106) ' . $this->suffix, $html);
        $this->assertStringContainsString('ti-brand-git', $html);
        $this->assertSame($before, [
            countElementsInTable(CodeSecurityTables::ALERTS),
            countElementsInTable(CodeSecurityTables::REPOSITORIES),
            countElementsInTable('glpi_configs', ['context' => CodeSecurityConfig::CONTEXT]),
        ]);
    }

    public function testConfigKeepsTheForgejoTokenSecret(): void
    {
        $token = self::token();
        $labels = 'sécurité, Kind/Security';
        $saved = CodeSecurityConfig::save('', '', false, '', '', false, false, self::SERVER, $token, false, $labels);
        $this->assertTrue($saved['saved']);
        $this->assertSame('changed', $saved['changes'][CodeSecurityConfig::FORGEJO_TOKEN_KEY]);
        $this->assertTrue(CodeSecurityConfig::hasForgejoToken());
        $this->assertTrue(CodeSecurityConfig::isConfigured());
        $this->assertSame(self::SERVER, CodeSecurityConfig::forgejoUrl());
        $this->assertSame(['sécurité', 'Kind/Security'], CodeSecurityConfig::forgejoLabels());
        $this->assertStringNotContainsString($token, (string) json_encode($saved));
        // Le jeton est chiffré en base.
        $stored = \Config::getConfigurationValues(
            CodeSecurityConfig::CONTEXT,
            [CodeSecurityConfig::FORGEJO_TOKEN_KEY]
        );
        $this->assertNotSame($token, (string) ($stored[CodeSecurityConfig::FORGEJO_TOKEN_KEY] ?? ''));

        // Sans les champs Forgejo (ancien appel), rien ne change ; un jeton vide garde l'enregistré.
        CodeSecurityConfig::save('', '', false, '', '', false, false);
        $this->assertSame(self::SERVER, CodeSecurityConfig::forgejoUrl());
        CodeSecurityConfig::save('', '', false, '', '', false, false, self::SERVER, '', false, '');
        $this->assertTrue(CodeSecurityConfig::hasForgejoToken());
        $this->assertSame(Rules::DEFAULT_SECURITY_LABELS, CodeSecurityConfig::forgejoLabels());
        // Adresse refusée : rien n'est enregistré ; effacement du jeton.
        $refused = CodeSecurityConfig::save('', '', false, '', '', false, false, 'ftp://x.example.test');
        $this->assertFalse($refused['saved']);
        CodeSecurityConfig::save('', '', false, '', '', false, false, self::SERVER, '', true, '');
        $this->assertFalse(CodeSecurityConfig::hasForgejoToken());
    }
}
