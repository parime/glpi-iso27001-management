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

use ITILFollowup;
use ITILSolution;
use PluginGrcmanagerSecurityIncident as Incident;
use Ticket;
use Webhook;

/**
 * Issue #1939 : webhook natif de GLPI actif sur les suivis et les solutions. Webhook::getApiPath() ne
 * connaît que les tickets, changements et problèmes : sur un incident, Webhook::raise() affiche une
 * erreur et n'envoie rien. La limite est documentée (tutoriel 0581, aide de la page des incidents) ;
 * ces tests vérifient ce que la documentation promet.
 */
final class SecurityIncidentWebhookTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        parent::tearDown();
    }

    public function testFollowupAndSolutionAreSavedOnIncidentDespiteTheWebhookError(): void
    {
        $webhooks = [$this->addWebhook(ITILFollowup::class), $this->addWebhook(ITILSolution::class)];
        $incidentId = $this->addParent(Incident::class, 0);

        $followupId = $this->addChild(ITILFollowup::class, Incident::class, $incidentId);
        $solutionId = $this->addChild(ITILSolution::class, Incident::class, $incidentId);

        $this->assertTrue((new ITILFollowup())->getFromDB($followupId));
        $this->assertTrue((new ITILSolution())->getFromDB($solutionId));

        if ($this->errors() === []) {
            $this->markTestIncomplete(
                'GLPI ne signale plus d\'erreur : retirer la limite du tutoriel 0581 et de l\'aide (#1939).'
            );
        }
        $this->assertCount(2, $this->errors(), 'Une erreur pour le suivi, une pour la solution.');
        $this->assertSame(0, countElementsInTable('glpi_queuedwebhooks', ['webhooks_id' => $webhooks]));
    }

    public function testTicketWebhookIsStillQueued(): void
    {
        $webhookId = $this->addWebhook(ITILFollowup::class);
        $this->addChild(ITILFollowup::class, Incident::class, $this->addParent(Incident::class, 0));
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        $followupId = $this->addChild(ITILFollowup::class, Ticket::class, $this->addParent(Ticket::class, 0));

        $this->assertSame([], $this->errors());
        $this->assertSame(1, countElementsInTable('glpi_queuedwebhooks', [
            'webhooks_id' => $webhookId,
            'items_id'    => $followupId,
        ]));
    }

    /** Contournement documenté : incident dans une entité que le webhook ne couvre pas. */
    public function testNoErrorWhenTheWebhookDoesNotCoverTheEntityOfTheIncident(): void
    {
        $this->addWebhook(ITILFollowup::class);
        $entityId = $this->createTestEntity(0, 'PHPUnit entité sans webhook');
        $incidentId = $this->addParent(Incident::class, $entityId);

        $followupId = $this->addChild(ITILFollowup::class, Incident::class, $incidentId);

        $this->assertTrue((new ITILFollowup())->getFromDB($followupId));
        $this->assertSame([], $this->errors());
    }

    /** Webhook de l'entité racine, sans ses sous-entités, vers une adresse locale qui ne répond pas. */
    private function addWebhook(string $itemtype): int
    {
        $id = (int) (new Webhook())->add([
            'name'         => 'PHPUnit webhook',
            'entities_id'  => 0,
            'is_recursive' => 0,
            'itemtype'     => $itemtype,
            'event'        => 'new',
            'url'          => 'http://127.0.0.1:9/phpunit',
            'http_method'  => 'post',
            'is_active'    => 1,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @param class-string<\CommonITILObject> $itemtype */
    private function addParent(string $itemtype, int $entityId): int
    {
        $id = (int) (new $itemtype())->add([
            'name'        => 'PHPUnit webhook',
            'content'     => 'PHPUnit webhook',
            'entities_id' => $entityId,
        ]);
        $this->assertGreaterThan(0, $id);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        return $id;
    }

    /**
     * @param class-string<\CommonDBChild> $itemtype
     * @param class-string<\CommonITILObject> $parentType
     */
    private function addChild(string $itemtype, string $parentType, int $parentId): int
    {
        $id = (int) (new $itemtype())->add([
            'itemtype' => $parentType,
            'items_id' => $parentId,
            'content'  => 'PHPUnit webhook',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @return list<string> */
    private function errors(): array
    {
        return array_values($_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
    }
}
