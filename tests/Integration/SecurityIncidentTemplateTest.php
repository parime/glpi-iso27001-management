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

use GlpiPlugin\Grcmanager\Install\Installer;
use Migration;
use PluginGrcmanagerSecurityIncidentTemplate;
use PluginGrcmanagerSecurityIncidentTemplatePredefinedField;

/**
 * Issue #796 : un gabarit d'incident de sécurité avec des champs prédéfinis (statut, priorité,
 * impact) se charge sans « Unknown ITIL type », sur GLPI 11 comme sur GLPI 12 : c'est ce chargement
 * qui affiche l'aperçu du gabarit et applique le gabarit à un nouvel incident.
 */
final class SecurityIncidentTemplateTest extends GrcmanagerIntegrationTestCase
{
    private const FIELD = 'plugingrcmanagersecurityincidenttemplates_id';

    /** Tables jetables de l'issue #1512 : une conversion modifie la structure (ALTER TABLE). */
    private const SIGNED_TABLE = 'glpi_plugin_grcmanager_test1512_signed';
    private const NEGATIVE_TABLE = 'glpi_plugin_grcmanager_test1512_negative';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        global $DB;
        foreach ([self::SIGNED_TABLE => 7, self::NEGATIVE_TABLE => -1] as $table => $value) {
            $DB->doQuery("DROP TABLE IF EXISTS `$table`");
            $DB->doQuery(
                "CREATE TABLE `$table` (`id` int unsigned NOT NULL AUTO_INCREMENT,
                `" . self::FIELD . "` int NOT NULL DEFAULT 0, PRIMARY KEY (`id`))"
            );
            $DB->insert($table, [self::FIELD => $value]);
        }
    }

    public static function tearDownAfterClass(): void
    {
        global $DB;
        foreach ([self::SIGNED_TABLE, self::NEGATIVE_TABLE] as $table) {
            $DB->doQuery("DROP TABLE IF EXISTS `$table`");
        }
        parent::tearDownAfterClass();
    }

    /**
     * Issue #1512 : après installation ou mise à jour, les trois références des tables GLPI sont des
     * clés étrangères non signées, comme les identifiants des modèles.
     */
    public function testTemplateReferencesInGlpiTablesAreUnsigned(): void
    {
        global $DB;

        foreach (['glpi_entities', 'glpi_itilcategories', 'glpi_profiles'] as $table) {
            $definition = $DB->getField($table, self::FIELD, false);
            $this->assertNotNull($definition, $table);
            $this->assertStringContainsString('unsigned', strtolower((string) $definition['Type']), $table);
        }
    }

    /**
     * Issue #1512 : une colonne signée est convertie sans perdre sa valeur, et une seconde mise à
     * jour la laisse telle quelle.
     */
    public function testSignedReferenceIsConvertedOnceAndKeepsItsValue(): void
    {
        global $DB;

        $this->migrateReferences([self::SIGNED_TABLE]);
        $definition = $DB->getField(self::SIGNED_TABLE, self::FIELD, false);
        $this->assertStringContainsString('unsigned', strtolower((string) $definition['Type']));
        $this->assertSame(7, $this->firstValue(self::SIGNED_TABLE));

        $this->migrateReferences([self::SIGNED_TABLE]);
        $this->assertSame($definition, $DB->getField(self::SIGNED_TABLE, self::FIELD, false));
        $this->assertSame(7, $this->firstValue(self::SIGNED_TABLE));
    }

    /**
     * Issue #1512 : une valeur négative arrête la mise à jour au lieu d'être tronquée, et la
     * colonne n'est pas modifiée.
     */
    public function testNegativeReferenceStopsTheMigration(): void
    {
        global $DB;

        try {
            $this->migrateReferences([self::NEGATIVE_TABLE]);
            $this->fail('Une valeur négative doit arrêter la migration.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString(self::NEGATIVE_TABLE, $exception->getMessage());
        }
        $definition = $DB->getField(self::NEGATIVE_TABLE, self::FIELD, false);
        $this->assertStringNotContainsString('unsigned', strtolower((string) $definition['Type']));
        $this->assertSame(-1, $this->firstValue(self::NEGATIVE_TABLE));
    }

    /** @param list<string> $tables */
    private function migrateReferences(array $tables): void
    {
        global $DB;

        // GLPI refuse un ALTER TABLE dans une transaction (validation implicite) : la transaction
        // ouverte par setUp() est refermée le temps de la migration, puis rouverte pour tearDown().
        // Les tables jetables ne contiennent que les lignes de setUpBeforeClass().
        $DB->rollBack();
        try {
            $installer = new Installer();
            $method = new \ReflectionMethod($installer, 'migrateSecurityIncidentTemplateReferences');
            $method->invoke($installer, new Migration(PLUGIN_GRCMANAGER_VERSION), $tables);
        } finally {
            $DB->beginTransaction();
        }
    }

    private function firstValue(string $table): int
    {
        global $DB;
        $row = $DB->request(['FROM' => $table, 'LIMIT' => 1])->current();

        return (int) ($row[self::FIELD] ?? 0);
    }

    public function testTemplateWithPredefinedFieldsLoads(): void
    {
        $template = new PluginGrcmanagerSecurityIncidentTemplate();
        $templateId = (int) $template->add(['name' => 'PHPUnit gabarit 796', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $templateId);

        // Numéros des options de recherche des objets ITIL : 12 statut, 3 priorité, 11 impact.
        $predefined = new PluginGrcmanagerSecurityIncidentTemplatePredefinedField();
        foreach ([12 => 2, 3 => 4, 11 => 3] as $num => $value) {
            $this->assertGreaterThan(0, (int) $predefined->add([
                'securityincidenttemplates_id' => $templateId,
                'num'   => $num,
                'value' => $value,
            ]));
        }

        $fields = (new PluginGrcmanagerSecurityIncidentTemplatePredefinedField())
            ->getPredefinedFields($templateId, true);
        $this->assertSame('2', (string) ($fields['status'] ?? ''));
        $this->assertSame('4', (string) ($fields['priority'] ?? ''));
        $this->assertSame('3', (string) ($fields['impact'] ?? ''));

        // Chargement complet utilisé par l'aperçu et par un nouvel incident.
        $loaded = new PluginGrcmanagerSecurityIncidentTemplate();
        $this->assertTrue($loaded->getFromDBWithData($templateId, true));
        $this->assertSame('2', (string) ($loaded->predefined['status'] ?? ''));
    }

    /**
     * Issue #951 : la liste des gabarits (bouton « Modèle » des incidents de sécurité) plantait dès
     * qu'un gabarit existait : le lien du nom cherche la classe depuis la table, raccourcie, que
     * le cœur ne savait pas résoudre.
     */
    public function testTemplateListRendersWithRows(): void
    {
        $dbu = new \DbUtils();
        foreach (\GlpiPlugin\Grcmanager\Compat\ShortTableItemtypes::MAP as $table => $class) {
            $this->assertSame($table, $class::getTable());
            $this->assertSame($class, $dbu->getItemTypeForTable($table));
        }

        $template = new PluginGrcmanagerSecurityIncidentTemplate();
        $this->assertGreaterThan(0, (int) $template->add(['name' => 'PHPUnit gabarit 951', 'entities_id' => 0]));

        $session = [$_SESSION['glpiactiveentities_string'] ?? null, $_SESSION['glpiparententities'] ?? null];
        $_SESSION['glpiactiveentities_string'] = "'" . implode("','", $_SESSION['glpiactiveentities']) . "'";
        $_SESSION['glpiparententities'] = [];
        try {
            $data = \Glpi\Search\SearchEngine::getData(
                PluginGrcmanagerSecurityIncidentTemplate::class,
                ['criteria' => []]
            );
        } finally {
            [$_SESSION['glpiactiveentities_string'], $_SESSION['glpiparententities']] = $session;
        }
        $this->assertGreaterThan(0, $data['data']['totalcount']);
        $this->assertStringContainsString(
            'securityincidenttemplate.form.php?id=',
            json_encode($data['data']['rows'], JSON_UNESCAPED_SLASHES) ?: ''
        );
    }
}
