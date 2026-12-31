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
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\EvidenceSourceSettings;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\EvidenceSource;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceSourceRules as Rules;

/**
 * Issue #1513 (couverture) : source d'une preuve dans une bibliothèque SharePoint (issue #1449).
 * Seules les bibliothèques autorisées par l'administrateur sont acceptées, une bibliothèque retirée
 * des réglages n'est plus lue, sans connexion Microsoft Graph rien n'est appelé ; validité modifiable
 * seulement avec les droits sur l'élément et sur le document ; tâche planifiée muette tant qu'elle
 * est désactivée. Aucune requête réseau : le client Graph est injecté (null = non configuré).
 */
final class EvidenceSourceLibraryTest extends GrcmanagerIntegrationTestCase
{
    private const LIBRARY = 'https://phpu1513.sharepoint.com/sites/Quality|Evidence';

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->assertTrue(EvidenceSourceSettings::save('', self::LIBRARY, 1, false)['saved']);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    /** @return array{0: Evidence, 1: int} */
    private function evidence(): array
    {
        $policy = new Policy();
        $policy->getFromDB((int) $policy->add(['title' => 'PHPU-1513 watched policy', 'entities_id' => 0]));
        $documentsId = (int) (new \Document())->add(['name' => 'PHPU-1513 report', 'entities_id' => 0]);
        (new \Document_Item())->add([
            'documents_id' => $documentsId, 'itemtype' => Policy::class, 'items_id' => $policy->getID(),
        ]);
        $evidence = new Evidence();
        $evidence->getFromDB((int) $evidence->add([
            'itemtype' => Policy::class, 'items_id' => $policy->getID(), 'documents_id' => $documentsId,
            'valid_until' => '2026-01-31',
        ]));
        $this->assertGreaterThan(0, $evidence->getID());

        return [$evidence, $documentsId];
    }

    private function libraryKey(): string
    {
        return EvidenceSourceSettings::libraries()[0]['key'];
    }

    public function testOnlyAllowedLibrariesAreAccepted(): void
    {
        [$evidence] = $this->evidence();

        $this->assertSame(EvidenceSource::ERROR_LIBRARY_DENIED, EvidenceSource::saveFor($evidence, [
            'source_type' => Rules::TYPE_SHAREPOINT, 'library_key' => 'phpu-1513-unknown',
        ]));
        $this->assertSame('path', EvidenceSource::saveFor($evidence, [
            'source_type' => Rules::TYPE_SHAREPOINT, 'library_key' => $this->libraryKey(), 'library_folder' => '../x',
        ]));
        $this->assertSame([], EvidenceSource::forEvidences([$evidence->getID()]), 'rien d\'enregistré');

        $this->assertSame('', EvidenceSource::saveFor($evidence, [
            'source_type' => Rules::TYPE_SHAREPOINT, 'library_key' => $this->libraryKey(),
            'library_folder' => 'Backups/2026', 'validity_days' => 90,
        ]));
        $row = EvidenceSource::forEvidences([$evidence->getID()])[$evidence->getID()];
        $this->assertSame('https://phpu1513.sharepoint.com/sites/Quality', $row['site_url']);
        $this->assertSame('Evidence', $row['library']);
        $this->assertSame('Backups/2026', $row['library_folder']);
        $this->assertSame(90, (int) $row['validity_days']);
        $this->assertSame('', (string) $row['folder']);

        // Sans connexion Graph : aucune lecture, erreur gardée sur la source.
        $this->assertFalse(EvidenceSource::checkSource((int) $row['id'], static fn () => null));
        $row = EvidenceSource::forEvidences([$evidence->getID()])[$evidence->getID()];
        $this->assertSame(EvidenceSource::ERROR_GRAPH, $row['last_error']);
        $this->assertNotNull($row['last_check']);

        // Bibliothèque retirée par l'administrateur : plus jamais lue, même avec un client.
        $this->assertTrue(EvidenceSourceSettings::save('', '', 1, false)['saved']);
        $called = false;
        $this->assertFalse(EvidenceSource::checkSource((int) $row['id'], static function () use (&$called) {
            $called = true;

            return null;
        }));
        $this->assertFalse($called, 'aucun client demandé');
        $this->assertSame(
            EvidenceSource::ERROR_LIBRARY_DENIED,
            EvidenceSource::forEvidences([$evidence->getID()])[$evidence->getID()]['last_error']
        );

        // Type vide : la source est retirée, et c'est tracé.
        $before = countElementsInTable(AuditLog::getTable(), [
            'itemtype' => Evidence::class, 'items_id' => $evidence->getID(),
        ]);
        $this->assertSame('', EvidenceSource::saveFor($evidence, ['source_type' => '']));
        $this->assertSame([], EvidenceSource::forEvidences([$evidence->getID()]));
        $this->assertSame($before + 1, countElementsInTable(AuditLog::getTable(), [
            'itemtype' => Evidence::class, 'items_id' => $evidence->getID(),
        ]));
        $this->assertFalse(EvidenceSource::checkSource(0));
    }

