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

use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\CustomRequirement;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;

/**
 * Issue #1369 : import d'un catalogue OSCAL en référentiel personnalisé, puis réimport du même
 * catalogue sans doublon ni changement (données fictives).
 */
final class OscalCatalogImportTest extends GrcmanagerIntegrationTestCase
{
    protected function tearDown(): void
    {
        FrameworkConfig::save(array_keys(FrameworkSelection::FRAMEWORKS));
        FrameworkConfig::reset();

        parent::tearDown();
    }

    private static function catalog(string $title): string
    {
        return OscalBuilder::encode(['catalog' => [
            'uuid'     => OscalBuilder::uuid(),
            'metadata' => OscalBuilder::metadata('PHPUnit OSCAL catalog', '1', '2026-12-08T09:30:00Z'),
            'groups'   => [[
                'id'       => 'gov',
                'title'    => 'Governance',
                'controls' => [
                    [
                        'id'    => 'phpu-1',
                        'title' => $title,
                        'links' => [['href' => '#a.5.1', 'rel' => 'related']],
                        'parts' => [['id' => 'phpu-1_smt', 'name' => 'statement', 'prose' => 'Yearly review.']],
                    ],
                    ['id' => 'phpu-2', 'title' => 'Strong authentication'],
                ],
            ]],
        ]]);
    }

    /**
     * @return array<string, int>
     */
    private static function import(int $frameworkId, string $json): array
    {
        $parsed = OscalCatalogImport::parse($json, CustomFramework::annexACodes());
        self::assertSame([], $parsed['errors']);
        $plan = CustomFrameworkSync::plan(CustomFramework::getExistingForSync($frameworkId), $parsed['rows']);
        CustomFramework::applyPlan($frameworkId, $plan);

        return CustomFrameworkSync::summary($plan);
    }

    public function testImportThenReimportWithoutDuplicates(): void
    {
        $framework = new CustomFramework();
        $id = (int) $framework->add(['name' => 'PHPUnit OSCAL catalog', 'version' => '1']);
        $this->assertGreaterThan(0, $id);

        $this->assertSame(2, self::import($id, self::catalog('Security policy'))[CustomFrameworkSync::CREATE]);
        $requirements = array_column(CustomFramework::getRequirements($id), null, 'code');
        $this->assertSame(['phpu-1', 'phpu-2'], array_keys($requirements));
        $this->assertSame('Governance', $requirements['phpu-1']['theme']);
        $this->assertSame('Yearly review.', $requirements['phpu-1']['description']);
        $this->assertSame(['A.5.1'], CustomFrameworkSync::decodeAnnexA((string) $requirements['phpu-1']['annex_a']));

        // Même catalogue : rien ne change.
        $again = self::import($id, self::catalog('Security policy'));
        $this->assertSame(2, $again[CustomFrameworkSync::UNCHANGED]);
        $this->assertSame(0, $again[CustomFrameworkSync::CREATE] + $again[CustomFrameworkSync::UPDATE]);

        // Intitulé modifié : mise à jour par identifiant de mesure, pas de doublon.
        $changed = self::import($id, self::catalog('Security policy, version 2'));
        $this->assertSame(1, $changed[CustomFrameworkSync::UPDATE]);
        $requirements = array_column(CustomFramework::getRequirements($id), null, 'code');
        $this->assertCount(2, $requirements);
        $this->assertSame('Security policy, version 2', $requirements['phpu-1']['title']);
    }

