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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Questionnaire;

use GlpiPlugin\Grcmanager\Services\Questionnaire\CustomerQuestionnaireCsv as Csv;
use PHPUnit\Framework\TestCase;

/**
 * Issue #544 : fichier CSV du questionnaire d'un client : lecture, colonnes reconnues, clés de
 * rapprochement sans doublon, export dans le format du client (fichiers fictifs).
 */
final class CustomerQuestionnaireCsvTest extends TestCase
{
    private const FILE = "\u{FEFF}N°;Domaine;Question;Réponse;Commentaire\r\n"
        . "1.1;Chiffrement;Les données sont-elles chiffrées au repos ?;;\r\n"
        . ";;;;\r\n"
        . "1.2;Chiffrement;Quel protocole protège les échanges ?;TLS 1.3;\r\n"
        . "1.1;Chiffrement;Doublon de code;;\r\n"
        . "2.1;Sauvegardes;;;Ligne sans question\r\n";

    public function testReadsTheHeaderAndTheNonEmptyLines(): void
    {
        $file = Csv::read(self::FILE);
        $this->assertNull($file['error']);
        // Cinq titres, BOM retiré du premier (les titres reconnus sont vérifiés par detectColumns).
        $this->assertCount(5, $file['header']);
        $this->assertSame('N°', $file['header'][0]);
        $this->assertCount(4, $file['rows']);
        $this->assertSame(4, $file['rows'][1]['line'], 'Numéro de ligne du fichier, ligne vide comprise.');
    }

    public function testRefusesEmptyBinaryAndOversizedFiles(): void
    {
        $this->assertSame(Csv::ERROR_EMPTY, Csv::read(" \r\n")['error']);
        $this->assertSame(Csv::ERROR_BINARY, Csv::read("PK\x03\x04xlsx")['error']);
        $this->assertSame(Csv::ERROR_BINARY, Csv::read("a;b\0c")['error']);
        $this->assertSame(Csv::ERROR_TOO_LARGE, Csv::read(str_repeat('a', Csv::MAX_BYTES + 1))['error']);
    }

    public function testCommaSeparatedAndWindows1252FilesAreRead(): void
    {
        $content = mb_convert_encoding("Id,Question\n7,\"Données chiffrées, au repos ?\"\n", 'Windows-1252', 'UTF-8');
        $file = Csv::read($content);
        $this->assertSame(['Id', 'Question'], $file['header']);
        $this->assertSame('Données chiffrées, au repos ?', $file['rows'][0]['cells'][1]);
    }

    public function testColumnsAreRecognisedByTheirTitle(): void
    {
        $file = Csv::read(self::FILE);
        $this->assertSame(
            ['code' => 0, 'section' => 1, 'question' => 2, 'answer' => 3],
            Csv::detectColumns($file['header'], $file['rows'])
        );
        $english = Csv::read("Ref;Category;Requirement;Supplier response\n1;A;Text;\n");
        $this->assertSame(
            ['code' => 0, 'section' => 1, 'question' => 2, 'answer' => 3],
            Csv::detectColumns($english['header'], $english['rows'])
        );
    }

    public function testWithoutATitleTheLongestTextIsTheQuestion(): void
    {
        $file = Csv::read("A;B;C\nx;Do you test your backups every month?;y\n"
            . "z;Is MFA enforced for administrators?;w\n");
        $this->assertSame(
            ['code' => -1, 'section' => -1, 'question' => 1, 'answer' => -1],
            Csv::detectColumns($file['header'], $file['rows'])
        );
    }

    public function testChosenColumnsAreChecked(): void
    {
        $header = ['A', 'B', 'C'];
        $this->assertSame(
            ['code' => 0, 'section' => -1, 'question' => 2, 'answer' => -1],
            Csv::sanitizeColumns(['code' => '0', 'section' => '0', 'question' => 2, 'answer' => '9'], $header),
            'Une colonne ne sert qu\'une fois, un index hors du fichier est ignoré.'
        );
    }

    public function testQuestionsSkipEmptyLinesAndDuplicates(): void
    {
        $file = Csv::read(self::FILE);
        $parsed = Csv::questions($file['rows'], Csv::detectColumns($file['header'], $file['rows']));
        $this->assertNull($parsed['error']);
        $this->assertSame(['1.1', '1.2'], array_column($parsed['questions'], 'code'));
        $this->assertSame('TLS 1.3', $parsed['questions'][1]['answer']);
        $this->assertSame('c:1.1', $parsed['questions'][0]['key']);
        $this->assertCount(1, $parsed['warnings']);
        $this->assertSame(Csv::WARNING_DUPLICATE, $parsed['warnings'][0]['warning']);
        $this->assertSame(5, $parsed['warnings'][0]['line']);

        $empty = Csv::read("Id;Question
1;
2;
");
        $none = Csv::questions($empty['rows'], ['code' => 0, 'section' => -1, 'question' => 1, 'answer' => -1]);
        $this->assertSame(Csv::ERROR_NO_QUESTION, $none['error']);
        $this->assertSame(Csv::ERROR_NO_QUESTION, Csv::questions($file['rows'], [
            'code' => 0, 'section' => 1, 'question' => -1, 'answer' => 3,
        ])['error']);
    }

    public function testKeyWithoutCodeIgnoresCaseAccentsAndSpaces(): void
    {
        $this->assertSame(Csv::matchKey('', 'Données  chiffrées ?'), Csv::matchKey('', 'donnees chiffrees ?'));
        $this->assertNotSame(Csv::matchKey('', 'Question A'), Csv::matchKey('', 'Question B'));
        $this->assertSame('c:q-7', Csv::matchKey(' Q-7 ', 'x'));
        $this->assertLessThanOrEqual(64, strlen(Csv::matchKey('', str_repeat('long ', 100))));
    }

    public function testKeyWithoutCodeKeepsTheStoredFormat(): void
    {
        // Issue #1498 : la clé est rapprochée des questions déjà importées (colonne match_key) ;
        // un autre format dupliquerait les questions au réimport.
        $this->assertMatchesRegularExpression('/^q:[0-9a-f]{40}$/', Csv::matchKey('', 'Question A'));
        $this->assertSame(Csv::matchKey('', "Question\tA"), Csv::matchKey('  ', 'Question A '));
    }

    public function testExportKeepsTheFormatOfTheCustomerAndProtectsFormulas(): void
    {
        $content = Csv::build(['Id', 'Question', 'Answer'], 2, 'Our answer', [
            ['cells' => ['1', 'Encrypted?', ''], 'response' => 'Yes, AES-256.'],
            ['cells' => ['2', 'Formula?'], 'response' => '=HYPERLINK("http://example.org")'],
        ]);
        $this->assertStringStartsWith("\u{FEFF}Id;Question;Answer\n", $content);
        $this->assertStringContainsString("1;Encrypted?;\"Yes, AES-256.\"\n", $content);
        $this->assertStringContainsString("2;Formula?;\"'=HYPERLINK(\"\"http://example.org\"\")\"\n", $content);

        $added = Csv::build(['Id', 'Question'], -1, 'Our answer', [
            ['cells' => ['1', 'Encrypted?'], 'response' => 'Yes'],
        ]);
        $this->assertStringContainsString("Id;Question;\"Our answer\"\n1;Encrypted?;Yes\n", $added);

        // Le fichier exporté se relit : la colonne de réponse est reconnue, l'apostrophe retirée.
        $again = Csv::read($content);
        $parsed = Csv::questions($again['rows'], Csv::detectColumns($again['header'], $again['rows']));
        $this->assertSame('=HYPERLINK("http://example.org")', $parsed['questions'][1]['answer']);
    }
}
