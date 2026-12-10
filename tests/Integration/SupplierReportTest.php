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

use GlpiPlugin\Grcmanager\Install\SupplierReportTables as Tables;
use GlpiPlugin\Grcmanager\Services\Risk\SupplierReportRules as Rules;
use GlpiPlugin\Grcmanager\SupplierReport;
use GlpiPlugin\Grcmanager\SupplierRisk;
use PluginGrcmanagerSecurityIncident;
use PluginGrcmanagerSecurityIncident_Item;
use Supplier;

/**
 * Issue #1445 : signalement par les fournisseurs, sur des données fictives. Indépendant de la
 * langue : seuls les codes HTTP, les statuts et les valeurs enregistrées sont comparés.
 */
final class SupplierReportTest extends GrcmanagerIntegrationTestCase
{
    private int $supplierId = 0;

    private string $ip = '';

    protected function setUp(): void
    {
        parent::setUp();
        SupplierReport::setEnabled(true);
        $this->supplierId = (int) (new Supplier())->add(['name' => 'Fournisseur fictif 1445', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $this->supplierId);
        // Adresse propre au test : les compteurs de débit d'un autre test ne jouent pas.
        $this->ip = '203.0.113.' . random_int(1, 254) . '-' . bin2hex(random_bytes(4));
    }

    /**
     * @param array<string, mixed> $post
     * @return array{status: int, data: array<string, mixed>}
     */
    private function send(string $token, array $post = []): array
    {
        return SupplierReport::portalResponse('POST', $token, $post + [
            'kind' => 'incident', 'name' => 'Fuite fictive 1445', 'description' => '<script>alert(1445)</script>',
            'severity' => 'high', 'contact' => 'Contact fictif',
        ], $this->ip);
    }

    /**
     * @param callable(): void $test
     */
    private function withSensitiveRight(int $rights, callable $test): void
    {
        $saved = $_SESSION['glpiactiveprofile'][SupplierReport::RIGHTNAME] ?? 0;
        $_SESSION['glpiactiveprofile'][SupplierReport::RIGHTNAME] = $rights;
        try {
            $test();
        } finally {
            $_SESSION['glpiactiveprofile'][SupplierReport::RIGHTNAME] = $saved;
        }
    }

    /**
     * @return array{risks: int, incidents: int, reports: int, links: int}
     */
    private static function counts(): array
    {
        return [
            'risks'     => countElementsInTable(SupplierRisk::getTable()),
            'incidents' => countElementsInTable(PluginGrcmanagerSecurityIncident::getTable()),
            'reports'   => countElementsInTable(Tables::REPORTS),
            'links'     => countElementsInTable(Tables::LINKS),
        ];
    }

    private function createLink(int $uses = 5): string
    {
        $token = SupplierReport::createLink($this->supplierId, 30, $uses);
        $this->assertIsString($token);

        return (string) $token;
    }

    public function testDisabledFeatureAnswers404AndCreatesNothing(): void
    {
        $token = $this->createLink();
        SupplierReport::setEnabled(false);
        $before = self::counts();
        $this->assertSame(404, SupplierReport::portalResponse('GET', $token, [], $this->ip)['status']);
        $this->assertSame(404, $this->send($token)['status']);
        $this->assertNull(SupplierReport::createLink($this->supplierId, 30, 5));
        $this->assertSame($before, self::counts());
        $this->assertFalse(SupplierReport::getMenuContent());
    }

    public function testOnlyTheHashOfTheTokenIsStored(): void
    {
        $token = $this->createLink();
        $link = SupplierReport::findByToken($token);
        $this->assertIsArray($link);
        $this->assertSame(hash('sha256', $token), $link['token_hash']);
        $this->assertSame($this->supplierId, (int) $link['suppliers_id']);
        $this->assertSame(0, countElementsInTable(Tables::LINKS, ['token_hash' => $token]));
        $this->assertNull(SupplierReport::findByToken(str_repeat('0', 64)));
        $this->assertNull(SupplierReport::findByToken('abc'));
        $this->assertSame(200, SupplierReport::portalResponse('GET', $token, [], $this->ip)['status']);
        $this->assertSame(404, SupplierReport::portalResponse('GET', str_repeat('0', 64), [], $this->ip)['status']);
    }

    public function testRevokedOrExpiredTokenIsRefused(): void
    {
        global $DB;

        $revoked = $this->createLink();
        $this->assertTrue(SupplierReport::revokeLink((int) SupplierReport::findByToken($revoked)['id']));
        $expired = $this->createLink();
        $DB->update(Tables::LINKS, ['date_expiration' => date('Y-m-d H:i:s', strtotime('-1 hour'))], [
            'token_hash' => hash('sha256', $expired),
        ]);
        $before = self::counts();
        foreach ([$revoked, $expired] as $token) {
            $this->assertSame(410, SupplierReport::portalResponse('GET', $token, [], $this->ip)['status']);
            $this->assertSame(410, $this->send($token)['status']);
        }
        $this->assertSame($before, self::counts());
    }

    public function testExhaustedLinkIsRefused(): void
    {
        $token = $this->createLink(1);
        $this->assertSame(200, $this->send($token)['status']);
        $this->assertSame(410, $this->send($token)['status']);
    }

    public function testInvalidReportIsRejectedWithoutWriting(): void
    {
        $token = $this->createLink();
        $before = self::counts();
        $this->assertSame(422, $this->send($token, ['kind' => 'evidence'])['status']);
        $tooLong = str_repeat('x', Rules::DESCRIPTION_MAX + 1);
        $this->assertSame(422, $this->send($token, ['description' => $tooLong])['status']);
        $this->assertSame($before, self::counts());
        $this->assertSame(0, (int) SupplierReport::findByToken($token)['uses']);
    }

    public function testAReportCreatesNoObjectWithoutAClickAndKeepsTheSupplierOfTheLink(): void
    {
        $other = (int) (new Supplier())->add(['name' => 'Autre fournisseur fictif 1445', 'entities_id' => 0]);
        $token = $this->createLink();
        $before = self::counts();
        $response = $this->send($token, ['suppliers_id' => $other, 'entities_id' => 99, 'status' => 'risk_created']);
        $this->assertSame(200, $response['status']);
        $this->assertSame('sent', $response['data']['state']);

        $after = self::counts();
        $this->assertSame($before['risks'], $after['risks']);
        $this->assertSame($before['incidents'], $after['incidents']);
        $this->assertSame($before['reports'] + 1, $after['reports']);
        $queue = SupplierReport::queue($this->supplierId);
        $this->assertCount(1, $queue);
        $this->assertSame(Rules::STATUS_NEW, $queue[0]['status']);
        $this->assertSame($this->supplierId, (int) $queue[0]['suppliers_id']);
        $this->assertSame(0, (int) $queue[0]['entities_id']);
        $this->assertSame(0, (int) $queue[0]['plugin_grcmanager_supplierrisks_id']);
        $this->assertSame([], SupplierReport::queue($other));
    }

    public function testProfileWithoutRightCreatesNothing(): void
    {
        $token = $this->createLink();
        $this->send($token);
        $reportId = (int) SupplierReport::queue($this->supplierId)[0]['id'];
        $before = self::counts();
        $this->withSensitiveRight(0, function () use ($reportId): void {
            $this->assertNull(SupplierReport::createLink($this->supplierId, 30, 5));
            $this->assertSame([], SupplierReport::queue($this->supplierId));
            $this->assertSame('denied', SupplierReport::decide($reportId, Rules::STATUS_RISK_CREATED, '')['error']);
        });
        // Lecture seule : ni lien, ni décision.
        $this->withSensitiveRight(READ, function () use ($reportId): void {
            $this->assertNull(SupplierReport::createLink($this->supplierId, 30, 5));
            $this->assertSame('denied', SupplierReport::decide($reportId, Rules::STATUS_INCIDENT_CREATED, '')['error']);
            $this->assertSame('denied', SupplierReport::decide($reportId, Rules::STATUS_REJECTED, 'Motif')['error']);
        });
        $this->assertSame($before, self::counts());
        $this->assertSame(Rules::STATUS_NEW, SupplierReport::queue($this->supplierId)[0]['status']);
    }

    public function testCreatingASupplierRiskOnClick(): void
    {
        $token = $this->createLink();
        $this->send($token, ['kind' => 'risk', 'name' => 'Risque fictif 1445']);
        $reportId = (int) SupplierReport::queue($this->supplierId)[0]['id'];
        $result = SupplierReport::decide($reportId, Rules::STATUS_RISK_CREATED, 'Note fictive');
        $this->assertNull($result['error']);

        $risk = new SupplierRisk();
        $this->assertTrue($risk->getFromDB($result['items_id']));
        $this->assertSame('Risque fictif 1445', $risk->fields['title']);
        $this->assertSame($this->supplierId, (int) $risk->fields['suppliers_id']);
        $this->assertSame('identified', $risk->fields['status']);
        $report = SupplierReport::queue($this->supplierId)[0];
        $this->assertSame(Rules::STATUS_RISK_CREATED, $report['status']);
        $this->assertSame($result['items_id'], (int) $report['plugin_grcmanager_supplierrisks_id']);
        $this->assertSame(2, (int) $report['users_id_decision']);
        // Une décision est définitive.
        $this->assertSame(
            Rules::ERROR_ALREADY_DECIDED,
            SupplierReport::decide($reportId, Rules::STATUS_REJECTED, 'Motif')['error']
        );
    }

    public function testCreatingASecurityIncidentOnClick(): void
    {
        $token = $this->createLink();
        $this->send($token);
        $reportId = (int) SupplierReport::queue($this->supplierId)[0]['id'];
        $result = SupplierReport::decide($reportId, Rules::STATUS_INCIDENT_CREATED, '');
        $this->assertNull($result['error']);

        $incident = new PluginGrcmanagerSecurityIncident();
        $this->assertTrue($incident->getFromDB($result['items_id']));
        $this->assertSame('partner', $incident->fields['source']);
        $this->assertStringNotContainsString('<script', (string) $incident->fields['content']);
        $this->assertSame(1, countElementsInTable(PluginGrcmanagerSecurityIncident_Item::getTable(), [
            'plugin_grcmanager_securityincidents_id' => $result['items_id'],
            'itemtype'                               => Supplier::class,
            'items_id'                               => $this->supplierId,
        ]));
        $this->assertSame(Rules::STATUS_INCIDENT_CREATED, SupplierReport::queue($this->supplierId)[0]['status']);
    }

    public function testMergeLeavesTheRiskUnchangedAndRejectNeedsAReason(): void
    {
        $risk = new SupplierRisk();
        $riskId = (int) $risk->add([
            'title' => 'Risque fournisseur existant 1445', 'suppliers_id' => $this->supplierId, 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $riskId);
        $risk->getFromDB($riskId);
        $before = $risk->fields;
        $token = $this->createLink();
        $this->send($token);
        $this->send($token);
        [$first, $second] = array_map('intval', array_column(SupplierReport::queue($this->supplierId), 'id'));

        $this->assertSame(
            Rules::ERROR_RISK_REQUIRED,
            SupplierReport::decide($first, Rules::STATUS_MERGED, '', 0)['error']
        );
        $this->assertNull(SupplierReport::decide($first, Rules::STATUS_MERGED, '', $riskId)['error']);
        $risk->getFromDB($riskId);
        $this->assertSame($before, $risk->fields);

        $this->assertSame(
            Rules::ERROR_REASON_REQUIRED,
            SupplierReport::decide($second, Rules::STATUS_REJECTED, ' ')['error']
        );
        $risksBefore = countElementsInTable(SupplierRisk::getTable());
        $this->assertNull(SupplierReport::decide($second, Rules::STATUS_REJECTED, 'Doublon fictif')['error']);
        $this->assertSame($risksBefore, countElementsInTable(SupplierRisk::getTable()));
    }

    public function testMergeRefusesARiskOfAnotherSupplier(): void
    {
        $other = (int) (new Supplier())->add(['name' => 'Autre fournisseur fictif 1445', 'entities_id' => 0]);
        $riskId = (int) (new SupplierRisk())->add([
            'title' => 'Risque autre fournisseur 1445', 'suppliers_id' => $other, 'entities_id' => 0,
        ]);
        $token = $this->createLink();
        $this->send($token);
        $reportId = (int) SupplierReport::queue($this->supplierId)[0]['id'];
        $this->assertSame('denied', SupplierReport::decide($reportId, Rules::STATUS_MERGED, '', $riskId)['error']);
    }
}
