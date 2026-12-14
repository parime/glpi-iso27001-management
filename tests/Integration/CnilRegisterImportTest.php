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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\Export\OdsReader;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\CnilRegisterExport;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\CnilRegisterImport;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\RegisterActorsStore;

/**
 * Issue #1494 : import d'un registre au format du modèle de la CNIL (aperçu, application des lignes
 * cochées, droits, journal d'audit). Données fictives ; aucune assertion sur un texte traduit.
 */
final class CnilRegisterImportTest extends GrcmanagerIntegrationTestCase
{
    /**
     * Liste et fiche du modèle de la CNIL remplies en français.
     *
     * @return array<string, list<list<string>>>
     */
    private static function sheets(string $reference, string $purpose): array
    {
        return [
            'Liste' => [
                ['Coordonnées du responsable de l\'organisme', '', 'Importe', '', 'Alice', '', '1 rue Fictive', '',
                    'import@example.org'],
                ['', '', '75000', '', 'Paris', '', '0100000000'],
                [],
                ['Nom du traitement', 'N° / REF', 'Date de création', 'Mise à jour', 'Finalité(s)'],
                ['Accueil importe', $reference, '', '', 'Liste'],
                ['Messagerie importee ' . $reference, '', '', '', 'Echanges'],
            ],
            'Fiche' => [
                ['Nom du traitement', 'Accueil importe'],
                ['N° / REF', $reference],
                [],
                ['Finalité principale', $purpose],
                [],
                ['Catégories de données personnelles concernées'],
                ['État civil, identité', 'Nom', '', '', '1 an'],
                [],
                ['Catégories de personnes concernées'],
                ['Catégorie de personnes 1', 'Prestataires'],
                [],
                ['Transferts hors UE'],
                ['Organisme destinataire 1', 'Hebergeur fictif', 'Suisse', 'Pays adéquat'],
            ],
        ];
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @return array<string, array<string, mixed>>
     */
    private static function byKey(array $lines): array
    {
        return array_column($lines, null, 'key');
    }

    public function testPreviewThenApplyCreatesUpdatesAndLogs(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'Entite import CNIL ' . random_int(1000, 9999));
        $reference = 'IMP-' . random_int(10000, 99999);
        $document = CnilRegisterImport::read(self::sheets($reference, 'Accueillir les visiteurs'));
        $this->assertNotNull($document);
        $this->assertCount(2, $document['records']);

        $lines = self::byKey(CnilRegisterImport::preview($document, $entity));
        $this->assertCount(3, $lines);
        $this->assertSame(CnilRegisterImport::ACTION_UPDATE, $lines['actor:controller']['action']);
        $recordKey = 'ref:' . strtolower(str_replace('-', ' ', $reference));
        $this->assertSame(CnilRegisterImport::ACTION_CREATE, $lines[$recordKey]['action']);
        $mailKey = 'name:messagerie importee ' . strtolower(str_replace('-', ' ', $reference));
        $this->assertSame(CnilRegisterImport::ACTION_CREATE, $lines[$mailKey]['action']);

        // Lignes non cochées : rien n'est créé.
        $done = CnilRegisterImport::apply($document, $entity, ['actor:controller', $recordKey]);
        $this->assertSame(['created' => 1, 'updated' => 0, 'actors' => 1], $done);
        $this->assertSame('Importe', RegisterActorsStore::forEntity($entity)['controller']['lastname']);
        $this->assertSame('import@example.org', RegisterActorsStore::forEntity($entity)['controller']['email']);

        $rows = iterator_to_array($DB->request([
            'FROM'  => ProcessingActivity::getTable(),
            'WHERE' => ['entities_id' => $entity],
        ]), false);
        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertSame($reference, $row['reference']);
        $this->assertSame('Accueillir les visiteurs', $row['purpose']);
        $this->assertSame(1, (int) $row['transfers_outside_eu']);
        $this->assertSame('adequacy', $row['transfer_safeguards']);
        $this->assertSame('Suisse', $row['transfer_countries']);
        $this->assertContains('identity', json_decode((string) $row['data_categories'], true));
        $this->assertContains('supplier_contacts', json_decode((string) $row['data_subjects'], true));

        $log = $DB->request([
            'FROM'  => AuditLog::getTable(),
            'WHERE' => ['action' => 'import', 'itemtype' => ProcessingActivity::class],
            'ORDER' => 'id DESC',
            'LIMIT' => 1,
        ])->current();
        $details = json_decode((string) $log['details'], true);
        $this->assertSame($entity, $details['entities_id']);
        $this->assertSame('cnil_register_ods', $details['source']);
        $this->assertSame(1, $details['created']);

        // Second passage : inchangé ; puis une finalité modifiée donne une mise à jour, sans vider le reste.
        $lines = self::byKey(CnilRegisterImport::preview($document, $entity));
        $this->assertSame(CnilRegisterImport::ACTION_UNCHANGED, $lines['actor:controller']['action']);
        $this->assertSame(CnilRegisterImport::ACTION_UNCHANGED, $lines[$recordKey]['action']);

        $changed = CnilRegisterImport::read(self::sheets($reference, 'Nouvelle finalite'));
        $this->assertNotNull($changed);
        $line = self::byKey(CnilRegisterImport::preview($changed, $entity))[$recordKey];
        $this->assertSame(CnilRegisterImport::ACTION_UPDATE, $line['action']);
        $this->assertCount(1, $line['changes']);
        $this->assertSame('Nouvelle finalite', $line['changes'][0]['new']);
        $this->assertSame(
            ['created' => 0, 'updated' => 1, 'actors' => 0],
            CnilRegisterImport::apply($changed, $entity, [$recordKey])
        );
        $activity = new ProcessingActivity();
        $activity->getFromDB((int) $row['id']);
        $this->assertSame('Nouvelle finalite', $activity->fields['purpose']);
        $this->assertSame('Suisse', $activity->fields['transfer_countries']);
    }