    /** Issue #1873 : paramètres remplacés dans les textes, reprise d'un référentiel déjà importé. */
    public function testInsertedParametersAreStoredAsReadableText(): void
    {
        $insert = '{{ insert: param, phpu-9_prm }}';
        $json = OscalBuilder::encode(['catalog' => [
            'uuid'     => OscalBuilder::uuid(),
            'metadata' => OscalBuilder::metadata('PHPUnit OSCAL parameters', '1', '2026-12-08T09:30:00Z'),
            'controls' => [[
                'id'     => 'phpu-9',
                'title'  => 'Review',
                'params' => [['id' => 'phpu-9_prm', 'label' => 'period']],
                'parts'  => [['name' => 'statement', 'prose' => 'Review it ' . $insert . '.']],
            ]],
        ]]);
        $id = (int) (new CustomFramework())->add(['name' => 'PHPUnit OSCAL parameters', 'version' => '1']);
        $this->assertSame(1, self::import($id, $json)[CustomFrameworkSync::CREATE]);
        $stored = CustomFramework::getRequirements($id);
        $row = reset($stored);
        $this->assertSame('Review it [period].', $row['description']);

        // Importé avant l'issue #1873 (marqueur brut), avec un statut saisi : seul le texte change.
        $requirement = new CustomRequirement();
        $status = CustomRequirement::STATUS_COMPLIANT;
        $requirement->update(['id' => $row['id'], 'description' => 'Review it ' . $insert . '.', 'status' => $status]);
        $this->assertSame(1, self::import($id, $json)[CustomFrameworkSync::UPDATE]);
        $this->assertTrue($requirement->getFromDB((int) $row['id']));
        $this->assertSame('Review it [period].', $requirement->fields['description']);
        $this->assertSame($status, $requirement->fields['status']);
        $this->assertSame(1, self::import($id, $json)[CustomFrameworkSync::UNCHANGED]);
    }

    /** Issue #1873 : une erreur au milieu de l'import n'enregistre rien, et c'est elle qui remonte. */
    public function testAFailedImportSavesNothing(): void
    {
        global $PLUGIN_HOOKS;

        $rows = OscalCatalogImport::parse(self::catalog('Security policy'), CustomFramework::annexACodes())['rows'];
        $created = CustomFramework::import(0, ['name' => 'PHPUnit OSCAL kept', 'version' => '1'], $rows);
        $this->assertGreaterThan(0, $created['id']);
        $this->assertSame(2, $created['summary'][CustomFrameworkSync::CREATE]);
        $counts = static fn (): array => [
            countElementsInTable(CustomFramework::getTable()),
            countElementsInTable(CustomRequirement::getTable()),
        ];
        $before = $counts();

        // La première exigence est écrite, la seconde échoue.
        $changed = OscalCatalogImport::parse(
            str_replace(['phpu-1', 'phpu-2'], ['phpu-3', 'phpu-4'], self::catalog('Another policy')),
            CustomFramework::annexACodes()
        )['rows'];
        $saved = $PLUGIN_HOOKS['item_add']['grcmanager'][CustomRequirement::class] ?? null;
        $written = 0;
        $PLUGIN_HOOKS['item_add']['grcmanager'][CustomRequirement::class] = static function () use (&$written): void {
            if (++$written === 2) {
                throw new \LogicException('PHPUnit second requirement');
            }
        };
        try {
            foreach ([0, $created['id']] as $target) {
                $written = 0;
                try {
                    CustomFramework::import($target, ['name' => 'PHPUnit OSCAL failed', 'version' => '2'], $changed);
                    $this->fail('import réussi malgré l\'erreur');
                } catch (\LogicException $exception) {
                    $this->assertSame('PHPUnit second requirement', $exception->getMessage());
                }
                $this->assertSame(2, $written);
                $this->assertSame($before, $counts());
            }
        } finally {
            if ($saved === null) {
                unset($PLUGIN_HOOKS['item_add']['grcmanager'][CustomRequirement::class]);
            } else {
                $PLUGIN_HOOKS['item_add']['grcmanager'][CustomRequirement::class] = $saved;
            }
        }
        $framework = new CustomFramework();
        $this->assertTrue($framework->getFromDB($created['id']));
        $this->assertSame('PHPUnit OSCAL kept', $framework->fields['name']);
        $this->assertSame('1', $framework->fields['version']);
        foreach (CustomFramework::getRequirements($created['id']) as $row) {
            $this->assertSame(0, (int) $row['is_removed']);
        }
    }
}
