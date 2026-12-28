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

use Config;
use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\Block\CrisisAlertBlock;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\CrisisAlert;
use GlpiPlugin\Grcmanager\CrisisExercise;
use GlpiPlugin\Grcmanager\CrisisMessageRecipient;
use GlpiPlugin\Grcmanager\CrisisMessageTemplate;
use GlpiPlugin\Grcmanager\Install\CrisisAlertTables as Tables;
use GlpiPlugin\Grcmanager\NotificationTargetCrisisAlert;
use GlpiPlugin\Grcmanager\Services\Continuity\CrisisAlertRules as Rules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;

/**
 * Issue #1897 : alerte de crise avec accusé de réception et cascade. Désactivée par défaut, droits,
 * confirmation, une seule alerte et un seul message par personne, réponse par soi-même, suite automatique
 * bornée, arrêt, mesure de la mobilisation. Données fictives ; aucun libellé traduit n'est comparé.
 */
final class CrisisAlertTest extends GrcmanagerIntegrationTestCase
{
    private const PHONE = '0100001897';

    /** @var array<string, mixed> */
    private array $savedConfig = [];
    /** @var array<string, mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        global $CFG_GLPI, $DB;

        parent::setUp();
        foreach (['use_notifications', 'notifications_mailing'] as $key) {
            $this->savedConfig[$key] = $CFG_GLPI[$key] ?? 0;
            $CFG_GLPI[$key] = 1;
        }
        $this->savedSession = $_SESSION;
        $DB->delete(Tables::RECIPIENTS, ['id' => ['>', 0]]);
        $DB->delete(Tables::ALERTS, ['id' => ['>', 0]]);
        Config::deleteConfigurationValues(CrisisAlert::CONFIG_CONTEXT, CrisisAlert::CONFIG_KEYS);
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        foreach ($this->savedConfig as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        $_SESSION = $this->savedSession;
        Config::deleteConfigurationValues(CrisisAlert::CONFIG_CONTEXT, CrisisAlert::CONFIG_KEYS);
        parent::tearDown();
    }

    private function enable(): void
    {
        CrisisAlert::saveSettings(['enabled' => '1', 'delay' => '10']);
        $this->assertTrue(CrisisAlert::isEnabled());
    }

    /** Compte fictif avec un profil sans droit sur le plugin dans l'entité racine. */
    private function person(string $name, bool $withProfile = true): int
    {
        global $DB;

        $usersId = $this->createTestUser($name, 'Alerte1897', ['mobile' => self::PHONE]);
        $DB->delete('glpi_profiles_users', ['users_id' => $usersId]);
        if ($withProfile) {
            $profilesId = (int) (new \Profile())->add(['name' => 'Profil 1897 ' . $name, 'interface' => 'helpdesk']);
            $DB->insert('glpi_profiles_users', [
                'users_id' => $usersId, 'profiles_id' => $profilesId, 'entities_id' => 0, 'is_recursive' => 0,
            ]);
        }
        $DB->insert('glpi_useremails', [
            'users_id' => $usersId, 'email' => self::email($name), 'is_default' => 1,
        ]);

        return $usersId;
    }

    private static function email(string $name): string
    {
        return strtolower($name) . '.1897@example.org';
    }

    /**
     * Modèle avec un titulaire par entrée, puis ses suppléants.
     *
     * @param list<list<int>> $chains
     */
    private function template(array $chains): int
    {
        $id = (int) (new CrisisMessageTemplate())->add([
            'name' => 'Modele 1897', 'situation' => 'ransomware', 'stage' => 'first', 'audience' => 'internal',
            'subject' => 'Objet 1897', 'body' => 'Texte 1897', 'is_active' => 1,
        ]);
        $this->assertGreaterThan(0, $id);
        foreach ($chains as $people) {
            $principal = 0;
            foreach ($people as $usersId) {
                $row = (int) (new CrisisMessageRecipient())->add([
                    CrisisMessageRecipient::TEMPLATE_FK => $id, 'itemtype' => 'User', 'items_id' => $usersId,
                    'deputy_of' => $principal,
                ]);
                $principal = $principal ?: $row;
            }
        }

        return $id;
    }

