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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Install\SupplierReportTables as Tables;
use GlpiPlugin\Grcmanager\Services\Risk\SupplierReportRules as Rules;
use GlpiPlugin\Grcmanager\SupplierEvaluationLink;
use GlpiPlugin\Grcmanager\SupplierReport;
use Supplier;

/**
 * Issue #1513 (couverture) : signalement par les fournisseurs (#1445), seconde partie. Page
 * publique limitée par adresse et par jetons faux, consultation comptée et tracée, page qui ne
 * nomme ni le fournisseur ni l'entité, liens et révocation limités aux entités de la session,
 * onglet absent tant que la fonction est désactivée, lien montré une seule fois, file de tri qui
 * ne montre que le périmètre. Aucune assertion sur un libellé traduit.
 */
final class SupplierReportPortalTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    private int $supplierId = 0;

    private string $ip = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        SupplierReport::setEnabled(true);
        $this->supplierId = (int) (new Supplier())->add(['name' => 'PHPU-1513 reporting supplier', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $this->supplierId);
        $this->ip = '192.0.2.' . random_int(1, 254) . '-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    private function link(int $suppliersId = 0, int $uses = 5): string
    {
        $token = SupplierReport::createLink($suppliersId > 0 ? $suppliersId : $this->supplierId, 30, $uses);
        $this->assertIsString($token);

        return $token;
    }

    public function testThePublicPageIsLimitedPerAddressAndPerForgedToken(): void
    {
        // Adresse au-delà de sa limite : 429, même avec un vrai jeton.
        $token = $this->link();
        for ($i = 0; $i < SupplierReport::LIMIT_IP; $i++) {
            SupplierEvaluationLink::hit('report-ip|' . $this->ip, SupplierReport::LIMIT_IP);
        }
        $this->assertSame(429, SupplierReport::portalResponse('GET', $token, [], $this->ip)['status']);

        // Jetons faux : 404 tracé, puis 429 au-delà de la limite.
        $other = $this->ip . '-bad';
        $denied = countElementsInTable(AuditLog::getTable(), [
            'itemtype' => SupplierReport::class, 'action' => 'access_denied',
        ]);
        $forged = str_repeat('ab', 32);
        $this->assertSame(404, SupplierReport::portalResponse('GET', $forged, [], $other)['status']);
        $this->assertSame($denied + 1, countElementsInTable(AuditLog::getTable(), [
            'itemtype' => SupplierReport::class, 'action' => 'access_denied',
        ]));
        for ($i = 1; $i < SupplierReport::LIMIT_BAD_TOKEN; $i++) {
            SupplierReport::portalResponse('GET', $forged, [], $other);
        }
        $this->assertSame(429, SupplierReport::portalResponse('GET', $forged, [], $other)['status']);
    }

    public function testAVisitIsCountedAndThePageNamesNeitherSupplierNorEntity(): void
    {
        $token = $this->link();
        $response = SupplierReport::portalResponse('GET', $token, [], $this->ip);
        $this->assertSame(200, $response['status']);
        $link = SupplierReport::findByToken($token);
        $this->assertSame(1, (int) $link['access_count']);
        $this->assertNotEmpty($link['date_last_access']);
        $this->assertSame(1, countElementsInTable(AuditLog::getTable(), [
            'itemtype' => SupplierReport::class, 'items_id' => (int) $link['id'], 'action' => 'view',
        ]));
        $encoded = (string) json_encode($response['data']);
        $this->assertStringNotContainsString('PHPU-1513 reporting supplier', $encoded);
        $this->assertStringNotContainsString('glpi_entities', $encoded);
        $this->assertSame($token, $response['data']['token'] ?? null);

        // Un fournisseur supprimé ferme ses liens.
        (new Supplier())->delete(['id' => $this->supplierId]);
        $this->assertSame(410, SupplierReport::portalResponse('GET', $token, [], $this->ip)['status']);
    }

    public function testEveryRefusalHasItsOwnMessage(): void
    {
        $codes = [
            Rules::ERROR_KIND, Rules::ERROR_NAME_REQUIRED, Rules::ERROR_NAME_TOO_LONG,
            Rules::ERROR_DESCRIPTION_REQUIRED, Rules::ERROR_DESCRIPTION_TOO_LONG, Rules::ERROR_CONTACT_TOO_LONG,
            Rules::ERROR_UNKNOWN_DECISION, Rules::ERROR_ALREADY_DECIDED, Rules::ERROR_REASON_REQUIRED,
            Rules::ERROR_REASON_TOO_LONG, Rules::ERROR_RISK_REQUIRED, 'other',
        ];
        $messages = array_map([SupplierReport::class, 'errorMessage'], $codes);
        $this->assertCount(count($codes), array_unique($messages));

        // Envoi invalide : 422 avec les messages, saisie gardée, rien d'enregistré.
        $token = $this->link();
        $before = countElementsInTable(Tables::REPORTS);
        $response = SupplierReport::portalResponse('POST', $token, [
            'kind' => 'nothing', 'name' => '', 'description' => 'PHPU-1513 kept text',
        ], $this->ip);
        $this->assertSame(422, $response['status']);
        $this->assertGreaterThanOrEqual(2, count($response['data']['errors']));
        $this->assertSame($before, countElementsInTable(Tables::REPORTS));
        $this->assertStringContainsString('PHPU-1513 kept text', (string) json_encode($response['data']));
    }

    public function testLinksAndRevocationStayInTheEntitiesOfTheSession(): void
    {
        global $DB;

        $other = $this->createTestEntity(0, 'PHPU-1513 report other');
        $token = $this->link();
        $linkId = (int) SupplierReport::findByToken($token)['id'];
        $DB->update(Tables::LINKS, ['entities_id' => $other], ['id' => $linkId]);
        $this->assertContains($linkId, array_column(SupplierReport::links($this->supplierId), 'id'));

        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$other]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
        $this->assertNotContains($linkId, array_column(SupplierReport::links($this->supplierId), 'id'));
        $this->assertNull(SupplierReport::link($linkId));
        $this->assertFalse(SupplierReport::revokeLink($linkId), 'lien d\'une autre entité');
        $this->assertSame(0, (int) $DB->request(['FROM' => Tables::LINKS, 'WHERE' => ['id' => $linkId]])
            ->current()['is_revoked']);

        // Lien du périmètre : révoqué une fois, tracé.
        $mine = (int) SupplierReport::findByToken($this->link())['id'];
        $this->assertTrue(SupplierReport::revokeLink($mine));
        $this->assertFalse(SupplierReport::revokeLink($mine), 'déjà révoqué');
        $this->assertSame(1, countElementsInTable(AuditLog::getTable(), [
            'itemtype' => SupplierReport::class, 'items_id' => $mine, 'action' => 'update',
        ]));
    }

    public function testTheSupplierTabAppearsOnlyWhenEnabledAndShowsTheLinkOnce(): void
    {
        $supplier = new Supplier();
        $supplier->getFromDB($this->supplierId);
        $tab = new SupplierReport();

        SupplierReport::setEnabled(false);
        $this->assertSame('', $tab->getTabNameForItem($supplier));
        $this->assertFalse(SupplierReport::displayTabContentForItem($supplier));
        $this->assertNull(SupplierReport::createLink($this->supplierId, 30, 5), 'désactivé : aucun lien');

        SupplierReport::setEnabled(true);
        $this->assertNotSame('', $tab->getTabNameForItem($supplier));
        $this->assertSame('', $tab->getTabNameForItem(new Supplier()));
        $token = $this->link();
        ob_start();
        $this->assertTrue(SupplierReport::displayTabContentForItem($supplier));
        $first = (string) ob_get_clean();
        $this->assertStringContainsString('supplierreport.public.php?t=' . $token, $first);
        ob_start();
        SupplierReport::displayTabContentForItem($supplier);
        $this->assertStringNotContainsString($token, (string) ob_get_clean(), 'lien montré une seule fois');

        // Sans droit de lecture : ni onglet ni contenu.
        $_SESSION['glpiactiveprofile'][SupplierReport::RIGHTNAME] = 0;
        $this->assertSame('', $tab->getTabNameForItem($supplier));
        $this->assertFalse(SupplierReport::displayTabContentForItem($supplier));
    }

    public function testTheTriageQueueShowsReportsWithTheirResult(): void
    {
        $token = $this->link();
        $this->assertSame(200, SupplierReport::portalResponse('POST', $token, [
            'kind' => Rules::KIND_RISK, 'name' => 'PHPU-1513-queued-risk-item', 'description' => 'PHPU-1513 details',
            'severity' => 'high', 'contact' => 'PHPU-1513 contact',
        ], $this->ip)['status']);
        $this->assertSame(200, SupplierReport::portalResponse('POST', $token, [
            'kind' => Rules::KIND_INCIDENT, 'name' => 'PHPU-1513 rejected one', 'description' => 'PHPU-1513 noise',
            'severity' => 'low',
        ], $this->ip)['status']);
        $queue = array_column(SupplierReport::queue($this->supplierId), 'id', 'name');
        $decision = SupplierReport::decide($queue['PHPU-1513-queued-risk-item'], Rules::STATUS_RISK_CREATED, '');
        $this->assertNull($decision['error']);
        $this->assertNull(
            SupplierReport::decide($queue['PHPU-1513 rejected one'], Rules::STATUS_REJECTED, 'PHPU-1513 why')['error']
        );

        foreach (Rules::KINDS as $kind) {
            $this->assertArrayHasKey($kind, SupplierReport::kindStyles());
        }
        foreach (
            [
            Rules::STATUS_NEW, Rules::STATUS_RISK_CREATED, Rules::STATUS_INCIDENT_CREATED, Rules::STATUS_MERGED,
            Rules::STATUS_REJECTED,
            ] as $status
        ) {
            $this->assertArrayHasKey($status, SupplierReport::statusStyles());
        }

        ob_start();
        SupplierReport::showQueue('all', $this->supplierId);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-queued-risk-item', $html);
        $this->assertStringContainsString('PHPU-1513 why', $html, 'motif du rejet affiché');
        $this->assertStringContainsString('supplierrisk.form.php?id=' . $decision['items_id'], $html);

        ob_start();
        SupplierReport::showQueue(Rules::STATUS_REJECTED, $this->supplierId);
        $rejected = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513 rejected one', $rejected);
        $this->assertStringNotContainsString('PHPU-1513-queued-risk-item', $rejected);
    }
}
