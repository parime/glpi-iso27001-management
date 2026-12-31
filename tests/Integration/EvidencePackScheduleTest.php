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

use CronTask;
use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\Config\Block\EvidencePackScheduleBlock;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EvidencePack;
use GlpiPlugin\Grcmanager\EvidencePackRun;
use GlpiPlugin\Grcmanager\Install\EvidencePackScheduleTables as Tables;
use GlpiPlugin\Grcmanager\NotificationTargetEvidencePackRun;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidencePackScheduleRules as Rules;
use GlpiPlugin\Grcmanager\UserSessionScope;
use Profile_User;

/**
 * Issue #2013 : dossier de preuves planifié. Le dossier est celui que la personne responsable obtiendrait
 * elle-même, un seul par période, avec une conservation limitée et des échecs visibles.
 */
final class EvidencePackScheduleTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        EvidencePackRun::$forceCommandLine = true;
    }

    protected function tearDown(): void
    {
        EvidencePackRun::$forceCommandLine = null;
        $_SESSION = $this->session;
        parent::tearDown();
    }

    private function person(string $name, int $profileId, int $entityId = 0, int $recursive = 1): int
    {
        $id = $this->createTestUser($name, 'Exemple');
        // Profil donné d'office par GLPI à la création.
        (new Profile_User())->deleteByCriteria(['users_id' => $id], true);
        (new Profile_User())->add([
            'users_id' => $id, 'profiles_id' => $profileId, 'entities_id' => $entityId, 'is_recursive' => $recursive,
        ]);

        return $id;
    }

    /** @param array<string, mixed> $extra */
    private function schedule(int $usersId, array $extra = []): string
    {
        return EvidencePackRun::saveSchedule($extra + [
            'is_active' => 1, 'entities_id' => 0, 'users_id' => $usersId, 'frequency' => 'monthly', 'keep_count' => 2,
        ]);
    }

    /** @return array<string, mixed>|null première planification visible */
    private function only(): ?array
    {
        return EvidencePackRun::reachableSchedules()[0] ?? null;
    }

    /** Résultat du passage quand un seul périmètre est planifié. */
    private function runDue(?string $now = null): string
    {
        $outcomes = EvidencePackRun::runAll($now);
        $this->assertLessThanOrEqual(1, count($outcomes));

        return $outcomes === [] ? EvidencePackRun::NOTHING_TO_DO : (string) reset($outcomes);
    }

    /** @return array<string, mixed>|null */
    private function firstStatus(?string $now = null): ?array
    {
        return EvidencePackRun::statuses($now)[0] ?? null;
    }

    private function evidence(string $name, int $entityId = 0): int
    {
        $control = new Control();
        $this->assertTrue($control->getFromDBByCrit(['code' => 'A.5.1', 'entities_id' => 0]));
        $file = 'pack-plan-' . uniqid() . '.txt';
        file_put_contents(GLPI_TMP_DIR . '/' . $file, $name . "\n");
        $id = (int) (new Document())->add([
            'name' => $name, 'entities_id' => $entityId, 'is_recursive' => 0,
            '_filename' => [$file], '_tag_filename' => [$file],
        ]);
        $this->assertGreaterThan(0, (int) (new Document_Item())->add([
            'documents_id' => $id, 'itemtype' => Control::class, 'items_id' => $control->getID(),
        ]));

        return $id;
    }

    /** @return array<string, mixed> */
    private function pack(int $id): array
    {
        global $DB;

        $row = $DB->request(['FROM' => EvidencePack::TABLE, 'WHERE' => ['id' => $id]])->current();
        $this->assertNotNull($row);

        return $row;
    }

    /** @return list<string> */
    private function names(int $documentId): array
    {
        $document = new Document();
        $this->assertTrue($document->getFromDB($documentId));
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open(GLPI_DOC_DIR . '/' . $document->fields['filepath']));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();
        sort($names);

        return $names;
    }

    public function testDisabledByDefault(): void
    {
        $this->assertNull($this->only());
        $task = EvidencePackRun::cronTask();
        $this->assertNotNull($task);
        $this->assertSame(CronTask::STATE_DISABLE, (int) $task->fields['state']);
        $this->assertSame(CronTask::MODE_EXTERNAL, (int) $task->fields['mode']);
        $this->assertSame(EvidencePackRun::NOTHING_TO_DO, $this->runDue());
        $this->assertNotSame([], EvidencePackRun::cronInfo(EvidencePackRun::CRON_NAME));
        $this->assertSame([], EvidencePackRun::cronInfo('other'));
        $this->assertNull($this->firstStatus());
    }

    public function testPackIsTheOneTheResponsiblePersonWouldGenerate(): void
    {
        $entity = $this->createTestEntity(0, 'Entité Exemple 2013');
        $readable = $this->evidence('Preuve racine Exemple');
        $hidden = $this->evidence('Preuve autre entité Exemple', $entity);
        // Responsable : entité racine seule. Celle qui règle voit toutes les entités.
        $person = $this->person('Resp2013', 4, 0, 0);
        $this->assertSame('', $this->schedule($person));
        $task = EvidencePackRun::cronTask();
        $this->assertSame(CronTask::STATE_WAITING, (int) $task?->fields['state']);

        $before = $_SESSION;
        $this->assertSame(EvidencePackRun::GENERATED, $this->runDue('2026-12-15 03:00:00'));
        $this->assertSame($before['glpiID'], $_SESSION['glpiID']);
        $this->assertSame($before['glpiactiveprofile'], $_SESSION['glpiactiveprofile']);
        $this->assertSame($before['glpiactiveentities'], $_SESSION['glpiactiveentities']);

        $run = EvidencePackRun::last(0);
        $this->assertSame(Rules::STATUS_DONE, $run['status']);
        $pack = $this->pack((int) $run['plugin_grcmanager_evidencepacks_id']);
        $this->assertSame($person, (int) $pack['users_id']);
        $this->assertSame((int) $run['id'], (int) $pack[Tables::RUN_FK]);
        $names = $this->names((int) $pack['documents_id']);
        $this->assertNotSame([], preg_grep('#^evidence/' . $readable . '-#', $names));
        $this->assertSame([], preg_grep('#^evidence/' . $hidden . '-#', $names), 'autre entité');

        // Même contenu et mêmes lecteurs qu'une génération à la main par la même personne.
        $manual = UserSessionScope::firstProfile(
            $person,
            static fn (): bool => true,
            static fn (): array => EvidencePack::generate(0)
        );
        $this->assertSame('', $manual['error']);
        $manualPack = $this->pack($manual['id']);
        $this->assertSame($names, $this->names((int) $manualPack['documents_id']));
        $reader = $this->person('Autre2013', 4);
        foreach ([$person, $reader] as $usersId) {
            [$planned, $byHand] = UserSessionScope::firstProfile(
                $usersId,
                static fn (): bool => true,
                static fn (): array => [
                    EvidencePack::canRead((int) $pack['id']),
                    EvidencePack::canRead((int) $manualPack['id']),
                ]
            );
            $this->assertSame($byHand, $planned);
        }
        $origins = array_column(EvidencePack::history(), 'scheduled', 'id');
        if (isset($origins[(int) $pack['id']], $origins[(int) $manualPack['id']])) {
            $this->assertTrue($origins[(int) $pack['id']]);
            $this->assertFalse($origins[(int) $manualPack['id']]);
        }

        // Relancée dans la période : pas de second dossier ; période suivante : un nouveau.
        $this->assertSame(EvidencePackRun::NOTHING_TO_DO, $this->runDue('2026-12-31 03:00:00'));
        $this->assertSame(EvidencePackRun::GENERATED, $this->runDue('2027-01-01 03:00:00'));
        $status = $this->firstStatus('2027-01-02 00:00:00');
        $this->assertSame(Rules::STATUS_DONE, $status['last_status']);
        $this->assertNotSame('', $status['next']);
    }

    public function testUnsuitableResponsiblePersonIsRefused(): void
    {
        $entity = $this->createTestEntity(0, 'Autre entité Exemple 2013');
        $this->assertSame(Rules::ERROR_ACCOUNT, $this->schedule(0));
        $this->assertSame(Rules::ERROR_RIGHTS, $this->schedule($this->person('Lecteur2013', 1)), 'sans droit');
        $this->assertSame(
            Rules::ERROR_RIGHTS,
            $this->schedule($this->person('Ailleurs2013', 4, $entity)),
            'droit dans une autre entité seulement'
        );
        $this->assertSame('perimeter', $this->schedule($this->person('Ok2013', 4), ['entities_id' => 987654321]));
        $this->assertNull($this->only());

        // Planification d'un périmètre hors de la session : ni lue, ni modifiée.
        $person = $this->person('Resp2013b', 4);
        $this->assertSame('', $this->schedule($this->person('Resp2013c', 4, $entity), ['entities_id' => $entity]));
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = "'0'";
        $this->assertNull($this->firstStatus());
        $this->assertNull($this->only());
        $hidden = (int) (EvidencePackRun::scheduleOf($entity)['id'] ?? 0);
        $this->assertGreaterThan(0, $hidden);
        $this->assertSame('perimeter', EvidencePackRun::saveSchedule(
            ['is_active' => 0, 'entities_id' => 0, 'users_id' => $person],
            $hidden
        ));
        $this->assertFalse(EvidencePackRun::deleteSchedule($hidden));
        $this->assertTrue(EvidencePackRun::scheduleOf($entity)['is_active'] ?? false);
    }

    public function testEachPerimeterHasItsOwnScheduleAndAFailureStopsNoOther(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'Site Exemple 2021');
        $this->evidence('Preuve du site Exemple', $entity);
        $gone = $this->person('Parti2021', 4);
        $person = $this->person('Site2021', 4, $entity);
        $this->assertSame('', $this->schedule($gone));
        $first = (int) ($this->only()['id'] ?? 0);
        // Réglage déjà en place : gardé quand un second périmètre s'ajoute.
        $this->assertSame('duplicate', $this->schedule($person), 'une planification par périmètre');
        $this->assertSame('', $this->schedule($person, ['entities_id' => $entity, 'frequency' => 'weekly']));
        $this->assertCount(2, EvidencePackRun::reachableSchedules());
        // Un identifiant par champ « personne responsable » : en double, le second menu ne s'ouvrait pas.
        $html = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
            EvidencePackScheduleBlock::template(),
            EvidencePackScheduleBlock::data()
        );
        preg_match_all('/<select[^>]* id=["\'](dropdown_pack_schedule_user\d+)["\']/', $html, $fields);
        $this->assertGreaterThanOrEqual(2, count($fields[1]));
        $this->assertSame(array_unique($fields[1]), $fields[1]);
        $this->assertSame($gone, EvidencePackRun::reachableSchedule($first)['users_id'] ?? 0);
        $second = (int) (EvidencePackRun::scheduleOf($entity)['id'] ?? 0);
        $this->assertSame('duplicate', EvidencePackRun::saveSchedule(['entities_id' => 0], $second));

        $DB->update('glpi_users', ['is_active' => 0], ['id' => $gone]);
        $day = '2026-12-15 03:00:00';
        $outcomes = EvidencePackRun::runAll($day);
        $this->assertSame(EvidencePackRun::FAILED, $outcomes[0]);
        $this->assertSame(EvidencePackRun::GENERATED, $outcomes[$entity]);
        $pack = $this->pack((int) EvidencePackRun::last($entity)['plugin_grcmanager_evidencepacks_id']);
        $this->assertSame($entity, (int) $pack['entities_id']);
        $this->assertSame($person, (int) $pack['users_id']);
        // Même jour : seul le périmètre en échec est retenté. Semaine suivante : les deux, l'échec en dernier.
        $this->assertSame(EvidencePackRun::NOTHING_TO_DO, EvidencePackRun::runAll($day)[$entity]);
        $next = EvidencePackRun::runAll('2026-12-22 03:00:00');
        $this->assertSame([$entity => EvidencePackRun::GENERATED, 0 => EvidencePackRun::FAILED], $next);
        $this->assertCount(2, EvidencePackRun::statuses($day));

        // L'action automatique reste activée tant qu'un périmètre est planifié ; les dossiers restent.
        $this->assertTrue(EvidencePackRun::deleteSchedule($first));
        $this->assertSame(CronTask::STATE_WAITING, (int) EvidencePackRun::cronTask()?->fields['state']);
        $this->assertTrue(EvidencePackRun::deleteSchedule($second));
        $this->assertSame(CronTask::STATE_DISABLE, (int) EvidencePackRun::cronTask()?->fields['state']);
        $this->pack((int) $pack['id']);
    }

    public function testAutomaticActionCountsThePacksAndNamesTheFailures(): void
    {
        global $DB;

        $person = $this->person('Tache2021', 4);
        $this->assertSame('', $this->schedule($person));
        $task = EvidencePackRun::cronTask();
        $this->assertNotNull($task);
        $DB->update('glpi_users', ['is_active' => 0], ['id' => $person]);
        $this->assertSame(0, EvidencePackRun::cronEvidencepack($task));
        $DB->update('glpi_users', ['is_active' => 1], ['id' => $person]);
        $this->assertSame(1, EvidencePackRun::cronEvidencepack($task));
        EvidencePackRun::$forceCommandLine = false;
        $this->assertSame(0, EvidencePackRun::cronEvidencepack($task));
    }

    public function testReadyPackIsAnnouncedOnlyToWhoCanReadIt(): void
    {
        global $DB;

        $this->assertSame(1, countElementsInTable('glpi_notifications', [
            'itemtype' => EvidencePackRun::class, 'event' => EvidencePackRun::EVENT_READY, 'is_active' => 0,
        ]), 'désactivée au départ');
        $person = $this->person('Pret2021', 4);
        $limited = $this->person('Racine2021', 4, 0, 0);
        $noRight = $this->person('SansDroit2021', 1);
        $this->assertSame('', $this->schedule($person));
        $this->assertSame(EvidencePackRun::GENERATED, $this->runDue('2026-12-15 03:00:00'));
        $run = new EvidencePackRun();
        $this->assertTrue($run->getFromDB((int) EvidencePackRun::last(0)['id']));

        // Dossier citant une pièce d'une autre entité : la personne limitée à la racine ne peut pas tout lire.
        $entity = $this->createTestEntity(0, 'Filiale Exemple 2021');
        $DB->update(
            EvidencePack::TABLE,
            ['documents' => json_encode([$this->evidence('Preuve de la filiale Exemple', $entity)])],
            ['id' => (int) $run->fields['plugin_grcmanager_evidencepacks_id']]
        );

        $target = new NotificationTargetEvidencePackRun(0, EvidencePackRun::EVENT_READY, $run);
        $accepts = static fn (int $usersId): bool => $target->validateSendTo(
            EvidencePackRun::EVENT_READY,
            ['users_id' => $usersId, 'language' => 'en_GB', 'additionnaloption' => []],
            true
        );
        $this->assertTrue($accepts($person));
        $this->assertFalse($accepts($limited), 'une pièce du dossier lui est refusée');
        $this->assertFalse($accepts($noRight));
        $this->assertFalse($accepts(0), 'adresse sans compte');
        $DB->update('glpi_users', ['is_active' => 0], ['id' => $person]);
        $this->assertFalse($accepts($person), 'compte désactivé');

        $target->addDataForTemplate(EvidencePackRun::EVENT_READY);
        $this->assertSame('', $target->data['##evidencepack.error##']);
        $this->assertStringContainsString('evidencepack.php?entities_id=0', $target->data['##evidencepack.url##']);
    }

    public function testFailureIsVisibleNotifiedOnceAndRetried(): void
    {
        global $DB;

        $person = $this->person('Parti2013', 4);
        $this->assertSame('', $this->schedule($person));
        $DB->update('glpi_users', ['is_active' => 0], ['id' => $person]);
        $packs = countElementsInTable(EvidencePack::TABLE);

        $this->assertSame(EvidencePackRun::FAILED, $this->runDue('2026-12-15 03:00:00'));
        $this->assertSame(EvidencePackRun::FAILED, $this->runDue('2026-12-16 03:00:00'));
        $this->assertSame($packs, countElementsInTable(EvidencePack::TABLE), 'aucun dossier');
        $run = EvidencePackRun::last(0);
        $this->assertSame(Rules::ERROR_ACCOUNT, $run['error']);
        $this->assertSame(2, (int) $run['attempts']);
        $status = $this->firstStatus('2026-12-16 04:00:00');
        $this->assertSame(EvidencePackRun::errorMessage(Rules::ERROR_ACCOUNT), $status['last_error']);

        $DB->update('glpi_users', ['is_active' => 1], ['id' => $person]);
        // Droit retiré depuis le réglage : jamais de dossier plus large.
        $DB->update('glpi_profiles_users', ['profiles_id' => 1], ['users_id' => $person]);
        $this->assertSame(EvidencePackRun::FAILED, $this->runDue('2026-12-17 03:00:00'));
        $this->assertSame(Rules::ERROR_RIGHTS, EvidencePackRun::last(0)['error']);

        $DB->update('glpi_profiles_users', ['profiles_id' => 4], ['users_id' => $person]);
        $this->assertSame(EvidencePackRun::GENERATED, $this->runDue('2026-12-18 03:00:00'));
        $this->assertSame('', EvidencePackRun::last(0)['error']);
    }

    public function testInterruptedRunIsClosedOrRetriedWithoutDuplicate(): void
    {
        global $DB;

        $this->assertSame('', $this->schedule($this->person('Reprise2013', 4)));
        $this->assertSame(EvidencePackRun::GENERATED, $this->runDue('2026-12-15 03:00:00'));
        $run = EvidencePackRun::last(0);
        $packs = countElementsInTable(EvidencePack::TABLE);

        // Arrêt juste après l'archivage : le passage est clos avec le dossier existant.
        $DB->update(EvidencePackRun::getTable(), [
            'status' => Rules::STATUS_RUNNING, 'plugin_grcmanager_evidencepacks_id' => 0,
        ], ['id' => $run['id']]);
        $this->assertSame(EvidencePackRun::NOTHING_TO_DO, $this->runDue('2026-12-15 04:00:00'), 'en cours');
        $this->assertSame(
            EvidencePackRun::errorMessage(Rules::ERROR_INTERRUPTED),
            $this->firstStatus('2026-12-16 02:00:00')['last_error']
        );
        $this->assertSame(EvidencePackRun::GENERATED, $this->runDue('2026-12-16 03:00:00'));
        $this->assertSame($packs, countElementsInTable(EvidencePack::TABLE));
        $this->assertSame(
            (int) $run['plugin_grcmanager_evidencepacks_id'],
            (int) EvidencePackRun::last(0)['plugin_grcmanager_evidencepacks_id']
        );

        // Arrêt avant l'archivage : la ligne sans document est retirée, le dossier est produit.
        $DB->update(EvidencePackRun::getTable(), [
            'status' => Rules::STATUS_RUNNING, 'plugin_grcmanager_evidencepacks_id' => 0,
        ], ['id' => $run['id']]);
        $DB->update(EvidencePack::TABLE, ['documents_id' => 0], [Tables::RUN_FK => $run['id']]);
        $this->assertSame(EvidencePackRun::GENERATED, $this->runDue('2026-12-17 03:00:00'));
        $this->assertSame($packs, countElementsInTable(EvidencePack::TABLE));
    }

    public function testRetentionRemovesOnlyOldScheduledPacks(): void
    {
        $manual = EvidencePack::generate(0);
        $this->assertSame('', $manual['error']);
        $this->assertSame('', $this->schedule($this->person('Garde2013', 4), ['keep_count' => 1]));
        $packs = [];
        foreach (['2026-09-02', '2026-10-02', '2026-11-02'] as $i => $day) {
            $this->assertSame(EvidencePackRun::GENERATED, $this->runDue($day . ' 03:00:00'));
            $packs[$i] = (int) EvidencePackRun::last(0)['plugin_grcmanager_evidencepacks_id'];
            if ($i === 0) {
                // Dossier rattaché à une fiche : conservé.
                $control = new Control();
                $control->getFromDBByCrit(['code' => 'A.5.1', 'entities_id' => 0]);
                (new Document_Item())->add([
                    'documents_id' => (int) $this->pack($packs[0])['documents_id'],
                    'itemtype'     => Control::class,
                    'items_id'     => $control->getID(),
                ]);
            }
            if ($i === 1) {
                $removedDocument = (int) $this->pack($packs[1])['documents_id'];
            }
        }
        $this->pack($packs[0]);
        $this->pack($packs[2]);
        $this->pack($manual['id']);
        $this->assertSame(0, countElementsInTable(EvidencePack::TABLE, ['id' => $packs[1]]));
        $this->assertFalse((new Document())->getFromDB($removedDocument));
    }

    public function testOnlyTheCommandLineGenerates(): void
    {
        $this->assertSame('', $this->schedule($this->person('Page2013', 4)));
        EvidencePackRun::$forceCommandLine = false;
        $this->assertSame(EvidencePackRun::COMMAND_LINE_ONLY, $this->runDue('2026-12-15 03:00:00'));
        $this->assertNull(EvidencePackRun::last(0));
        $task = EvidencePackRun::cronTask();
        $this->assertNotNull($task);
        $task->update(['id' => $task->getID(), 'mode' => CronTask::MODE_INTERNAL]);
        $this->assertTrue($this->firstStatus()['not_cli']);
    }

    public function testNotificationReachesTheResponsibleAndTheAuthor(): void
    {
        $person = $this->person('Notifie2013', 4);
        $this->assertSame('', $this->schedule($person));
        $run = new EvidencePackRun();
        $id = (int) $run->add([
            'entities_id' => 0, 'period_start' => '2026-12-01', 'users_id' => $person,
            'status' => Rules::STATUS_FAILED, 'error' => Rules::ERROR_RIGHTS,
        ]);
        $this->assertTrue($run->getFromDB($id));
        $target = new NotificationTargetEvidencePackRun(0, EvidencePackRun::EVENT_FAILED, $run);
        $this->assertArrayHasKey(EvidencePackRun::EVENT_FAILED, $target->getEvents());
        $target->addDataForTemplate(EvidencePackRun::EVENT_FAILED);
        $this->assertContains(EvidencePackRun::errorMessage(Rules::ERROR_RIGHTS), $target->data);
        $this->assertSame(1, countElementsInTable('glpi_notifications', [
            'itemtype' => EvidencePackRun::class, 'event' => EvidencePackRun::EVENT_FAILED, 'is_active' => 1,
        ]));
    }

    public function testConfigurationBlock(): void
    {
        $this->assertTrue(EvidencePackScheduleBlock::canView());
        $html = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
            EvidencePackScheduleBlock::template(),
            EvidencePackScheduleBlock::data()
        );
        $this->assertStringContainsString(EvidencePackScheduleBlock::ANCHOR, $html);
        $this->assertStringContainsString('data-pack-schedule="new"', $html);
        $this->assertFalse(EvidencePackScheduleBlock::handle());

        $this->assertSame('', $this->schedule($this->person('Bloc2021', 4)));
        $html = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
            EvidencePackScheduleBlock::template(),
            EvidencePackScheduleBlock::data()
        );
        $this->assertStringContainsString('data-pack-schedule="' . ($this->only()['id'] ?? 0) . '"', $html);
        $this->assertStringContainsString('delete_evidence_pack_schedule', $html);
    }
}
