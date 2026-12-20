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
use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\BusinessProcessRecovery;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\RestrictedDocument;

/**
 * Issue #1647 : preuve (capture, journal de restauration) jointe à un test de reprise : document de la
 * GED de GLPI lié au test, lisible avec le processus seulement, visible sur l'actif testé et dans la
 * preuve de la mesure A.5.30, supprimé avec le test.
 */
final class BusinessProcessRecoveryEvidenceTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    /** @var list<string> */
    private array $files = [];

    /** @var list<int> */
    private array $documents = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        // Le fichier rangé par GLPI survivrait au retour en arrière de la base.
        foreach ($this->documents as $documentsId) {
            $document = new Document();
            if ($document->getFromDB($documentsId)) {
                $document->delete(['id' => $documentsId], true);
            }
        }
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    private function log(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'grc');
        file_put_contents($path, "2026-04-10 10:02 restore job DEMO finished\n");
        $this->files[] = $path;

        return $path;
    }

    /**
     * @return array{0: BusinessProcess, 1: BusinessProcessRecovery, 2: int}
     */
    private function testedProcess(): array
    {
        $process = new BusinessProcess();
        $processId = (int) $process->add([
            'name' => 'Facturation DEMO', 'entities_id' => 0, 'rto_hours' => 4, 'rpo_hours' => 1,
        ]);
        $this->assertTrue($process->getFromDB($processId));
        $server = (int) (new Computer())->add(['name' => 'SRV-DEMO-FACTURATION', 'entities_id' => 0]);
        $this->assertGreaterThan(0, (int) (new BusinessProcessItem())->add([
            'plugin_grcmanager_businessprocesses_id' => $processId,
            'itemtype' => 'Computer', 'items_id' => $server,
        ]));
        $recovery = new BusinessProcessRecovery();
        $testsId = (int) $recovery->add([
            'plugin_grcmanager_businessprocesses_id' => $processId,
            'test_date' => date('Y-m-d'), 'measured_minutes' => 90, 'measured_rpo_minutes' => 0,
            'exercise_type' => 'technical_restore', 'asset' => 'Computer:' . $server,
        ]);
        $this->assertGreaterThan(0, $testsId);
        $this->assertTrue($recovery->getFromDB($testsId));

        return [$process, $recovery, $server];
    }

    private function attach(BusinessProcessRecovery $recovery, string $name): int
    {
        $documentsId = $recovery->attachEvidence($this->log(), $name);
        if ($documentsId > 0) {
            $this->documents[] = $documentsId;
        }

        return $documentsId;
    }

    public function testEvidenceIsAGlpiDocumentOfTheTestShownOnTheProcessAndTheAsset(): void
    {
        [$process, $recovery, $server] = $this->testedProcess();
        $since = date('Y-m-d', strtotime('-1 day'));
        $before = BusinessProcessRecovery::evidenceCounts($since);
        $this->assertGreaterThanOrEqual(1, $before['total']);
        $documentsId = $this->attach($recovery, '../restore-log.txt');
        $this->assertGreaterThan(0, $documentsId);

        $document = new Document();
        $this->assertTrue($document->getFromDB($documentsId));
        $this->assertSame('restore-log.txt', $document->fields['filename'], 'aucun chemin conservé');
        $this->assertSame(1, countElementsInTable(Document_Item::getTable(), [
            'documents_id' => $documentsId,
            'itemtype'     => BusinessProcessRecovery::class,
            'items_id'     => $recovery->getID(),
        ]));
        $this->assertSame(
            ['itemtype' => BusinessProcessRecovery::class, 'items_id' => (int) $recovery->getID()],
            RestrictedDocument::sourceOf($documentsId)
        );

        // Onglet du processus et historique de l'actif : la preuve et son lien de téléchargement.
        $evidence = BusinessProcessRecovery::strategy($process)['tests'][0]['evidence'];
        $this->assertSame([$documentsId], array_column($evidence, 'id'));
        $this->assertStringContainsString('document.send.php?docid=' . $documentsId, $evidence[0]['url']);
        $history = BusinessProcessRecovery::forItem('Computer', $server);
        $this->assertSame([$documentsId], array_column($history[0]['evidence'], 'id'));

        ob_start();
        BusinessProcessRecovery::displayTabContentForItem($process);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('name="evidence_file"', $html);
        $this->assertStringContainsString('name="attach_evidence"', $html);
        $this->assertStringContainsString('multipart/form-data', $html);
        $this->assertStringContainsString('restore-log.txt', $html);

        // Lecture du fichier : par le test (Document::canViewFile()), comme le lien affiché.
        $this->assertTrue($document->canViewFile([
            'itemtype' => BusinessProcessRecovery::class, 'items_id' => $recovery->getID(),
        ]));

        // Preuve de A.5.30 (couverture des sauvegardes) : tests récents avec une preuve jointe.
        $this->assertSame(
            ['total' => $before['total'], 'documented' => $before['documented'] + 1],
            BusinessProcessRecovery::evidenceCounts($since)
        );
        $sources = BackupCoverage::evidenceSources();
        $restore = array_values(array_filter($sources, static fn (array $s): bool => $s['key'] === 'restore_tests'));
        $this->assertContains('ti ti-file-certificate', array_column($restore[0]['badges'], 'icon'));
    }

    public function testNoAccessWithoutTheContinuityRight(): void
    {
        [$process, $recovery] = $this->testedProcess();
        $documentsId = $this->attach($recovery, 'capture.txt');
        $this->assertGreaterThan(0, $documentsId);

        // Droit Documents de GLPI sans la rubrique continuité : document refusé, rien affiché.
        $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] = 0;
        $this->assertFalse((new Document())->can($documentsId, READ));
        $this->assertFalse($recovery->canViewItem());
        $this->assertFalse(BusinessProcessRecovery::displayTabContentForItem($process));
        $this->assertSame(0, $this->attach($recovery, 'autre.txt'));

        // Lecture seule de la continuité : preuve visible, pas d'envoi ni de retrait.
        $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] = READ;
        $this->assertTrue($recovery->canViewItem());
        $this->assertFalse($recovery->canAttachEvidence());
        $this->assertSame(0, $this->attach($recovery, 'autre.txt'));
        $this->assertFalse($recovery->removeEvidence($documentsId));
        ob_start();
        BusinessProcessRecovery::displayTabContentForItem($process);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('capture.txt', $html);
        $this->assertStringNotContainsString('name="evidence_file"', $html);
        $this->assertStringNotContainsString('name="remove_evidence"', $html);

        // Sans droit de créer un document dans GLPI : pas d'envoi.
        $right = Installer::CONTINUITY_RIGHT;
        $_SESSION['glpiactiveprofile'][$right] = $this->session['glpiactiveprofile'][$right];
        $_SESSION['glpiactiveprofile']['document'] = READ;
        $_SESSION['glpiactiveprofile']['followup'] = 0;
        $this->assertFalse($recovery->canAttachEvidence());
        $this->assertSame(0, $this->attach($recovery, 'autre.txt'));
    }

    public function testEvidenceIsRemovedAloneOrWithTheTest(): void
    {
        [, $recovery] = $this->testedProcess();
        $first = $this->attach($recovery, 'restore-1.txt');
        $second = $this->attach($recovery, 'restore-2.txt');
        $this->assertGreaterThan(0, $first);
        $this->assertGreaterThan(0, $second);

        // Un document qui n'est pas une preuve de ce test ne se retire pas ici.
        $this->assertFalse($recovery->removeEvidence(999999999));
        $this->assertTrue($recovery->removeEvidence($first));
        $this->assertFalse((new Document())->getFromDB($first));
        $this->assertNull(RestrictedDocument::sourceOf($first));

        // Test supprimé : sa preuve aussi.
        $this->assertTrue($recovery->delete(['id' => $recovery->getID()], true));
        $this->assertFalse((new Document())->getFromDB($second));
        $this->assertSame(0, countElementsInTable(Document_Item::getTable(), [
            'itemtype' => BusinessProcessRecovery::class,
        ]));
    }

    public function testDisguisedContentIsRefused(): void
    {
        [, $recovery] = $this->testedProcess();
        $path = (string) tempnam(sys_get_temp_dir(), 'grc');
        file_put_contents($path, "<?php echo 'x';\n");
        $this->files[] = $path;
        $before = countElementsInTable(Document::getTable());
        $this->assertSame(0, $recovery->attachEvidence($path, 'capture.pdf'));
        $this->assertSame($before, countElementsInTable(Document::getTable()));
    }
}
