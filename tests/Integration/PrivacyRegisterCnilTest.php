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

use GlpiPlugin\Grcmanager\Config\Block\PrivacyRegisterActorsBlock;
use GlpiPlugin\Grcmanager\Install\PrivacyRegisterTables;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\CnilRegisterExport;
use GlpiPlugin\Grcmanager\Services\Privacy\CnilRegisterLayout;
use GlpiPlugin\Grcmanager\Services\Privacy\RegisterActors;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\RegisterActorsStore;

/**
 * Issue #1494 : registre des traitements au format du modèle de la CNIL (acteurs par entité, champs
 * du modèle, classeur ODS). Données fictives ; aucune assertion sur un texte traduit.
 */
final class PrivacyRegisterCnilTest extends GrcmanagerIntegrationTestCase
{
    public function testTablesAndFieldsAreInstalled(): void
    {
        global $DB;

        $this->assertTrue($DB->tableExists(PrivacyRegisterTables::ACTORS));
        foreach (array_keys(PrivacyRegisterTables::ACTIVITY_FIELDS) as $field) {
            $this->assertTrue($DB->fieldExists(ProcessingActivity::getTable(), $field), $field);
        }
    }

    public function testActorsAreSavedPerEntityAndInheritedFromTheParent(): void
    {
        $parent = $this->createTestEntity(0, 'Entite RGPD parente ' . random_int(1000, 9999));
        $child = $this->createTestEntity($parent, 'Entite RGPD fille ' . random_int(1000, 9999));
        global $DB;
        $DB->update('glpi_entities', ['ancestors_cache' => json_encode([0, $parent]), 'level' => 2], ['id' => $child]);

        $input = RegisterActors::sanitize([
            'controller' => ['lastname' => 'Martin', 'firstname' => 'Alice', 'email' => 'direction@example.org'],
            'dpo'        => ['lastname' => 'Durand', 'company' => 'Cabinet fictif'],
        ]);
        $changes = RegisterActorsStore::save($parent, $input['values']);
        $this->assertContains('controller.lastname', $changes);
        $this->assertContains('dpo.company', $changes);
        $this->assertNotContains('representative.lastname', $changes);
        $this->assertSame([], RegisterActorsStore::save($parent, $input['values']), 'Rien ne change au second envoi');

        $this->assertSame('Martin', RegisterActorsStore::forEntity($parent)['controller']['lastname']);
        $this->assertTrue(RegisterActors::isEmpty(RegisterActorsStore::forEntity($child)['controller']));

        RegisterActorsStore::save($child, RegisterActors::sanitize(['dpo' => ['lastname' => 'Petit']])['values']);
        $effective = RegisterActorsStore::effective($child);
        $this->assertSame('Petit', $effective['dpo']['lastname']);
        $this->assertSame('Martin', $effective['controller']['lastname'], 'Responsable repris de l\'entité parente');

        // Fiche vidée : ses lignes sont supprimées, la fiche parente s'applique de nouveau.
        RegisterActorsStore::save($child, RegisterActors::sanitize([])['values']);
        $this->assertSame(0, countElementsInTable(PrivacyRegisterTables::ACTORS, ['entities_id' => $child]));
        $this->assertSame('Durand', RegisterActorsStore::effective($child)['dpo']['lastname']);
    }