    public function testFolderSourcesNeedTheEvidenceFolder(): void
    {
        [$evidence] = $this->evidence();

        // Aucun dossier des preuves réglé : refus sans rien créer.
        $this->assertSame(EvidenceSource::ERROR_NOT_CONFIGURED, EvidenceSource::saveFor($evidence, [
            'source_type' => Rules::TYPE_FOLDER, 'folder' => 'backups',
        ]));
        $this->assertSame([], EvidenceSource::forEvidences([$evidence->getID()]));
        $this->assertSame(
            ['files' => [], 'ignored' => 0, 'error' => EvidenceSource::ERROR_NOT_CONFIGURED],
            EvidenceSource::inspect(['source_type' => Rules::TYPE_FOLDER, 'folder' => 'backups'])
        );
        $this->assertSame(
            EvidenceSource::ERROR_NOT_CONFIGURED,
            EvidenceSource::inspect(['source_type' => 'phpu-1513'])['error']
        );
    }

    public function testTheValidityIsEditableOnlyWithTheRights(): void
    {
        [$evidence, $documentsId] = $this->evidence();
        $itemsId = (int) $evidence->fields['items_id'];

        $editable = EvidenceSource::editableEvidence(Policy::class, $itemsId, $documentsId);
        $this->assertNotNull($editable);
        $this->assertSame($evidence->getID(), $editable->getID());

        $otherDocument = (int) (new \Document())->add(['name' => 'PHPU-1513 unrelated', 'entities_id' => 0]);
        $this->assertNull(
            EvidenceSource::editableEvidence(Policy::class, $itemsId, $otherDocument),
            'document non lié'
        );
        $this->assertNull(EvidenceSource::editableEvidence(Policy::class, 0, $documentsId));

        $_SESSION['glpiactiveprofile'][EvidenceSource::RIGHTNAME] = READ;
        $this->assertNull(EvidenceSource::editableEvidence(Policy::class, $itemsId, $documentsId), 'lecture seule');
    }

    public function testTheTabShowsEachSourceWithItsStateAndNoSecret(): void
    {
        [$evidence, $documentsId] = $this->evidence();
        EvidenceSource::saveFor($evidence, [
            'source_type' => Rules::TYPE_SHAREPOINT, 'library_key' => $this->libraryKey(), 'library_folder' => '',
        ]);
        $row = EvidenceSource::forEvidences([$evidence->getID()])[$evidence->getID()];
        EvidenceSource::checkSource((int) $row['id'], static fn () => null);

        $data = EvidenceSource::tabData([
            ['documents_id' => $documentsId, 'name' => 'PHPU-1513 report', 'evidence_id' => $evidence->getID(),
                'valid_until' => '2026-01-31'],
            ['documents_id' => 0, 'name' => 'PHPU-1513 no evidence', 'evidence_id' => 0, 'valid_until' => null],
        ]);
        $this->assertCount(1, $data['sources'], 'document sans validité ignoré');
        $source = $data['sources'][0];
        $this->assertSame(Rules::TYPE_SHAREPOINT, $source['type']);
        $this->assertSame($this->libraryKey(), $source['library_key']);
        $this->assertSame(EvidenceSource::errorMessage(EvidenceSource::ERROR_GRAPH), $source['error']);
        $this->assertNull($source['proposed']);
        $this->assertTrue($data['has_sources']);
        $this->assertFalse($data['folder_available']);
        $this->assertFalse($data['auto_enabled']);
        $this->assertNotSame('', $data['config_url']);
        $this->assertStringEndsWith('/front/evidencesource.form.php', $data['action']);

        // Chaque erreur a son message, aucune pour « pas d'erreur ».
        $codes = ['path', 'rights', EvidenceSource::ERROR_NOT_CONFIGURED, EvidenceSource::ERROR_FOLDER,
            EvidenceSource::ERROR_LIBRARY_DENIED, EvidenceSource::ERROR_GRAPH, 'phpu-1513'];
        $this->assertCount(count($codes), array_unique(array_map([EvidenceSource::class, 'errorMessage'], $codes)));
        $this->assertSame('', EvidenceSource::errorMessage(''));
    }

