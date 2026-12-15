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
use GlpiPlugin\Grcmanager\Install\CalibrationTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Section\QualitySection;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NotificationTargetCalibrationPlan;
use GlpiPlugin\Grcmanager\Profile as GrcProfile;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Quality\CalibrationRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use NotificationTarget;
use Peripheral;
use Profile;
use Profile_User;
use ProfileRight;

/**
 * Issue #1507 (lot 4) : équipements de surveillance et de mesure (ISO 9001, 7.1.5). Droit de la
 * rubrique « Qualité », accès à ISO 9001 et norme active exigés ensemble ; création du droit pour le
 * seul Super-Admin ; plan, étalonnages, échéance et non-conformité ; liste limitée aux entités ;
 * alerte et destinataires vérifiés. Données fictives ; aucun libellé comparé.
 */
final class CalibrationPlanTest extends GrcmanagerIntegrationTestCase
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
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
    }

    /**
     * Session : droits complets de la rubrique, de la norme, des périphériques et des non-conformités,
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
            'document'                 => ALLSTANDARDRIGHT,
        ] + $_SESSION['glpiactiveprofile'];
    }

    private function peripheral(int $entityId = 0, string $name = 'Balance fictive 1507'): Peripheral
    {
        $item = new Peripheral();
        $id = (int) $item->add(['name' => $name, 'entities_id' => $entityId]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    private function plan(Peripheral $asset, array $input = []): CalibrationPlan
    {
        $id = CalibrationPlan::savePlan($asset, $input + ['periodicity_months' => 12, 'alert_days' => 30]);
        $this->assertGreaterThan(0, $id);
        $plan = CalibrationPlan::forAsset(Peripheral::class, (int) $asset->getID());
        $this->assertNotNull($plan);

        return $plan;
    }

    public function testQualityRightStandardAccessAndActiveStandardAreAllRequired(): void
    {
        $asset = $this->peripheral();
        $this->assertTrue(CalibrationPlan::canView());
        $this->assertTrue(CalibrationPlan::canViewAsset($asset));
        $this->assertNotEmpty(CalibrationPlan::getMenuContent());
        $this->assertNotSame('', (new CalibrationPlan())->getTabNameForItem($asset));
        ActiveStandards::checkFor(CalibrationPlan::class);

        // Sans le droit de la rubrique.
        $this->grant([SectionRights::QUALITY => 0]);
        $this->assertFalse(CalibrationPlan::canView());
        $this->assertSame('', (new CalibrationPlan())->getTabNameForItem($asset));
        $this->assertFalse(CalibrationPlan::displayTabContentForItem($asset));

        // Sans l'accès à ISO 9001.
        $this->grant([StandardRights::ISO9001 => 0]);
        $this->assertFalse(CalibrationPlan::canView());
        $this->assertFalse(CalibrationPlan::canCreate());
        $this->assertEmpty(CalibrationPlan::getMenuContent());
        try {
            ActiveStandards::checkFor(CalibrationPlan::class);
            $this->fail('Sans accès à la norme, la page doit être refusée.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertNotEmpty($exception->getMessageToDisplay());
        }

        // Sans la lecture des périphériques.
        $this->grant([Peripheral::$rightname => 0]);
        $this->assertTrue(CalibrationPlan::canView());
        $this->assertFalse(CalibrationPlan::canViewAsset($asset));

        // Norme ISO 9001 inactive : rien n'apparaît, même avec tous les droits.
        $this->grant([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(CalibrationPlan::canView());
        $this->assertEmpty(CalibrationPlan::getMenuContent());
        $this->assertSame('', (new CalibrationPlan())->getTabNameForItem($asset));
        $this->assertNotContains(SectionRights::QUALITY, array_column(GrcProfile::getRightsMatrix(), 'field'));
        // La rubrique sort du menu : aucune entrée menant à un refus.
        $this->assertFalse(QualitySection::enabled());
        $this->assertNotContains(CalibrationPlan::class, Sections::menuToAdd()[Sections::GRC] ?? []);
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(CalibrationPlan::class);
    }

    public function testTheSectionAndTheProfileRowFollowTheStandard(): void
    {
        $this->assertSame(SectionRights::QUALITY, QualitySection::right());
        $this->assertSame(CalibrationPlan::class, QualitySection::parent());
        $this->assertSame(StandardRules::ISO9001, SectionRights::standard(SectionRights::QUALITY));
        $this->assertSame('', SectionRights::standard(SectionRights::RISK));
        $this->assertSame('', SectionRights::source(SectionRights::QUALITY));
        $this->assertContains(SectionRights::QUALITY, array_column(GrcProfile::getRightsMatrix(), 'field'));
        $this->assertTrue(QualitySection::enabled());
        $this->assertContains(CalibrationPlan::class, Sections::menuToAdd()[Sections::GRC] ?? []);
    }

    public function testTheQualityRightIsGivenToTheSuperAdminOnly(): void
    {
        global $DB;

        $general = (int) (new Profile())->add([
            'name' => 'PHPUnit 1507 gestion ' . mt_rand(), 'interface' => 'central',
        ]);
        ProfileRight::updateProfileRights($general, [
            Installer::RIGHT_NAME => ALLSTANDARDRIGHT, Installer::SENSITIVE_RIGHT => ALLSTANDARDRIGHT,
        ]);
        $DB->delete('glpi_profilerights', ['name' => SectionRights::QUALITY]);

        SectionRightsTables::migrate(new \Migration('1.0.0'));
        SectionRightsTables::migrate(new \Migration('1.0.0'));

        $granted = [];
        $rows = $DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => SectionRights::QUALITY]]);
        foreach ($rows as $row) {
            if ((int) $row['rights'] !== 0) {
                $granted[(int) $row['profiles_id']] = (int) $row['rights'];
            }
        }
        $superAdmin = (int) $DB->request([
            'SELECT' => ['id'], 'FROM' => 'glpi_profiles', 'WHERE' => ['name' => 'Super-Admin'],
        ])->current()['id'];
        $this->assertSame([$superAdmin => ALLSTANDARDRIGHT], $granted);
    }

    public function testRecordsComputeTheDueDateAndANonconformityIsOffered(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $asset = $this->peripheral();
        $plan = $this->plan($asset, ['next_due_date' => '2026-03-20', 'periodicity_months' => 6]);
        $this->assertSame(CalibrationRules::STATUS_DUE_SOON, $plan->currentStatus());

        // Date future refusée.
        $this->assertSame(0, CalibrationPlan::addRecord($plan, ['calibration_date' => '2026-04-01']));
        $ok = CalibrationPlan::addRecord($plan, [
            'calibration_date' => '2026-03-05', 'result' => 'conforming', 'performer' => 'Labo fictif',
            'documents_id' => 999999,
        ]);
        $this->assertGreaterThan(0, $ok);
        $this->assertSame('2026-09-05', $plan->fields['next_due_date']);
        $this->assertSame(CalibrationRules::STATUS_OK, $plan->currentStatus());
        $this->assertSame(0, (int) CalibrationPlan::records((int) $plan->getID())[0]['documents_id']);
        $this->assertSame(0, CalibrationPlan::createNonconformity($plan, $ok), 'Résultat conforme : pas de NC.');

        // La première échéance n'est plus modifiable une fois un étalonnage enregistré.
        CalibrationPlan::savePlan($asset, ['periodicity_months' => 6, 'next_due_date' => '2030-01-01']);
        $plan->getFromDB((int) $plan->getID());
        $this->assertSame('2026-09-05', $plan->fields['next_due_date']);

        $bad = CalibrationPlan::addRecord($plan, [
            'calibration_date' => '2026-03-09', 'result' => 'nonconforming', 'due_date' => '2026-04-01',
            'certificate_reference' => 'CERT-1507',
        ]);
        $this->assertSame('2026-04-01', $plan->fields['next_due_date']);
        $this->assertSame(CalibrationRules::RESULT_NONCONFORMING, $plan->fields['last_result']);
        $tab = CalibrationPlan::tabData($asset);
        $this->assertSame(CalibrationRules::STATUS_NONCONFORMING, $tab['plan']['status']);
        $this->assertTrue($tab['records'][0]['needs_nc']);
        $this->assertTrue($tab['can_nc']);

        $ncId = CalibrationPlan::createNonconformity($plan, $bad);
        $this->assertGreaterThan(0, $ncId);
        $this->assertSame([StandardRules::ISO9001], ItemStandard::of(Nonconformity::class, $ncId));
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame(CalibrationPlan::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertSame(0, CalibrationPlan::createNonconformity($plan, $bad), 'Une seule non-conformité.');
        $this->assertFalse(CalibrationPlan::tabData($asset)['records'][0]['needs_nc']);

        // L'onglet s'affiche (gabarit compilé), avec le bouton de la non-conformité déjà créée en lien.
        ob_start();
        $this->assertTrue(CalibrationPlan::displayTabContentForItem($asset));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-calibration-tab', $html);
        $this->assertStringContainsString('CERT-1507', $html);

        // Retirer le dernier étalonnage rend l'échéance du précédent.
        $this->assertTrue(CalibrationPlan::deleteRecord($plan, $bad));
        $this->assertFalse(CalibrationPlan::deleteRecord($plan, $bad));
        $this->assertSame('2026-09-05', $plan->fields['next_due_date']);

        // Sans droit de créer une non-conformité, rien n'est créé.
        $again = CalibrationPlan::addRecord($plan, [
            'calibration_date' => '2026-03-10', 'result' => 'nonconforming',
        ]);
        $this->grant([SectionRights::IMPROVEMENT => READ]);
        $this->assertSame(0, CalibrationPlan::createNonconformity($plan, $again));

        // Supprimer le plan emporte son historique.
        $this->assertTrue($plan->delete(['id' => (int) $plan->getID()], true));
        $this->assertSame([], CalibrationPlan::records((int) $plan->getID()));
    }

    public function testTheListIsLimitedToTheEntitiesOfTheSession(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $entityA = $this->createTestEntity(0, 'PHPUnit 1507 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1507 B ' . bin2hex(random_bytes(3)));
        $inA = $this->plan($this->peripheral($entityA, 'Pied a coulisse A'), ['next_due_date' => '2026-03-01']);
        $inB = $this->plan($this->peripheral($entityB, 'Pied a coulisse B'), ['next_due_date' => '2026-03-15']);
        $this->assertSame($entityA, (int) $inA->fields['entities_id'], 'Entité du matériel.');

        $_SESSION['glpiactiveentities'] = [$entityA];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA]);
        $ids = array_column(CalibrationPlan::dueList(), 'id');
        $this->assertContains((int) $inA->getID(), $ids);
        $this->assertNotContains((int) $inB->getID(), $ids);
        $overdue = CalibrationPlan::dueList(CalibrationRules::STATUS_OVERDUE);
        $this->assertSame([(int) $inA->getID()], array_column($overdue, 'id'));
        $this->assertSame(0, CalibrationPlan::counts($overdue)[CalibrationRules::STATUS_OK]);
        $this->assertSame([], CalibrationPlan::dueList(CalibrationRules::STATUS_OK));

        $_SESSION['glpiactiveentities'] = [$entityA, $entityB];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA, $entityB]);
        $rows = CalibrationPlan::dueList();
        $positions = array_flip(array_column($rows, 'id'));
        $this->assertLessThan($positions[(int) $inB->getID()], $positions[(int) $inA->getID()], 'Retard en tête.');

        // La page de la liste s'affiche (gabarit compilé).
        $html = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
            '@grcmanager/calibration_due_list.html.twig',
            [
                'rows' => $rows, 'counts' => CalibrationPlan::counts($rows), 'status' => '',
                'labels' => CalibrationPlan::statusLabels(), 'url' => CalibrationPlan::getSearchURL(),
                'styles' => array_map(
                    static fn (string $key): array => CalibrationRules::statusStyle($key),
                    array_combine(CalibrationRules::STATUSES, CalibrationRules::STATUSES)
                ),
                'itemtypes' => [],
            ]
        );
        $this->assertStringContainsString('Pied a coulisse B', $html);

        // Matériel supprimé définitivement : la ligne disparaît.
        $gone = $this->plan($this->peripheral($entityA, 'Pied a coulisse C'));
        $this->assertTrue((new Peripheral())->delete(['id' => (int) $gone->fields['items_id']], true));
        $this->assertNotContains((int) $gone->getID(), array_column(CalibrationPlan::dueList(), 'id'));

        // Type de matériel non lisible : la ligne disparaît.
        $this->grant([Peripheral::$rightname => 0]);
        $this->assertNotContains((int) $inA->getID(), array_column(CalibrationPlan::dueList(), 'id'));
    }

    /** Profil de $rights dans l'entité $entityId pour un nouvel utilisateur. */
    private function recipient(array $rights, int $entityId): int
    {
        $profileId = (int) (new Profile())->add(['name' => 'PHPUnit 1507 ' . mt_rand(), 'interface' => 'central']);
        ProfileRight::updateProfileRights($profileId, $rights);
        $usersId = $this->createTestUser('Qualite', 'Destinataire1507');
        global $DB;
        $DB->delete(Profile_User::getTable(), ['users_id' => $usersId]);
        (new Profile_User())->add([
            'users_id' => $usersId, 'profiles_id' => $profileId, 'entities_id' => $entityId, 'is_recursive' => 0,
        ]);

        return $usersId;
    }

    public function testOnlyQualityReadersWithTheStandardInTheEntityAreNotified(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1507 notif A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1507 notif B ' . bin2hex(random_bytes(3)));
        $plan = $this->plan($this->peripheral($entityA), ['next_due_date' => '2026-03-01']);
        $both = [SectionRights::QUALITY => READ, StandardRights::ISO9001 => READ];
        $allowed = $this->recipient($both, $entityA);
        $noQuality = $this->recipient(
            [StandardRights::ISO9001 => READ, Installer::RIGHT_NAME => ALLSTANDARDRIGHT],
            $entityA
        );
        $noStandard = $this->recipient([SectionRights::QUALITY => READ], $entityA);
        $otherEntity = $this->recipient($both, $entityB);

        $target = NotificationTarget::getInstance($plan, CalibrationPlan::EVENT);
        $this->assertInstanceOf(NotificationTargetCalibrationPlan::class, $target);
        $this->assertTrue((bool) $target->validateSendTo(CalibrationPlan::EVENT, ['users_id' => $allowed]));
        $this->assertFalse((bool) $target->validateSendTo(CalibrationPlan::EVENT, ['users_id' => $noQuality]));
        $this->assertFalse((bool) $target->validateSendTo(CalibrationPlan::EVENT, ['users_id' => $noStandard]));
        $this->assertFalse((bool) $target->validateSendTo(CalibrationPlan::EVENT, ['users_id' => $otherEntity]));
        $this->assertFalse((bool) $target->validateSendTo(CalibrationPlan::EVENT, ['users_id' => 0]));

        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(NotificationTargetCalibrationPlan::canReceive($allowed, $plan->fields));
    }

    public function testTheTaskWarnsOncePerStatusAndNotWhenTheStandardIsInactive(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $plan = $this->plan($this->peripheral(), ['next_due_date' => '2026-03-01']);
        $quiet = $this->plan($this->peripheral(0, 'Thermometre fictif 1507'), ['next_due_date' => '2027-01-01']);

        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertSame(0, CalibrationPlan::runAlerts());
        $plan->getFromDB((int) $plan->getID());
        $this->assertSame('', $plan->fields['last_alert_status']);

        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        CalibrationPlan::runAlerts();
        $plan->getFromDB((int) $plan->getID());
        $quiet->getFromDB((int) $quiet->getID());
        $this->assertSame(CalibrationRules::STATUS_OVERDUE, $plan->fields['last_alert_status']);
        $this->assertSame('2026-03-10', $plan->fields['date_last_alert']);
        $this->assertSame('', $quiet->fields['last_alert_status']);

        // Deuxième passage le même jour : pas de nouvelle alerte.
        $this->freezeClock((int) strtotime('2026-03-20 09:00:00'));
        CalibrationPlan::runAlerts();
        $plan->getFromDB((int) $plan->getID());
        $this->assertSame('2026-03-10', $plan->fields['date_last_alert']);

        // Un nouvel étalonnage remet l'alerte à zéro.
        CalibrationPlan::addRecord($plan, ['calibration_date' => '2026-03-20', 'result' => 'adjusted']);
        $this->assertSame('', $plan->fields['last_alert_status']);
        $this->assertSame(CalibrationRules::STATUS_OK, $plan->currentStatus());

        $this->assertSame(['description'], array_keys(CalibrationPlan::cronInfo(CalibrationPlan::CRON_NAME)));
        $this->assertSame([], CalibrationPlan::cronInfo('autre'));
    }

    public function testTheNotificationIsInstalledOnceWithItsTags(): void
    {
        global $DB;

        // Installation rejouée : tables gardées, notification recréée une seule fois si elle manque.
        CalibrationTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        CalibrationTables::migrate(new \Migration('1.0.0'));
        $this->assertTrue($DB->tableExists(CalibrationTables::PLANS));
        $this->assertTrue($DB->tableExists(CalibrationTables::RECORDS));
        $this->assertSame(
            [CalibrationPlan::class, NotificationTargetCalibrationPlan::class],
            CalibrationTables::pluginClasses()
        );
        $notification = new \Notification();
        $rows = $DB->request(['FROM' => 'glpi_notifications', 'WHERE' => ['itemtype' => CalibrationPlan::class]]);
        foreach ($rows as $row) {
            $notification->delete(['id' => (int) $row['id']], true);
        }
        $template = new \NotificationTemplate();
        $rows = $DB->request([
            'FROM' => 'glpi_notificationtemplates', 'WHERE' => ['itemtype' => CalibrationPlan::class],
        ]);
        foreach ($rows as $row) {
            $template->delete(['id' => (int) $row['id']], true);
        }

        CalibrationTables::seedNotification();
        CalibrationTables::seedNotification();
        $where = ['itemtype' => CalibrationPlan::class, 'event' => CalibrationPlan::EVENT];
        $this->assertSame(1, $DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->count());
        $template = CalibrationTables::template(static fn (string $msgid): string => $msgid);
        foreach (['##calibration.item##', '##calibration.duedate##', '##calibration.url##'] as $tag) {
            $this->assertStringContainsString($tag, $template['content_text']);
        }
        $this->assertStringContainsString('##calibration.status##', $template['subject']);
        $notificationId = (int) $DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->current()['id'];
        $this->assertSame(1, $DB->request([
            'FROM'  => 'glpi_notificationtargets',
            'WHERE' => [
                'notifications_id' => $notificationId,
                'items_id'         => NotificationTargetCalibrationPlan::TARGET_RESPONSIBLE,
            ],
        ])->count());
        $templateId = (int) $DB->request([
            'FROM' => 'glpi_notificationtemplates', 'WHERE' => ['itemtype' => CalibrationPlan::class],
        ])->current()['id'];
        $this->assertSame(
            1 + count(\GlpiPlugin\Grcmanager\Services\Notification\NotificationTemplateDefaults::LANGUAGES),
            $DB->request([
                'FROM'  => 'glpi_notificationtemplatetranslations',
                'WHERE' => ['notificationtemplates_id' => $templateId],
            ])->count()
        );

        $plan = $this->plan($this->peripheral(), ['next_due_date' => '2026-03-01']);
        $target = NotificationTarget::getInstance($plan, CalibrationPlan::EVENT);
        $this->assertNotFalse($target);
        $target->addDataForTemplate(CalibrationPlan::EVENT);
        $this->assertNotSame('', $target->data['##calibration.item##']);
        $this->assertStringContainsString('calibrationplan.php', $target->data['##calibration.listurl##']);
        $this->assertArrayHasKey(CalibrationPlan::EVENT, $target->getEvents());
    }
}