    public function testWithoutTheRegisterRightNothingIsApplied(): void
    {
        $entity = $this->createTestEntity(0, 'Entite import refuse ' . random_int(1000, 9999));
        $document = CnilRegisterImport::read(self::sheets('REF-' . random_int(10000, 99999), 'Refus'));
        $this->assertNotNull($document);

        $saved = $_SESSION['glpiactiveprofile'][ProcessingActivity::RIGHTNAME] ?? 0;
        $_SESSION['glpiactiveprofile'][ProcessingActivity::RIGHTNAME] = READ;
        try {
            $actions = array_unique(array_column(CnilRegisterImport::preview($document, $entity), 'action'));
            $this->assertSame([CnilRegisterImport::ACTION_REFUSED], array_values($actions));
            $keys = array_column(CnilRegisterImport::preview($document, $entity), 'key');
            $this->assertSame(
                ['created' => 0, 'updated' => 0, 'actors' => 0],
                CnilRegisterImport::apply($document, $entity, $keys)
            );
        } finally {
            $_SESSION['glpiactiveprofile'][ProcessingActivity::RIGHTNAME] = $saved;
        }
        $this->assertSame(0, countElementsInTable(ProcessingActivity::getTable(), ['entities_id' => $entity]));
    }

    public function testExportedWorkbookIsReadBackUnchanged(): void
    {
        $reference = 'RT-' . random_int(10000, 99999);
        $id = (int) (new ProcessingActivity())->add([
            'name'            => 'Aller-retour fictif',
            'reference'       => $reference,
            'entities_id'     => 0,
            'purpose'         => 'Verifier la relecture',
            'data_categories' => ['identity'],
            'data_details'    => 'Nom',
            'recipients'      => 'Service fictif',
        ]);
        $this->assertGreaterThan(0, $id);

        $path = (string) tempnam(sys_get_temp_dir(), 'grc-cnil-');
        try {
            file_put_contents($path, CnilRegisterExport::workbook()->render(sys_get_temp_dir()));
            $read = OdsReader::read($path);
        } finally {
            @unlink($path);
        }
        $this->assertSame('', $read['error']);
        $document = CnilRegisterImport::read($read['sheets']);
        $this->assertNotNull($document);
        $line = array_values(array_filter(
            CnilRegisterImport::preview($document, 0),
            static fn (array $line): bool => $line['id'] === $id
        ));
        $this->assertCount(1, $line);
        $this->assertSame(CnilRegisterImport::ACTION_UNCHANGED, $line[0]['action'], json_encode($line[0]['changes']));

        $this->assertNull(CnilRegisterImport::read(['Vide' => [['rien']]]));
    }
}
