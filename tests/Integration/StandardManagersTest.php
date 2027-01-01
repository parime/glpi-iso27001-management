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

use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\Config\Block\IsmsRolesBlock;
use GlpiPlugin\Grcmanager\DataBreach;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\Install\StandardManagersTables;
use GlpiPlugin\Grcmanager\IsmsRoles;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Notification\GenericAddressMessage;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\SettingLabel;
use GlpiPlugin\Grcmanager\StandardManagers;
use GlpiPlugin\Grcmanager\StandardRights;
use Group;
use Group_User;
use Migration;
use Notification;
use NotificationEvent;
use Profile;
use Profile_User;
use ProfileRight;
use UserEmail;

/**
 * Issue #2058 : responsable et adresse générique de chaque norme. Repli sur les rôles communs, exceptions
 * par entité, destinataires filtrés, message court d'une adresse générique. Données fictives.
 */
final class StandardManagersTest extends GrcmanagerIntegrationTestCase
{
    private const SECRET_TITLE = 'Titre confidentiel Exemple 2058';

    /** Réglages de GLPI changés par ces tests. */
    private const CFG = ['use_notifications', 'notifications_mailing', 'url_base', 'admin_email'];

    /** @var array<string, mixed> */
    private array $cfg = [];

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        global $CFG_GLPI;

        parent::setUp();
        foreach (self::CFG as $key) {
            $this->cfg[$key] = $CFG_GLPI[$key] ?? null;
        }
        $this->session = $_SESSION;
        $this->clean();
        $this->assertTrue(ActiveStandards::save([
            StandardRules::ISO27001, StandardRules::ISO9001, StandardRules::ISO14001, StandardRules::GDPR,
        ]));
        foreach ([...SectionRights::names(), ...StandardRights::names()] as $right) {
            $_SESSION['glpiactiveprofile'][$right] = ALLSTANDARDRIGHT;
        }
        \Config::setConfigurationValues(StandardManagers::CONFIG_CONTEXT, [
            StandardManagers::groupKey(StandardRules::ISO9001)  => '0',
            StandardManagers::emailKey(StandardRules::ISO9001)  => '',
            StandardManagers::groupKey(StandardRules::ISO14001) => '0',
            StandardManagers::emailKey(StandardRules::ISO14001) => '',
        ]);
        AuditTeam::setCisoGroupId(0);
        IsmsRoles::save([
            'system_manager_groups_id' => 0, 'system_manager_email' => '', 'dpo_groups_id' => 0, 'dpo_email' => '',
            'ciso_email' => '',
        ]);
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        foreach ($this->cfg as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        $_SESSION = $this->session;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        parent::tearDown();
        $this->clean();
    }

    private function clean(): void
    {
        ActiveStandards::reset();
        StandardManagers::reset();
    }

    private function group(string $name, int $entity = 0): int
    {
        return (int) (new Group())->add([
            'name' => $name . ' ' . bin2hex(random_bytes(3)), 'entities_id' => $entity, 'is_recursive' => 1,
            'is_notify' => 1,
        ]);
    }

    /** @param array<string, int> $rights droits du profil de la personne */
    private function member(int $group, string $name, array $rights, int $entity = 0): string
    {
        $profile = (int) (new Profile())->add(['name' => 'p2058-' . $name, 'interface' => 'central']);
        ProfileRight::updateProfileRights($profile, $rights);
        $user = $this->createTestUser($name, 'Exemple');
        (new Profile_User())->deleteByCriteria(['users_id' => $user], true);
        (new Profile_User())->add([
            'users_id' => $user, 'profiles_id' => $profile, 'entities_id' => $entity, 'is_recursive' => 1,
        ]);
        $email = strtolower($name) . '@example.org';
        (new UserEmail())->add(['users_id' => $user, 'email' => $email, 'is_default' => 1]);
        (new Group_User())->add(['groups_id' => $group, 'users_id' => $user]);

        return $email;
    }

