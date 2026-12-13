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
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskRegisterImport;
use GlpiPlugin\Grcmanager\Services\Risk\RiskRegisterCsv;
use GlpiPlugin\Grcmanager\Services\Risk\RiskRegisterSync;

/**
 * Issue #1513 : modèle et export CSV du registre des risques (issue #602). Le modèle téléchargé
 * s'importe sans rejet dans la langue de l'instance ; une formule de tableur saisie dans un risque
 * est neutralisée à l'export et restituée telle quelle au réimport ; une modification n'est jamais
 * appliquée à un risque que la personne ne peut pas modifier ; les raisons de rejet citent la valeur
 * fautive. Données fictives, aucune assertion sur un texte traduit.
 */
final class RiskRegisterExportTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedEntities = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedEntities = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
        ];
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEntities as $key => $value) {
            $_SESSION[$key] = $value;
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        parent::tearDown();
    }

    public function testTheDownloadedTemplateImportsWithoutAnyRejection(): void
    {
        $content = RiskRegisterCsv::build(RiskRegisterCsv::COLUMNS, RiskRegisterImport::templateExamples());
        $parsed = RiskRegisterCsv::parse($content, RiskRegisterImport::lookups(true));
        $this->assertSame([], $parsed['errors']);
        $this->assertCount(3, $parsed['rows']);

        $before = countElementsInTable(Risk::getTable());
        $plan = RiskRegisterSync::plan(RiskRegisterImport::existing(), $parsed['rows']);
        $result = RiskRegisterImport::apply($plan['steps']);
        $this->assertSame([], $result['failed']);
        $this->assertSame(3 - $result['update'] - $result['unchanged'], $result['create']);
        $this->assertGreaterThanOrEqual($before + $result['create'], countElementsInTable(Risk::getTable()));

        $risk = new Risk();
        $this->assertTrue($risk->getFromDBByCrit(['external_ref' => 'R-001']));
        $this->assertSame('technical', (string) $risk->fields['category']);
        $this->assertSame('mitigate', (string) $risk->fields['treatment']);
        $this->assertSame('in_treatment', (string) $risk->fields['status']);
        $this->assertSame('2026-12-31', substr((string) $risk->fields['review_date'], 0, 10));
    }

    public function testASpreadsheetFormulaIsNeutralisedOnExportAndRestoredOnImport(): void
    {
        $formula = '=HYPERLINK("http://attaquant.example.test","PHPUnit")';
        $id = (int) (new Risk())->add([
            'title' => $formula, 'entities_id' => 0, 'probability' => 'possible', 'impact' => 'high',
            'external_ref' => 'PHPU-FORMULE-1513', 'description' => '@SUM(A1:A2)',
        ]);
        $this->assertGreaterThan(0, $id);

        $content = RiskRegisterCsv::build(
            array_merge(RiskRegisterCsv::COLUMNS, RiskRegisterCsv::COMPUTED_COLUMNS),
            RiskRegisterImport::exportRows()
        );
        $line = '';
        foreach (explode("\r\n", $content) as $candidate) {
            if (str_starts_with($candidate, 'PHPU-FORMULE-1513;')) {
                $line = $candidate;
            }
        }
        $this->assertNotSame('', $line);
        $this->assertStringContainsString(';"\'=HYPERLINK(', $line);
        $this->assertStringContainsString(";'@SUM(A1:A2);", $line);
        $this->assertStringNotContainsString(';=HYPERLINK', $line);
        $this->assertStringNotContainsString(';"=HYPERLINK', $line);

        // Réimport du fichier exporté : rien ne change, l'apostrophe ajoutée est retirée.
        $parsed = RiskRegisterCsv::parse($content, RiskRegisterImport::lookups(true));
        $rows = array_column($parsed['rows'], null, 'reference');
        $this->assertSame($formula, $rows['PHPU-FORMULE-1513']['title'] ?? null);
        $plan = RiskRegisterSync::plan(RiskRegisterImport::existing(), $parsed['rows']);
        $steps = array_column($plan['steps'], null, 'reference');
        $this->assertSame(RiskRegisterSync::UNCHANGED, $steps['PHPU-FORMULE-1513']['action']);
    }

    public function testAnUpdateIsNeverAppliedToARiskOutsideTheSessionEntities(): void
    {
        $outside = $this->createTestEntity(0, 'PHPUnit filiale du registre');
        $id = (int) (new Risk())->add([
            'title' => 'PHPUnit risque de la filiale', 'entities_id' => $outside,
            'probability' => 'possible', 'impact' => 'high', 'external_ref' => 'PHPU-FILIALE-1513',
        ]);
        $this->assertGreaterThan(0, $id);
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);

        $this->assertArrayNotHasKey($id, RiskRegisterImport::existing());
        $result = RiskRegisterImport::apply([[
            'action' => RiskRegisterSync::UPDATE, 'id' => $id, 'reference' => 'PHPU-FILIALE-1513', 'line' => 2,
            'fields' => ['title' => 'PHPUnit titre forcé'], 'lists' => [],
        ]]);
        $this->assertSame(['PHPU-FILIALE-1513'], $result['failed']);
        $this->assertSame(0, $result['update']);
        $this->assertSame('PHPUnit risque de la filiale', (string) Risk::getById($id)->fields['title']);
        $exported = array_column(RiskRegisterImport::exportRows(), 0);
        $this->assertNotContains('PHPU-FILIALE-1513', $exported);

        // Droits : les créations et modifications interdites deviennent des rejets de l'aperçu.
        $plan = RiskRegisterImport::filterRights([
            'steps'  => [
                ['action' => RiskRegisterSync::CREATE, 'line' => 2, 'reference' => 'A'],
                ['action' => RiskRegisterSync::UPDATE, 'line' => 3, 'reference' => 'B'],
                ['action' => RiskRegisterSync::UNCHANGED, 'line' => 4, 'reference' => 'C'],
            ],
            'errors' => [],
        ], false, false);
        $this->assertSame(['C'], array_column($plan['steps'], 'reference'));
        $this->assertSame(['no_create_right', 'no_update_right'], array_column($plan['errors'], 'reason'));
    }

    public function testRejectionReasonsQuoteTheFaultyValue(): void
    {
        $withDetail = [
            RiskRegisterCsv::ERROR_UNKNOWN_OWNER     => 'phpunit.inconnu',
            RiskRegisterCsv::ERROR_AMBIGUOUS_OWNER   => 'Alice PHPUnit',
            RiskRegisterCsv::ERROR_UNKNOWN_ANNEX_A   => 'A.99.9',
            RiskRegisterCsv::ERROR_UNKNOWN_ASSET     => 'PHPU-SRV-INCONNU',
            RiskRegisterCsv::ERROR_AMBIGUOUS_ASSET   => 'PHPU-SRV-DOUBLE',
            RiskRegisterCsv::ERROR_INVALID_DATE      => '31/02/2026',
            RiskRegisterCsv::ERROR_DUPLICATE_REFERENCE => '7',
            RiskRegisterCsv::ERROR_TOO_MANY_ROWS     => '5000',
            RiskRegisterSync::ERROR_AMBIGUOUS_REFERENCE => '2',
        ];
        foreach ($withDetail as $reason => $detail) {
            $this->assertStringContainsString($detail, RiskRegisterImport::errorLabel($reason, $detail), $reason);
        }
        $fixed = [
            RiskRegisterCsv::ERROR_EMPTY, RiskRegisterCsv::ERROR_MISSING_COLUMNS,
            RiskRegisterCsv::ERROR_MISSING_REFERENCE,
            RiskRegisterCsv::ERROR_REFERENCE_TOO_LONG, RiskRegisterCsv::ERROR_MISSING_TITLE,
            RiskRegisterSync::ERROR_CLOSE_WITHOUT_PLAN, 'no_create_right', 'no_update_right',
        ];
        $labels = array_map(static fn (string $reason): string => RiskRegisterImport::errorLabel($reason, ''), $fixed);
        $this->assertCount(count($fixed), array_unique($labels));
        foreach ($labels as $index => $label) {
            $this->assertNotSame($fixed[$index], $label);
        }
        $this->assertStringContainsString(
            (string) RiskRegisterCsv::MAX_REFERENCE_LENGTH,
            RiskRegisterImport::errorLabel(RiskRegisterCsv::ERROR_REFERENCE_TOO_LONG, '')
        );
        // Raison inconnue : le code lui-même.
        $this->assertSame('phpunit_raison', RiskRegisterImport::errorLabel('phpunit_raison', ''));

        // Valeur inconnue d'une colonne : la valeur et les valeurs admises (clés de la liste).
        $label = RiskRegisterImport::errorLabel(RiskRegisterCsv::ERROR_UNKNOWN_VALUE, "category\x1Fpollution");
        $this->assertStringContainsString('pollution', $label);
        $this->assertStringContainsString(Risk::getCategories()['technical'], $label);
        $numeric = RiskRegisterImport::errorLabel(RiskRegisterCsv::ERROR_UNKNOWN_VALUE, "impact\x1F9");
        $this->assertStringContainsString(Risk::getImpacts()['high'], $numeric);
        $this->assertNotSame(
            RiskRegisterImport::errorLabel(RiskRegisterCsv::ERROR_UNKNOWN_VALUE, "status\x1F9"),
            $numeric,
            'les colonnes chiffrées rappellent l\'échelle'
        );
    }

    public function testPreviewValuesAreReadableAndShortened(): void
    {
        $this->assertSame('', RiskRegisterImport::displayValue('title', ''));
        $this->assertSame('', RiskRegisterImport::displayValue('assets', []));
        $this->assertSame(Risk::getCategories()['people'], RiskRegisterImport::displayValue('category', 'people'));
        $this->assertSame(Risk::getStatuses()['closed'], RiskRegisterImport::displayValue('status', 'closed'));
        $this->assertSame('A.5.1, A.8.24', RiskRegisterImport::displayValue('annex_a', ['A.5.1', 'A.8.24']));
        $this->assertSame('', RiskRegisterImport::displayValue('users_id', 0));
        $long = RiskRegisterImport::displayValue('description', str_repeat('x', 200));
        $this->assertSame(80, mb_strlen($long));
        $this->assertStringEndsWith('...', $long);
        $this->assertSame('valeur libre', RiskRegisterImport::displayValue('autre', 'valeur libre'));

        // Deux actifs de même nom : l'export les désigne par leur numéro d'inventaire.
        $suffix = (string) random_int(100000, 999999);
        $first = (int) (new Computer())->add([
            'name' => 'PHPU-DOUBLE-' . $suffix, 'entities_id' => 0, 'otherserial' => 'INV-A-' . $suffix,
        ]);
        (new Computer())->add([
            'name' => 'PHPU-DOUBLE-' . $suffix, 'entities_id' => 0, 'otherserial' => 'INV-B-' . $suffix,
        ]);
        RiskRegisterImport::lookups(true);
        $this->assertSame('INV-A-' . $suffix, RiskRegisterImport::assetLabel(Computer::class . ':' . $first));
        $this->assertSame(
            'PHPU-DOUBLE-' . $suffix,
            RiskRegisterImport::displayValue('assets', [Computer::class . ':' . $first])
        );
    }
}
