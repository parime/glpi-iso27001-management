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

use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use Software;
use Ticket;

/**
 * Issue #621 : registre des systèmes d'IA sur des systèmes fictifs. Indépendant de la langue :
 * seuls les codes, les numéros d'articles et les valeurs enregistrées sont comparés.
 */
final class AiSystemTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private array $savedFrameworks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_values(array_unique(
            array_merge($this->savedFrameworks, [FrameworkSelection::AI_ACT])
        )));
    }

    protected function tearDown(): void
    {
        FrameworkConfig::save($this->savedFrameworks);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function system(array $fields): int
    {
        return (int) (new AiSystem())->add($fields + ['entities_id' => 0]);
    }

    public function testRefusesInvalidSystems(): void
    {
        $this->assertSame(0, $this->system(['name' => ' ']));
        // Une pratique interdite n'est jamais approuvée.
        $this->assertSame(0, $this->system([
            'name' => 'PHPUNIT-AI-0', 'risk_category' => 'prohibited', 'status' => 'approved',
        ]));
        $this->assertSame(0, $this->system(['name' => 'PHPUNIT-AI-0', 'suppliers_id' => 99999999]));

        $id = $this->system(['name' => 'PHPUNIT-AI-0', 'risk_category' => 'prohibited', 'status' => 'refused']);
        $this->assertGreaterThan(0, $id);
        $this->assertFalse((new AiSystem())->update(['id' => $id, 'status' => 'approved']));
    }

    public function testSanitizesAndShowsObligationsOfTheRole(): void
    {
        $id = $this->system([
            'name' => 'PHPUNIT-AI-1', 'org_role' => 'unknown', 'risk_category' => 'bogus',
            'status' => 'approved', 'max_data_level' => 'secret', 'review_tickets_id' => 42,
        ]);
        $this->assertGreaterThan(0, $id);
        $system = new AiSystem();
        $this->assertTrue($system->getFromDB($id));
        $this->assertSame('deployer', $system->fields['org_role']);
        $this->assertSame('', $system->fields['risk_category']);
        $this->assertSame('', $system->fields['max_data_level']);
        $this->assertSame(0, (int) $system->fields['review_tickets_id']);

        $minimal = AiSystem::obligations('deployer', 'minimal');
        $this->assertSame(['4', '5', '6', '50'], array_column($minimal['articles'], 'number'));
        $high = array_column(AiSystem::obligations('provider', 'high')['articles'], 'number');
        $this->assertContains('9', $high);
        $this->assertNotContains('26', $high);
        $this->assertTrue(AiSystem::obligations('distributor', 'high')['role_not_detailed']);
        $this->assertStringContainsString('eur-lex.europa.eu', AiSystem::eurLexUrl());
    }

    public function testSoftwareTabAndDashboardCards(): void
    {
        $softwareId = (int) (new Software())->add(['name' => 'PHPUNIT-AI-SOFTWARE', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $softwareId);
        $id = $this->system([
            'name' => 'PHPUNIT-AI-2', 'risk_category' => 'high', 'status' => 'evaluation',
            'softwares_id' => $softwareId,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertSame([$id], array_map(
            static fn(array $row): int => (int) $row['id'],
            AiSystem::systems(['softwares_id' => $softwareId])
        ));
        $software = new Software();
        $this->assertTrue($software->getFromDB($softwareId));
        $this->assertNotSame('', (new AiSystem())->getTabNameForItem($software));

        $this->assertGreaterThanOrEqual(1, AiSystem::notApprovedCard()['number']);
        $numbers = array_column(AiSystem::byCategoryCard()['data'], 'number');
        $this->assertGreaterThanOrEqual(1, array_sum($numbers));
    }

    public function testReviewTicketOpenedOnceWhenDue(): void
    {
        $id = $this->system([
            'name' => 'PHPUNIT-AI-3', 'risk_category' => 'minimal', 'status' => 'approved',
            'review_months' => 12, 'last_review_date' => '2020-01-01', 'users_id_owner' => 2,
        ]);
        $this->assertGreaterThan(0, $id);

        AiSystem::openReviewTickets(date('Y-m-d'));
        $system = new AiSystem();
        $this->assertTrue($system->getFromDB($id));
        $ticketId = (int) $system->fields['review_tickets_id'];
        $this->assertGreaterThan(0, $ticketId);
        $this->assertTrue((new Ticket())->getFromDB($ticketId));

        // Le ticket encore ouvert n'est pas dupliqué.
        AiSystem::openReviewTickets(date('Y-m-d'));
        $this->assertTrue($system->getFromDB($id));
        $this->assertSame($ticketId, (int) $system->fields['review_tickets_id']);
    }
}