    /** @param list<string> $standards */
    private function finding(array $standards, int $entity = 0): Nonconformity
    {
        $finding = new Nonconformity();
        $id = (int) $finding->add([
            'title' => self::SECRET_TITLE, 'status' => 'open', 'entities_id' => $entity,
        ]);
        $this->assertTrue($finding->getFromDB($id));
        ItemStandard::set(Nonconformity::class, $id, $standards);

        return $finding;
    }

    /**
     * Déclenche le rappel d'action en retard avec les deux nouveaux destinataires, courriels actifs.
     *
     * @param list<int> $targets
     * @return array<string, array<string, mixed>> adresse => message en file d'attente
     */
    private function queue(Nonconformity $finding, array $targets): array
    {
        global $CFG_GLPI, $DB;

        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;
        $CFG_GLPI['url_base'] = 'http://glpi.example.org';
        $event = Nonconformity::CAPA_OVERDUE_EVENT;
        $notification = new Notification();
        $this->assertTrue($notification->getFromDBByCrit(['itemtype' => Nonconformity::class, 'event' => $event]));
        $DB->delete('glpi_notificationtargets', ['notifications_id' => $notification->getID()]);
        foreach ($targets as $target) {
            $DB->insert('glpi_notificationtargets', [
                'notifications_id' => $notification->getID(), 'type' => Notification::USER_TYPE,
                'items_id' => $target,
            ]);
        }
        $DB->delete('glpi_queuednotifications', ['itemtype' => Nonconformity::class]);
        NotificationEvent::raiseEvent($event, $finding, ['entities_id' => (int) $finding->fields['entities_id']]);

        $queued = [];
        $rows = $DB->request([
            'FROM'  => 'glpi_queuednotifications',
            'WHERE' => ['itemtype' => Nonconformity::class, 'items_id' => $finding->getID()],
        ]);
        foreach ($rows as $row) {
            $this->assertArrayNotHasKey((string) $row['recipient'], $queued, 'Jamais deux messages à une adresse.');
            $queued[(string) $row['recipient']] = $row;
        }

        return $queued;
    }

    public function testWithoutAChoiceTheCommonRoleStaysInCharge(): void
    {
        $common = $this->group('Responsable commun');
        $ciso = $this->group('RSSI Exemple');
        IsmsRoles::save([
            'system_manager_groups_id' => $common, 'system_manager_email' => 'commun@example.org',
            'ciso_groups_id' => $ciso, 'dpo_email' => 'dpo@example.org',
        ]);

        $quality = StandardManagers::contact(StandardRules::ISO9001);
        $this->assertSame($common, $quality['group_id']);
        $this->assertSame('commun@example.org', $quality['email']);
        $this->assertSame(StandardManagers::FROM_ROLE, $quality['group_from']);
        $this->assertSame($ciso, StandardManagers::contact(StandardRules::ISO27001)['group_id']);
        $this->assertSame('dpo@example.org', StandardManagers::contact(StandardRules::GDPR)['email']);

        // Un choix propre : groupe et adresse restent indépendants.
        $own = $this->group('Qualité');
        $result = StandardManagers::saveDefaults([StandardRules::ISO9001 => ['groups_id' => $own, 'email' => '']]);
        $this->assertSame([StandardManagers::groupKey(StandardRules::ISO9001) => true], $result['changes']);
        $quality = StandardManagers::contact(StandardRules::ISO9001);
        $this->assertSame($own, $quality['group_id']);
        $this->assertSame(StandardManagers::FROM_STANDARD, $quality['group_from']);
        $this->assertSame('commun@example.org', $quality['email'], 'Adresse : toujours celle du rôle commun.');
        $this->assertSame($common, StandardManagers::contact(StandardRules::ISO14001)['group_id']);

        // Groupe supprimé dans GLPI : repli, jamais un responsable fantôme.
        (new Group())->delete(['id' => $own], true);
        $this->assertSame($common, StandardManagers::contact(StandardRules::ISO9001)['group_id']);
    }

