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
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\CnilRegisterImport;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\LegacyRegisterSource;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\RegisterActorsStore;

/**
 * Issue #1494 : reprise du registre de dporegister et de gdprropa 1.0.3, en lecture seule. Les tables
 * des deux plugins sont recréées pour le test avec les colonnes de leur code officiel (seulement
 * celles qui sont lues), si elles n'existent pas. Données fictives ; aucun texte traduit vérifié.
 */
final class LegacyRegisterSourceTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private static array $created = [];

    private const INT = 'int NOT NULL DEFAULT 0';

    private const TEXT = 'varchar(255) DEFAULT NULL';

    public static function setUpBeforeClass(): void
    {
        global $DB;

        parent::setUpBeforeClass();
        $int = self::INT;
        $text = self::TEXT;
        $tables = [
            // dporegister : inc/*.class.php (install).
            'glpi_plugin_dporegister_processings' => "`entities_id` $int, `is_deleted` $int, `name` $text,
                `purpose` $text, `standard` $text, `plugin_dporegister_lawfulbasismodels_id` $int",
            'glpi_plugin_dporegister_lawfulbasismodels' => "`name` $text",
            'glpi_plugin_dporegister_personaldatacategories' => "`name` $text, `completename` text,
                `is_sensible` $int",
            'glpi_plugin_dporegister_processings_personaldatacategories' => "`plugin_dporegister_processings_id` $int,
                `plugin_dporegister_personaldatacategories_id` $int, `comment` $text,
                `retentionschedule_contract` $int, `retentionschedule_value` $int,
                `retentionschedule_scale` char(1) NOT NULL DEFAULT 'y', `retentionschedule_aftercontract` $int,
                `destination` $text, `thirdcountriestransfert` $int, `thirdcountriestransfert_value` $text",
            'glpi_plugin_dporegister_individualscategories' => "`name` $text",
            'glpi_plugin_dporegister_processings_individualscategories' => "`plugin_dporegister_processings_id` $int,
                `plugin_dporegister_individualscategories_id` $int",
            'glpi_plugin_dporegister_securitymesures' => "`name` $text",
            'glpi_plugin_dporegister_processings_securitymesures' => "`plugin_dporegister_processings_id` $int,
                `plugin_dporegister_securitymesures_id` $int, `description` $text",
            'glpi_plugin_dporegister_processings_softwares' => "`plugin_dporegister_processings_id` $int,
                `softwares_id` $int",
            'glpi_plugin_dporegister_processings_suppliers' => "`plugin_dporegister_processings_id` $int,
                `suppliers_id` $int, `type` $int",
            'glpi_plugin_dporegister_processings_users' => "`plugin_dporegister_processings_id` $int,
                `users_id` $int, `type` $int",
            'glpi_plugin_dporegister_representatives' => "`entities_id` $int, `users_id_representative` $int,
                `users_id_dpo` $int, `corporatename` $text",
            // gdprropa 1.0.3 : hook.php.
            'glpi_plugin_gdprropa_records' => "`entities_id` $int, `is_deleted` $int, `name` $text,
                `content` $text, `additional_info` $text",
            'glpi_plugin_gdprropa_controllerinfos' => "`entities_id` $int, `users_id_representative` $int,
                `users_id_dpo` $int, `controllername` $text",
            'glpi_plugin_gdprropa_legalbasisacts' => "`name` $text",
            'glpi_plugin_gdprropa_records_legalbasisacts' => "`plugin_gdprropa_records_id` $int,
                `plugin_gdprropa_legalbasisacts_id` $int",
            'glpi_plugin_gdprropa_personaldatacategories' => "`name` $text, `completename` text,
                `is_special_category` $int",
            'glpi_plugin_gdprropa_records_personaldatacategories' => "`plugin_gdprropa_records_id` $int,
                `plugin_gdprropa_personaldatacategories_id` $int",
            'glpi_plugin_gdprropa_datasubjectscategories' => "`name` $text",
            'glpi_plugin_gdprropa_records_datasubjectscategories' => "`plugin_gdprropa_records_id` $int,
                `plugin_gdprropa_datasubjectscategories_id` $int",
            'glpi_plugin_gdprropa_securitymeasures' => "`name` $text, `content` $text",
            'glpi_plugin_gdprropa_records_securitymeasures' => "`plugin_gdprropa_records_id` $int,
                `plugin_gdprropa_securitymeasures_id` $int",
            'glpi_plugin_gdprropa_records_retentions' => "`plugin_gdprropa_records_id` $int, `type` $int,
                `contract_after_end_of` $int, `contract_retention_value` $int,
                `contract_retention_scale` char(1) NOT NULL DEFAULT 'y', `plugin_gdprropa_legalbasisacts_id` $int,
                `additional_info` $text",
            'glpi_plugin_gdprropa_records_softwares' => "`plugin_gdprropa_records_id` $int, `softwares_id` $int",
        ];
        foreach ($tables as $table => $columns) {
            if ($DB->tableExists($table)) {
                continue;
            }
            $DB->doQuery(
                "CREATE TABLE `$table` (`id` int unsigned NOT NULL AUTO_INCREMENT, $columns, PRIMARY KEY (`id`))"
            );
            self::$created[] = $table;
        }
    }

    public static function tearDownAfterClass(): void
    {
        global $DB;

        foreach (self::$created as $table) {
            $DB->doQuery("DROP TABLE IF EXISTS `$table`");
        }
        self::$created = [];
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION['glpiactiveprofile']['plugin_dporegister_processing'] = READ;
        $_SESSION['glpiactiveprofile']['plugin_gdprropa_record'] = READ;
    }

    protected function tearDown(): void
    {
        unset(
            $_SESSION['glpiactiveprofile']['plugin_dporegister_processing'],
            $_SESSION['glpiactiveprofile']['plugin_gdprropa_record']
        );
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function add(string $table, array $row): int
    {
        global $DB;

        $DB->insert($table, $row);

        return (int) $DB->insertId();
    }

    /**
     * Nombre de fiches des deux plugins sources (preuve de la lecture seule).
     *
     * @return array<string, int>
     */
    private static function counts(): array
    {
        $counts = [];
        foreach (['glpi_plugin_dporegister_processings', 'glpi_plugin_gdprropa_records'] as $table) {
            $counts[$table] = countElementsInTable($table);
        }

        return $counts;
    }

    public function testDporegisterIsTakenOverReadOnly(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'Entite dporegister ' . random_int(1000, 9999));
        $dpo = $this->createTestUser('Dora', 'Fictive', ['phone' => '0100000001']);
        $software = (int) (new \Software())->add(['name' => 'Logiciel paie fictif', 'entities_id' => $entity]);
        $supplier = (int) (new \Supplier())->add(['name' => 'Cabinet conjoint fictif', 'entities_id' => $entity]);
        $model = self::add('glpi_plugin_dporegister_lawfulbasismodels', ['name' => 'Article 6-1-b']);
        $processing = self::add('glpi_plugin_dporegister_processings', [
            'entities_id' => $entity, 'name' => 'Paie dporegister', 'purpose' => 'Payer les salaries',
            'standard' => 'Norme fictive', 'plugin_dporegister_lawfulbasismodels_id' => $model,
        ]);
        self::add('glpi_plugin_dporegister_processings', [
            'entities_id' => $entity, 'name' => 'Fiche supprimee', 'is_deleted' => 1,
        ]);
        $category = self::add('glpi_plugin_dporegister_personaldatacategories', [
            'name' => 'Banque', 'completename' => 'Banque', 'is_sensible' => 0,
        ]);
        self::add('glpi_plugin_dporegister_processings_personaldatacategories', [
            'plugin_dporegister_processings_id'            => $processing,
            'plugin_dporegister_personaldatacategories_id' => $category,
            'comment' => 'RIB', 'retentionschedule_value' => 5, 'retentionschedule_scale' => 'y',
            'retentionschedule_aftercontract' => 1, 'destination' => 'Banque fictive',
            'thirdcountriestransfert' => 1, 'thirdcountriestransfert_value' => 'Suisse',
        ]);
        $subject = self::add('glpi_plugin_dporegister_individualscategories', ['name' => 'Visiteurs fictifs']);
        self::add('glpi_plugin_dporegister_processings_individualscategories', [
            'plugin_dporegister_processings_id'           => $processing,
            'plugin_dporegister_individualscategories_id' => $subject,
        ]);
        $measure = self::add('glpi_plugin_dporegister_securitymesures', ['name' => 'Sauvegarde']);
        self::add('glpi_plugin_dporegister_processings_securitymesures', [
            'plugin_dporegister_processings_id'     => $processing,
            'plugin_dporegister_securitymesures_id' => $measure,
            'description' => 'quotidienne',
        ]);
        self::add('glpi_plugin_dporegister_processings_softwares', [
            'plugin_dporegister_processings_id' => $processing, 'softwares_id' => $software,
        ]);
        self::add('glpi_plugin_dporegister_processings_suppliers', [
            'plugin_dporegister_processings_id' => $processing, 'suppliers_id' => $supplier, 'type' => 2,
        ]);
        self::add('glpi_plugin_dporegister_representatives', [
            'entities_id' => $entity, 'users_id_dpo' => $dpo, 'corporatename' => 'Societe fictive',
        ]);

        $this->assertContains(LegacyRegisterSource::DPOREGISTER, LegacyRegisterSource::available());
        $before = self::counts();
        $document = LegacyRegisterSource::read(LegacyRegisterSource::DPOREGISTER, $entity);
        $this->assertNotNull($document);
        $this->assertCount(1, $document['records']);
        $record = $document['records'][0];
        $this->assertSame('Paie dporegister', $record['name']);
        $this->assertSame('Article 6-1-b; Norme fictive', $record['legal_basis_detail']);
        $this->assertSame(['other'], $record['data_subjects']);
        $this->assertSame('Banque : RIB', $record['data_details']);
        $this->assertStringContainsString('5', $record['retention_period']);
        $this->assertSame('Banque fictive', $record['recipients']);
        $this->assertSame(1, $record['transfers_outside_eu']);
        $this->assertSame('Suisse', $record['transfer_countries']);
        $this->assertSame('Sauvegarde : quotidienne', $record['security_measures']);
        $this->assertSame('Cabinet conjoint fictif', $record['controller_name']);
        $this->assertSame('joint_controller', $record['role']);
        $this->assertSame('Societe fictive', $document['actors']['controller']['company']);
        $this->assertSame('Fictive', $document['actors']['dpo']['lastname']);
        $this->assertSame('0100000001', $document['actors']['dpo']['phone']);

        $lines = array_column(CnilRegisterImport::preview($document, $entity), null, 'key');
        $this->assertSame(CnilRegisterImport::ACTION_CREATE, $lines['name:paie dporegister']['action']);
        $done = CnilRegisterImport::apply(
            $document,
            $entity,
            array_keys($lines),
            LegacyRegisterSource::DPOREGISTER
        );
        $this->assertSame(['created' => 1, 'updated' => 0, 'actors' => 2], $done);
        $this->assertSame(self::counts(), $before, 'Tables de dporegister jamais modifiees');

        $activity = new ProcessingActivity();
        $this->assertTrue($activity->getFromDBByCrit(['entities_id' => $entity, 'name' => 'Paie dporegister']));
        $this->assertSame('Payer les salaries', $activity->fields['purpose']);
        $links = ProcessingActivity::getLinks((int) $activity->getID());
        $this->assertContains(['itemtype' => 'Software', 'items_id' => $software], $links);
        $this->assertContains(['itemtype' => 'Supplier', 'items_id' => $supplier], $links);
        $this->assertSame('Fictive', RegisterActorsStore::forEntity($entity)['dpo']['lastname']);

        $log = $DB->request([
            'FROM'  => AuditLog::getTable(),
            'WHERE' => ['action' => 'import', 'itemtype' => ProcessingActivity::class],
            'ORDER' => 'id DESC',
            'LIMIT' => 1,
        ])->current();
        $this->assertSame(LegacyRegisterSource::DPOREGISTER, json_decode((string) $log['details'], true)['source']);

        // Second passage : liens déjà posés, rien à changer.
        $lines = array_column(CnilRegisterImport::preview($document, $entity), null, 'key');
        $this->assertSame(CnilRegisterImport::ACTION_UNCHANGED, $lines['name:paie dporegister']['action']);
    }

    public function testGdprropaIsTakenOver(): void
    {
        $entity = $this->createTestEntity(0, 'Entite gdprropa ' . random_int(1000, 9999));
        $record = self::add('glpi_plugin_gdprropa_records', [
            'entities_id' => $entity, 'name' => 'Accueil gdprropa', 'content' => 'Accueillir',
            'additional_info' => 'Registre papier',
        ]);
        $act = self::add('glpi_plugin_gdprropa_legalbasisacts', ['name' => 'Code du travail fictif']);
        self::add('glpi_plugin_gdprropa_records_legalbasisacts', [
            'plugin_gdprropa_records_id' => $record, 'plugin_gdprropa_legalbasisacts_id' => $act,
        ]);
        $special = self::add('glpi_plugin_gdprropa_personaldatacategories', [
            'name' => 'Sante', 'completename' => 'Sante', 'is_special_category' => 1,
        ]);
        self::add('glpi_plugin_gdprropa_records_personaldatacategories', [
            'plugin_gdprropa_records_id' => $record, 'plugin_gdprropa_personaldatacategories_id' => $special,
        ]);
        $subject = self::add('glpi_plugin_gdprropa_datasubjectscategories', ['name' => 'Visiteurs fictifs']);
        self::add('glpi_plugin_gdprropa_records_datasubjectscategories', [
            'plugin_gdprropa_records_id' => $record, 'plugin_gdprropa_datasubjectscategories_id' => $subject,
        ]);
        $measure = self::add('glpi_plugin_gdprropa_securitymeasures', ['name' => 'Badge', 'content' => 'Acces']);
        self::add('glpi_plugin_gdprropa_records_securitymeasures', [
            'plugin_gdprropa_records_id' => $record, 'plugin_gdprropa_securitymeasures_id' => $measure,
        ]);
        self::add('glpi_plugin_gdprropa_records_retentions', [
            'plugin_gdprropa_records_id' => $record, 'type' => 1, 'contract_retention_value' => 3,
            'contract_retention_scale' => 'm',
        ]);
        self::add('glpi_plugin_gdprropa_controllerinfos', [
            'entities_id'    => $entity,
            'controllername' => 'Mairie fictive',
        ]);

        $document = LegacyRegisterSource::read(LegacyRegisterSource::GDPRROPA, $entity);
        $this->assertNotNull($document);
        $fields = $document['records'][0];
        $this->assertSame('Accueil gdprropa', $fields['name']);
        $this->assertSame("Accueillir\nRegistre papier", $fields['purpose']);
        $this->assertSame('Code du travail fictif', $fields['legal_basis_detail']);
        $this->assertSame(['other'], $fields['data_categories']);
        $this->assertSame('Sante', $fields['data_details']);
        $this->assertSame(['other'], $fields['data_subjects']);
        $this->assertSame('Badge : Acces', $fields['security_measures']);
        $this->assertStringContainsString('3', $fields['retention_period']);
        $this->assertSame('Mairie fictive', $document['actors']['controller']['company']);
        $this->assertArrayNotHasKey('dpo', $document['actors']);

        // Autre entité, source inconnue ou droit du plugin absent : rien n'est lu.
        $this->assertNull(LegacyRegisterSource::read(LegacyRegisterSource::GDPRROPA, 987654321));
        $this->assertNull(LegacyRegisterSource::read('inconnu', $entity));
        $_SESSION['glpiactiveprofile']['plugin_gdprropa_record'] = 0;
        $this->assertNotContains(LegacyRegisterSource::GDPRROPA, LegacyRegisterSource::available());
        $this->assertNull(LegacyRegisterSource::read(LegacyRegisterSource::GDPRROPA, $entity));
        $this->assertNotSame(
            LegacyRegisterSource::label(LegacyRegisterSource::GDPRROPA),
            LegacyRegisterSource::label(LegacyRegisterSource::DPOREGISTER)
        );
    }
}
