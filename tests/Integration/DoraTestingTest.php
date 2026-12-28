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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\Config\Block\DoraTestingBlock;
use GlpiPlugin\Grcmanager\DoraFunction;
use GlpiPlugin\Grcmanager\DoraTest;
use GlpiPlugin\Grcmanager\DoraTestFindings;
use GlpiPlugin\Grcmanager\DoraTestingConfig;
use GlpiPlugin\Grcmanager\DoraTestingOverview;
use GlpiPlugin\Grcmanager\DoraTestLinks;
use GlpiPlugin\Grcmanager\DoraTlpt;
use GlpiPlugin\Grcmanager\Feature\DoraTestingFeature;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Navigation\Section\DoraTestingSection;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NotificationTargetDoraTlpt;
use GlpiPlugin\Grcmanager\Profile as PluginProfile;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Dora\TlptRules;
use GlpiPlugin\Grcmanager\StandardRights;
use NotificationTarget;
use Profile;
use Profile_User;
use ProfileRight;
use Supplier;

/**
 * Issue #1893 : programme de tests DORA et TLPT. Module absent sans le référentiel DORA (et, pour les TLPT,
 * sans la désignation) ; droit dédié au TLPT ; entités ; saisie ; fonctions liées et gardées ; couverture ;
 * reprise de l'année précédente ; constats ; rappel ; documents. Données fictives ; aucun libellé comparé.
 */
final class DoraTestingTest extends GrcmanagerIntegrationTestCase
{
    private const NOW = '2026-03-10 09:00:00';

    /** @var array<string, mixed> */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = $_SESSION;
        FrameworkConfig::setEnabled(FrameworkSelection::DORA, true);
        DoraTestingConfig::save(['designated' => true]);
        FrameworkConfig::reset();
        Sections::reset();
        $this->allow([]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $this->freezeClock((int) strtotime(self::NOW));
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->before;
        parent::tearDown();
        FrameworkConfig::reset();
        Sections::reset();
    }

    /** @param array<string, int> $changes */
    private function allow(array $changes): void
    {
        $_SESSION['glpiactiveprofile'] = array_merge($_SESSION['glpiactiveprofile'], [
            SectionRights::REGULATION   => ALLSTANDARDRIGHT,
            SectionRights::IMPROVEMENT  => ALLSTANDARDRIGHT,
            StandardRights::ISO27001    => READ,
            Installer::CONTINUITY_RIGHT => ALLSTANDARDRIGHT,
            DoraTlpt::RIGHTNAME         => ALLSTANDARDRIGHT,
        ], $changes);
    }

    private function enterEntity(int $entity): void
    {
        $_SESSION['glpiactive_entity'] = $entity;
        $_SESSION['glpiactiveentities'] = [$entity => $entity];
        $_SESSION['glpiactiveentities_string'] = "'$entity'";
        $_SESSION['glpiparententities'] = [];
        $_SESSION['glpiparententities_string'] = '';
    }

    private function process(string $name, bool $critical, int $entity = 0): int
    {
        global $DB;

        $id = (int) (new BusinessProcess())->add(['name' => $name, 'entities_id' => $entity]);
        $this->assertGreaterThan(0, $id);
        $DB->insert(DoraFunction::getTable(), [
            'plugin_grcmanager_businessprocesses_id' => $id, 'criticality' => $critical ? 1 : 2,
        ]);

        return $id;
    }