    public function testInvalidValuesAreRefusedAndThePreviousOnesKept(): void
    {
        StandardManagers::saveDefaults([StandardRules::ISO9001 => ['email' => 'qualite@example.org']]);
        $result = StandardManagers::saveDefaults([
            StandardRules::ISO9001  => ['email' => 'pas une adresse'],
            StandardRules::ISO14001 => ['groups_id' => 99999999],
            StandardRules::TAPA     => ['email' => 'inactive@example.org'],
        ]);
        $this->assertSame([
            ActiveStandards::label(StandardRules::ISO9001), ActiveStandards::label(StandardRules::ISO14001),
        ], $result['invalid']);
        $this->assertSame([], $result['changes'], 'Norme inactive ignorée.');
        $this->assertSame('qualite@example.org', StandardManagers::contact(StandardRules::ISO9001)['email']);
        $this->assertSame(['changes' => [], 'invalid' => []], StandardManagers::saveDefaults('x'));
    }

    public function testAnEntityInheritsFromItsNearestParent(): void
    {
        $child = $this->createTestEntity(0, 'Filiale 2058');
        $grandChild = $this->createTestEntity($child, 'Agence 2058');
        $other = $this->createTestEntity(0, 'Autre 2058');
        $_SESSION['glpiactiveentities'] = [0, $child, $grandChild];
        $root = $this->group('Qualité groupe');
        $local = $this->group('Qualité filiale');
        StandardManagers::saveDefaults([
            StandardRules::ISO9001 => ['groups_id' => $root, 'email' => 'qualite@example.org'],
        ]);
        $iso = StandardRules::ISO9001;
        $save = StandardManagers::saveException(...);

        $this->assertSame('entity', $save(0, $iso, ['groups_id' => $local]), 'La racine a le réglage commun.');
        $this->assertSame('entity', $save($other, $iso, ['groups_id' => $local]), 'Entité hors session.');
        $this->assertSame('standard', $save($child, StandardRules::TAPA, ['groups_id' => $local]));
        $this->assertSame('value', $save($child, $iso, ['groups_id' => $local, 'email' => 'x']));
        $this->assertSame('', $save($child, $iso, ['groups_id' => $local]));
        $this->assertSame('', $save($grandChild, $iso, ['email' => 'agence@example.org']));

        $contact = StandardManagers::contact($iso, $grandChild);
        $this->assertSame($local, $contact['group_id'], 'Groupe de l\'entité parente.');
        $this->assertSame($child, $contact['group_entity']);
        $this->assertSame('agence@example.org', $contact['email'], 'Adresse de l\'entité.');
        $this->assertSame('qualite@example.org', StandardManagers::contact($iso, $child)['email']);
        $this->assertSame($root, StandardManagers::contact($iso, $other)['group_id'], 'Ailleurs, rien ne change.');
        $this->assertSame($root, StandardManagers::contact($iso, 0)['group_id']);

        $data = StandardManagers::configData();
        $this->assertTrue($data['multi']);
        $this->assertCount(2, $data['exceptions']);
        $this->assertArrayHasKey($iso . ':' . $grandChild, $data['addresses']);

        // Exception vidée, retirée, puis entité supprimée.
        $this->assertSame('', $save($grandChild, $iso, ['groups_id' => 0, 'email' => '']));
        $this->assertSame('qualite@example.org', StandardManagers::contact($iso, $grandChild)['email']);
        $this->assertFalse(StandardManagers::deleteException($grandChild, $iso));
        $this->assertFalse(StandardManagers::deleteException($other, $iso), 'Entité hors session.');
        $this->assertTrue(StandardManagers::deleteException($child, $iso));
        $save($child, $iso, ['groups_id' => $local]);
        $entity = new Entity();
        $this->assertTrue($entity->getFromDB($child));
        plugin_grcmanager_forget_entity($entity);
        $this->assertSame($root, StandardManagers::contact($iso, $child)['group_id']);
    }