    public function testWorkbookFollowsTheCnilModel(): void
    {
        $id = (int) (new ProcessingActivity())->add([
            'name'                   => 'Paie fictive CNIL',
            'reference'              => 'T-CNIL',
            'entities_id'            => 0,
            'purpose'                => 'Payer les salaries',
            'sub_purposes'           => "Calcul des remunerations\nDeclarations sociales",
            'data_categories'        => ['identity', 'financial'],
            'sensitive_data'         => ['national_id', 'health'],
            'recipients'             => "Service RH\nOrganismes sociaux",
            'transfers_outside_eu'   => 1,
            'transfer_countries'     => 'Andorre',
            'transfer_safeguards'    => 'scc',
            'transfer_documentation' => 'Contrat fictif',
            'security_measures'      => 'Sauvegarde',
        ]);
        $this->assertGreaterThan(0, $id);
        $activity = new ProcessingActivity();
        $activity->getFromDB($id);
        $this->assertSame('Contrat fictif', $activity->fields['transfer_documentation']);

        $records = array_values(array_filter(
            CnilRegisterExport::records(),
            static fn (array $record): bool => $record['id'] === $id
        ));
        $this->assertCount(1, $records);
        $record = $records[0];
        $this->assertSame(['Calcul des remunerations', 'Declarations sociales'], $record['sub_purposes']);
        $this->assertSame(['identity', 'financial', 'national_id'], $record['categories']);
        $this->assertSame(['health'], $record['sensitive']);
        $this->assertSame(['Service RH', 'Organismes sociaux'], $record['recipients']);
        $this->assertTrue($record['transfers']);
        $this->assertSame('scc', $record['safeguard']);

        $labels = CnilRegisterExport::labels();
        foreach (['data.identity', 'data.professional_life', 'safeguard.scc', 'sheet.sub_purpose'] as $key) {
            $this->assertNotSame('', $labels[$key] ?? '', $key);
        }
        $writer = CnilRegisterExport::workbook();
        $xml = $writer->contentXml();
        $this->assertStringContainsString('T-CNIL Paie fictive CNIL', $xml);
        $this->assertStringContainsString('Contrat fictif', $xml);
        $this->assertStringContainsString(CnilRegisterLayout::MODEL_PAGE_URL, $xml);
        $this->assertTrue((new \DOMDocument())->loadXML($xml, LIBXML_NONET));

        $rows = array_values(array_filter(
            ProcessingActivity::registerRows(),
            static fn (array $row): bool => $row['reference'] === 'T-CNIL'
        ));
        $this->assertSame("Calcul des remunerations\nDeclarations sociales", $rows[0]['sub_purposes']);
        $this->assertSame('Contrat fictif', $rows[0]['transfer_documentation']);
        $this->assertArrayHasKey('sub_purposes', ProcessingActivity::registerColumns());
    }

    public function testSettingsBlockFollowsTheRegisterRight(): void
    {
        $this->assertTrue(PrivacyRegisterActorsBlock::canView());
        $this->assertSame('people', PrivacyRegisterActorsBlock::tab());
        $this->assertSame(\Session::getActiveEntity(), PrivacyRegisterActorsBlock::selectedEntity(987654321));
        $this->assertSame(\Session::getActiveEntity(), PrivacyRegisterActorsBlock::selectedEntity('abc'));
        $this->assertSame(0, PrivacyRegisterActorsBlock::selectedEntity('0'));

        $data = PrivacyRegisterActorsBlock::data()['privacy_actors'];
        $this->assertSame(RegisterActors::ROLES, array_column($data['roles'], 'key'));
        $this->assertSame(array_keys(RegisterActors::FIELDS), array_keys($data['fields']));
        $this->assertStringContainsString(PrivacyRegisterActorsBlock::ANCHOR, PrivacyRegisterActorsBlock::url(0));
        $this->assertFalse(PrivacyRegisterActorsBlock::handle(), 'Sans envoi du formulaire, rien n\'est traité');

        $saved = $_SESSION['glpiactiveprofile'][ProcessingActivity::RIGHTNAME] ?? null;
        $_SESSION['glpiactiveprofile'][ProcessingActivity::RIGHTNAME] = 0;
        try {
            $this->assertFalse(PrivacyRegisterActorsBlock::canView(), 'Sans le droit du registre, le cadre est caché');
        } finally {
            $_SESSION['glpiactiveprofile'][ProcessingActivity::RIGHTNAME] = $saved;
        }
    }
}
