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

use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiSystemObligation;
use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\AiSystemObligationTables as Tables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiActObligationRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;

/**
 * Issue #1890 : suivi des obligations AI Act d'un système à haut risque, sur des données fictives. Codes et
 * valeurs enregistrées seulement, aucun texte traduit.
 */
final class AiSystemObligationTest extends GrcmanagerIntegrationTestCase
{
    private const FK = 'plugin_grcmanager_aisystems_id';

    /** @var list<string> */
    private array $savedFrameworks = [];

    /** @var array<string, mixed> */
    private array $session = [];

    private AiSystem $system;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_values(array_unique(
            array_merge($this->savedFrameworks, [FrameworkSelection::AI_ACT])
        )));
        EntityPerimeter::reset();
        $this->system = $this->system(['name' => 'PHPUNIT-1890', 'risk_category' => 'high']);
    }

    protected function tearDown(): void
    {
        FrameworkConfig::save($this->savedFrameworks);
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    /** @param array<string, mixed> $fields */
    private function system(array $fields): AiSystem
    {
        $system = new AiSystem();
        $id = (int) $system->add($fields + ['entities_id' => 0, 'org_role' => 'deployer']);
        $this->assertTrue($system->getFromDB($id));

        return $system;
    }

    /** @return array<string, array<string, mixed>> */
    private function items(): array
    {
        $items = [];
        foreach (AiSystemObligation::view($this->system, date('Y-m-d'))['groups'] as $group) {
            $items += array_column($group['items'], null, 'code');
        }

        return $items;
    }

    private function tabHtml(): string
    {
        ob_start();
        AiSystemObligation::displayTabContentForItem($this->system);

        return (string) ob_get_clean();
    }

    public function testTheTabOnlyExistsForAHighRiskSystemWithTheAiActEnabled(): void
    {
        $tab = new AiSystemObligation();
        $this->assertNotSame('', $tab->getTabNameForItem($this->system));
        $html = $this->tabHtml();
        $this->assertStringContainsString('grc-ai-obligation-human_oversight', $html);
        $this->assertStringContainsString('data-obligation="rights_impact"', $html);
        $this->assertStringNotContainsString('grc-ai-obligation-ce_marking', $html);

        $minimal = $this->system(['name' => 'PHPUNIT-1890-MIN', 'risk_category' => 'minimal']);
        $this->assertSame('', $tab->getTabNameForItem($minimal));
        $this->assertFalse(AiSystemObligation::displayTabContentForItem($minimal));

        // ISO/IEC 42001 seule : le registre reste ouvert, pas le suivi de l'AI Act.
        FrameworkConfig::save([FrameworkSelection::ISO42001]);
        $this->assertTrue(AiSystem::canView());
        $this->assertFalse(AiSystemObligation::canView());
        $this->assertFalse(AiSystemObligation::isConcerned($this->system));
        $this->assertSame('', $tab->getTabNameForItem($this->system));
        $this->assertFalse(AiSystemObligation::displayTabContentForItem($this->system));
        $this->assertSame([], AiSystemObligation::followUp(date('Y-m-d')));
        $this->assertNull(AiSystemObligation::evidence(AiSystemObligation::CONTROL));
    }

    public function testDecisionsAreSavedWithTheirReasons(): void
    {
        $document = (int) (new Document())->add(['name' => 'PHPUNIT-1890-NOTICE', 'entities_id' => 0]);
        $other = (int) (new Document())->add(['name' => 'PHPUNIT-1890-AUTRE', 'entities_id' => 0]);
        (new Document_Item())->add([
            'documents_id' => $document, 'itemtype' => AiSystem::class, 'items_id' => $this->system->getID(),
        ]);
        $refused = AiSystemObligation::save($this->system, ['obligations' => [
            'use_instructions'    => [
                'status' => 'done', 'justification' => 'Notice diffusée', 'documents_id' => (string) $document,
                'users_id' => '2', 'date_due' => '2099-01-31',
            ],
            // Sans justification, avec un document qui n'est pas joint, une personne inconnue, un état inconnu.
            'human_oversight'     => ['status' => 'not_applicable', 'justification' => ' '],
            'input_data'          => ['status' => 'todo', 'documents_id' => $other],
            'use_monitoring'      => ['status' => 'todo', 'users_id' => 99999999],
            'deployer_logs'       => ['status' => 'compliant', 'justification' => 'x'],
            // Suivie ailleurs, ou inconnue : ignorée.
            'rights_impact'       => ['status' => 'done', 'justification' => 'x'],
            'inconnue'            => ['status' => 'done', 'justification' => 'x'],
        ]]);
        $this->assertCount(4, $refused);
        $this->assertSame(1, countElementsInTable(Tables::OBLIGATIONS, [self::FK => $this->system->getID()]));

        $item = $this->items()['use_instructions'];
        $this->assertSame(Rules::STATUS_DONE, $item['status']);
        $this->assertSame($document, $item['documents_id']);
        $this->assertSame(2, $item['users_id']);
        $this->assertSame('2099-01-31', $item['date_due']);

        // Le même envoi ne change rien : pas de ligne d'historique en plus.
        $logs = ['itemtype' => AiSystem::class, 'items_id' => $this->system->getID()];
        $before = countElementsInTable('glpi_logs', $logs);
        AiSystemObligation::save($this->system, ['obligations' => ['use_instructions' => [
            'status' => 'done', 'justification' => 'Notice diffusée', 'documents_id' => $document,
            'users_id' => 2, 'date_due' => '2099-01-31',
        ]]]);
        $this->assertSame($before, countElementsInTable('glpi_logs', $logs));
    }

    public function testInformationOfTheSystem(): void
    {
        AiSystemObligation::save($this->system, [
            'also_provider' => '1', 'annex' => 'annex1', 'eu_database_reference' => ' UE-0001 ', 'log_months' => '3',
            'log_location' => 'Serveur fictif', 'declaration_date' => '2099-02-01',
            'overseers_shown' => '1', 'overseers' => ['2', '99999999', 'x'],
        ]);
        $view = AiSystemObligation::view($this->system, date('Y-m-d'));
        $this->assertSame(['provider', 'deployer'], $view['roles']);
        $this->assertSame(Rules::ANNEX_I, $view['annex']);
        $this->assertSame('UE-0001', $view['profile']['eu_database_reference']);
        $this->assertSame('2099-02-01', $view['profile']['declaration_date']);
        $this->assertTrue($view['short_logs']);
        $this->assertSame([2], array_keys($view['overseers']));
        $this->assertArrayHasKey('ce_marking', $this->items());
        $this->assertTrue($this->items()['provider_registration']['outside_annex']);

        // Un champ absent du formulaire garde sa valeur ; une liste montrée et vide retire les personnes.
        AiSystemObligation::save($this->system, ['log_months' => '12', 'overseers_shown' => '1']);
        $view = AiSystemObligation::view($this->system, date('Y-m-d'));
        $this->assertSame('UE-0001', $view['profile']['eu_database_reference']);
        $this->assertFalse($view['short_logs']);
        $this->assertSame([], $view['overseers']);
    }

    public function testOtherScreensReadTheFollowUp(): void
    {
        AiSystemObligation::save($this->system, ['obligations' => [
            'human_oversight' => ['status' => 'in_progress', 'users_id' => 2, 'date_due' => '2020-01-31'],
            'input_data'      => ['status' => 'not_applicable', 'justification' => 'Données du fournisseur'],
        ]]);
        $today = date('Y-m-d');
        $id = (int) $this->system->getID();

        $tasks = array_filter(
            MySpaceProvider::items(2, $today),
            static fn (array $item): bool => $item['source'] === 'ai_act_obligation' && $item['name'] === 'PHPUNIT-1890'
        );
        $this->assertCount(1, $tasks);
        $this->assertSame('overdue', array_values($tasks)[0]['urgency']);

        $gaps = ConsistencyCheck::run($today, ['aisystem_obligations_open'])['aisystem_obligations_open']['gaps'];
        $this->assertContains('PHPUNIT-1890', array_column($gaps, 'name'));

        $measures = array_values(array_filter(
            AiSystemObligation::measures($today),
            static fn (array $measure): bool => $measure['id'] === $id
        ));
        $this->assertCount(count(Rules::codes(['deployer'])), $measures);
        $this->assertCount(1, array_filter($measures, static fn (array $m): bool => !$m['applicable']));

        $this->assertNull(AiSystemObligation::evidence('A.5.1'));
        $evidence = AiSystemObligation::evidence(AiSystemObligation::CONTROL);
        $this->assertNotNull($evidence);
        $row = array_column($evidence['rows'], null, 'name')['PHPUNIT-1890'];
        $this->assertSame(1, $row['overdue']);
        $this->assertSame(0, $row['rate']);

        // Système refusé : plus rien à suivre ailleurs que sur sa fiche.
        $this->assertTrue($this->system->update(['id' => $id, 'status' => 'refused']));
        $this->assertNotContains('PHPUNIT-1890', array_column(
            array_column(AiSystemObligation::followUp($today), 'system'),
            'name'
        ));
    }

    public function testPurgeForgetsTheFollowUp(): void
    {
        AiSystemObligation::save($this->system, [
            'log_months' => 12, 'overseers_shown' => 1, 'overseers' => [2],
            'obligations' => ['input_data' => ['status' => 'in_progress']],
        ]);
        $id = (int) $this->system->getID();
        foreach (Tables::TABLES as $table) {
            $this->assertSame(1, countElementsInTable($table, [self::FK => $id]), $table);
        }
        $this->assertTrue($this->system->delete(['id' => $id], true));
        foreach (Tables::TABLES as $table) {
            $this->assertSame(0, countElementsInTable($table, [self::FK => $id]), $table);
        }
    }
}