    public function testBothManagersOfAnItemAreWarnedOnceAndRightsAreChecked(): void
    {
        $quality = $this->group('Qualité');
        $read = [Nonconformity::RIGHTNAME => READ];
        $iso9001 = StandardRights::rightOf(StandardRules::ISO9001);
        $alice = $this->member($quality, 'Alice2058', $read + [$iso9001 => READ]);
        $bruno = $this->member($quality, 'Bruno2058', $read);
        $chloe = $this->member($quality, 'Chloe2058', [$iso9001 => READ]);
        $elsewhere = $this->member(
            $quality,
            'David2058',
            $read + [$iso9001 => READ],
            $this->createTestEntity(0, 'Ailleurs 2058')
        );
        StandardManagers::saveDefaults([
            StandardRules::ISO9001  => ['groups_id' => $quality, 'email' => 'partage@example.org'],
            StandardRules::ISO14001 => ['groups_id' => $quality, 'email' => 'partage@example.org'],
        ]);
        $both = $this->finding([StandardRules::ISO9001, StandardRules::ISO14001]);
        $this->assertSame(['partage@example.org'], StandardManagers::emailRecipients($both), 'Sans doublon.');

        $queued = $this->queue($both, [StandardManagers::TARGET_GROUP, StandardManagers::TARGET_EMAIL]);
        $this->assertArrayHasKey($alice, $queued);
        $this->assertArrayHasKey('partage@example.org', $queued);
        $this->assertArrayNotHasKey($bruno, $queued, 'Sans accès à la norme.');
        $this->assertArrayNotHasKey($chloe, $queued, 'Sans droit sur les non-conformités.');
        $this->assertArrayNotHasKey($elsewhere, $queued, 'Hors de l\'entité de la fiche.');
        $this->assertCount(2, $queued);

        // Une fiche de la seule ISO 27001 ne prévient pas la qualité.
        $this->assertSame([], $this->queue(
            $this->finding([StandardRules::ISO27001]),
            [StandardManagers::TARGET_GROUP, StandardManagers::TARGET_EMAIL]
        ));
    }

    public function testAGenericAddressOnlyReceivesAShortMessage(): void
    {
        StandardManagers::saveDefaults([StandardRules::ISO9001 => ['email' => 'qualite@example.org']]);
        $quality = $this->group('Qualité');
        $alice = $this->member($quality, 'Alice2058', [
            Nonconformity::RIGHTNAME => READ, StandardRights::rightOf(StandardRules::ISO9001) => READ,
        ]);
        StandardManagers::saveDefaults([StandardRules::ISO9001 => ['groups_id' => $quality]]);
        $finding = $this->finding([StandardRules::ISO9001]);

        $queued = $this->queue($finding, [StandardManagers::TARGET_EMAIL, StandardManagers::TARGET_GROUP]);
        $message = $queued['qualite@example.org'];
        foreach (['name', 'body_text', 'body_html'] as $field) {
            $this->assertStringNotContainsString(self::SECRET_TITLE, (string) $message[$field], $field);
            $this->assertNotSame('', (string) $message[$field], $field);
        }
        $url = '/plugins/grcmanager/front/nonconformity.form.php?id=' . $finding->getID();
        $this->assertStringContainsString('http://glpi.example.org' . $url, (string) $message['body_text']);
        $this->assertSame('', (string) $message['recipientname']);
        $this->assertSame(\NotificationSetting::ATTACH_NO_DOCUMENT, (int) $message['attach_documents']);
        // Témoin : le compte GLPI, lui, reçoit bien le modèle détaillé.
        $this->assertStringContainsString(self::SECRET_TITLE, (string) $queued[$alice]['body_text']);
    }