    private function exercise(): CrisisExercise
    {
        $exercise = new CrisisExercise();
        $this->assertTrue($exercise->getFromDB(CrisisExercise::launch('ransomware')));

        return $exercise;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function input(CrisisExercise|ContinuityPlan $source, int $templateId, array $input = []): array
    {
        return $input + [
            CrisisMessageRecipient::TEMPLATE_FK => $templateId,
            'subject' => 'Objet 1897', 'message' => 'Texte 1897', 'delay' => '10', 'confirm' => '1',
            'chains'  => array_column(CrisisAlert::prepareData($source, $templateId)['chains'], 'key'),
        ];
    }

    private function launch(
        CrisisExercise|ContinuityPlan $source,
        int $templateId,
        array $input = []
    ): CrisisAlert {
        $id = CrisisAlert::launch($source, self::input($source, $templateId, $input));
        $this->assertIsInt($id, (string) $id);
        $alert = new CrisisAlert();
        $this->assertTrue($alert->getFromDB($id));

        return $alert;
    }

    private function queued(string $name): int
    {
        return countElementsInTable('glpi_queuednotifications', [
            'itemtype' => CrisisAlert::class, 'recipient' => self::email($name),
        ]);
    }

    private function answerAs(int $usersId, CrisisAlert $alert, string $answer): bool
    {
        $current = $_SESSION['glpiID'];
        $_SESSION['glpiID'] = $usersId;
        try {
            return $alert->answer($answer);
        } finally {
            $_SESSION['glpiID'] = $current;
        }
    }

    private static function stateOf(CrisisAlert $alert, int $usersId): string
    {
        global $DB;

        return (string) ($DB->request([
            'FROM'  => Tables::RECIPIENTS,
            'WHERE' => [Tables::ALERT_FK => $alert->getID(), 'users_id' => $usersId],
        ])->current()['state'] ?? '');
    }

    public function testDisabledByDefault(): void
    {
        $exercise = $this->exercise();
        $templateId = $this->template([[$this->person('Titulaire')]]);
        $this->assertFalse(CrisisAlert::isEnabled());
        $this->assertNull(CrisisAlert::panel($exercise));
        $this->assertIsString(CrisisAlert::launch($exercise, self::input($exercise, $templateId)));
        $this->assertSame(0, countElementsInTable(Tables::ALERTS));
        $this->assertSame(0, CrisisAlert::runCascades());

        $task = new CronTask();
        $cron = ['itemtype' => CrisisAlert::class, 'name' => CrisisAlert::CRON_NAME];
        $this->assertTrue($task->getFromDBByCrit($cron));
        $this->enable();
        $task->getFromDBByCrit($cron);
        $this->assertSame(CronTask::STATE_WAITING, (int) $task->fields['state']);
        CrisisAlert::saveSettings([]);
        $task->getFromDBByCrit($cron);
        $this->assertSame(CronTask::STATE_DISABLE, (int) $task->fields['state']);
    }

    public function testLaunchNeedsRightConfirmationAndPeople(): void
    {
        $this->enable();
        $exercise = $this->exercise();
        $templateId = $this->template([[$this->person('Titulaire')]]);
        $input = self::input($exercise, $templateId);

        $this->assertIsString(CrisisAlert::launch($exercise, ['confirm' => ''] + $input));
        $this->assertIsString(CrisisAlert::launch($exercise, ['chains' => ['list:999999', 'plan:owner']] + $input));
        $this->assertIsString(CrisisAlert::launch($exercise, ['message' => ' '] + $input));
        $right = $_SESSION['glpiactiveprofile'][CrisisAlert::RIGHTNAME];
        $_SESSION['glpiactiveprofile'][CrisisAlert::RIGHTNAME] = READ;
        $this->assertTrue(CrisisAlert::canRead($exercise));
        $this->assertFalse(CrisisAlert::canManage($exercise));
        $this->assertSame('', CrisisAlert::panel($exercise)['prepare_url']);
        $this->assertIsString(CrisisAlert::launch($exercise, $input));
        $_SESSION['glpiactiveprofile'][CrisisAlert::RIGHTNAME] = 0;
        $this->assertFalse(CrisisAlert::canRead($exercise));
        $this->assertNull(CrisisAlert::panel($exercise));
        $_SESSION['glpiactiveprofile'][CrisisAlert::RIGHTNAME] = $right;
        $this->assertSame(0, countElementsInTable(Tables::ALERTS));
        $this->assertSame(0, $this->queued('Titulaire'), 'Aucun refus n\'envoie de message.');

        // Pas d'accès générique (API, actions en masse).
        $this->assertFalse(CrisisAlert::canView());
        $this->assertFalse(CrisisAlert::canCreate());
        $this->assertFalse(CrisisAlert::canUpdate());
    }

    public function testCascadeCallsEachPersonOnceAndStopsOnConfirmation(): void
    {
        global $DB;

        $now = $this->freezeClock();
        $this->enable();
        $exercise = $this->exercise();
        $titular = $this->person('Titulaire');
        $deputy = $this->person('Suppleant');
        $second = $this->person('Second');
        $stranger = $this->person('Etranger', false);
        $templateId = $this->template([[$titular, $deputy, $second], [$stranger]]);
        $prepared = CrisisAlert::prepareData($exercise, $templateId);
        $this->assertCount(1, $prepared['chains'], 'Sans profil dans l\'entité : écarté.');
        $this->assertSame(1, $prepared['excluded']);
        $this->assertTrue($prepared['exercise']);

        $alert = $this->launch($exercise, $templateId, ['auto' => '1']);
        $this->assertSame([1, 0, 0], [
            $this->queued('Titulaire'), $this->queued('Suppleant'), $this->queued('Etranger'),
        ]);
        $this->assertSame(1, (int) $alert->fields['is_exercise']);
        $this->assertIsString(
            CrisisAlert::launch($exercise, self::input($exercise, $templateId)),
            'Une seule à la fois.'
        );

        // Avant le délai : rien. Après : le suppléant, une seule fois.
        $this->assertSame(0, CrisisAlert::runCascades());
        $this->freezeClock($now + 600);
        $this->assertSame(1, CrisisAlert::runCascades());
        $this->assertSame(0, CrisisAlert::runCascades(), 'Pas d\'appel répété.');
        $this->assertSame([1, 1, 0], [
            $this->queued('Titulaire'), $this->queued('Suppleant'), $this->queued('Second'),
        ]);

        // Le suppléant confirme : la cascade s'arrête. Il se dédit : elle reprend.
        $this->assertFalse($this->answerAs($second, $alert, Rules::AVAILABLE), 'Pas encore appelé.');
        $this->assertFalse($this->answerAs($deputy, $alert, 'autre'));
        $this->assertTrue($this->answerAs($deputy, $alert, Rules::RECEIVED));
        $this->freezeClock($now + 3600);
        $this->assertSame(0, CrisisAlert::runCascades());
        $this->assertTrue($this->answerAs($deputy, $alert, Rules::UNAVAILABLE));
        $this->assertSame(1, CrisisAlert::runCascades());
        $this->assertSame(1, $this->queued('Second'));

        // Journal d'audit : étapes tracées, aucun numéro ; rien non plus dans les courriels.
        $details = '';
        foreach ($DB->request(['FROM' => AuditLog::getTable(), 'WHERE' => ['action' => 'crisis_alert']]) as $row) {
            $details .= $row['details'];
        }
        foreach (['launch', 'call', 'answer'] as $step) {
            $this->assertStringContainsString('"' . $step . '"', $details);
        }
        $this->assertStringNotContainsString(self::PHONE, $details);
        $where = ['itemtype' => CrisisAlert::class];
        foreach ($DB->request(['FROM' => 'glpi_queuednotifications', 'WHERE' => $where]) as $row) {
            $this->assertStringNotContainsString(self::PHONE, $row['body_text'] . $row['body_html']);
            $this->assertStringContainsString('crisisalert.form.php?id=' . $alert->getID(), $row['body_text']);
        }
    }

    public function testManualCascadeAndStop(): void
    {
        $now = $this->freezeClock();
        $this->enable();
        $exercise = $this->exercise();
        $titular = $this->person('Titulaire');
        $deputy = $this->person('Suppleant');
        $alert = $this->launch($exercise, $this->template([[$titular, $deputy]]));

        $this->freezeClock($now + 3600);
        $this->assertSame(0, CrisisAlert::runCascades(), 'Sans suite automatique, une personne doit cliquer.');
        $this->assertSame(1, $alert->callNext(0));
        $this->assertSame(0, $alert->callNext(0), 'Plus personne à appeler.');
        $this->assertTrue($alert->stop());
        $this->assertFalse($alert->stop());
        $this->assertFalse($this->answerAs($titular, $alert, Rules::AVAILABLE), 'Alerte terminée.');
        $this->assertSame([], CrisisAlert::forUser($titular, true));
        $this->assertSame(Rules::NOTIFIED, self::stateOf($alert, $titular));
    }

    public function testStoppedClosedOrExpiredAlertCallsNobody(): void
    {
        $now = $this->freezeClock();
        $this->enable();
        $people = [$this->person('Titulaire'), $this->person('Suppleant')];
        $templateId = $this->template([$people]);

        $exercise = $this->exercise();
        $stopped = $this->launch($exercise, $templateId, ['auto' => '1']);
        $stopped->stop();
        $expired = $this->launch($exercise, $templateId, ['auto' => '1']);
        $other = $this->exercise();
        $closed = $this->launch($other, $templateId, ['auto' => '1']);
        $other->update(['id' => $other->getID(), 'ended_at' => $_SESSION['glpi_currenttime']]);
        $sent = $this->queued('Suppleant');

        $this->freezeClock($now + Rules::MAX_HOURS * 3600);
        $this->assertSame(0, CrisisAlert::runCascades());
        $this->assertSame($sent, $this->queued('Suppleant'));
        $expired->getFromDB($expired->getID());
        $closed->getFromDB($closed->getID());
        $this->assertSame(Rules::END_EXPIRED, $expired->fields['end_reason']);
        $this->assertSame(Rules::END_CLOSED, $closed->fields['end_reason']);
    }

    public function testAnswerIsPersonalAndShownInMySpace(): void
    {
        $this->enable();
        $exercise = $this->exercise();
        $titular = $this->person('Titulaire');
        $other = $this->person('Autre');
        $alert = $this->launch($exercise, $this->template([[$titular]]));

        $this->assertFalse($this->answerAs($other, $alert, Rules::AVAILABLE));
        $mine = static fn (int $id): array => array_filter(
            MySpaceProvider::items($id, date('Y-m-d')),
            static fn (array $item): bool => $item['source'] === 'crisis_alert'
        );
        $this->assertCount(1, $mine($titular));
        $this->assertCount(0, $mine($other));

        // Identité prise par un administrateur : refus.
        $_SESSION['impersonator_id'] = 2;
        $this->assertFalse($this->answerAs($titular, $alert, Rules::AVAILABLE));
        unset($_SESSION['impersonator_id']);
        $this->assertSame(Rules::NOTIFIED, self::stateOf($alert, $titular));

        $this->assertTrue($this->answerAs($titular, $alert, Rules::AVAILABLE));
        $this->assertCount(0, $mine($titular));
        $this->assertCount(1, CrisisAlert::forUser($titular, false));
    }

    public function testPersonInTwoChainsReceivesOneMessage(): void
    {
        $this->enable();
        $titular = $this->person('Titulaire');
        $deputy = $this->person('Suppleant');
        $templateId = $this->template([[$titular, $deputy]]);
        $plan = new ContinuityPlan();
        $planId = (int) $plan->add([
            'name' => 'Plan 1897', 'plan_type' => 'pca', 'entities_id' => 0, 'users_id' => $deputy,
        ]);
        $this->assertTrue($plan->getFromDB($planId));

        $this->assertIsString(
            CrisisAlert::launch($plan, self::input($plan, $templateId)),
            'Exercice ou alerte réelle : à dire pour un plan.'
        );
        $alert = $this->launch($plan, $templateId, ['kind' => 'real']);
        $this->assertSame(0, (int) $alert->fields['is_exercise']);
        $this->assertSame(1, $this->queued('Suppleant'));
        $this->assertSame(0, $alert->callNext(1), 'Déjà appelé comme responsable du plan : aucun second message.');
        $this->assertSame(1, $this->queued('Suppleant'));
        $this->assertNotSame('', (new CrisisAlert())->getTabNameForItem($plan));

        CrisisAlert::saveSettings([]);
        $this->assertSame('', (new CrisisAlert())->getTabNameForItem($plan), 'Fonction désactivée.');

        // Compte puis plan supprimés définitivement.
        CrisisAlert::forgetUser($titular);
        $this->assertSame(0, countElementsInTable(Tables::RECIPIENTS, ['users_id' => $titular]));
        $this->assertTrue($plan->delete(['id' => $planId], true));
        $this->assertSame(0, countElementsInTable(Tables::ALERTS));
        $this->assertSame(0, countElementsInTable(Tables::RECIPIENTS));
    }

    public function testFollowUpShowsPhonesOnlyToManagersAndReportHasNoName(): void
    {
        $this->enable();
        $exercise = $this->exercise();
        $titular = $this->person('Titulaire');
        $alert = $this->launch($exercise, $this->template([[$titular]]));
        $this->assertTrue($this->answerAs($titular, $alert, Rules::AVAILABLE));
        $render = static fn (): string => TemplateRenderer::getInstance()->render(
            '@grcmanager/crisis_alert_page.html.twig',
            $alert->pageData()
        );
        $this->assertStringContainsString(self::PHONE, $render());
        $this->assertStringContainsString('name="stop"', $render());

        $rights = $_SESSION['glpiactiveprofile'];
        $_SESSION['glpiactiveprofile']['user'] = 0;
        $this->assertStringNotContainsString(self::PHONE, $render(), 'Sans lecture des utilisateurs.');
        $_SESSION['glpiactiveprofile'] = [CrisisAlert::RIGHTNAME => READ] + $rights;
        $this->assertStringNotContainsString(self::PHONE, $render(), 'En lecture seule.');
        $this->assertStringNotContainsString('name="stop"', $render());
        $_SESSION['glpiactiveprofile'][CrisisAlert::RIGHTNAME] = 0;
        $this->assertNull($alert->pageData()['tracking']);
        $_SESSION['glpiactiveprofile'] = $rights;

        $report = CrisisAlert::reportFor($exercise);
        $this->assertSame(1, $report[0]['confirmed']);
        $this->assertSame(0, $report[0]['mobilisation']);
        $this->assertStringNotContainsString('Alerte1897', (string) json_encode($report));
        // Fin de l'exercice : l'alerte s'arrête et le rapport se génère avec elle.
        $documentsId = $exercise->finish();
        $this->assertGreaterThan(0, $documentsId);
        (new \Document())->delete(['id' => $documentsId], true);
        $alert->getFromDB($alert->getID());
        $this->assertSame(Rules::END_CLOSED, $alert->fields['end_reason']);
    }

    public function testNotificationAnnouncesTheExerciseAndHasNoToken(): void
    {
        $notification = new \Notification();
        $this->assertTrue($notification->getFromDBByCrit([
            'itemtype' => CrisisAlert::class, 'event' => CrisisAlert::EVENT,
        ]));
        $this->assertSame(1, countElementsInTable('glpi_notificationtargets', [
            'notifications_id' => $notification->getID(),
            'items_id'         => NotificationTargetCrisisAlert::TARGET_PERSON,
        ]));
        $data = static function (int $exercise): array {
            $alert = new CrisisAlert();
            $alert->fields = [
                'id' => 7, 'entities_id' => 0, 'subject' => 'sujet-1897', 'message' => 'corps-1897', 'users_id' => 2,
                'is_exercise' => $exercise, 'started_at' => '2026-03-10 09:00:00',
            ];
            $target = new NotificationTargetCrisisAlert(0, CrisisAlert::EVENT, $alert);
            $target->addDataForTemplate(CrisisAlert::EVENT);

            return $target->data;
        };
        $real = $data(0);
        $drill = $data(1);
        $this->assertSame('sujet-1897', $real['##crisisalert.subject##']);
        $this->assertSame('corps-1897', $real['##crisisalert.message##']);
        $this->assertSame('', $real['##crisisalert.exercise##']);
        $this->assertNotSame('sujet-1897', $drill['##crisisalert.subject##']);
        $this->assertStringStartsWith($drill['##crisisalert.exercise##'], $drill['##crisisalert.message##']);
        $this->assertStringEndsWith('/front/crisisalert.form.php?id=7', $real['##crisisalert.url##']);
    }

    public function testTemplatesRender(): void
    {
        $this->enable();
        $exercise = $this->exercise();
        $templateId = $this->template([[$this->person('Titulaire'), $this->person('Suppleant')]]);
        $twig = TemplateRenderer::getInstance();
        $html = $twig->render(
            '@grcmanager/crisis_alert_prepare.html.twig',
            CrisisAlert::prepareData($exercise, $templateId)
        );
        $this->assertStringContainsString('name="launch"', $html);
        $this->assertStringContainsString('name="confirm"', $html);
        $this->assertStringNotContainsString(self::PHONE, $html);
        $html = $twig->render(
            '@grcmanager/_crisis_alert_panel.html.twig',
            ['crisis_alerts' => CrisisAlert::panel($exercise)]
        );
        $this->assertStringContainsString('grc-crisis-alert-prepare', $html);
        $html = $twig->render(
            CrisisAlertBlock::template(),
            CrisisAlertBlock::data() + ['csrf_token' => '', 'can_edit_config' => true]
        );
        $this->assertStringContainsString('name="crisis_alert_enabled"', $html);
    }
}
