<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EvidencePack;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidencePackRules as Rules;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidencePackScheduleRules as ScheduleRules;

/**
 * Issue #868 : dossier de preuves exportable pour l'auditeur (archive ZIP par périmètre).
 */
final class EvidencePackTest extends GrcmanagerIntegrationTestCase
{
    private function rootControl(): int
    {
        $control = new Control();
        $this->assertTrue($control->getFromDBByCrit(['code' => 'A.5.1', 'entities_id' => 0]));

        return (int) $control->getID();
    }

    private function attachedDocument(int $controlId, string $name, string $content, int $entityId = 0): int
    {
        $file = 'pack-test-' . uniqid() . '.txt';
        file_put_contents(GLPI_TMP_DIR . '/' . $file, $content);
        $documentsId = (int) (new \Document())->add([
            'name'          => $name,
            'entities_id'   => $entityId,
            'is_recursive'  => 0,
            '_filename'     => [$file],
            '_tag_filename' => [$file],
        ]);
        $this->assertGreaterThan(0, $documentsId);
        $this->assertGreaterThan(0, (int) (new \Document_Item())->add([
            'documents_id' => $documentsId,
            'itemtype'     => Control::class,
            'items_id'     => $controlId,
        ]));

        return $documentsId;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<int, string> id du document => état
     */
    private function statesOf(array $data, int $controlId): array
    {
        $code = (new Control());
        $code->getFromDB($controlId);
        $states = [];
        foreach ($data['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                if ($group['key'] === 'controls' && $row['code'] === $code->fields['code']) {
                    foreach ($row['links'] as $link) {
                        $states[$link['documents_id']] = $link['state'];
                    }
                }
            }
        }

        return $states;
    }

