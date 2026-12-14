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
}
