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

use Computer;
use Config;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\ChannelNotification;
use GlpiPlugin\Grcmanager\Install\QualifiedIncidentTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\KriAlert;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NotificationSupport;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskAppetite;
use GlpiPlugin\Grcmanager\RiskIndicator;
use Notification;
use NotificationSetting;
use PluginGrcmanagerSecurityIncident;
use QueuedNotification;

/**
 * Issue #1906 : événements envoyés à l'adresse d'un canal d'équipe. Rien par défaut, un seul message
 * par changement d'état, contenu minimal quel que soit le modèle, entité et registres sensibles
 * respectés. Assertions sur des identifiants, des adresses et des données, jamais sur des libellés.
 */
final class ChannelNotificationTest extends GrcmanagerIntegrationTestCase
{
    private const CHANNEL = 'canal-securite@example.org';

    private const SECRET = 'TitreConfidentielFictif';

    private const MAIL_SETTINGS = [
        'use_notifications'                => 1,
        'notifications_mailing'            => 1,
        'admin_email'                      => 'glpi@example.org',
        'from_email'                       => 'glpi@example.org',
        'attach_ticket_documents_to_mail'  => 0,
    ];

    /** @var array<string, mixed> */
    private array $savedSettings = [];

    /** @var array<int, int|string> */
    private array $activeEntities = [];

    /** @var array<string, mixed> */
    private array $profile = [];

