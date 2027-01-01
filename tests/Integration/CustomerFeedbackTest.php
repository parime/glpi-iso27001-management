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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\CustomerFeedback;
use GlpiPlugin\Grcmanager\Feature\CustomerFeedbackFeature;
use GlpiPlugin\Grcmanager\Install\CustomerFeedbackTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Quality\CustomerFeedbackRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Ticket;
use TicketSatisfaction;

/**
 * Issue #1507 (lot 6) : satisfaction des clients (ISO 9001, 9.1.2). Droit de la rubrique « Qualité »,
 * accès à ISO 9001 et norme active exigés ensemble ; règles à l'enregistrement ; non-conformité créée
 * une seule fois ; entités ; indicateurs du registre ; enquêtes de satisfaction des tickets de GLPI
 * (droit « Statistiques », entités, tickets supprimés écartés) et enquête préremplie ; ticket purgé.
 * Données fictives ; aucun libellé comparé.
 */
final class CustomerFeedbackTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        ActiveStandards::reset();
        // Pages des rubriques en cache : calculées ici avec ISO 9001 active, vidées à la fin.
        Sections::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        $this->grant([]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
        Sections::reset();
    }

    /** @param array<string, int> $override */
    private function grant(array $override): void
    {
        $_SESSION['glpiactiveprofile'] = $override + [
            SectionRights::QUALITY       => ALLSTANDARDRIGHT,
            StandardRights::ISO9001      => READ,
            StandardRights::ISO27001     => READ,
            SectionRights::IMPROVEMENT   => ALLSTANDARDRIGHT,
            CustomerFeedback::STATS_RIGHT => READ,
            Ticket::$rightname           => ALLSTANDARDRIGHT | Ticket::READALL,
        ] + $_SESSION['glpiactiveprofile'];
    }

    /** Session limitée à l'entité $entityId. */
    private function onlyEntity(int $entityId): void
    {
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiactive_entity'] = $entityId;
    }

    /** @param array<string, mixed> $input */
    private function newFeedback(array $input = []): CustomerFeedback
    {
        $item = new CustomerFeedback();
        $id = (int) $item->add($input + ['name' => 'Retour fictif 1507 l6', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    /** Ticket fictif et, si $scaled n'est pas faux, son enquête de satisfaction. */
    private function ticketWithSurvey(int $entityId, string $begin, float|null|false $scaled, int $deleted = 0): int
    {
        global $DB;

        $DB->insert(Ticket::getTable(), [
            'name'        => 'Ticket fictif 1507 l6',
            'content'     => 'Contenu fictif',
            'entities_id' => $entityId,
            'date'        => $begin,
            'is_deleted'  => $deleted,
        ]);
        $ticketId = (int) $DB->insertId();
        if ($scaled !== false) {
            $DB->insert(TicketSatisfaction::getTable(), [
                'tickets_id'               => $ticketId,
                'type'                     => 1,
                'date_begin'               => $begin,
                'date_answered'            => $scaled === null ? null : $begin,
                'satisfaction'             => $scaled === null ? null : (int) round($scaled),
                'satisfaction_scaled_to_5' => $scaled,
            ]);
        }

        return $ticketId;
    }

    public function testQualityRightStandardAccessAndActiveStandardAreAllRequired(): void
    {
        $this->newFeedback();
        $this->assertTrue(CustomerFeedback::canView());
        $this->assertTrue(CustomerFeedback::canViewTicketSurveys());
        $this->assertArrayHasKey(
            'grcmanager_customer_feedback_to_analyse',
            CustomerFeedbackFeature::dashboardCards()
        );
        $this->assertGreaterThanOrEqual(1, CustomerFeedback::toAnalyseCard()['number']);
        $this->assertNotSame('', CustomerFeedback::toAnalyseCard()['url']);
        ActiveStandards::checkFor(CustomerFeedback::class);
        $menu = CalibrationPlan::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertArrayHasKey(CustomerFeedback::class, $menu['options']);
        $this->assertArrayHasKey(CustomerFeedback::class, CustomerFeedbackFeature::menuPages()[CalibrationPlan::class]);
        $this->assertArrayHasKey('customerfeedback', CustomerFeedbackFeature::pageHelp());

        // Sans le droit « Statistiques » de GLPI : le registre reste, pas les enquêtes des tickets.
        $this->grant([CustomerFeedback::STATS_RIGHT => 0]);
        $this->assertTrue(CustomerFeedback::canView());
        $this->assertFalse(CustomerFeedback::canViewTicketSurveys());
        $this->assertFalse(CustomerFeedback::ticketIndicators(12)['available']);
        $this->assertSame([], CustomerFeedback::presetFromTickets(12));

        // Sans le droit de la rubrique.
        $this->grant([SectionRights::QUALITY => 0]);
        $this->assertFalse(CustomerFeedback::canView());
        $this->assertFalse(CustomerFeedback::canViewTicketSurveys());
        $this->assertSame([], CustomerFeedbackFeature::dashboardCards());
        $this->assertSame(0, CustomerFeedback::toAnalyseCard()['number']);
        $this->assertSame('', CustomerFeedback::toAnalyseCard()['url']);
        $this->assertSame(0, CustomerFeedback::registerIndicators(12)['to_analyse']);

        // Sans l'accès à ISO 9001.
        $this->grant([StandardRights::ISO9001 => 0]);
        $this->assertFalse(CustomerFeedback::canView());
        $this->assertFalse(CustomerFeedback::canCreate());
        $this->assertEmpty(CustomerFeedback::getMenuContent());
        try {
            ActiveStandards::checkFor(CustomerFeedback::class);
            $this->fail('Sans accès à la norme, la page doit être refusée.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertNotEmpty($exception->getMessageToDisplay());
        }

        // Norme ISO 9001 inactive : rien n'apparaît, même avec tous les droits.
        $this->grant([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(CustomerFeedback::canView());
        $this->assertSame([], CustomerFeedbackFeature::dashboardCards());
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(CustomerFeedback::class);
    }

    public function testRulesAreEnforcedOnSave(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $item = new CustomerFeedback();
        $this->assertFalse($item->add(['name' => '  ', 'entities_id' => 0]), 'Objet obligatoire.');
        $this->assertFalse($item->add(['name' => 'Futur', 'feedback_date' => '2026-04-01']));
        $this->assertFalse($item->add(['name' => 'Note', 'score' => '7']), 'Note sur 5.');
        $this->assertFalse($item->add(['name' => 'Trop', 'surveys_sent' => 10, 'respondents' => 12]));
        $this->assertFalse($item->add(['name' => 'Analyse', 'status' => Rules::STATUS_ANALYSED]));

        $feedback = $this->newFeedback([
            'feedback_type' => 'rumour', 'status' => 'bogus', 'feedback_date' => '', 'score' => '4,5',
            'customer' => '  Client fictif  ', 'origin' => 'import', 'respondents' => '-3',
        ]);
        $this->assertSame(Rules::TYPE_COMPLAINT, $feedback->fields['feedback_type']);
        $this->assertSame(Rules::STATUS_NEW, $feedback->fields['status']);
        $this->assertSame(Rules::ORIGIN_MANUAL, $feedback->fields['origin']);
        $this->assertSame('2026-03-10', $feedback->fields['feedback_date']);
        $this->assertSame('Client fictif', $feedback->fields['customer']);
        $this->assertEqualsWithDelta(4.5, (float) $feedback->fields['score'], 0.001);
        $this->assertSame(0, (int) $feedback->fields['respondents']);
        $this->assertSame((int) $_SESSION['glpiID'], (int) $feedback->fields['users_id']);
        $id = (int) $feedback->getID();

        // Réclamation close sans analyse ni réponse au client : refusée ; réponse avant le retour : refusée.
        $this->assertFalse($feedback->update(['id' => $id, 'status' => Rules::STATUS_CLOSED]));
        $this->assertFalse($feedback->update([
            'id' => $id, 'feedback_date' => '2026-03-05', 'response_date' => '2026-03-01',
        ]));
        $this->assertTrue($feedback->update(['id' => $id, 'status' => Rules::STATUS_ANALYSED, 'analysis' => 'Cause']));
        $this->assertFalse($feedback->update(['id' => $id, 'status' => Rules::STATUS_CLOSED]));
        $this->assertTrue($feedback->update([
            'id' => $id, 'status' => Rules::STATUS_CLOSED, 'response_date' => '2026-03-10',
        ]));
        $this->assertSame(Rules::STATUS_CLOSED, $feedback->fields['status']);
        // Réouverture : analysé, pas directement à analyser.
        $this->assertFalse($feedback->update(['id' => $id, 'status' => Rules::STATUS_NEW]));
        $this->assertTrue($feedback->update(['id' => $id, 'status' => Rules::STATUS_ANALYSED]));
        // Note effacée : aucune note.
        $this->assertTrue($feedback->update(['id' => $id, 'score' => '']));
        $this->assertNull($feedback->fields['score']);

        // Saisi par et origine ne changent pas.
        $this->assertTrue($feedback->update(['id' => $id, 'users_id' => 999, 'origin' => Rules::ORIGIN_TICKETS]));
        $this->assertSame((int) $_SESSION['glpiID'], (int) $feedback->fields['users_id']);
        $this->assertSame(Rules::ORIGIN_MANUAL, $feedback->fields['origin']);
        $this->assertNotEmpty($_SESSION['MESSAGE_AFTER_REDIRECT'] ?? []);
    }

    public function testANonconformityIsCreatedOnceAndLinksAreChecked(): void
    {
        $feedback = $this->newFeedback(['description' => 'Livraison en retard fictive', 'customer' => 'Client X']);
        $this->assertTrue($feedback->canCreateNonconformity());
        $ncId = $feedback->createNonconformity();
        $this->assertGreaterThan(0, $ncId);
        $this->assertSame($ncId, (int) $feedback->fields['nonconformities_id']);
        $this->assertSame([StandardRules::ISO9001], ItemStandard::of(Nonconformity::class, $ncId));
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame(CustomerFeedback::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertStringContainsString('Livraison en retard fictive', (string) $nc->fields['description']);
        $this->assertFalse($feedback->canCreateNonconformity());
        $this->assertSame(0, $feedback->createNonconformity(), 'Une seule non-conformité.');

        // Non-conformité non lisible (autre norme seulement) : refusée.
        $other = new Nonconformity();
        $otherId = (int) $other->add(['title' => 'NC 27001 seulement l6', 'entities_id' => 0]);
        ItemStandard::set(Nonconformity::class, $otherId, [StandardRules::ISO27001]);
        $second = $this->newFeedback();
        $this->grant([StandardRights::ISO27001 => 0]);
        $this->assertFalse($second->update(['id' => (int) $second->getID(), 'nonconformities_id' => $otherId]));
        $this->grant([]);

        // Ticket lié lisible, puis oublié quand il est supprimé définitivement.
        $ticketId = $this->ticketWithSurvey(0, date('Y-m-d H:i:s'), false);
        $this->assertTrue($second->update(['id' => (int) $second->getID(), 'tickets_id' => $ticketId]));
        $linked = CustomerFeedback::linkedTicket($ticketId);
        $this->assertNotNull($linked);
        $this->assertStringContainsString((string) $ticketId, $linked['url']);
        $this->grant([Ticket::$rightname => 0]);
        $this->assertNull(CustomerFeedback::linkedTicket($ticketId));
        $this->assertFalse($second->update(['id' => (int) $second->getID(), 'tickets_id' => $ticketId + 1000000]));
        $this->grant([]);
        $ticket = new Ticket();
        $this->assertTrue($ticket->getFromDB($ticketId));
        CustomerFeedback::forgetTicket($ticket);
        $this->assertTrue($second->getFromDB((int) $second->getID()));
        $this->assertSame(0, (int) $second->fields['tickets_id']);
        CustomerFeedback::forgetTicket(new Nonconformity());

        // Fiche (gabarit compilé), avec la non-conformité liée.
        ob_start();
        $feedback->showForm((int) $feedback->getID());
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('nonconformities_id', $html);
        $this->assertStringContainsString('Livraison en retard fictive', $html);

        // Sans le droit de créer une non-conformité, rien n'est créé.
        $this->grant([SectionRights::IMPROVEMENT => READ]);
        $this->assertFalse($second->canCreateNonconformity());
        $this->assertSame(0, $second->createNonconformity());
    }

    public function testRegisterIndicatorsAreLimitedToTheEntitiesAndThePeriod(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $entityA = $this->createTestEntity(0, 'PHPUnit 1507 l6 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1507 l6 B ' . bin2hex(random_bytes(3)));
        $this->newFeedback([
            'entities_id' => $entityA, 'feedback_type' => Rules::TYPE_SURVEY, 'score' => 4, 'respondents' => 30,
            'feedback_date' => '2026-02-01',
        ]);
        $this->newFeedback([
            'entities_id' => $entityA, 'feedback_type' => Rules::TYPE_SURVEY, 'score' => 2, 'respondents' => 10,
            'feedback_date' => '2026-01-15',
        ]);
        // Hors de la période de 3 mois, mais dans celle de 12 mois.
        $this->newFeedback([
            'entities_id' => $entityA, 'feedback_type' => Rules::TYPE_SURVEY, 'score' => 1, 'respondents' => 10,
            'feedback_date' => '2025-06-01',
        ]);
        $this->newFeedback(['entities_id' => $entityA, 'feedback_type' => Rules::TYPE_COMPLAINT]);
        $this->newFeedback(['entities_id' => $entityA, 'feedback_type' => Rules::TYPE_COMPLIMENT]);
        $this->newFeedback(['entities_id' => $entityB, 'feedback_type' => Rules::TYPE_COMPLAINT]);

        $this->onlyEntity($entityA);
        $three = CustomerFeedback::registerIndicators(3);
        $this->assertSame(2, $three['types'][Rules::TYPE_SURVEY]);
        $this->assertSame(1, $three['types'][Rules::TYPE_COMPLAINT]);
        $this->assertSame(1, $three['types'][Rules::TYPE_COMPLIMENT]);
        $this->assertSame(0, $three['types'][Rules::TYPE_SUGGESTION]);
        $this->assertEqualsWithDelta(3.5, (float) $three['average'], 0.001);
        $this->assertSame(5, $three['to_analyse']);
        $this->assertSame(1, $three['open_complaints']);
        $twelve = CustomerFeedback::registerIndicators(12);
        $this->assertSame(3, $twelve['types'][Rules::TYPE_SURVEY]);
        $this->assertEqualsWithDelta(3.0, (float) $twelve['average'], 0.001);

        // Encadré compilé ; liens filtrés.
        ob_start();
        CustomerFeedback::showOverview('3');
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-customer-feedback', $html);
        $this->assertStringContainsString('criteria', CustomerFeedback::listUrl([
            ['field' => CustomerFeedback::SEARCH_TYPE, 'value' => Rules::TYPE_SURVEY],
        ]));
        $this->assertStringNotContainsString('criteria', CustomerFeedback::listUrl());
    }

    /** Le nombre d'une carte ne compte que la période choisie : sa liste aussi. */
    public function testEachCardOpensTheListOfItsPeriod(): void
    {
        ob_start();
        CustomerFeedback::showOverview(3);
        $html = html_entity_decode((string) ob_get_clean());
        $before = date('Y-m-d', (int) strtotime(Rules::periodStart(CalibrationPlan::today(), 3) . ' -1 day'));
        $this->assertSame(
            count(Rules::TYPES),
            substr_count(
                $html,
                http_build_query(['criteria' => [1 => ['searchtype' => 'morethan', 'value' => $before]]])
            )
        );
    }

    public function testTicketSurveysAreReadFromGlpi(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $entityA = $this->createTestEntity(0, 'PHPUnit 1507 l6 T ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1507 l6 U ' . bin2hex(random_bytes(3)));
        $this->ticketWithSurvey($entityA, '2026-03-01 10:00:00', 5.0);
        $this->ticketWithSurvey($entityA, '2026-02-01 10:00:00', 4.0);
        $this->ticketWithSurvey($entityA, '2026-01-20 10:00:00', 1.0);
        $this->ticketWithSurvey($entityA, '2026-03-02 10:00:00', null);
        // Écartés : ticket supprimé, enquête trop ancienne, autre entité, ticket sans enquête.
        $this->ticketWithSurvey($entityA, '2026-03-03 10:00:00', 1.0, 1);
        $this->ticketWithSurvey($entityA, '2024-01-01 10:00:00', 1.0);
        $this->ticketWithSurvey($entityB, '2026-03-01 10:00:00', 1.0);
        $this->ticketWithSurvey($entityA, '2026-03-01 10:00:00', false);

        $this->onlyEntity($entityA);
        $indicators = CustomerFeedback::ticketIndicators(12);
        $this->assertTrue($indicators['available']);
        $this->assertSame('2025-03-11', $indicators['start']);
        $this->assertSame(4, $indicators['sent']);
        $this->assertSame(3, $indicators['answered']);
        $this->assertSame(75, $indicators['rate']);
        $this->assertEqualsWithDelta(3.33, (float) $indicators['average'], 0.001);
        $this->assertSame(2, $indicators['satisfied']);
        $this->assertSame(1, $indicators['dissatisfied']);
        $this->assertSame(67, $indicators['satisfied_rate']);

        // Enquête préremplie : rien n'est enregistré avant l'ajout par l'utilisateur.
        $before = countElementsInTable(CustomerFeedbackTables::TABLE);
        $preset = CustomerFeedback::presetFromTickets(12);
        $this->assertSame(Rules::TYPE_SURVEY, $preset['feedback_type']);
        $this->assertSame(Rules::ORIGIN_TICKETS, $preset['origin']);
        $this->assertSame(4, $preset['surveys_sent']);
        $this->assertSame(3, $preset['respondents']);
        $this->assertSame('2025-03-11', $preset['period_start']);
        $this->assertSame($before, countElementsInTable(CustomerFeedbackTables::TABLE));
        $this->assertStringContainsString('from_tickets=12', CustomerFeedback::fromTicketsUrl(5));
        ob_start();
        (new CustomerFeedback())->showForm(-1, ['from_tickets' => 12]);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('name="origin" value="tickets"', $html);

        $saved = $this->newFeedback($preset + ['entities_id' => $entityA]);
        $this->assertSame(Rules::ORIGIN_TICKETS, $saved->fields['origin']);
        $this->assertEqualsWithDelta(3.33, (float) $saved->fields['score'], 0.001);

        // Encadré compilé avec les enquêtes des tickets et le bouton d'enregistrement.
        ob_start();
        CustomerFeedback::showOverview(12);
        $this->assertStringContainsString('from_tickets=12', (string) ob_get_clean());

        // Période sans enquête : rien à préremplir.
        $this->onlyEntity($entityB);
        $this->assertSame(1, CustomerFeedback::ticketIndicators(3)['sent']);
        $this->onlyEntity($this->createTestEntity(0, 'PHPUnit 1507 l6 V ' . bin2hex(random_bytes(3))));
        $this->assertSame(0, CustomerFeedback::ticketIndicators(12)['sent']);
        $this->assertSame([], CustomerFeedback::presetFromTickets(12));
    }

    public function testSearchOptionsAndDisplayValues(): void
    {
        $ids = array_column((new CustomerFeedback())->rawSearchOptions(), 'id');
        foreach ([1, 2, CustomerFeedback::SEARCH_STATUS, CustomerFeedback::SEARCH_TYPE, 7, 80] as $option) {
            $this->assertContains($option, $ids);
        }
        $this->assertStringContainsString(
            'bg-orange-subtle',
            CustomerFeedback::getSpecificValueToDisplay('status', ['status' => Rules::STATUS_NEW])
        );
        $this->assertStringContainsString(
            'text-red-emphasis',
            CustomerFeedback::getSpecificValueToDisplay('feedback_type', ['feedback_type' => Rules::TYPE_COMPLAINT])
        );
        $this->assertStringContainsString(
            'bg-green-subtle',
            CustomerFeedback::getSpecificValueToDisplay('score', ['score' => '4.20'])
        );
        $this->assertSame('', CustomerFeedback::getSpecificValueToDisplay('score', ['score' => null]));
        $this->assertNotSame('', CustomerFeedback::getSpecificValueToDisplay('origin', ['origin' => 'tickets']));
        $select = CustomerFeedback::getSpecificValueToSelect('feedback_type', 'criteria[0][value]', 'survey');
        $this->assertStringContainsString('criteria[0][value]', $select);
        $this->assertSame(count(Rules::TYPES), count(CustomerFeedback::typeLabels()));
        $this->assertSame(count(Rules::STATUSES), count(CustomerFeedback::statusLabels()));
        $this->assertSame(count(Rules::ORIGINS), count(CustomerFeedback::originLabels()));
        $this->assertSame('ti ti-mood-happy', CustomerFeedback::getIcon());

        // Fiche nouvelle (gabarit compilé), sans préremplissage.
        ob_start();
        (new CustomerFeedback())->showForm(-1);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('analysis', $html);
        $this->assertStringContainsString('name="origin" value="manual"', $html);
        // Aucune note par défaut : une note vide n'est pas un 0.
        $this->assertMatchesRegularExpression('/name="score"[^>]*value=""/', $html);
    }

    public function testInstallIsReplayable(): void
    {
        global $DB;

        $this->assertTrue($DB->tableExists(CustomerFeedbackTables::TABLE));
        CustomerFeedbackTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        $this->assertTrue($DB->fieldExists(CustomerFeedbackTables::TABLE, 'score'));
        $this->assertSame([CustomerFeedback::class], CustomerFeedbackTables::pluginClasses());
    }
}
