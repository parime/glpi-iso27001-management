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

use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessCategory;
use GlpiPlugin\Grcmanager\Config\Block\BusinessProcessCategoryBlock;
use GlpiPlugin\Grcmanager\Install\BusinessProcessCategoryTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules as Rules;
use Migration;

/**
 * Issue #1644 : catégorie de processus métier (liste déroulante GLPI), migration, droits de la
 * rubrique continuité, regroupement dans le plan de continuité et la couverture des sauvegardes.
 * Aucune assertion sur un libellé traduit.
 */
final class BusinessProcessCategoryTest extends GrcmanagerIntegrationTestCase
{
    private function category(string $name): int
    {
        $id = (int) (new BusinessProcessCategory())->add(['name' => $name, 'comment' => 'PHPU-1644']);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function process(array $input): BusinessProcess
    {
        $process = new BusinessProcess();
        $id = (int) $process->add($input + ['entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $process->getFromDB($id);

        return $process;
    }

    public function testMigrationAddsAnEmptyCategoryAndIsReplayable(): void
    {
        global $DB;

        $this->assertTrue($DB->tableExists(BusinessProcessCategory::getTable()));
        $fields = $DB->listFields(BusinessProcess::getTable());
        $this->assertArrayHasKey(BusinessProcessCategory::PROCESS_FIELD, $fields);
        $this->assertSame('0', (string) $fields[BusinessProcessCategory::PROCESS_FIELD]['Default']);

        // Processus existant, enregistré sans la colonne : il n'a pas de catégorie.
        $DB->insert(BusinessProcess::getTable(), ['name' => 'PHPU-1644 ancien', 'entities_id' => 0]);
        $old = new BusinessProcess();
        $this->assertTrue($old->getFromDB((int) $DB->insertId()));
        $this->assertSame(0, (int) $old->fields[BusinessProcessCategory::PROCESS_FIELD]);

        // Rejouer la migration ne change rien.
        BusinessProcessCategoryTables::migrate(new Migration(PLUGIN_GRCMANAGER_VERSION));
        $this->assertSame(
            array_keys($fields),
            array_keys($DB->listFields(BusinessProcess::getTable()))
        );
    }

    public function testCategoryIsOptionalAndMustExist(): void
    {
        $core = $this->category('PHPU-1644 Coeur de métier');

        $none = $this->process(['name' => 'PHPU-1644 sans']);
        $this->assertSame(0, (int) $none->fields[BusinessProcessCategory::PROCESS_FIELD]);

        $payroll = $this->process(['name' => 'PHPU-1644 paie', BusinessProcessCategory::PROCESS_FIELD => $core]);
        $this->assertSame($core, (int) $payroll->fields[BusinessProcessCategory::PROCESS_FIELD]);

        // Une catégorie inconnue est refusée (aucune catégorie).
        $this->assertTrue($payroll->update([
            'id' => $payroll->getID(), BusinessProcessCategory::PROCESS_FIELD => 999999,
        ]));
        $payroll->getFromDB($payroll->getID());
        $this->assertSame(0, (int) $payroll->fields[BusinessProcessCategory::PROCESS_FIELD]);

        // Le nombre de processus de la catégorie apparaît dans le réglage.
        $payroll->update(['id' => $payroll->getID(), BusinessProcessCategory::PROCESS_FIELD => $core]);
        $rows = array_column(BusinessProcessCategory::configRows(), null, 'id');
        $this->assertSame(1, $rows[$core]['processes']);

        // Recherche : une option de type intitulé sur la table des catégories.
        $option = (new BusinessProcess())->getSearchOptionByField('field', 'name', BusinessProcessCategory::getTable());
        $this->assertSame(BusinessProcessCategory::PROCESS_FIELD, $option['linkfield'] ?? null);

        // Supprimer la catégorie laisse le processus sans catégorie.
        $this->assertTrue((new BusinessProcessCategory())->delete(['id' => $core], true));
        $payroll->getFromDB($payroll->getID());
        $this->assertSame(0, (int) $payroll->fields[BusinessProcessCategory::PROCESS_FIELD]);
    }

    public function testRightsFollowTheContinuitySection(): void
    {
        $saved = $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] ?? 0;
        try {
            $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] = READ;
            $this->assertTrue(BusinessProcessCategory::canView());
            $this->assertFalse(BusinessProcessCategory::canCreate());
            $this->assertFalse(BusinessProcessCategory::canPurge());
            $this->assertFalse(BusinessProcessCategoryBlock::data()['process_categories']['can_create']);

            $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] = 0;
            $this->assertFalse(BusinessProcessCategory::canView());
            $this->assertFalse(BusinessProcessCategoryBlock::canView());

            $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] = ALLSTANDARDRIGHT;
            $this->assertTrue(BusinessProcessCategory::canCreate());
            $this->assertTrue(BusinessProcessCategory::canUpdate());
            $this->assertTrue(BusinessProcessCategory::canPurge());
        } finally {
            $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] = $saved;
        }
    }

    public function testGroupingOrdersByCategoryThenWithout(): void
    {
        $names = [3 => 'Pilotage', 1 => 'Production'];
        $rows = [
            ['n' => 'a', 'c' => [1]], ['n' => 'b', 'c' => []], ['n' => 'c', 'c' => [3, 1]], ['n' => 'd', 'c' => [42]],
        ];
        $groups = BusinessProcessCategory::group($rows, static fn (array $row): array => $row['c'], $names);

        $this->assertSame([3, 1, 0], array_column($groups, 'id'));
        $this->assertSame(['c'], array_column($groups[0]['rows'], 'n'));
        $this->assertSame(['a', 'c'], array_column($groups[1]['rows'], 'n'), 'Un actif compte dans chaque catégorie.');
        $this->assertSame(['b', 'd'], array_column($groups[2]['rows'], 'n'), 'Catégorie inconnue : sans catégorie.');
    }

    public function testContinuityPlanAndBackupCoverageGroupByCategory(): void
    {
        $support = $this->category('PHPU-1644 Support');
        $this->process(['name' => 'PHPU-1644 Zeta', BusinessProcessCategory::PROCESS_FIELD => $support]);
        $this->process(['name' => 'PHPU-1644 Alpha']);

        // Plan de continuité : les processus de la catégorie avant ceux sans catégorie.
        $html = BusinessProcess::renderContinuityReport();
        $zeta = strpos($html, 'PHPU-1644 Zeta');
        $alpha = strpos($html, 'PHPU-1644 Alpha');
        $this->assertIsInt($zeta);
        $this->assertIsInt($alpha);
        $this->assertLessThan($alpha, $zeta);
        $this->assertStringContainsString('PHPU-1644 Support', $html);

        // Export CSV : colonne de la catégorie.
        $line = array_values(array_filter(
            BusinessProcess::continuityRows(),
            static fn (array $row): bool => $row[0] === 'PHPU-1644 Zeta'
        ))[0];
        $this->assertContains('PHPU-1644 Support', $line);

        // Couverture des sauvegardes : synthèse par catégorie des processus de chaque actif.
        $assets = [
            ['status' => Rules::STATUS_OK, 'process_categories' => [$support]],
            ['status' => Rules::STATUS_NONE, 'process_categories' => [$support]],
            ['status' => Rules::STATUS_OK, 'process_categories' => []],
        ];
        $groups = array_column(BackupCoverage::categoryGroups($assets), null, 'id');
        $this->assertSame(2, $groups[$support]['summary']['total']);
        $this->assertSame(50, $groups[$support]['summary']['rate']);
        $this->assertSame(1, $groups[0]['summary']['total']);
    }
}