    protected function setUp(): void
    {
        global $CFG_GLPI;

        parent::setUp();
        foreach (self::MAIL_SETTINGS as $key => $value) {
            $this->savedSettings[$key] = $CFG_GLPI[$key] ?? null;
            $CFG_GLPI[$key] = $value;
        }
        $this->activeEntities = $_SESSION['glpiactiveentities'];
        $this->profile = $_SESSION['glpiactiveprofile'];
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        foreach ($this->savedSettings as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        $_SESSION['glpiactiveentities'] = $this->activeEntities;
        $_SESSION['glpiactiveprofile'] = $this->profile;
        parent::tearDown();
        RiskAppetite::clearCache();
    }

    public function testNothingExistsNorLeavesByDefault(): void
    {
        self::assertSame('', ChannelNotification::settings()['email']);
        self::assertFalse(ChannelNotification::settings()['with_title']);
        self::assertSame([], ChannelNotification::activeEvents());
        self::assertSame(0, $this->channelTargets());

        // Adresse saisie sans événement coché : toujours rien.
        self::assertSame('', ChannelNotification::save(self::CHANNEL, 0, false, false, []));
        $this->qualifiedIncident();
        $this->nonconformity();
        self::assertSame([], $this->mails());
        self::assertSame(0, $this->channelTargets());
    }

    public function testAnExistingNotificationDoesNotReachTheChannel(): void
    {
        $this->channel(['risk']);
        $kri = $this->kri();
        $kri->recordValue(12, date('Y-m-d'));
        self::assertSame([], $this->mails(), 'alerte KRI existante, non cochée pour le canal');
    }

    public function testAQualifiedIncidentIsSentOnceWithoutItsTitle(): void
    {
        $this->channel(['incident']);
        $incident = $this->incident(['status' => PluginGrcmanagerSecurityIncident::INCOMING]);
        self::assertSame([], $this->mails(), 'incident nouveau');

        $this->changeStatus($incident, PluginGrcmanagerSecurityIncident::ASSIGNED);
        $mails = $this->mails();
        self::assertCount(1, $mails);
        $this->assertMinimal($mails[0], (int) $incident->getID());

        $this->changeStatus($incident, PluginGrcmanagerSecurityIncident::WAITING);
        $this->changeStatus($incident, PluginGrcmanagerSecurityIncident::INCOMING);
        $this->changeStatus($incident, PluginGrcmanagerSecurityIncident::ASSIGNED);
        self::assertCount(1, $this->mails(), 'déjà signalé');

        $id = (int) $incident->getID();
        $incident->delete(['id' => $id], true);
        self::assertSame(0, countElementsInTable(
            QualifiedIncidentTables::TABLE,
            ['plugin_grcmanager_securityincidents_id' => $id]
        ));
    }

    public function testSensitiveIncidentsAreNeverSent(): void
    {
        $this->channel(['incident', 'nonconformity']);
        $breach = $this->qualifiedIncident(['personal_data_breach' => 1]);
        $this->qualifiedIncident(['category' => 'data_breach']);
        $this->qualifiedIncident(['is_exercise' => 1]);
        self::assertSame([], $this->mails());

        $this->nonconformity(['plugin_grcmanager_securityincidents_id' => (int) $breach->getID()]);
        self::assertSame([], $this->mails(), 'non-conformité liée à un incident exclu');

        $restricted = new PluginGrcmanagerSecurityIncident();
        $restricted->channelRestricted = true;
        self::assertGreaterThan(0, (int) $restricted->add([
            'name' => self::SECRET, 'content' => 'x', 'entities_id' => 0,
            'status' => PluginGrcmanagerSecurityIncident::ASSIGNED,
        ]));
        self::assertSame([], $this->mails(), 'incident créé depuis un signalement');

        $this->qualifiedIncident();
        self::assertCount(1, $this->mails(), 'incident ordinaire');
    }

    public function testARiskIsSentWhenItGoesAboveTheAppetite(): void
    {
        $this->channel(['risk'], true);
        $id = (int) (new Risk())->add([
            'title' => self::SECRET, 'category' => 'technical', 'entities_id' => 0,
            'probability' => 'certain', 'impact' => 'critical',
        ]);
        self::assertGreaterThan(0, $id);
        self::assertSame([], $this->mails(), 'aucune appétence définie');

        RiskAppetite::save(['technical' => ['appetite_level' => 'low', 'tolerance_level' => 'medium']]);
        RiskAppetite::refreshPositions();
        $mails = array_values(array_filter($this->mails(), static fn (array $m): bool => (int) $m['items_id'] === $id));
        self::assertCount(1, $mails);
        // Titre demandé, mais les notifications des registres sensibles sont sans détail par défaut.
        $this->assertMinimal($mails[0], $id);

        (new Risk())->update(['id' => $id, 'title' => self::SECRET . ' bis']);
        RiskAppetite::refreshPositions();
        self::assertCount(1, array_filter($this->mails(), static fn (array $m): bool => (int) $m['items_id'] === $id));
    }

    public function testANonconformityIsSentWhenOpenedAndReopened(): void
    {
        $this->channel(['nonconformity'], true);
        $this->nonconformity(['finding_type' => 'observation']);
        self::assertSame([], $this->mails(), 'observation');

        $item = $this->nonconformity();
        $mails = $this->mails();
        self::assertCount(1, $mails);
        self::assertStringContainsString(self::SECRET, (string) $mails[0]['body_text'], 'titre demandé');
        self::assertStringNotContainsString('DescriptionFictive', $mails[0]['body_text'] . $mails[0]['body_html']);

        $item->update(['id' => $item->getID(), 'status' => 'in_progress']);
        self::assertCount(1, $this->mails(), 'toujours ouverte');
        $item->update(['id' => $item->getID(), 'status' => 'closed', 'corrective_action' => 'Action fictive']);
        self::assertCount(1, $this->mails());
        $item->update(['id' => $item->getID(), 'status' => 'open']);
        self::assertCount(2, $this->mails(), 'rouverte');

        // Rattachée à une norme : lue par les seules personnes de cette norme, donc sans titre.
        $restricted = $this->nonconformity(['finding_type' => 'observation']);
        ItemStandard::set(Nonconformity::class, (int) $restricted->getID(), ['iso9001']);
        $restricted->update(['id' => $restricted->getID(), 'finding_type' => 'nonconformity']);
        $mails = $this->mails();
        self::assertCount(3, $mails);
        $this->assertMinimal($mails[2], (int) $restricted->getID());
    }

    public function testOnlyTheChosenEntityIsSent(): void
    {
        $parent = $this->createTestEntity(0, 'PHPUnit canal ' . bin2hex(random_bytes(3)));
        $other = $this->createTestEntity(0, 'PHPUnit autre ' . bin2hex(random_bytes(3)));
        self::assertSame('', ChannelNotification::save(self::CHANNEL, $parent, false, false, ['nonconformity']));

        $this->nonconformity(['entities_id' => $other]);
        $this->nonconformity(['entities_id' => 0]);
        self::assertSame([], $this->mails());
        $this->nonconformity(['entities_id' => $parent]);
        self::assertCount(1, $this->mails());
    }

    public function testTheChannelAddedToADetailedNotificationStillGetsTheMinimalContent(): void
    {
        global $DB;

        $this->channel(['kri']);
        $id = $this->channelNotificationId(RiskIndicator::class);
        $detailed = $DB->request([
            'SELECT'     => ['nt.notificationtemplates_id'],
            'FROM'       => 'glpi_notifications AS n',
            'INNER JOIN' => ['glpi_notifications_notificationtemplates AS nt' => ['ON' => [
                'nt' => 'notifications_id', 'n' => 'id',
            ]]],
            'WHERE'      => [
                'n.itemtype' => RiskIndicator::class, 'n.event' => KriAlert::EVENT_ALERT, 'NOT' => ['n.id' => $id],
            ],
        ])->current();
        self::assertNotNull($detailed, 'modèle détaillé créé à l\'installation');
        $DB->update('glpi_notifications_notificationtemplates', $detailed, ['notifications_id' => $id]);

        $this->kri()->recordValue(12, date('Y-m-d'));
        $mails = $this->mails();
        self::assertCount(1, $mails);
        self::assertStringNotContainsString(self::SECRET, implode(' ', [
            $mails[0]['name'], $mails[0]['body_text'], $mails[0]['body_html'],
        ]));
    }

    public function testANotificationWithDocumentsNeverReachesTheChannel(): void
    {
        $this->channel(['nonconformity']);
        $id = $this->channelNotificationId(Nonconformity::class);
        (new Notification())->update([
            'id' => $id, 'attach_documents' => NotificationSetting::ATTACH_ALL_DOCUMENTS,
        ]);
        $this->nonconformity();
        self::assertSame([], $this->mails());
    }

    public function testUncheckingAnEventStopsItAndKeepsOneNotification(): void
    {
        $this->channel(['nonconformity', 'policy']);
        self::assertSame(['nonconformity', 'policy'], ChannelNotification::activeEvents());
        self::assertSame(2, $this->channelTargets());
        $id = $this->channelNotificationId(Nonconformity::class);

        $this->channel(['policy']);
        self::assertSame(['policy'], ChannelNotification::activeEvents());
        $this->nonconformity();
        self::assertSame([], $this->mails());

        $this->channel(['nonconformity', 'inconnu']);
        self::assertSame(['nonconformity'], ChannelNotification::activeEvents());
        self::assertSame($id, $this->channelNotificationId(Nonconformity::class), 'même notification réactivée');
        self::assertSame(2, $this->channelTargets());
    }

    public function testSettingsAreCheckedAndAudited(): void
    {
        $before = $this->auditRows();
        self::assertSame('email', ChannelNotification::save('pas-une-adresse', 0, false, false, ['risk']));
        self::assertSame('entity', ChannelNotification::save(self::CHANNEL, 99999999, false, false, ['risk']));
        self::assertSame([], ChannelNotification::activeEvents());
        self::assertSame($before, $this->auditRows());

        $this->channel(['risk']);
        self::assertSame($before + 1, $this->auditRows());
        $this->channel(['risk']);
        self::assertSame($before + 1, $this->auditRows(), 'aucun changement');

        // Valeur invalide venue d'ailleurs (fichier de réglages) : ignorée à la lecture.
        Config::setConfigurationValues(ChannelNotification::CONFIG_CONTEXT, [
            ChannelNotification::EMAIL_KEY => 'pas-une-adresse',
        ]);
        self::assertSame('', ChannelNotification::settings()['email']);
    }

    public function testChangingTheChannelNeedsTheRightAndItsEntity(): void
    {
        $entity = $this->createTestEntity(0, 'PHPUnit canal ' . bin2hex(random_bytes(3)));
        self::assertSame('', ChannelNotification::save(self::CHANNEL, $entity, false, false, ['risk']));

        $_SESSION['glpiactiveentities'] = [0];
        self::assertFalse(ChannelNotification::canManage(), 'entité du canal non accessible');
        self::assertSame('right', ChannelNotification::save('autre@example.org', 0, false, false, []));

        $_SESSION['glpiactiveentities'] = [0, $entity];
        self::assertTrue(ChannelNotification::canManage());
        $_SESSION['glpiactiveprofile'] = ['interface' => 'central'];
        self::assertSame('right', ChannelNotification::save('autre@example.org', 0, false, false, []));
        self::assertSame(self::CHANNEL, ChannelNotification::settings()['email']);
    }

    public function testOtherItemsAreRefused(): void
    {
        $this->channel(array_keys(ChannelNotification::events()));
        $computer = new Computer();
        $computer->getEmpty();
        self::assertFalse(ChannelNotification::accepts('new', $computer, 0));
        self::assertFalse(ChannelNotification::accepts('new', new PluginGrcmanagerSecurityIncident(), 0));
        self::assertFalse(ChannelNotification::accepts(KriAlert::EVENT_ALERT, null, 0));
    }

    // ------------------------------------------------------------------ Outils.

    /**
     * @param list<string> $events
     */
    private function channel(array $events, bool $withTitle = false): void
    {
        self::assertSame('', ChannelNotification::save(self::CHANNEL, 0, false, $withTitle, $events));
    }

    /**
     * @param array<string, mixed> $mail
     */
    private function assertMinimal(array $mail, int $id): void
    {
        $text = $mail['name'] . ' ' . $mail['body_text'] . ' ' . $mail['body_html'];
        self::assertStringNotContainsString(self::SECRET, $text);
        self::assertStringNotContainsString('DescriptionFictive', $text);
        self::assertStringNotContainsString('##', $text, 'toutes les balises remplacées');
        self::assertStringContainsString((string) $id, (string) $mail['name']);
        self::assertMatchesRegularExpression('#https?://\S+#', (string) $mail['body_text'], 'lien vers la fiche');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function mails(): array
    {
        return array_values((new QueuedNotification())->find(['recipient' => self::CHANNEL], ['id ASC']));
    }

    private function channelTargets(): int
    {
        return countElementsInTable('glpi_notificationtargets', [
            'type' => Notification::USER_TYPE, 'items_id' => NotificationSupport::TARGET_CHANNEL,
        ]);
    }

    private function channelNotificationId(string $itemtype): int
    {
        global $DB;

        $row = $DB->request([
            'SELECT'     => ['n.id'],
            'FROM'       => 'glpi_notifications AS n',
            'INNER JOIN' => ['glpi_notificationtargets AS t' => ['ON' => ['t' => 'notifications_id', 'n' => 'id']]],
            'WHERE'      => ['n.itemtype' => $itemtype, 't.items_id' => NotificationSupport::TARGET_CHANNEL],
        ])->current();
        self::assertNotNull($row);

        return (int) $row['id'];
    }

    private function auditRows(): int
    {
        return countElementsInTable(AuditLog::getTable(), ['action' => 'config_change']);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function incident(array $input = []): PluginGrcmanagerSecurityIncident
    {
        $incident = new PluginGrcmanagerSecurityIncident();
        $id = (int) $incident->add($input + [
            'name' => self::SECRET, 'content' => 'DescriptionFictive', 'entities_id' => 0,
        ]);
        self::assertGreaterThan(0, $id);
        $incident->getFromDB($id);

        return $incident;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function qualifiedIncident(array $input = []): PluginGrcmanagerSecurityIncident
    {
        return $this->incident($input + ['status' => PluginGrcmanagerSecurityIncident::ASSIGNED]);
    }

    private function changeStatus(PluginGrcmanagerSecurityIncident $incident, int $status): void
    {
        self::assertTrue($incident->update(['id' => $incident->getID(), 'status' => $status]));
        $incident->getFromDB($incident->getID());
    }

    /**
     * @param array<string, mixed> $input
     */
    private function nonconformity(array $input = []): Nonconformity
    {
        $item = new Nonconformity();
        $id = (int) $item->add($input + [
            'title' => self::SECRET, 'description' => 'DescriptionFictive', 'entities_id' => 0,
            'finding_type' => 'nonconformity', 'severity' => 'major', 'status' => 'open',
        ]);
        self::assertGreaterThan(0, $id);
        $item->getFromDB($id);

        return $item;
    }

    private function kri(): RiskIndicator
    {
        $kri = new RiskIndicator();
        $id = (int) $kri->add([
            'name' => self::SECRET, 'entities_id' => 0, 'threshold_warning' => '5', 'threshold_critical' => '10',
        ]);
        self::assertGreaterThan(0, $id);
        $kri->getFromDB($id);

        return $kri;
    }
}