    public function testThePeriodicTaskIsSilentWhileDisabledAndCountsErrorsOtherwise(): void
    {
        [$evidence] = $this->evidence();
        EvidenceSource::saveFor($evidence, [
            'source_type' => Rules::TYPE_SHAREPOINT, 'library_key' => $this->libraryKey(), 'library_folder' => '',
        ]);

        $task = new CronTask();
        $this->assertSame(0, EvidenceSource::cronEvidencesourcewatch($task), 'désactivée par défaut');
        $this->assertNotSame([], EvidenceSource::cronInfo(EvidenceSourceSettings::CRON_NAME));
        $this->assertSame([], EvidenceSource::cronInfo('phpu-1513'));

        global $DB;
        $DB->delete(EvidenceSource::getTable(), ['NOT' => ['plugin_grcmanager_evidences_id' => $evidence->getID()]]);
        $run = EvidenceSource::runAll(static fn () => null);
        $this->assertSame(1, $run['sources']);
        $this->assertSame(0, $run['proposals'], 'jamais de renouvellement sans lecture');
        $this->assertSame(1, $run['errors']);
        $this->assertSame(1, EvidenceSourceSettings::lastRun()['errors']);
    }

    /**
     * Issue #2021 : fichier importé depuis SharePoint, avec les réponses de la documentation de Microsoft
     * Graph (voir SharePointLibraryReader).
     */
    public function testTheProposedFileIsImportedFromSharePoint(): void
    {
        [$evidence] = $this->evidence();
        EvidenceSource::saveFor($evidence, [
            'source_type' => Rules::TYPE_SHAREPOINT, 'library_key' => $this->libraryKey(), 'library_folder' => '2026',
            'validity_days' => 90,
        ]);
        $sourceId = (int) EvidenceSource::forEvidences([$evidence->getID()])[$evidence->getID()]['id'];
        $file = [
            'id' => '01A', 'name' => 'Report march.txt', 'size' => 19,
            'lastModifiedDateTime' => '2026-03-04T10:00:00Z', 'file' => ['mimeType' => 'text/plain'],
        ];
        $download = 'https://phpu1513.sharepoint.com/_layouts/15/download.aspx?tempauth=x';
        $calls = [];
        $graph = new EntraGraphClient(
            '11111111-2222-3333-4444-555555555555',
            'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'fictitious-secret',
            static function (string $method, string $url, array $headers) use ($file, $download, &$calls): array {
                $calls[] = [$method, $url, array_key_exists('Authorization', $headers)];
                $body = match (true) {
                    $method === 'POST'                 => ['access_token' => 't'],
                    $url === $download                 => 'fictitious evidence',
                    str_contains($url, '/drives?')     => ['value' => [['id' => 'b!e', 'name' => 'Evidence']]],
                    str_contains($url, ':/children?')  => ['value' => [$file]],
                    str_contains($url, '/root:/2026/') => $file + ['@microsoft.graph.downloadUrl' => $download],
                    default                            => ['id' => 'phpu1513.sharepoint.com,a,b'],
                };

                return [
                    'status' => 200, 'body' => is_string($body) ? $body : (string) json_encode($body),
                    'retry_after' => 0,
                ];
            }
        );
        $client = static fn (): EntraGraphClient => $graph;
        $this->assertTrue(EvidenceSource::checkSource($sourceId, $client));
        $this->assertNotSame([], $calls);
        $this->assertNotContains($download, array_column($calls, 1), 'rien n\'est téléchargé sans clic');

        $import = EvidenceSource::import($evidence, $client);
        $this->assertSame('', $import['error']);
        $this->assertNotNull($import['valid_until']);
        $this->assertContains(['GET', $download, false], $calls, 'sans le jeton');
        $document = new \Document();
        $this->assertTrue($document->getFromDB($import['documents_id']));
        $this->assertSame('Report march.txt', $document->fields['name']);
        $this->assertSame([], glob(GLPI_TMP_DIR . '/grcevidence*') ?: [], 'copie temporaire supprimée');
    }
}
