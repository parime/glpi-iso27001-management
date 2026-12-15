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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Export;

use GlpiPlugin\Grcmanager\Services\Export\Csv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Cellules des exports CSV : injection de formules (OWASP « CSV Injection »). Données fictives.
 */
final class CsvTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function formulas(): array
    {
        return [
            'égal'               => ['=HYPERLINK("http://example.invalid/fictif","PHPUnit")'],
            'plus'               => ['+1+1'],
            'moins'              => ['-1+1'],
            'arobase'            => ['@SUM(A1)'],
            'tabulation'         => ["\t=1"],
            'retour chariot'     => ["\r=1"],
            'téléphone'          => ['+33 1 00 00 00 00'],
            'moins puis texte'   => ['-x'],
            'commande DDE'       => ["=cmd|' /C calc'!A0"],
        ];
    }

    #[DataProvider('formulas')]
    public function testFormulaCellsArePrefixed(string $value): void
    {
        self::assertSame("'" . $value, Csv::neutralizeCell($value));
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function harmless(): array
    {
        return [
            'texte'           => ['Gestion de la paie fictive', 'Gestion de la paie fictive'],
            'vide'            => ['', ''],
            'null'            => [null, ''],
            'entier'          => [12, '12'],
            'entier négatif'  => [-5, '-5'],
            'décimal'         => [12.5, '12.5'],
            'nombre négatif'  => ['-5', '-5'],
            'nombre signé'    => ['+3', '+3'],
            'montant'         => ['12.50', '12.50'],
            'virgule'         => ['-1,5', '-1,5'],
            'égal au milieu'  => ['a=b', 'a=b'],
            'déjà neutralisé' => ["'=1", "'=1"],
            'tableau'         => [['=1'], ''],
        ];
    }

    #[DataProvider('harmless')]
    public function testHarmlessCellsAreKept(mixed $value, string $expected): void
    {
        self::assertSame($expected, Csv::neutralizeCell($value));
    }

    public function testNeutralizationIsIdempotent(): void
    {
        $once = Csv::neutralizeCell('=SUM(A1)');

        self::assertSame($once, Csv::neutralizeCell($once));
    }

    public function testRowsKeepTheirKeysAndEveryCellIsNeutralized(): void
    {
        self::assertSame(
            ['code' => 'A.5.1', 'note' => "'@SUM(A1)", 'count' => '3'],
            Csv::neutralizeRow(['code' => 'A.5.1', 'note' => '@SUM(A1)', 'count' => 3])
        );
        self::assertSame(
            [["'=1", 'ok'], ["'-x", '-2']],
            Csv::neutralizeRows([[1 => '=1', 2 => 'ok'], ['-x', '-2']])
        );
    }

    public function testWrittenFileContainsNoActiveFormula(): void
    {
        $out = fopen('php://memory', 'r+');
        self::assertNotFalse($out);
        fputcsv($out, Csv::neutralizeRow(['Exigence fictive', '=1+1', "\t=2", '-3']), ';', '"', '');
        rewind($out);
        $written = (string) stream_get_contents($out);
        fclose($out);

        self::assertSame("\"Exigence fictive\";'=1+1;\"'\t=2\";-3\n", $written);
    }

    public function testRestoreRemovesOnlyTheAddedApostrophe(): void
    {
        self::assertSame('=SUM(A1)', Csv::restoreCell(Csv::neutralizeCell('=SUM(A1)')));
        self::assertSame('Texte fictif', Csv::restoreCell('Texte fictif'));
        self::assertSame("'texte", Csv::restoreCell("'texte"));
    }
}
