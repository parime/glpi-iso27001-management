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
        $this->assertFalse(EvidencePackRun::schedule()['is_active']);
        $task = EvidencePackRun::cronTask();
        $this->assertNotNull($task);
        $this->assertSame(CronTask::STATE_DISABLE, (int) $task->fields['state']);
        $this->assertSame(CronTask::MODE_EXTERNAL, (int) $task->fields['mode']);
        $this->assertSame(EvidencePackRun::NOTHING_TO_DO, EvidencePackRun::runDue());
        $this->assertNotSame([], EvidencePackRun::cronInfo(EvidencePackRun::CRON_NAME));
        $this->assertSame([], EvidencePackRun::cronInfo('other'));
        $status = EvidencePackRun::status();
        $this->assertNotNull($status);
        $this->assertFalse($status['active']);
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
        $this->assertSame(EvidencePackRun::GENERATED, EvidencePackRun::runDue('2026-12-15 03:00:00'));
        $this->assertSame($before['glpiID'], $_SESSION['glpiID']);
        $this->assertSame($before['glpiactiveprofile'], $_SESSION['glpiactiveprofile']);
        $this->assertSame($before['glpiactiveentities'], $_SESSION['glpiactiveentities']);

        $run = EvidencePackRun::last();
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
        $this->assertSame(EvidencePackRun::NOTHING_TO_DO, EvidencePackRun::runDue('2026-12-31 03:00:00'));
        $this->assertSame(EvidencePackRun::GENERATED, EvidencePackRun::runDue('2027-01-01 03:00:00'));
        $status = EvidencePackRun::status('2027-01-02 00:00:00');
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
        $this->assertFalse(EvidencePackRun::schedule()['is_active']);

        // Planification d'un périmètre hors de la session : ni lue, ni modifiée.
        $person = $this->person('Resp2013b', 4);
        $this->assertSame('', $this->schedule($this->person('Resp2013c', 4, $entity), ['entities_id' => $entity]));
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = "'0'";
        $this->assertNull(EvidencePackRun::status());
        $this->assertSame('perimeter', $this->schedule($person));
    }

    public function testFailureIsVisibleNotifiedOnceAndRetried(): void
    {
        global $DB;

        $person = $this->person('Parti2013', 4);
        $this->assertSame('', $this->schedule($person));
        $DB->update('glpi_users', ['is_active' => 0], ['id' => $person]);
        $packs = countElementsInTable(EvidencePack::TABLE);

        $this->assertSame(EvidencePackRun::FAILED, EvidencePackRun::runDue('2026-12-15 03:00:00'));
        $this->assertSame(EvidencePackRun::FAILED, EvidencePackRun::runDue('2026-12-16 03:00:00'));
        $this->assertSame($packs, countElementsInTable(EvidencePack::TABLE), 'aucun dossier');
        $run = EvidencePackRun::last();
        $this->assertSame(Rules::ERROR_ACCOUNT, $run['error']);
        $this->assertSame(2, (int) $run['attempts']);
        $status = EvidencePackRun::status('2026-12-16 04:00:00');
        $this->assertSame(EvidencePackRun::errorMessage(Rules::ERROR_ACCOUNT), $status['last_error']);

        $DB->update('glpi_users', ['is_active' => 1], ['id' => $person]);
        // Droit retiré depuis le réglage : jamais de dossier plus large.
        $DB->update('glpi_profiles_users', ['profiles_id' => 1], ['users_id' => $person]);
        $this->assertSame(EvidencePackRun::FAILED, EvidencePackRun::runDue('2026-12-17 03:00:00'));
        $this->assertSame(Rules::ERROR_RIGHTS, EvidencePackRun::last()['error']);

        $DB->update('glpi_profiles_users', ['profiles_id' => 4], ['users_id' => $person]);
        $this->assertSame(EvidencePackRun::GENERATED, EvidencePackRun::runDue('2026-12-18 03:00:00'));
        $this->assertSame('', EvidencePackRun::last()['error']);
    }

    public function testInterruptedRunIsClosedOrRetriedWithoutDuplicate(): void
    {
        global $DB;

        $this->assertSame('', $this->schedule($this->person('Reprise2013', 4)));
        $this->assertSame(EvidencePackRun::GENERATED, EvidencePackRun::runDue('2026-12-15 03:00:00'));
        $run = EvidencePackRun::last();
        $packs = countElementsInTable(EvidencePack::TABLE);

        // Arrêt juste après l'archivage : le passage est clos avec le dossier existant.
        $DB->update(EvidencePackRun::getTable(), [
            'status' => Rules::STATUS_RUNNING, 'plugin_grcmanager_evidencepacks_id' => 0,
        ], ['id' => $run['id']]);
        $this->assertSame(EvidencePackRun::NOTHING_TO_DO, EvidencePackRun::runDue('2026-12-15 04:00:00'), 'en cours');
        $this->assertSame(
            EvidencePackRun::errorMessage(Rules::ERROR_INTERRUPTED),
            EvidencePackRun::status('2026-12-16 02:00:00')['last_error']
        );
        $this->assertSame(EvidencePackRun::GENERATED, EvidencePackRun::runDue('2026-12-16 03:00:00'));
        $this->assertSame($packs, countElementsInTable(EvidencePack::TABLE));
        $this->assertSame(
            (int) $run['plugin_grcmanager_evidencepacks_id'],
            (int) EvidencePackRun::last()['plugin_grcmanager_evidencepacks_id']
        );

        // Arrêt avant l'archivage : la ligne sans document est retirée, le dossier est produit.
        $DB->update(EvidencePackRun::getTable(), [
            'status' => Rules::STATUS_RUNNING, 'plugin_grcmanager_evidencepacks_id' => 0,
        ], ['id' => $run['id']]);
        $DB->update(EvidencePack::TABLE, ['documents_id' => 0], [Tables::RUN_FK => $run['id']]);
        $this->assertSame(EvidencePackRun::GENERATED, EvidencePackRun::runDue('2026-12-17 03:00:00'));
        $this->assertSame($packs, countElementsInTable(EvidencePack::TABLE));
    }

    public function testRetentionRemovesOnlyOldScheduledPacks(): void
    {
        $manual = EvidencePack::generate(0);
        $this->assertSame('', $manual['error']);
        $this->assertSame('', $this->schedule($this->person('Garde2013', 4), ['keep_count' => 1]));
        $packs = [];
        foreach (['2026-09-02', '2026-10-02', '2026-11-02'] as $i => $day) {
            $this->assertSame(EvidencePackRun::GENERATED, EvidencePackRun::runDue($day . ' 03:00:00'));
            $packs[$i] = (int) EvidencePackRun::last()['plugin_grcmanager_evidencepacks_id'];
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
        $this->assertSame(EvidencePackRun::COMMAND_LINE_ONLY, EvidencePackRun::runDue('2026-12-15 03:00:00'));
        $this->assertNull(EvidencePackRun::last());
        $task = EvidencePackRun::cronTask();
        $this->assertNotNull($task);
        $task->update(['id' => $task->getID(), 'mode' => CronTask::MODE_INTERNAL]);
        $this->assertTrue(EvidencePackRun::status()['not_cli']);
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
        $this->assertFalse(EvidencePackScheduleBlock::handle());
    }
}
