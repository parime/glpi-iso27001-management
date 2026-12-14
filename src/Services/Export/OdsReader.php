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

namespace GlpiPlugin\Grcmanager\Services\Export;

use XMLReader;
use ZipArchive;

/**
 * Issue #1494 : lecture d'un classeur OpenDocument (.ods) envoyé par l'utilisateur (modèle de registre
 * de la CNIL rempli), en texte seulement, sans dépendance à GLPI.
 *
 * Défenses, le fichier n'étant jamais digne de confiance :
 * - taille du fichier bornée, signature ZIP et type MIME OpenDocument « spreadsheet » vérifiés ;
 * - bombe de décompression : nombre d'entrées, taille décompressée et taux de compression bornés,
 *   lecture limitée à la taille annoncée (une archive qui ment est refusée) ;
 * - XML : toute déclaration DOCTYPE est refusée (aucune entité, interne ou externe, ne peut être
 *   déclarée), aucun accès réseau (LIBXML_NONET), entités jamais substituées ;
 * - contenu : feuilles, lignes, colonnes et longueur des cellules bornées, répétitions de lignes et
 *   de colonnes vides plafonnées ; les formules ne sont jamais évaluées (seul le texte affiché est lu).
 */
final class OdsReader
{
    public const MAX_FILE_BYTES = 5242880;

    public const MAX_CONTENT_BYTES = 31457280;

    public const MAX_RATIO = 100;

    public const MAX_ENTRIES = 500;

    public const MAX_SHEETS = 300;

    public const MAX_ROWS = 2000;

    public const MAX_COLUMNS = 40;

    public const MAX_CELL_LENGTH = 10000;

    public const ERROR_SIZE = 'size';

    public const ERROR_TYPE = 'type';

    public const ERROR_ARCHIVE = 'archive';

    public const ERROR_XML = 'xml';

    public const ERROR_LIMITS = 'limits';

    private const NS_TABLE = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';

    private const NS_TEXT = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';

    /**
     * Feuilles du classeur : nom => lignes de cellules (texte), lignes et cellules vides de fin
     * retirées. Renvoie un code d'erreur au lieu des feuilles si le fichier est refusé.
     *
     * @return array{sheets: array<string, list<list<string>>>, error: string}
     */
    public static function read(string $path): array
    {
        $fail = static fn (string $error): array => ['sheets' => [], 'error' => $error];
        $size = is_file($path) ? (int) filesize($path) : 0;
        if ($size <= 0 || $size > self::MAX_FILE_BYTES) {
            return $fail(self::ERROR_SIZE);
        }
        $head = (string) file_get_contents($path, false, null, 0, 4);
        if ($head !== "PK\x03\x04" || !class_exists(ZipArchive::class)) {
            return $fail(self::ERROR_TYPE);
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return $fail(self::ERROR_ARCHIVE);
        }
        try {
            $mime = self::entry($zip, 'mimetype', 256);
            if ($mime === null || trim($mime) !== OdsWriter::MIME) {
                return $fail(self::ERROR_TYPE);
            }
            if ($zip->numFiles > self::MAX_ENTRIES) {
                return $fail(self::ERROR_ARCHIVE);
            }
            $content = self::entry($zip, 'content.xml', self::MAX_CONTENT_BYTES);
            if ($content === null) {
                return $fail(self::ERROR_ARCHIVE);
            }
        } finally {
            $zip->close();
        }

        return self::parseContent($content);
    }

    /**
     * Entrée de l'archive, si sa taille et son taux de compression restent dans les limites ; lue
     * au plus jusqu'à la limite (taille annoncée vérifiée à la lecture).
     */
    private static function entry(ZipArchive $zip, string $name, int $max): ?string
    {
        $stat = $zip->statName($name);
        if (!is_array($stat)) {
            return null;
        }
        $size = (int) $stat['size'];
        $compressed = max(1, (int) $stat['comp_size']);
        if ($size > $max || ($size > 1048576 && intdiv($size, $compressed) > self::MAX_RATIO)) {
            return null;
        }
        $data = $zip->getFromName($name, $max + 1);
        if (!is_string($data) || strlen($data) > $max || strlen($data) !== $size) {
            return null;
        }

        return $data;
    }

    /**
     * content.xml d'un classeur : feuilles et texte des cellules.
     *
     * @return array{sheets: array<string, list<list<string>>>, error: string}
     */
    public static function parseContent(string $xml): array
    {
        $fail = static fn (string $error): array => ['sheets' => [], 'error' => $error];
        // Aucune déclaration de type de document : ni entité externe (XXE), ni expansion d'entités.
        if (trim($xml) === '' || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return $fail(self::ERROR_XML);
        }
        $previous = libxml_use_internal_errors(true);
        $reader = new XMLReader();
        if (!$reader->XML($xml, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
            libxml_use_internal_errors($previous);

            return $fail(self::ERROR_XML);
        }
        $sheets = [];
        try {
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->namespaceURI !== self::NS_TABLE) {
                    continue;
                }
                if ($reader->localName === 'table') {
                    if (count($sheets) >= self::MAX_SHEETS) {
                        return $fail(self::ERROR_LIMITS);
                    }
                    $name = (string) $reader->getAttributeNs('name', self::NS_TABLE);
                    $rows = self::readTable($reader);
                    if ($rows === null) {
                        return $fail(self::ERROR_LIMITS);
                    }
                    $sheets[$name !== '' ? $name : (string) (count($sheets) + 1)] = $rows;
                }
            }
            if (libxml_get_errors() !== []) {
                return $fail(self::ERROR_XML);
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $reader->close();
        }

        return ['sheets' => $sheets, 'error' => ''];
    }

