<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\EvidenceSourceSettings;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\EvidenceRecurrence;
use GlpiPlugin\Grcmanager\EvidenceSource;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceSourceRules as Rules;
use GlpiPlugin\Grcmanager\Services\Evidence\SharePointLibraryReader;

/**
 * Issue #1449 : une preuve suit un dossier surveillé ; un fichier plus récent propose une nouvelle
 * date de validité, appliquée seulement sur clic et journalisée ; chemins hors du dossier des
 * preuves et profils sans droit refusés sans rien créer.
 */
final class EvidenceSourceTest extends GrcmanagerIntegrationTestCase
{
    private string $relative = '';

    private string $root = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->relative = '_plugins/grcmanager/phpunit-1449-' . bin2hex(random_bytes(4));
        $saved = EvidenceSourceSettings::save($this->relative, '', 1, false);
        $this->assertTrue($saved['saved']);
        $this->root = (string) EvidenceSourceSettings::directory();
        $this->assertNotSame('', $this->root);
    }

    protected function tearDown(): void
    {
        if ($this->root !== '' && is_dir($this->root)) {
            $this->remove($this->root);
        }
        parent::tearDown();
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        foreach (scandir($path) ?: [] as $name) {
            if ($name !== '.' && $name !== '..') {
                $this->remove($path . DIRECTORY_SEPARATOR . $name);
            }
        }
        @rmdir($path);
    }

    private function evidence(string $validUntil = '2026-01-31'): Evidence
    {
        $entityId = $this->createTestEntity(0, 'PHPUnit evidence source ' . random_int(1000, 9999));
        $policy = new Policy();
        $policy->getFromDB((int) $policy->add(['title' => 'PHPUnit watched policy', 'entities_id' => $entityId]));
        $documentsId = (int) (new \Document())->add(['name' => 'PHPUnit backup report', 'entities_id' => $entityId]);
        (new \Document_Item())->add([
            'documents_id' => $documentsId,
            'itemtype'     => Policy::class,
            'items_id'     => $policy->getID(),
        ]);
        $evidence = new Evidence();
        $evidence->getFromDB((int) $evidence->add([
            'itemtype'     => Policy::class,
            'items_id'     => $policy->getID(),
            'documents_id' => $documentsId,
            'valid_until'  => $validUntil,
        ]));
        $this->assertGreaterThan(0, $evidence->getID());

        return $evidence;
    }

    private function sourceRow(Evidence $evidence): array
    {
        return EvidenceSource::forEvidences([$evidence->getID()])[$evidence->getID()] ?? [];
    }

    private function auditCount(Evidence $evidence): int
    {
        return countElementsInTable(AuditLog::getTable(), [
            'action'   => EvidenceSource::AUDIT_ACTION,
            'itemtype' => Evidence::class,
            'items_id' => $evidence->getID(),
        ]);
    }

    private function drop(string $folder, string $name, int $time): void
    {
        $path = $this->root . DIRECTORY_SEPARATOR . $folder . DIRECTORY_SEPARATOR . $name;
        file_put_contents($path, 'fictitious evidence');
        touch($path, $time);
    }

    public function testNewFileProposesARenewalAppliedOnlyOnClickAndLogged(): void
    {
        $evidence = $this->evidence('2026-01-31');
        EvidenceRecurrence::saveFor($evidence->getID(), ['period_unit' => 'month', 'period_count' => 1]);
        $this->assertSame('', EvidenceSource::saveFor($evidence, [
            'source_type'   => Rules::TYPE_FOLDER,
            'folder'        => 'backups/monthly',
            'validity_days' => 90,
        ]));
        $row = $this->sourceRow($evidence);
        $this->assertSame('backups/monthly', $row['folder']);
        $this->assertDirectoryExists($this->root . '/backups/monthly');

        $fileTime = (int) strtotime('2026-03-04 10:00:00');
        $this->drop('backups/monthly', 'backup-march.pdf', $fileTime);
        $this->drop('backups/monthly', 'run.php', $fileTime + 3600);
        $this->assertTrue(EvidenceSource::checkSource((int) $row['id']));

        $row = $this->sourceRow($evidence);
        $this->assertSame('backup-march.pdf', $row['proposed_name']);
        $this->assertSame(1, (int) $row['ignored_count']);
        $evidence->getFromDB($evidence->getID());
        $this->assertSame('2026-01-31', $evidence->fields['valid_until'], 'Rien ne change sans clic.');
        $this->assertSame(0, $this->auditCount($evidence));

        $this->assertSame('2026-06-02', EvidenceSource::accept($evidence));
        $evidence->getFromDB($evidence->getID());
        $this->assertSame('2026-06-02', $evidence->fields['valid_until']);
        $rhythm = EvidenceRecurrence::forEvidences([$evidence->getID()])[$evidence->getID()];
        $this->assertSame('2026-03-04', $rhythm['last_collected']);
        $this->assertSame(1, $this->auditCount($evidence));
        $row = $this->sourceRow($evidence);
        $this->assertNull($row['proposed_date']);

        // Le même fichier n'est plus proposé ; un fichier plus récent l'est, puis peut être écarté.
        $this->assertFalse(EvidenceSource::checkSource((int) $row['id']));
        $this->drop('backups/monthly', 'backup-april.pdf', (int) strtotime('2026-04-04 10:00:00'));
        $this->assertTrue(EvidenceSource::checkSource((int) $row['id']));
        $this->assertTrue(EvidenceSource::dismiss($evidence));
        $evidence->getFromDB($evidence->getID());
        $this->assertSame('2026-06-02', $evidence->fields['valid_until'], 'Écarter ne change pas la preuve.');
        $this->assertSame(2, $this->auditCount($evidence));
        $this->assertNull(EvidenceSource::accept($evidence), 'Plus rien à accepter.');
    }

    public function testPathsOutsideTheEvidenceFolderAreRefusedWithoutAnyRow(): void
    {
        $evidence = $this->evidence();
        foreach (['../../config', '/etc', 'a/../../b', 'C:/Windows', ''] as $folder) {
            $this->assertSame('path', EvidenceSource::saveFor($evidence, [
                'source_type' => Rules::TYPE_FOLDER,
                'folder'      => $folder,
            ]), $folder);
        }
        $this->assertSame(EvidenceSource::ERROR_LIBRARY_DENIED, EvidenceSource::saveFor($evidence, [
            'source_type' => Rules::TYPE_SHAREPOINT,
            'library_key' => Rules::libraryKey('https://contoso.sharepoint.com/sites/HR', 'Documents'),
        ]));
        $this->assertSame([], $this->sourceRow($evidence));
    }

    public function testSymbolicLinkLeavingTheEvidenceFolderIsNeverRead(): void
    {
        $evidence = $this->evidence();
        $outside = $this->root . '-outside';
        @mkdir($outside);
        file_put_contents($outside . '/secret.pdf', 'x');
        try {
            if (!@symlink($outside, $this->root . '/escape')) {
                $this->markTestSkipped('Symbolic links are not available here.');
            }
            $this->assertSame(EvidenceSource::ERROR_FOLDER, EvidenceSource::saveFor($evidence, [
                'source_type' => Rules::TYPE_FOLDER,
                'folder'      => 'escape',
            ]));
            $this->assertSame([], $this->sourceRow($evidence));
        } finally {
            $this->remove($outside);
        }
    }

    public function testProfileWithoutRightCreatesNothing(): void
    {
        $evidence = $this->evidence();
        $saved = $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME];
        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ;
        $_SESSION['glpiactiveprofile'][SectionRights::POLICY] = READ;
        // Issue #1481 : les preuves des mesures ont le droit de la rubrique des mesures.
        $_SESSION['glpiactiveprofile'][SectionRights::CONTROL] = READ;
        try {
            $this->assertNull(EvidenceSource::editableEvidence(
                (string) $evidence->fields['itemtype'],
                (int) $evidence->fields['items_id'],
                (int) $evidence->fields['documents_id']
            ));
            $this->assertSame('rights', EvidenceSource::saveFor($evidence, [
                'source_type' => Rules::TYPE_FOLDER,
                'folder'      => 'reports',
            ]));
            $this->assertNull(EvidenceSource::accept($evidence));
            $this->assertFalse(EvidenceSource::dismiss($evidence));
        } finally {
            $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = $saved;
            $_SESSION['glpiactiveprofile'][SectionRights::POLICY] = $saved;
            $_SESSION['glpiactiveprofile'][SectionRights::CONTROL] = $saved;
        }
        $this->assertSame([], $this->sourceRow($evidence));
        $this->assertDirectoryDoesNotExist($this->root . '/reports');
        $this->assertSame(0, $this->auditCount($evidence));
    }

    public function testScheduledRunOnlyProposesAndIsDisabledByDefault(): void
    {
        $task = new \CronTask();
        $this->assertTrue($task->getFromDBbyName(EvidenceSource::class, EvidenceSourceSettings::CRON_NAME));
        $evidence = $this->evidence('2026-01-31');
        EvidenceSource::saveFor($evidence, ['source_type' => Rules::TYPE_FOLDER, 'folder' => 'logs']);
        $this->drop('logs', 'log-review.xlsx', (int) strtotime('2026-02-10 08:00:00'));
        $this->assertSame(0, EvidenceSource::cronEvidencesourcewatch($task), 'Désactivée : aucun passage.');
        $this->assertNull($this->sourceRow($evidence)['last_check']);

        $run = EvidenceSource::runAll();
        $this->assertGreaterThanOrEqual(1, $run['proposals']);
        $this->assertSame('log-review.xlsx', $this->sourceRow($evidence)['proposed_name']);
        $evidence->getFromDB($evidence->getID());
        $this->assertSame('2026-01-31', $evidence->fields['valid_until']);
    }

    public function testProposedFileIsImportedOnlyOnClickWithTheRights(): void
    {
        $evidence = $this->evidence('2026-01-31');
        $itemsId = (int) $evidence->fields['items_id'];
        $links = ['itemtype' => Policy::class, 'items_id' => $itemsId];
        EvidenceSource::saveFor($evidence, [
            'source_type' => Rules::TYPE_FOLDER, 'folder' => 'imports', 'validity_days' => 90,
        ]);
        $sourceId = (int) $this->sourceRow($evidence)['id'];
        $this->drop('imports', 'report.txt', (int) strtotime('2026-03-04 10:00:00'));
        $this->assertTrue(EvidenceSource::checkSource($sourceId));
        $this->assertSame(1, countElementsInTable('glpi_documents_items', $links), 'rien sans clic');

        // Sans droit de créer un document, puis fichier changé depuis la proposition : rien n'est créé.
        $saved = $_SESSION['glpiactiveprofile']['document'];
        $_SESSION['glpiactiveprofile']['document'] = READ;
        $this->assertSame('rights', EvidenceSource::import($evidence)['error']);
        $_SESSION['glpiactiveprofile']['document'] = $saved;
        $this->drop('imports', 'report.txt', (int) strtotime('2026-03-05 10:00:00'));
        $this->assertSame(SharePointLibraryReader::ERROR_CHANGED, EvidenceSource::import($evidence)['error']);
        $this->assertSame(1, countElementsInTable('glpi_documents_items', $links));

        $this->assertTrue(EvidenceSource::checkSource($sourceId));
        $import = EvidenceSource::import($evidence);
        $this->assertSame('', $import['error']);
        $this->assertSame('2026-06-03', $import['valid_until']);
        $document = new \Document();
        $this->assertTrue($document->getFromDB($import['documents_id']));
        $this->assertSame('report.txt', $document->fields['name']);
        $this->assertSame((int) $evidence->fields['entities_id'], (int) $document->fields['entities_id']);
        $this->assertSame(
            'fictitious evidence',
            file_get_contents(GLPI_DOC_DIR . '/' . $document->fields['filepath'])
        );
        $this->assertSame(2, countElementsInTable('glpi_documents_items', $links), 'l\'ancien document reste');
        $this->assertFileExists($this->root . '/imports/report.txt', 'le dossier surveillé ne change pas');
        $row = $this->sourceRow($evidence);
        $this->assertSame($import['documents_id'], (int) $row['documents_id_imported']);
        $this->assertNull($row['proposed_date']);
        $data = EvidenceSource::tabData(Evidence::getDocumentsFor($this->policy($itemsId)));
        $this->assertSame('report.txt', $data['sources'][0]['imported']['name'] ?? '');
        // Second clic : plus rien à importer.
        $this->assertSame(SharePointLibraryReader::ERROR_CHANGED, EvidenceSource::import($evidence)['error']);
        $this->assertSame(2, countElementsInTable('glpi_documents_items', $links));
    }

    public function testMisleadingContentIsNotImported(): void
    {
        $evidence = $this->evidence('2026-01-31');
        EvidenceSource::saveFor($evidence, ['source_type' => Rules::TYPE_FOLDER, 'folder' => 'fake']);
        // Texte présenté comme un PDF.
        $this->drop('fake', 'report.pdf', (int) strtotime('2026-03-04 10:00:00'));
        $this->assertTrue(EvidenceSource::checkSource((int) $this->sourceRow($evidence)['id']));
        $this->assertSame(EvidenceSource::ERROR_REFUSED, EvidenceSource::import($evidence)['error']);
        $evidence->getFromDB($evidence->getID());
        $this->assertSame('2026-01-31', $evidence->fields['valid_until']);
        $this->assertNotNull($this->sourceRow($evidence)['proposed_date'], 'la proposition reste');
    }

    public function testTheOwnerIsNotifiedOncePerProposalWhenEnabled(): void
    {
        global $CFG_GLPI, $DB, $GLPI_CACHE;

        $where = ['itemtype' => Evidence::class, 'event' => Evidence::RENEWAL_EVENT];
        $this->assertSame(
            1,
            countElementsInTable('glpi_notifications', $where + ['is_active' => 0]),
            'désactivée au départ'
        );
        $evidence = $this->evidence('2026-01-31');
        // Sous-entité insérée directement : cache des fils de getSonsOf() réinitialisé.
        $GLPI_CACHE->delete('sons_cache_glpi_entities_0');
        $owner = $this->createTestUser('Resp2021', 'Exemple');
        (new \Profile_User())->deleteByCriteria(['users_id' => $owner], true);
        (new \Profile_User())->add([
            'users_id' => $owner, 'profiles_id' => 4, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        (new \UserEmail())->add(['users_id' => $owner, 'email' => 'resp2021@example.org', 'is_default' => 1]);
        $evidence->update(['id' => $evidence->getID(), 'users_id' => $owner]);
        EvidenceSource::saveFor($evidence, ['source_type' => Rules::TYPE_FOLDER, 'folder' => 'mail']);
        $sourceId = (int) $this->sourceRow($evidence)['id'];
        $queued = static fn (): int => countElementsInTable('glpi_queuednotifications', [
            'itemtype' => Evidence::class, 'items_id' => $evidence->getID(), 'event' => Evidence::RENEWAL_EVENT,
        ]);
        $config = [$CFG_GLPI['use_notifications'], $CFG_GLPI['notifications_mailing']];
        $CFG_GLPI['use_notifications'] = $CFG_GLPI['notifications_mailing'] = 1;
        try {
            $this->drop('mail', 'march.pdf', (int) strtotime('2026-03-04 10:00:00'));
            $this->assertTrue(EvidenceSource::checkSource($sourceId));
            $this->assertSame(0, $queued(), 'désactivée : aucun envoi');

            $DB->update('glpi_notifications', ['is_active' => 1], $where);
            $this->assertTrue(EvidenceSource::checkSource($sourceId));
            $this->assertSame(0, $queued(), 'même fichier : pas une nouvelle proposition');
            $this->drop('mail', 'april.pdf', (int) strtotime('2026-04-04 10:00:00'));
            $this->assertTrue(EvidenceSource::checkSource($sourceId));
            $this->assertSame(1, $queued());
            $mail = $DB->request(['FROM' => 'glpi_queuednotifications', 'WHERE' => [
                'itemtype' => Evidence::class, 'items_id' => $evidence->getID(),
            ]])->current();
            $this->assertSame('resp2021@example.org', $mail['recipient']);
            $this->assertStringContainsString('april.pdf', (string) $mail['body_text']);

            // Profil sans lecture des mesures : plus aucun envoi.
            $DB->update('glpi_profiles_users', ['profiles_id' => 1], ['users_id' => $owner]);
            $this->drop('mail', 'may.pdf', (int) strtotime('2026-05-04 10:00:00'));
            $this->assertTrue(EvidenceSource::checkSource($sourceId));
            $this->assertSame(1, $queued());
        } finally {
            [$CFG_GLPI['use_notifications'], $CFG_GLPI['notifications_mailing']] = $config;
            $GLPI_CACHE->delete('sons_cache_glpi_entities_0');
        }
    }

    private function policy(int $id): Policy
    {
        $policy = new Policy();
        $this->assertTrue($policy->getFromDB($id));

        return $policy;
    }
}