    /** @param array<string, mixed> $input */
    private function test(array $input = []): DoraTest
    {
        $item = new DoraTest();
        $id = (int) $item->add($input + [
            'name' => 'Test fictif 1893', 'entities_id' => 0, 'planned_date' => '2026-05-04',
            'test_type' => 'penetration',
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    /** @param array<string, mixed> $input */
    private function tlpt(array $input = []): DoraTlpt
    {
        $item = new DoraTlpt();
        $id = (int) $item->add($input + ['name' => 'Nom de code fictif', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    public function testNothingIsShownWithoutTheFramework(): void
    {
        $this->assertTrue(DoraTest::canView());
        $this->assertTrue(DoraTestingSection::enabled());
        $this->assertTrue(DoraTestingBlock::canView());
        $this->assertCount(2, DoraTestingFeature::dashboardCards());
        $this->assertSame(['doratest', 'doratlpt'], array_keys(DoraTestingFeature::pageHelp()));
        $test = $this->test();

        FrameworkConfig::setEnabled(FrameworkSelection::DORA, false);
        FrameworkConfig::reset();
        $this->assertFalse(DoraTest::canView());
        $this->assertFalse(DoraTest::canCreate());
        $this->assertFalse($test->can((int) $test->getID(), READ));
        $this->assertFalse(DoraTlpt::canView());
        $this->assertFalse(DoraTestingSection::enabled());
        $this->assertFalse(DoraTestingBlock::canView());
        $this->assertSame([], DoraTestingFeature::dashboardCards());
        $this->assertNull(DoraTestingFeature::controlEvidence('A.8.29'));
        $this->assertSame('', DoraTestingOverview::completionCard()['url']);
        $this->assertSame(0, DoraTlpt::runAlerts());
        $this->assertNotContains(DoraTlpt::RIGHTNAME, $this->profileFields());
    }

    /** @return list<string> droits proposés dans l'onglet du profil */
    private function profileFields(): array
    {
        return array_column(PluginProfile::getRightsMatrix(), 'field');
    }

    public function testTlptNeedsTheDesignationAndTheDedicatedRight(): void
    {
        global $DB;

        $this->assertTrue(DoraTlpt::canView());
        $this->assertContains(DoraTlpt::RIGHTNAME, $this->profileFields());
        $this->tlpt(['phase' => 'closure', 'red_end_date' => '2026-02-01']);
        $this->assertCount(1, DoraTestingFeature::controlEvidence('A.5.7')['tlpt'] ?? []);

        // Droit de la rubrique sans le droit dédié : rien n'indique qu'un TLPT existe.
        $this->allow([DoraTlpt::RIGHTNAME => 0]);
        $this->assertFalse(DoraTlpt::canView());
        $this->assertSame([], DoraTlpt::cycles());
        $this->assertNull(DoraTestingFeature::controlEvidence('A.5.7'));
        $this->assertSame([], DoraTestingOverview::regulationEvidence()['tlpt']);

        $this->allow([]);
        DoraTestingConfig::save(['designated' => false]);
        $this->assertFalse(DoraTlpt::canView());
        $this->assertTrue(DoraTest::canView(), 'Le programme annuel ne dépend pas de la désignation.');
        $this->assertNotContains(DoraTlpt::RIGHTNAME, $this->profileFields());

        // Créé à 0 pour tous les profils, Super-Admin compris.
        $granted = $DB->request([
            'FROM'  => 'glpi_profilerights',
            'WHERE' => ['name' => DoraTlpt::RIGHTNAME, 'profiles_id' => 4],
        ])->current();
        $this->assertIsArray($granted);
        $this->assertSame(0, (int) $granted['rights']);
    }

    public function testInputOfATest(): void
    {
        $item = new DoraTest();
        $base = ['name' => 'Test fictif', 'entities_id' => 0, 'planned_date' => '2026-05-04'];
        $this->assertFalse($item->add(['name' => ' '] + $base));
        $this->assertFalse($item->add(['planned_date' => ''] + $base));
        $this->assertFalse($item->add($base + ['performed_date' => '2026-03-11', 'result' => 'passed']));
        $this->assertFalse($item->add($base + ['result' => 'passed']));
        $this->assertFalse($item->add($base + ['suppliers_id' => 999999999, 'tester' => 'external']));
        $this->assertFalse($item->add($base + ['scannerimports_id' => 999999999]));

        $supplier = (int) (new Supplier())->add(['name' => 'Testeurs fictifs 1893', 'entities_id' => 0]);
        $test = $this->test(['year' => 1999, 'tester' => 'external', 'suppliers_id' => $supplier]);
        $this->assertSame(2026, (int) $test->fields['year'], 'Année tirée de la date prévue.');
        $this->assertSame($supplier, (int) $test->fields['suppliers_id']);
        $this->assertTrue($test->update(['id' => $test->getID(), 'planned_date' => '2027-01-15']));
        $this->assertSame(2027, (int) $test->fields['year']);
        $this->assertTrue($test->update(['id' => $test->getID(), 'tester' => 'internal']));
        $this->assertSame(0, (int) $test->fields['suppliers_id']);
    }

    public function testFunctionsAreLinkedKeptAndForgotten(): void
    {
        $mine = $this->process('Paiements fictifs 1893', true);
        $entity = $this->createTestEntity(0, 'PHPUnit 1893 ' . bin2hex(random_bytes(3)));
        $test = $this->test(['_functions_sent' => 1, '_functions' => [$mine]]);
        $this->assertSame([$mine], DoraTestLinks::ids($test, BusinessProcess::class));

        // Un processus illisible déjà lié est gardé ; un processus illisible n'est jamais ajouté.
        $other = $this->process('Processus autre entite 1893', true, $entity);
        $third = $this->process('Processus tiers 1893', true, $entity);
        DoraTestLinks::add($test, BusinessProcess::class, $other);
        $this->enterEntity(0);
        $test->update(['id' => $test->getID(), '_functions_sent' => 1, '_functions' => [$third]]);
        $this->assertSame([$other], DoraTestLinks::ids($test, BusinessProcess::class));

        // Sans la liste (modification en masse), les liens ne changent pas.
        $test->update(['id' => $test->getID(), 'summary' => 'Conclusions fictives']);
        $this->assertSame([$other], DoraTestLinks::ids($test, BusinessProcess::class));

        $this->assertTrue((new BusinessProcess())->delete(['id' => $other], true));
        $this->assertSame([], DoraTestLinks::ids($test, BusinessProcess::class));
    }

    public function testFiguresOfTheYear(): void
    {
        $entity = $this->createTestEntity(0, 'PHPUnit 1893 ' . bin2hex(random_bytes(3)));
        $tested = $this->process('Fonction testee 1893', true, $entity);
        $planned = $this->process('Fonction prevue 1893', true, $entity);
        $missing = $this->process('Fonction oubliee 1893', true, $entity);
        $this->process('Fonction non critique 1893', false, $entity);
        $done = $this->test([
            'entities_id' => $entity, 'planned_date' => '2026-02-01', 'performed_date' => '2026-02-15',
            'result' => 'findings', '_functions_sent' => 1, '_functions' => [$tested],
        ]);
        $this->test([
            'entities_id' => $entity, 'name' => 'En retard', 'planned_date' => '2026-03-01',
            '_functions_sent' => 1, '_functions' => [$planned],
        ]);
        $this->test(['entities_id' => $entity, 'name' => 'A venir', 'planned_date' => '2026-10-01']);
        $this->test(['entities_id' => $entity, 'name' => 'Autre annee', 'planned_date' => '2027-10-01']);
        $this->assertGreaterThan(0, DoraTestFindings::create($done, [
            'title' => 'Faiblesse fictive', 'severity' => 'critical', 'due_date' => '2026-03-01',
        ]));

        $this->enterEntity($entity);
        $figures = DoraTestingOverview::figures(2026);
        $this->assertSame([3, 1, 1, 33], [
            $figures['total'], $figures['done'], $figures['overdue'], $figures['rate'],
        ]);
        $this->assertSame([3, 2], [$figures['critical'], $figures['untested']]);
        $this->assertSame(['open' => 1, 'overdue' => 1], $figures['findings']);
        $this->assertSame([$missing, $planned, $tested], array_column($figures['functions'], 'id'));
        $this->assertSame(33, DoraTestingOverview::completionCard()['number']);
        $this->assertSame(2, DoraTestingOverview::untestedCard()['number']);
        $evidence = DoraTestingFeature::controlEvidence('A.8.8');
        $this->assertSame(3, $evidence['programme']['total'] ?? 0);
        $this->assertNull(DoraTestingFeature::controlEvidence('A.7.1'));
        $html = TemplateRenderer::getInstance()->render(
            DoraTestingFeature::controlEvidenceTemplate(),
            ['evidence' => $evidence]
        );
        $this->assertStringContainsString('grc-dora-testing-evidence', $html);

        // Sans le droit de la continuité, les fonctions ne sont pas évaluées ; sans celui des
        // non-conformités, aucun constat n'est compté.
        $this->allow([Installer::CONTINUITY_RIGHT => 0, SectionRights::IMPROVEMENT => 0]);
        $figures = DoraTestingOverview::figures(2026);
        $this->assertNull($figures['untested']);
        $this->assertSame([], $figures['functions']);
        $this->assertSame(0, $figures['findings']['open']);
        $this->assertCount(1, DoraTestingFeature::dashboardCards());

        // Une autre entité ne voit rien de ce programme.
        $this->allow([]);
        $this->enterEntity($this->createTestEntity(0, 'PHPUnit 1893 ' . bin2hex(random_bytes(3))));
        $this->assertSame(0, DoraTestingOverview::figures(2026)['total']);
        $this->assertFalse($done->can((int) $done->getID(), READ));
    }

    public function testCopyOfThePreviousYear(): void
    {
        $entity = $this->createTestEntity(0, 'PHPUnit 1893 ' . bin2hex(random_bytes(3)));
        $process = $this->process('Fonction reprise 1893', true, $entity);
        $this->test([
            'entities_id' => $entity, 'name' => 'Repris', 'planned_date' => '2025-06-02', 'is_independent' => 1,
            'performed_date' => '2025-06-03', 'result' => 'passed', 'test_type' => 'network',
            '_functions_sent' => 1, '_functions' => [$process],
        ]);
        $this->test(['entities_id' => $entity, 'name' => 'Deja la', 'planned_date' => '2025-07-01']);
        $this->test(['entities_id' => $entity, 'name' => 'Deja la', 'planned_date' => '2026-08-01']);

        $this->enterEntity($entity);
        $this->assertSame(1, DoraTestingOverview::copyPreviousYear(2026));
        $this->assertSame(0, DoraTestingOverview::copyPreviousYear(2026), 'Rien en double.');
        $copy = new DoraTest();
        $this->assertTrue($copy->getFromDBByCrit(['entities_id' => $entity, 'name' => 'Repris', 'year' => 2026]));
        $this->assertSame('2026-06-02', $copy->fields['planned_date']);
        $this->assertSame('network', $copy->fields['test_type']);
        $this->assertNull($copy->fields['performed_date']);
        $this->assertSame('', $copy->fields['result']);
        $this->assertSame(0, (int) $copy->fields['is_independent']);
        $this->assertSame([$process], DoraTestLinks::ids($copy, BusinessProcess::class));

        $this->allow([SectionRights::REGULATION => READ]);
        $this->assertSame(0, DoraTestingOverview::copyPreviousYear(2027));
    }

    public function testFindings(): void
    {
        $planned = $this->test();
        $this->assertSame(0, DoraTestFindings::create($planned, ['title' => 'Trop tot']), 'Test pas encore réalisé.');

        $test = $this->test(['performed_date' => '2026-03-01', 'result' => 'findings', 'planned_date' => '2026-03-01']);
        $this->assertSame(0, DoraTestFindings::create($test, ['title' => '  ']));
        $id = DoraTestFindings::create($test, [
            'title' => 'Faiblesse fictive', 'severity' => 'inconnue', 'due_date' => '2026-06-01',
        ]);
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($id));
        $this->assertSame('minor', $nc->fields['severity']);
        $this->assertSame('open', $nc->fields['status']);
        $this->assertSame(DoraTest::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertSame([$id], DoraTestLinks::ids($test, Nonconformity::class));

        $this->assertFalse(DoraTestFindings::link($test, 999999999));
        $this->assertTrue(DoraTestFindings::unlink($test, $id));
        $this->assertTrue($nc->getFromDB($id), 'La non-conformité reste.');
        $this->assertTrue(DoraTestFindings::link($test, $id));

        ob_start();
        $shown = DoraTestFindings::displayTabContentForItem($test);
        $html = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString('Faiblesse fictive', $html);

        // Sans le droit des non-conformités : le nombre, jamais le titre.
        $this->allow([SectionRights::IMPROVEMENT => 0]);
        ob_start();
        DoraTestFindings::displayTabContentForItem($test);
        $this->assertStringNotContainsString('Faiblesse fictive', (string) ob_get_clean());
        $this->assertFalse(DoraTestFindings::unlink($test, $id));

        $this->allow([SectionRights::REGULATION => 0]);
        $this->assertFalse(DoraTestFindings::displayTabContentForItem($test));

        $this->allow([]);
        $this->assertTrue($nc->delete(['id' => $id], true));
        $this->assertSame([], DoraTestLinks::ids($test, Nonconformity::class));
    }

    public function testTlptPhasesDueDateAndSecrecy(): void
    {
        $item = new DoraTlpt();
        $this->assertFalse($item->add(['name' => '', 'entities_id' => 0]));
        $this->assertFalse($item->add(['name' => 'X', 'entities_id' => 0, 'phase' => 'closure']));

        DoraTestingConfig::save(['designated' => true, 'months' => 24]);
        $tlpt = $this->tlpt(['next_due_date' => '2020-01-01']);
        $this->assertSame(24, (int) $tlpt->fields['frequency_months'], 'Fréquence du réglage.');
        $this->assertNull($tlpt->fields['next_due_date'], 'Calculée, jamais saisie.');
        $this->assertSame(0, DoraTestFindings::create($tlpt, ['title' => 'Trop tot']), 'Secret avant la clôture.');

        $this->assertTrue($tlpt->update([
            'id' => $tlpt->getID(), 'phase' => 'closure', 'red_end_date' => '2026-02-01',
        ]));
        $this->assertSame('2028-02-01', $tlpt->fields['next_due_date']);
        $this->assertGreaterThan(0, DoraTestFindings::create($tlpt, ['title' => 'Constat fictif']));
        $cycles = DoraTlpt::cycles();
        $this->assertSame('Nom de code fictif', $cycles[array_key_last($cycles)]['last']['name'] ?? '');
    }

    public function testReminderOfTheNextTlpt(): void
    {
        $entity = $this->createTestEntity(0, 'PHPUnit 1893 ' . bin2hex(random_bytes(3)));
        $allowed = $this->recipient([DoraTlpt::RIGHTNAME => READ], $entity);
        $without = $this->recipient([SectionRights::REGULATION => ALLSTANDARDRIGHT], $entity);
        $tlpt = $this->tlpt([
            'entities_id' => $entity, 'phase' => 'attested', 'red_end_date' => '2023-05-01',
            'attestation_date' => '2023-12-01', 'users_id_lead' => $allowed,
        ]);
        $this->assertSame(TlptRules::STATUS_SOON, $tlpt->currentStatus());

        $target = NotificationTarget::getInstance($tlpt, DoraTlpt::EVENT);
        $this->assertInstanceOf(NotificationTargetDoraTlpt::class, $target);
        $this->assertTrue((bool) $target->validateSendTo(DoraTlpt::EVENT, ['users_id' => $allowed]));
        $this->assertFalse((bool) $target->validateSendTo(DoraTlpt::EVENT, ['users_id' => $without]));
        $target->addDataForTemplate(DoraTlpt::EVENT);
        $this->assertStringContainsString('/front/doratlpt.form.php?id=', $target->data['##tlpt.url##']);

        // Un TLPT en cours dans la même entité : rien à rappeler.
        $ongoing = $this->tlpt(['entities_id' => $entity]);
        DoraTlpt::runAlerts();
        $tlpt->getFromDB((int) $tlpt->getID());
        $this->assertSame('', $tlpt->fields['last_alert_status']);

        $this->assertTrue($ongoing->delete(['id' => $ongoing->getID()], true));
        DoraTlpt::runAlerts();
        $tlpt->getFromDB((int) $tlpt->getID());
        $this->assertSame(TlptRules::STATUS_SOON, $tlpt->fields['last_alert_status']);
        $this->assertSame('2026-03-10', $tlpt->fields['date_last_alert']);

        // Fréquence allongée par l'autorité : échéance recalculée, rappel remis à zéro.
        $this->assertTrue($tlpt->update(['id' => $tlpt->getID(), 'frequency_months' => 60]));
        $this->assertSame('2028-05-01', $tlpt->fields['next_due_date']);
        $this->assertSame('', $tlpt->fields['last_alert_status']);
        $this->assertSame(['description'], array_keys(DoraTlpt::cronInfo(DoraTlpt::CRON_NAME)));

        DoraTestingConfig::save(['designated' => false]);
        $this->assertFalse(NotificationTargetDoraTlpt::canReceive($allowed, $tlpt->fields));
    }

    /** @param array<string, int> $rights */
    private function recipient(array $rights, int $entity): int
    {
        global $DB;

        $profile = (int) (new Profile())->add(['name' => 'PHPUnit 1893 ' . mt_rand(), 'interface' => 'central']);
        ProfileRight::updateProfileRights($profile, $rights);
        $user = $this->createTestUser('Controle', 'Destinataire1893');
        $DB->delete(Profile_User::getTable(), ['users_id' => $user]);
        (new Profile_User())->add([
            'users_id' => $user, 'profiles_id' => $profile, 'entities_id' => $entity, 'is_recursive' => 0,
        ]);

        return $user;
    }

    public function testDocumentsAreReadWithTheTest(): void
    {
        global $DB;

        $tlpt = $this->tlpt();
        $DB->insert(Document::getTable(), ['name' => 'Rapport fictif 1893', 'entities_id' => 0]);
        $document = (int) $DB->insertId();
        $this->assertGreaterThan(0, (int) (new Document_Item())->add([
            'documents_id' => $document, 'itemtype' => DoraTlpt::class, 'items_id' => $tlpt->getID(),
        ]));
        $this->assertTrue(RestrictedDocument::canReadSource($document));
        $this->allow([DoraTlpt::RIGHTNAME => 0]);
        $this->assertFalse(RestrictedDocument::canReadSource($document));
    }

    public function testFormsAndPagesAreDisplayed(): void
    {
        $process = $this->process('Fonction affichee 1893', true);
        $test = $this->test(['_functions_sent' => 1, '_functions' => [$process]]);
        $tlpt = $this->tlpt(['notification_date' => '2025-01-01', '_functions_sent' => 1, '_functions' => [$process]]);
        foreach ([[$test, 'planned_date'], [$tlpt, 'red_end_date']] as [$item, $field]) {
            foreach ([(int) $item->getID(), 0] as $id) {
                ob_start();
                (new ($item::class)())->showForm($id, ['processes_id' => $process]);
                $html = (string) ob_get_clean();
                $this->assertStringContainsString('name="' . $field . '"', $html);
                $this->assertStringContainsString('Fonction affichee 1893', $html);
            }
        }
        ob_start();
        DoraTestingOverview::show('2026');
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('processes_id=' . $process, $html);

        foreach ([DoraTest::class, DoraTlpt::class] as $class) {
            $ids = array_column((new $class())->rawSearchOptions(), 'id');
            $this->assertSame($ids, array_unique($ids));
        }
        $this->assertNotSame('', DoraTest::getSpecificValueToDisplay('result', 'failed'));
        $this->assertNotSame('', DoraTlpt::getSpecificValueToDisplay('phase', ['phase' => 'attested']));

        $data = DoraTestingBlock::data() + ['csrf_token' => 'x', 'can_edit_config' => true];
        $html = TemplateRenderer::getInstance()->render(DoraTestingBlock::template(), $data);
        $this->assertStringContainsString(DoraTestingBlock::ANCHOR, $html);
    }

    /** L'équipe chargée du contrôle, avec le seul droit TLPT, trouve sa page dans le menu ; sans ce droit, rien. */
    public function testControlTeamFindsTheTlptPageInTheMenu(): void
    {
        $this->allow([SectionRights::REGULATION => 0, DoraTlpt::RIGHTNAME => READ]);
        $menu = DoraTest::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertArrayHasKey(DoraTlpt::class, $menu['options'] ?? []);
        $this->assertNotEmpty($menu['parent_hidden'] ?? null);

        $this->allow([DoraTlpt::RIGHTNAME => 0]);
        $menu = DoraTest::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertArrayNotHasKey(DoraTlpt::class, $menu['options'] ?? []);

        FrameworkConfig::setEnabled(FrameworkSelection::DORA, false);
        FrameworkConfig::reset();
        Sections::reset();
        $this->allow([]);
        $this->assertFalse(DoraTest::getMenuContent());
    }
}