    public function testAnItemWithoutStandardGoesToTheCommonManager(): void
    {
        IsmsRoles::save(['system_manager_email' => 'commun@example.org', 'ciso_email' => 'rssi@example.org']);
        StandardManagers::saveDefaults([StandardRules::ISO9001 => ['email' => 'qualite@example.org']]);
        $finding = $this->finding([]);
        $this->assertSame(['commun@example.org'], StandardManagers::emailRecipients($finding));

        // Une seule norme de système de management active : son responsable.
        ActiveStandards::save([StandardRules::ISO27001, StandardRules::GDPR]);
        $this->assertSame(['rssi@example.org'], StandardManagers::emailRecipients($finding));
        // Norme de la fiche devenue inactive : personne.
        $this->assertSame([], StandardManagers::emailRecipients($this->finding([StandardRules::ISO9001])));
        // Une preuve relève du SMSI.
        $this->assertSame([StandardRules::ISO27001], StandardManagers::standardsOf(new Evidence()));
    }

    public function testNothingIsAddedToAnyNotificationByDefault(): void
    {
        $this->assertSame(0, countElementsInTable('glpi_notificationtargets', [
            'items_id' => [StandardManagers::TARGET_GROUP, StandardManagers::TARGET_EMAIL],
        ]));
        $dpo = [IsmsRoles::TARGET_DPO_EMAIL];
        foreach ([DataBreach::class, \GlpiPlugin\Grcmanager\DataSubjectRequest::class] as $itemtype) {
            $this->assertSame(0, countElementsInTable(
                ['glpi_notificationtargets', 'glpi_notifications'],
                [
                    'glpi_notificationtargets.items_id' => $dpo,
                    'glpi_notifications.itemtype'       => $itemtype,
                    'FKEY' => ['glpi_notificationtargets' => 'notifications_id', 'glpi_notifications' => 'id'],
                ]
            ));
        }
    }

    public function testConfidentialNotificationsDoNotOfferTheGenericAddressOfTheStandard(): void
    {
        foreach (
            [
                \GlpiPlugin\Grcmanager\NotificationTargetDataBreach::class,
                \GlpiPlugin\Grcmanager\NotificationTargetDataSubjectRequest::class,
                \GlpiPlugin\Grcmanager\NotificationTargetWhistleblowDigest::class,
                \PluginGrcmanagerNotificationTargetSecurityIncident::class,
            ] as $class
        ) {
            if (!class_exists($class)) {
                continue;
            }
            $target = new $class();
            $target->addAdditionalTargets('');
            $offered = array_keys($target->notification_targets_labels[Notification::USER_TYPE] ?? []);
            $this->assertNotContains(StandardManagers::TARGET_EMAIL, $offered, $class);
            $this->assertNotContains(StandardManagers::TARGET_GROUP, $offered, $class);
        }
    }

    public function testTheTestMessageNeedsActiveMailsAndStaysInTheQueue(): void
    {
        global $CFG_GLPI, $DB;

        $CFG_GLPI['use_notifications'] = 0;
        $this->assertFalse(GenericAddressMessage::sendTest('qualite@example.org', 'http://glpi.example.org'));
        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;
        $CFG_GLPI['admin_email'] = 'glpi@example.org';
        $this->assertFalse(GenericAddressMessage::sendTest('pas une adresse', ''));
        $this->assertTrue(GenericAddressMessage::sendTest('essai2058@example.org', 'http://glpi.example.org'));
        $row = $DB->request([
            'FROM' => 'glpi_queuednotifications', 'WHERE' => ['recipient' => 'essai2058@example.org'],
        ])->current();
        $this->assertNotNull($row);
        $this->assertNull($row['sent_time'], 'En attente, pas envoyé.');
        $this->assertStringContainsString('http://glpi.example.org', (string) $row['body_text']);
    }