    /**
     * Lignes d'une feuille (lecteur placé sur table:table), ou null si elle dépasse les limites.
     *
     * @return list<list<string>>|null
     */
    private static function readTable(XMLReader $reader): ?array
    {
        $rows = [];
        if ($reader->isEmptyElement) {
            return $rows;
        }
        $depth = $reader->depth;
        while ($reader->read() && !($reader->nodeType === XMLReader::END_ELEMENT && $reader->depth === $depth)) {
            if (
                $reader->nodeType !== XMLReader::ELEMENT || $reader->namespaceURI !== self::NS_TABLE
                || $reader->localName !== 'table-row'
            ) {
                continue;
            }
            $repeat = max(1, (int) $reader->getAttributeNs('number-rows-repeated', self::NS_TABLE));
            $row = self::readRow($reader);
            // Lignes vides répétées (souvent par milliers en fin de feuille) : une seule gardée.
            $repeat = $row === [] ? 1 : min($repeat, self::MAX_ROWS + 1 - count($rows));
            for ($i = 0; $i < $repeat; $i++) {
                $rows[] = $row;
            }
            if (count($rows) > self::MAX_ROWS) {
                return null;
            }
        }
        while ($rows !== [] && end($rows) === []) {
            array_pop($rows);
        }

        return $rows;
    }

    /**
     * Cellules d'une ligne (lecteur placé sur table:table-row), cellules vides de fin retirées.
     *
     * @return list<string>
     */
    private static function readRow(XMLReader $reader): array
    {
        $cells = [];
        if ($reader->isEmptyElement) {
            return $cells;
        }
        $depth = $reader->depth;
        while ($reader->read() && !($reader->nodeType === XMLReader::END_ELEMENT && $reader->depth === $depth)) {
            if (
                $reader->nodeType !== XMLReader::ELEMENT || $reader->namespaceURI !== self::NS_TABLE
                || !in_array($reader->localName, ['table-cell', 'covered-table-cell'], true)
            ) {
                continue;
            }
            $repeat = max(1, (int) $reader->getAttributeNs('number-columns-repeated', self::NS_TABLE));
            $text = self::readCell($reader);
            // Colonnes répétées : bornées par la largeur utile du modèle.
            $repeat = min($repeat, max(0, self::MAX_COLUMNS - count($cells)));
            for ($i = 0; $i < $repeat; $i++) {
                $cells[] = $text;
            }
        }
        while ($cells !== [] && end($cells) === '') {
            array_pop($cells);
        }

        return $cells;
    }

    /**
     * Texte affiché d'une cellule : paragraphes séparés par un saut de ligne, espaces répétés
     * (text:s) et tabulations rendus ; apostrophe de neutralisation d'un export retirée.
     */
    private static function readCell(XMLReader $reader): string
    {
        if ($reader->isEmptyElement) {
            return '';
        }
        $depth = $reader->depth;
        $paragraphs = [];
        $current = null;
        while ($reader->read() && !($reader->nodeType === XMLReader::END_ELEMENT && $reader->depth === $depth)) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->namespaceURI === self::NS_TEXT) {
                if ($reader->localName === 'p' || $reader->localName === 'h') {
                    $paragraphs[] = '';
                    $current = array_key_last($paragraphs);
                } elseif ($reader->localName === 's' && $current !== null) {
                    $count = (int) $reader->getAttributeNs('c', self::NS_TEXT);
                    $paragraphs[$current] .= str_repeat(' ', max(1, min(100, $count)));
                } elseif ($reader->localName === 'tab' && $current !== null) {
                    $paragraphs[$current] .= ' ';
                } elseif ($reader->localName === 'line-break') {
                    $paragraphs[] = '';
                    $current = array_key_last($paragraphs);
                }
            } elseif (
                in_array($reader->nodeType, [XMLReader::TEXT, XMLReader::SIGNIFICANT_WHITESPACE], true)
                && $current !== null
            ) {
                $paragraphs[$current] .= $reader->value;
            }
            if ($current !== null && strlen($paragraphs[$current]) > self::MAX_CELL_LENGTH) {
                $paragraphs[$current] = substr($paragraphs[$current], 0, self::MAX_CELL_LENGTH);
            }
        }
        $text = trim(mb_scrub(implode("\n", $paragraphs), 'UTF-8'));

        return Csv::restoreCell(mb_substr($text, 0, self::MAX_CELL_LENGTH));
    }
}
