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
use GlpiPlugin\Grcmanager\Feature\NonconformingOutputFeature;
use GlpiPlugin\Grcmanager\Install\NonconformingOutputTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Section\QualitySection;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NonconformingOutput;
use GlpiPlugin\Grcmanager\NotificationTargetNonconformingOutput;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Quality\NonconformingOutputRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Notification;
use NotificationTarget;
use Peripheral;
use Profile;
use Profile_User;
use ProfileRight;
use Software;

/**
 * Issue #1507 (lot 5) : éléments de sortie non conformes (ISO 9001, 8.7). Droit de la rubrique
 * « Qualité », accès à ISO 9001 et norme active exigés ensemble ; règles de statut et de décision à
 * l'enregistrement ; personne habilitée ; entités ; non-conformité créée une seule fois et rattachée à
 * ISO 9001 ; onglet de la non-conformité ; étalonnage non conforme ; notification et destinataires ;
 * purge d'un élément lié. Données fictives ; aucun libellé comparé.
 */
final class NonconformingOutputTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        ActiveStandards::reset();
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
    }

    /**
     * Session : droits complets de la rubrique, de la norme, des non-conformités et des éléments liables,
     * modifiés par $override.
     *
     * @param array<string, int> $override
     */
    private function grant(array $override): void
    {
        $_SESSION['glpiactiveprofile'] = $override + [
            SectionRights::QUALITY     => ALLSTANDARDRIGHT,
            StandardRights::ISO9001    => READ,
            StandardRights::ISO27001   => READ,
            SectionRights::IMPROVEMENT => ALLSTANDARDRIGHT,
            Peripheral::$rightname     => ALLSTANDARDRIGHT,
            Software::$rightname       => ALLSTANDARDRIGHT,
        ] + $_SESSION['glpiactiveprofile'];
    }

    /** Nouvel utilisateur avec un profil de $rights dans l'entité $entityId. */
    private function person(array $rights, int $entityId): int
    {
        global $DB;

        $profileId = (int) (new Profile())->add(['name' => 'PHPUnit 1507 l5 ' . mt_rand(), 'interface' => 'central']);
        ProfileRight::updateProfileRights($profileId, $rights);
        $usersId = $this->createTestUser('Qualite', 'Decideur1507 ' . mt_rand());
        $DB->delete(Profile_User::getTable(), ['users_id' => $usersId]);
        (new Profile_User())->add([
            'users_id' => $usersId, 'profiles_id' => $profileId, 'entities_id' => $entityId, 'is_recursive' => 0,
        ]);

        return $usersId;
    }

    private function decider(int $entityId = 0): int
    {
        return $this->person([SectionRights::QUALITY => ALLSTANDARDRIGHT, StandardRights::ISO9001 => READ], $entityId);
    }

    /** @param array<string, mixed> $input */
    private function newOutput(array $input = []): NonconformingOutput
    {
        $item = new NonconformingOutput();
        $id = (int) $item->add($input + ['name' => 'Lot de badges fictif 1507', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    public function testQualityRightStandardAccessAndActiveStandardAreAllRequired(): void
    {
        $output = $this->newOutput();
        $nc = new Nonconformity();
        $ncId = (int) $nc->add(['title' => 'NC fictive 1507 l5', 'entities_id' => 0]);
        $this->assertTrue($output->update(['id' => (int) $output->getID(), 'nonconformities_id' => $ncId]));
        $this->assertTrue($nc->getFromDB($ncId));

        $this->assertTrue(NonconformingOutput::canView());
        $this->assertNotEmpty(NonconformingOutput::getMenuContent());
        $this->assertNotSame('', (new NonconformingOutput())->getTabNameForItem($nc));
        $this->assertArrayHasKey(
            'grcmanager_nonconforming_outputs_open',
            NonconformingOutputFeature::dashboardCards()
        );
        $this->assertGreaterThanOrEqual(1, NonconformingOutput::openCard()['number']);
        ActiveStandards::checkFor(NonconformingOutput::class);
        // La rubrique a désormais plusieurs écrans : page d'accueil, où mène son entrée de menu.
        $this->assertTrue(QualitySection::hub());
        $this->assertTrue(QualitySection::enabled());
        $this->assertNotSame('', QualitySection::description());
        $menu = CalibrationPlan::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertSame(Sections::hubUrl(QualitySection::class), $menu['page']);
        $this->assertSame(CalibrationPlan::getSearchURL(false), $menu['section_page']);
        $this->assertArrayHasKey(NonconformingOutput::class, $menu['options']);
        $this->assertArrayHasKey(
            NonconformingOutput::class,
            NonconformingOutputFeature::menuPages()[CalibrationPlan::class]
        );

        // Sans le droit de la rubrique.
        $this->grant([SectionRights::QUALITY => 0]);
        $this->assertFalse(NonconformingOutput::canView());
        $this->assertSame('', (new NonconformingOutput())->getTabNameForItem($nc));
        $this->assertFalse(NonconformingOutput::displayTabContentForItem($nc));
        $this->assertSame([], NonconformingOutputFeature::dashboardCards());
        $this->assertSame(0, NonconformingOutput::openCard()['number']);
        $this->assertSame([], NonconformingOutput::forNonconformity($ncId));

        // Sans l'accès à ISO 9001.
        $this->grant([StandardRights::ISO9001 => 0]);
        $this->assertFalse(NonconformingOutput::canView());
        $this->assertFalse(NonconformingOutput::canCreate());
        $this->assertEmpty(NonconformingOutput::getMenuContent());
        $this->assertSame(0, NonconformingOutput::openCard()['number']);
        try {
            ActiveStandards::checkFor(NonconformingOutput::class);
            $this->fail('Sans accès à la norme, la page doit être refusée.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertNotEmpty($exception->getMessageToDisplay());
        }

        // Norme ISO 9001 inactive : rien n'apparaît, même avec tous les droits.
        $this->grant([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(NonconformingOutput::canView());
        $this->assertEmpty(NonconformingOutput::getMenuContent());
        $this->assertSame([], NonconformingOutputFeature::dashboardCards());
        $this->assertSame('', (new NonconformingOutput())->getTabNameForItem($nc));
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(NonconformingOutput::class);
    }

    public function testStatusAndDecisionRulesAreEnforcedOnSave(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $item = new NonconformingOutput();
        $this->assertFalse($item->add(['name' => '  ', 'entities_id' => 0]), 'Produit ou service obligatoire.');
        $this->assertFalse($item->add(['name' => 'Futur', 'detection_date' => '2026-04-01']));
        $this->assertFalse($item->add(['name' => 'Clos direct', 'status' => Rules::STATUS_CLOSED]));
        $this->assertFalse($item->add(['name' => 'Decide incomplet', 'status' => Rules::STATUS_DECIDED]));

        $output = $this->newOutput([
            'quantity' => ' 20 unites ', 'decision' => 'unknown', 'itemtype' => 'User', 'items_id' => 2,
            'status' => 'bogus', 'detection_date' => '',
        ]);
        $this->assertSame(Rules::STATUS_OPEN, $output->fields['status']);
        $this->assertSame('', $output->fields['decision']);
        $this->assertSame('20 unites', $output->fields['quantity']);
        $this->assertSame('2026-03-10', $output->fields['detection_date']);
        $this->assertSame('', $output->fields['itemtype'], 'Type non autorisé : aucun lien.');
        $this->assertSame((int) $_SESSION['glpiID'], (int) $output->fields['users_id']);
        $id = (int) $output->getID();

        // Clore sans décision : refusé ; décision avant la détection : refusée.
        $this->assertFalse($output->update(['id' => $id, 'status' => Rules::STATUS_CLOSED]));
        $this->assertFalse($output->update([
            'id' => $id, 'decision_date' => '2026-01-01', 'detection_date' => '2026-03-01',
        ]));

        // Personne non habilitée (sans la rubrique Qualité) : refusée.
        $notAllowed = $this->person([StandardRights::ISO9001 => READ], 0);
        $this->assertFalse($output->update(['id' => $id, 'users_id_decision' => $notAllowed]));

        $decider = $this->decider();
        $this->assertTrue($output->update(['id' => $id, 'users_id_decision' => $decider]));
        // Dérogation sans justification ni client informé : refusée.
        $concession = [
            'id' => $id, 'status' => Rules::STATUS_DECIDED, 'decision' => Rules::DECISION_CONCESSION,
            'decision_date' => '2026-03-10',
        ];
        $this->assertFalse($output->update($concession));
        $this->assertTrue($output->update(
            $concession + ['justification' => 'Accord ecrit', 'customer_informed' => 'on']
        ));
        $this->assertSame(Rules::STATUS_DECIDED, $output->fields['status']);
        $this->assertSame(1, (int) $output->fields['customer_informed']);
        $this->assertTrue($output->update(['id' => $id, 'status' => Rules::STATUS_CLOSED]));
        // Réouverture : de nouveau décidé, pas directement ouvert.
        $this->assertFalse($output->update(['id' => $id, 'status' => Rules::STATUS_OPEN]));
        $this->assertTrue($output->update(['id' => $id, 'status' => Rules::STATUS_DECIDED]));

        // Saisi par et étalonnage d'origine ne changent pas.
        $this->assertTrue($output->update(['id' => $id, 'users_id' => 999, 'calibrationrecords_id' => 999]));
        $this->assertSame((int) $_SESSION['glpiID'], (int) $output->fields['users_id']);
        $this->assertSame(0, (int) $output->fields['calibrationrecords_id']);
        $this->assertNotEmpty($_SESSION['MESSAGE_AFTER_REDIRECT'] ?? []);
    }

    public function testLinkedItemsAreCheckedAndForgottenOnPurge(): void
    {
        $software = new Software();
        $softwareId = (int) $software->add(['name' => 'Logiciel fictif 1507', 'entities_id' => 0]);
        $output = $this->newOutput(['itemtype' => Software::class, 'items_id' => $softwareId]);
        $this->assertSame(Software::class, $output->fields['itemtype']);
        $linked = NonconformingOutput::linkedItem(Software::class, $softwareId);
        $this->assertNotNull($linked);
        $this->assertStringContainsString((string) $softwareId, $linked['url']);
        $this->assertNull(NonconformingOutput::linkedItem('User', 2));
        $this->assertContains(Software::class, NonconformingOutput::readableItemtypes());

        // Élément non lisible : lien ignoré.
        $this->grant([Software::$rightname => 0]);
        $hidden = $this->newOutput(['itemtype' => Software::class, 'items_id' => $softwareId]);
        $this->assertSame(0, (int) $hidden->fields['items_id']);
        $this->assertNotContains(Software::class, NonconformingOutput::readableItemtypes());
        $this->grant([]);

        // Non-conformité non lisible (autre norme seulement) : refusée.
        $nc = new Nonconformity();
        $ncId = (int) $nc->add(['title' => 'NC 27001 seulement', 'entities_id' => 0]);
        ItemStandard::set(Nonconformity::class, $ncId, [StandardRules::ISO27001]);
        $this->grant([StandardRights::ISO27001 => 0]);
        $this->assertFalse($output->update(['id' => (int) $output->getID(), 'nonconformities_id' => $ncId]));
        $this->assertArrayNotHasKey($ncId, NonconformingOutput::nonconformityChoices());
        $this->grant([]);
        $this->assertArrayHasKey($ncId, NonconformingOutput::nonconformityChoices());

        // Élément de GLPI supprimé définitivement : le registre garde le produit, sans lien.
        $this->assertTrue($software->delete(['id' => $softwareId], true));
        NonconformingOutput::forgetItem($software);
        $this->assertTrue($output->getFromDB((int) $output->getID()));
        $this->assertSame('', $output->fields['itemtype']);
        $this->assertSame(0, (int) $output->fields['items_id']);
        NonconformingOutput::forgetItem(new Peripheral());
    }

    public function testANonconformityIsCreatedOnceAndShowsTheOutput(): void
    {
        $output = $this->newOutput([
            'quantity' => 'Lot 14', 'description' => 'Badges mal imprimes', 'users_id_decision' => $this->decider(),
        ]);
        $this->assertTrue($output->canCreateNonconformity());
        $ncId = $output->createNonconformity();
        $this->assertGreaterThan(0, $ncId);
        $this->assertSame($ncId, (int) $output->fields['nonconformities_id']);
        $this->assertSame([StandardRules::ISO9001], ItemStandard::of(Nonconformity::class, $ncId));
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame(NonconformingOutput::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertFalse($output->canCreateNonconformity());
        $this->assertSame(0, $output->createNonconformity(), 'Une seule non-conformité.');
        $this->assertNotNull(NonconformingOutput::readableNonconformity($ncId));

        // Onglet de la non-conformité.
        $this->assertSame([(int) $output->getID()], array_column(NonconformingOutput::forNonconformity($ncId), 'id'));
        ob_start();
        $this->assertTrue(NonconformingOutput::displayTabContentForItem($nc));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-nonconforming-output-tab', $html);
        $this->assertStringContainsString('Lot 14', $html);

        // La fiche s'affiche (gabarit compilé), avec la non-conformité liée.
        ob_start();
        $output->showForm((int) $output->getID());
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('nonconformities_id', $html);
        $this->assertStringContainsString('Badges mal imprimes', $html);

        // Sans le droit de créer une non-conformité, rien n'est créé.
        $other = $this->newOutput();
        $this->grant([SectionRights::IMPROVEMENT => READ]);
        $this->assertFalse($other->canCreateNonconformity());
        $this->assertSame(0, $other->createNonconformity());
    }

    public function testTheListIsLimitedToTheEntitiesOfTheSession(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1507 l5 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1507 l5 B ' . bin2hex(random_bytes(3)));
        $inA = $this->newOutput(['name' => 'Sortie A', 'entities_id' => $entityA]);
        $this->newOutput(['name' => 'Sortie B', 'entities_id' => $entityB]);
        $nc = new Nonconformity();
        $ncId = (int) $nc->add(['title' => 'NC commune 1507', 'entities_id' => 0, 'is_recursive' => 1]);
        global $DB;
        $DB->update(NonconformingOutputTables::TABLE, ['nonconformities_id' => $ncId], [
            'entities_id' => [$entityA, $entityB],
        ]);

        $both = NonconformingOutput::counts()[Rules::STATUS_OPEN];
        $_SESSION['glpiactiveentities'] = [$entityA];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA]);
        $this->assertSame(1, NonconformingOutput::counts()[Rules::STATUS_OPEN]);
        $this->assertLessThan($both, NonconformingOutput::counts()[Rules::STATUS_OPEN]);
        $this->assertSame([(int) $inA->getID()], array_column(NonconformingOutput::forNonconformity($ncId), 'id'));

        // La liste s'affiche (encadré compilé) ; liens filtrés par statut.
        ob_start();
        NonconformingOutput::showOverview();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-nonconforming-outputs', $html);
        $this->assertStringContainsString('criteria', NonconformingOutput::listUrl(Rules::STATUS_OPEN));
        $this->assertStringNotContainsString('criteria', NonconformingOutput::listUrl());
    }

    public function testSearchOptionsAndDisplayValues(): void
    {
        $ids = array_column((new NonconformingOutput())->rawSearchOptions(), 'id');
        foreach ([1, 2, NonconformingOutput::SEARCH_STATUS, NonconformingOutput::SEARCH_DECISION, 80] as $option) {
            $this->assertContains($option, $ids);
        }
        $status = NonconformingOutput::getSpecificValueToDisplay('status', ['status' => Rules::STATUS_DECIDED]);
        $this->assertStringContainsString('bg-blue-subtle', $status);
        $decision = NonconformingOutput::getSpecificValueToDisplay('decision', ['decision' => Rules::DECISION_SCRAP]);
        $this->assertStringContainsString('text-red-emphasis', $decision);
        $this->assertSame('', NonconformingOutput::getSpecificValueToDisplay('decision', ['decision' => '']));
        $select = NonconformingOutput::getSpecificValueToSelect('decision', 'criteria[0][value]', 'scrap');
        $this->assertStringContainsString('criteria[0][value]', $select);
        $this->assertStringContainsString(
            'name',
            (string) NonconformingOutput::getSpecificValueToSelect('status', 'name', ['status' => 'open'])
        );
        $this->assertSame(count(Rules::DECISIONS), count(NonconformingOutput::decisionLabels()));
        $this->assertSame(count(Rules::STATUSES), count(NonconformingOutput::statusLabels()));
        $this->assertArrayHasKey('nonconformingoutput', NonconformingOutputFeature::pageHelp());
        $this->assertSame('ti ti-package-off', NonconformingOutput::getIcon());

        // Fiche nouvelle (gabarit compilé), sans préremplissage.
        ob_start();
        (new NonconformingOutput())->showForm(-1);
        $this->assertStringContainsString('users_id_decision', (string) ob_get_clean());
    }

    public function testANonConformingCalibrationOffersAnOutput(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $asset = new Peripheral();
        $assetId = (int) $asset->add(['name' => 'Balance fictive l5', 'entities_id' => 0]);
        $this->assertTrue($asset->getFromDB($assetId));
        $planId = CalibrationPlan::savePlan($asset, ['periodicity_months' => 12]);
        $plan = CalibrationPlan::forAsset(Peripheral::class, $assetId);
        $this->assertNotNull($plan);
        $good = CalibrationPlan::addRecord($plan, ['calibration_date' => '2026-03-01', 'result' => 'conforming']);
        $bad = CalibrationPlan::addRecord($plan, ['calibration_date' => '2026-03-09', 'result' => 'nonconforming']);

        $this->assertSame([], NonconformingOutput::presetFromCalibration($good));
        $this->assertSame([], NonconformingOutput::presetFromCalibration(0));
        $preset = NonconformingOutput::presetFromCalibration($bad);
        $this->assertSame(Peripheral::class, $preset['itemtype']);
        $this->assertSame($assetId, $preset['items_id']);
        $this->assertSame($bad, $preset['calibrationrecords_id']);
        $this->assertStringContainsString('from_calibration=' . $bad, NonconformingOutput::fromCalibrationUrl($bad));
        $tab = CalibrationPlan::tabData($asset);
        $this->assertSame(NonconformingOutput::fromCalibrationUrl($bad), $tab['records'][0]['output_url']);
        $this->assertSame('', $tab['records'][1]['output_url']);

        // Fiche préremplie (rien n'est enregistré), puis l'élément garde son étalonnage d'origine.
        ob_start();
        (new NonconformingOutput())->showForm(-1, ['from_calibration' => $bad]);
        $this->assertStringContainsString('Balance fictive l5', (string) ob_get_clean());
        $output = $this->newOutput($preset);
        $this->assertSame($bad, (int) $output->fields['calibrationrecords_id']);
        ob_start();
        $output->showForm((int) $output->getID());
        $this->assertStringContainsString('ti-ruler-measure', (string) ob_get_clean());
        $fromGood = $this->newOutput(['calibrationrecords_id' => $good]);
        $this->assertSame(0, (int) $fromGood->fields['calibrationrecords_id']);

        // Sans la lecture des périphériques : rien n'est prérempli.
        $this->grant([Peripheral::$rightname => 0]);
        $this->assertSame([], NonconformingOutput::presetFromCalibration($bad));
        $this->grant([]);

        // Lot 4 : le matériel supprimé définitivement emporte son plan d'étalonnage.
        $this->assertTrue($asset->delete(['id' => $assetId], true));
        CalibrationPlan::forgetAsset($asset);
        $this->assertNull(CalibrationPlan::forAsset(Peripheral::class, $assetId));
        $this->assertSame([], CalibrationPlan::records($planId));
        CalibrationPlan::forgetAsset(new Software());
    }

    public function testOnlyQualityReadersWithTheStandardInTheEntityAreNotified(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1507 l5 notif A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1507 l5 notif B ' . bin2hex(random_bytes(3)));
        $allowed = $this->decider($entityA);
        $output = $this->newOutput([
            'entities_id' => $entityA, 'users_id_decision' => $allowed, 'quantity' => 'Lot 7',
        ]);
        $noQuality = $this->person([StandardRights::ISO9001 => READ], $entityA);
        $noStandard = $this->person([SectionRights::QUALITY => READ], $entityA);
        $otherEntity = $this->decider($entityB);

        $target = NotificationTarget::getInstance($output, NonconformingOutput::EVENT);
        $this->assertInstanceOf(NotificationTargetNonconformingOutput::class, $target);
        $event = NonconformingOutput::EVENT;
        $this->assertTrue((bool) $target->validateSendTo($event, ['users_id' => $allowed]));
        $this->assertFalse((bool) $target->validateSendTo($event, ['users_id' => $noQuality]));
        $this->assertFalse((bool) $target->validateSendTo($event, ['users_id' => $noStandard]));
        $this->assertFalse((bool) $target->validateSendTo($event, ['users_id' => $otherEntity]));
        $this->assertFalse((bool) $target->validateSendTo($event, ['users_id' => 0]));

        $target->addDataForTemplate($event);
        $this->assertSame('Lot 7', $target->data['##nonconformingoutput.quantity##']);
        $this->assertStringContainsString('nonconformingoutput.php', $target->data['##nonconformingoutput.listurl##']);
        $this->assertArrayHasKey($event, $target->getEvents());

        // Personne habilitée désignée : cible propre au plugin.
        $target->addAdditionalTargets($event);
        $this->assertArrayHasKey(
            Notification::USER_TYPE . '_' . NotificationTargetNonconformingOutput::TARGET_DECIDER,
            $target->notification_targets
        );

        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(NotificationTargetNonconformingOutput::canReceive($allowed, $output->fields));
    }

    public function testTheNotificationIsInstalledOnce(): void
    {
        global $DB;

        NonconformingOutputTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        NonconformingOutputTables::migrate(new \Migration('1.0.0'));
        $this->assertTrue($DB->tableExists(NonconformingOutputTables::TABLE));
        $this->assertSame(
            [NonconformingOutput::class, NotificationTargetNonconformingOutput::class],
            NonconformingOutputTables::pluginClasses()
        );
        $notification = new \Notification();
        $rows = $DB->request([
            'FROM' => 'glpi_notifications', 'WHERE' => ['itemtype' => NonconformingOutput::class],
        ]);
        foreach ($rows as $row) {
            $notification->delete(['id' => (int) $row['id']], true);
        }
        NonconformingOutputTables::seedNotification();
        NonconformingOutputTables::seedNotification();
        $where = ['itemtype' => NonconformingOutput::class, 'event' => NonconformingOutput::EVENT];
        $this->assertSame(1, $DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->count());
        $notificationId = (int) $DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->current()['id'];
        $this->assertSame(1, $DB->request([
            'FROM'  => 'glpi_notificationtargets',
            'WHERE' => [
                'notifications_id' => $notificationId,
                'items_id'         => NotificationTargetNonconformingOutput::TARGET_DECIDER,
            ],
        ])->count());
        $template = NonconformingOutputTables::template(static fn (string $msgid): string => $msgid);
        foreach (['##nonconformingoutput.name##', '##nonconformingoutput.url##'] as $tag) {
            $this->assertStringContainsString($tag, $template['content_text']);
        }
        $this->assertStringContainsString('##nonconformingoutput.name##', $template['subject']);
    }
}