    public function testPackHoldsReadableValidEvidenceWithFingerprints(): void
    {
        global $DB;

        $controlId = $this->rootControl();
        $valid = $this->attachedDocument($controlId, 'Fictive valid evidence', "valid evidence\n");
        $expired = $this->attachedDocument($controlId, 'Fictive expired evidence', "expired evidence\n");
        $DB->insert('glpi_plugin_grcmanager_evidences', [
            'itemtype'     => Control::class,
            'items_id'     => $controlId,
            'documents_id' => $expired,
            'valid_until'  => '2020-01-31',
        ]);
        // Document d'une entité hors de la session : jamais lu, jamais nommé.
        $other = $this->createTestEntity(0, 'Fictive other entity');
        $hidden = $this->attachedDocument($controlId, 'Fictive hidden evidence', "hidden\n", $other);
        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$other]));
        $_SESSION['glpiactiveentities_string'] = implode("','", $_SESSION['glpiactiveentities']);

        $states = $this->statesOf(EvidencePack::collect(0), $controlId);
        $this->assertSame(Rules::STATE_INCLUDED, $states[$valid] ?? null);
        $this->assertSame(Rules::STATE_EXPIRED, $states[$expired] ?? null);
        $this->assertArrayNotHasKey($hidden, $states);

        $result = EvidencePack::generate(0);
        $this->assertSame('', $result['error']);
        $row = $DB->request(['FROM' => EvidencePack::TABLE, 'WHERE' => ['id' => $result['id']]])->current();
        $this->assertNotNull($row);
        $document = new \Document();
        $this->assertTrue($document->getFromDB((int) $row['documents_id']));
        $zipPath = GLPI_DOC_DIR . '/' . $document->fields['filepath'];
        $this->assertSame(hash_file('sha256', $zipPath), $row['sha256']);
        $this->assertSame(
            ['itemtype' => EvidencePack::class, 'items_id' => (int) $result['id']],
            RestrictedDocument::sourceOf((int) $row['documents_id'])
        );
        $this->assertTrue(EvidencePack::canRead((int) $result['id']), 'Readable by its author.');

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath));
        $validFile = new \Document();
        $validFile->getFromDB($valid);
        $entry = Rules::entryName($valid, (string) $validFile->fields['filename']);
        $this->assertNotFalse($zip->locateName('index.pdf'));
        $this->assertSame("valid evidence\n", $zip->getFromName($entry));
        $sums = (string) $zip->getFromName('SHA256SUMS.txt');
        $this->assertStringContainsString(hash('sha256', "valid evidence\n") . '  ' . $entry, $sums);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();
        foreach ($names as $name) {
            $this->assertStringStartsNotWith('evidence/' . $expired . '-', $name, 'Expired evidence not included.');
            $this->assertStringStartsNotWith('evidence/' . $hidden . '-', $name, 'Unreadable evidence not included.');
        }
        $this->assertContains((int) $result['id'], array_column(EvidencePack::history(), 'id'));
    }

    public function testSizeLimitKeepsLargeFilesOut(): void
    {
        $controlId = $this->rootControl();
        EvidencePack::saveMaxMb(1);
        $this->assertSame(1, EvidencePack::getMaxMb());
        $large = $this->attachedDocument($controlId, 'Fictive large evidence', str_repeat('x', 1100000));

        $states = $this->statesOf(EvidencePack::collect(0), $controlId);
        $this->assertSame(Rules::STATE_TOO_LARGE, $states[$large] ?? null);
    }

    public function testPerimeterOutsideTheSessionIsRefused(): void
    {
        $result = EvidencePack::generate(987654321);
        $this->assertSame(0, $result['id']);
        $this->assertNotSame('', $result['error']);
    }

    /** @return list<string> archives restées dans le dossier temporaire de GLPI */
    private static function temporaryArchives(): array
    {
        return glob(GLPI_TMP_DIR . '/evidence-pack-entity0-*') ?: [];
    }

    /**
     * Issue #2030 : une mesure aux nombreuses pièces. Chacune a sa ligne : dans une seule ligne de tableau, les
     * dernières sortaient de la page.
     */
    public function testIndexOfAControlWithManyItemsRunsOverSeveralPages(): void
    {
        $data = EvidencePack::collect(0);
        $documents = [];
        $links = [];
        for ($id = 1; $id <= 600; $id++) {
            $documents[$id] = [
                'state' => Rules::STATE_INCLUDED, 'size' => 10, 'sha256' => hash('sha256', (string) $id),
            ];
            $links[] = [
                'documents_id' => $id, 'name' => sprintf('Fictive item %04d.', $id), 'date' => '2032-01-01 10:00:00',
                'valid_until' => null, 'expired' => false, 'stale' => false, 'next_due' => null,
                'entry' => 'evidence/' . $id . '-item.txt',
            ];
        }
        $rows = [['code' => 'A.5.1', 'title' => 'Fictive', 'applicable' => true, 'status' => '', 'links' => $links]];
        $parts = EvidencePack::renderIndex(
            0,
            ['groups' => [['title' => 'Fictive group', 'rows' => $rows]], 'documents' => $documents] + $data,
            '2032-01-01 10:00:00'
        );
        $this->assertCount(6, $parts);
        $html = implode('', $parts);
        foreach ($documents as $id => $document) {
            $this->assertSame(1, substr_count($html, sprintf('Fictive item %04d.', $id)));
            $this->assertStringContainsString($document['sha256'], $html);
        }

        $pages = static fn (string $pdf): int => (int) preg_match_all('#/Type /Page\b#', $pdf);
        $total = $pages(PdfRenderer::renderPartsToPdf($parts));
        $this->assertGreaterThan(15, $total, 'The rows are spread over the pages.');
        $this->assertSame(
            array_sum(array_map(
                static fn (string $part): int => $pages(PdfRenderer::renderPartsToPdf([$part])),
                $parts
            )),
            $total,
            'Each part starts on a new page of the same PDF.'
        );
    }

    /** Issue #2030 : l'archive temporaire ne reste ni après un succès, ni après un échec. */
    public function testTheTemporaryArchiveIsAlwaysRemoved(): void
    {
        global $DB;

        $this->attachedDocument($this->rootControl(), 'Fictive evidence', "evidence\n");
        $before = self::temporaryArchives();
        $this->assertSame('', EvidencePack::generate(0)['error']);
        $this->assertSame($before, self::temporaryArchives());

        // Le type de document ZIP refusé : l'archive ne peut pas être enregistrée.
        $packs = countElementsInTable(EvidencePack::TABLE);
        $documents = countElementsInTable('glpi_documents');
        $DB->update('glpi_documenttypes', ['is_uploadable' => 0], ['ext' => 'zip']);
        $result = EvidencePack::generate(0);
        $this->assertSame(ScheduleRules::ERROR_STORAGE, $result['code']);
        $this->assertSame($packs, countElementsInTable(EvidencePack::TABLE));
        $this->assertSame($documents, countElementsInTable('glpi_documents'), 'No document without its archive.');
        $this->assertSame($before, self::temporaryArchives());
    }

    /** Issue #2030 : une pièce disparue pendant la génération ne donne jamais une archive incomplète. */
    public function testAMissingFileNeverGivesAPartialArchive(): void
    {
        $write = new \ReflectionMethod(EvidencePack::class, 'writeZip');
        $path = GLPI_TMP_DIR . '/pack-test-' . uniqid() . '.zip';
        $files = ['evidence/1-missing.txt' => GLPI_DOC_DIR . '/absent-' . uniqid() . '.txt'];
        try {
            $written = @$write->invoke(null, $path, $files, ['index.pdf' => 'index']);
        } catch (\Throwable) {
            $written = false;
        }
        $this->assertFalse($written);
        $this->assertFileDoesNotExist($path);
    }
}