    public function testTheContactIsShownOnTheMatrixAndTheStandardPage(): void
    {
        $quality = $this->group('Qualité Exemple');
        StandardManagers::saveDefaults([
            StandardRules::ISO9001 => ['groups_id' => $quality, 'email' => 'qualite@example.org'],
        ]);
        $rows = StandardManagers::matrixRows();
        $this->assertSame([StandardRules::ISO9001], array_column($rows, 'standard'), 'Seulement ce qui diffère.');
        $pdf = ResponsibilityActivity::renderPdf();
        $this->assertStringContainsString('qualite@example.org', $pdf);
        $this->assertStringContainsString('Qualité Exemple', $pdf);

        $data = StandardManagers::contactsData([StandardRules::ISO9001, StandardRules::TAPA]);
        $this->assertSame([StandardRules::ISO9001], array_column($data['rows'], 'standard'), 'TAPA inactive.');
        $html = TemplateRenderer::getInstance()->render('@grcmanager/_standard_contacts.html.twig', $data);
        $this->assertStringContainsString('mailto:qualite@example.org', $html);

        // Sans accès à la norme, aucun contact ; sans choix, un lecteur ne voit pas de ligne vide.
        $_SESSION['glpiactiveprofile'][StandardRights::rightOf(StandardRules::ISO9001)] = 0;
        $this->assertSame([], StandardManagers::contactsData([StandardRules::ISO9001])['rows']);
        $html = TemplateRenderer::getInstance()->render('@grcmanager/_standard_contacts.html.twig', [
            'config_url' => '', 'rows' => StandardManagers::summary([StandardRules::ISO14001], 0),
        ]);
        $this->assertStringNotContainsString('<p', $html);
    }

    public function testTheMigrationIsReplayableAndKeepsTheChoices(): void
    {
        global $DB;

        StandardManagers::saveDefaults([StandardRules::ISO9001 => ['email' => 'qualite@example.org']]);
        StandardManagersTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        StandardManagersTables::migrate(new Migration('2.131.0'));
        $this->assertSame('qualite@example.org', StandardManagers::contact(StandardRules::ISO9001)['email']);
        $this->assertTrue($DB->tableExists(StandardManagers::TABLE));
        $this->assertSame([], StandardManagersTables::pluginClasses());
    }

    public function testSettingsAreNamedInASettingsFile(): void
    {
        $label = SettingLabel::label(StandardManagers::emailKey(StandardRules::ISO9001));
        $this->assertStringContainsString(ActiveStandards::label(StandardRules::ISO9001), $label);
        $this->assertNotSame($label, SettingLabel::label(StandardManagers::groupKey(StandardRules::ISO9001)));
        $this->assertNotSame(
            SettingLabel::other(),
            SettingLabel::label(\GlpiPlugin\Grcmanager\AvailableStandards::HIDDEN_KEY)
        );
    }

    public function testTheSettingsBlockShowsTheStandardsAndTheTest(): void
    {
        global $CFG_GLPI;

        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;
        $empty = $this->group('Groupe vide');
        StandardManagers::saveDefaults([
            StandardRules::ISO9001 => ['groups_id' => $empty, 'email' => 'qualite@example.org'],
        ]);
        $html = TemplateRenderer::getInstance()->render(
            IsmsRolesBlock::template(),
            IsmsRolesBlock::data() + ['can_edit_config' => true, 'csrf_token' => 'x']
        );
        $this->assertStringContainsString('standard_managers[iso9001][email]', $html);
        $this->assertStringContainsString('name="test_generic_address"', $html);
        $this->assertStringContainsString('forcetab=Group_User', $html, 'Groupe vide : lien vers ses membres.');

        $reader = TemplateRenderer::getInstance()->render(
            IsmsRolesBlock::template(),
            IsmsRolesBlock::data() + ['can_edit_config' => false, 'csrf_token' => 'x']
        );
        $this->assertStringNotContainsString('type="submit"', $reader);

        // Une seule norme hors RSSI et DPO, sans choix propre : l'écran reste celui d'avant.
        ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO14001]);
        $this->assertSame([], StandardManagers::configData()['rows']);
    }
}
