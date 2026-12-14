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

use GlpiPlugin\Grcmanager\Pptx\PptxWriter;
use RuntimeException;
use ZipArchive;

/**
 * Issue #1494 : classeur OpenDocument (.ods, norme ISO/IEC 26300), format du modèle de registre de
 * la CNIL, généré sans bibliothèque tierce : une archive ZIP avec le type MIME en premier et non
 * compressé, le manifeste, les métadonnées et le contenu (une feuille par onglet).
 *
 * Toutes les cellules sont du texte (office:value-type="string") et le classeur ne contient aucune
 * formule : un texte saisi qui commence par « = » reste un texte. Il est en plus neutralisé comme
 * dans les exports CSV (Csv::neutralizeCell), pour le cas où le classeur serait réenregistré en CSV.
 */
final class OdsWriter
{
    public const MIME = 'application/vnd.oasis.opendocument.spreadsheet';

    /** Longueur maximale d'un nom de feuille relue par les tableurs (Excel : 31 caractères). */
    public const SHEET_NAME_MAX = 31;

    private const NS = 'xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" '
        . 'xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0" '
        . 'xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" '
        . 'xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0" '
        . 'xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0" '
        . 'xmlns:meta="urn:oasis:names:tc:opendocument:xmlns:meta:1.0" '
        . 'xmlns:dc="http://purl.org/dc/elements/1.1/"';

    /** @var array<string, list<list<string|null>>> nom de feuille => lignes */
    private array $sheets = [];

    /** @var array<string, list<int>> nom de feuille => lignes en gras (indices à partir de 0) */
    private array $bold = [];

    public function __construct(private readonly string $title)
    {
    }

    /**
     * Ajoute une feuille ; renvoie le nom retenu (caractères interdits retirés, unique, borné).
     *
     * @param list<list<string|null>> $rows cellules (null : cellule vide)
     * @param list<int> $boldRows lignes de titre
     */
    public function addSheet(string $name, array $rows, array $boldRows = []): string
    {
        $name = self::uniqueName(self::sheetName($name), array_keys($this->sheets));
        $this->sheets[$name] = $rows;
        $this->bold[$name] = $boldRows;

        return $name;
    }

    /**
     * Nom de feuille accepté par LibreOffice et Excel : sans []*?:/\' ni caractère de contrôle,
     * 31 caractères au plus, jamais vide.
     */
    public static function sheetName(string $name): string
    {
        $name = trim((string) preg_replace('/[\[\]\*\?:\/\\\\\'\x00-\x1F]+/u', ' ', mb_scrub($name, 'UTF-8')));
        $name = trim(mb_substr((string) preg_replace('/\s+/u', ' ', $name), 0, self::SHEET_NAME_MAX));

        return $name === '' ? 'Sheet' : $name;
    }

    /**
     * @param list<string> $taken
     */
    public static function uniqueName(string $name, array $taken): string
    {
        $lower = array_map('mb_strtolower', $taken);
        $candidate = $name;
        for ($i = 2; in_array(mb_strtolower($candidate), $lower, true); $i++) {
            $suffix = ' (' . $i . ')';
            $candidate = mb_substr($name, 0, self::SHEET_NAME_MAX - mb_strlen($suffix)) . $suffix;
        }

        return $candidate;
    }

    /**
     * Cellule texte : neutralisée (formule), une ligne de texte par paragraphe.
     */
    private static function cellXml(?string $value, bool $bold): string
    {
        if ($value === null || $value === '') {
            return '<table:table-cell/>';
        }
        $paragraphs = '';
        foreach (preg_split('/\r\n|\r|\n/', Csv::neutralizeCell($value)) ?: [] as $line) {
            $paragraphs .= '<text:p>' . PptxWriter::escape($line) . '</text:p>';
        }
        $style = $bold ? ' table:style-name="grcBold"' : '';

        return '<table:table-cell office:value-type="string"' . $style . '>' . $paragraphs . '</table:table-cell>';
    }

    public function contentXml(): string
    {
        $tables = '';
        $sheets = $this->sheets === [] ? ['Sheet' => []] : $this->sheets;
        foreach ($sheets as $name => $rows) {
            $width = max(1, ...array_map('count', $rows === [] ? [[]] : $rows));
            $tables .= '<table:table table:name="' . PptxWriter::escape($name) . '">'
                . '<table:table-column table:style-name="grcCol" table:number-columns-repeated="' . $width . '"/>';
            foreach ($rows as $index => $row) {
                $bold = in_array($index, $this->bold[$name] ?? [], true);
                $tables .= '<table:table-row>';
                foreach ($row as $cell) {
                    $tables .= self::cellXml($cell, $bold);
                }
                $tables .= $row === [] ? '<table:table-cell/>' : '';
                $tables .= '</table:table-row>';
            }
            $tables .= $rows === [] ? '<table:table-row><table:table-cell/></table:table-row>' : '';
            $tables .= '</table:table>';
        }

        return PptxWriter::XML_HEADER . '<office:document-content ' . self::NS . ' office:version="1.2">'
            . '<office:automatic-styles>'
            . '<style:style style:name="grcCol" style:family="table-column">'
            . '<style:table-column-properties style:column-width="5cm"/></style:style>'
            . '<style:style style:name="grcBold" style:family="table-cell">'
            . '<style:text-properties fo:font-weight="bold"/></style:style>'
            . '</office:automatic-styles>'
            . '<office:body><office:spreadsheet>' . $tables . '</office:spreadsheet></office:body>'
            . '</office:document-content>';
    }

    /**
     * Fichiers de l'archive, dans l'ordre d'écriture (le type MIME d'abord).
     *
     * @return array<string, string>
     */
    public function parts(): array
    {
        $manifest = PptxWriter::XML_HEADER
            . '<manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0"'
            . ' manifest:version="1.2">'
            . '<manifest:file-entry manifest:full-path="/" manifest:version="1.2" manifest:media-type="'
            . self::MIME . '"/>'
            . '<manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/>'
            . '<manifest:file-entry manifest:full-path="meta.xml" manifest:media-type="text/xml"/>'
            . '</manifest:manifest>';
        $meta = PptxWriter::XML_HEADER . '<office:document-meta ' . self::NS . ' office:version="1.2"><office:meta>'
            . '<meta:generator>GRC Manager for GLPI</meta:generator>'
            . '<dc:title>' . PptxWriter::escape($this->title) . '</dc:title>'
            . '<dc:date>' . gmdate('Y-m-d\TH:i:s\Z') . '</dc:date>'
            . '</office:meta></office:document-meta>';

        return [
            'mimetype'              => self::MIME,
            'META-INF/manifest.xml' => $manifest,
            'meta.xml'              => $meta,
            'content.xml'           => $this->contentXml(),
        ];
    }

    /**
     * Contenu binaire du classeur. Le fichier temporaire de travail est toujours supprimé.
     */
    public function render(?string $tmpDir = null): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is missing.');
        }
        $dir = $tmpDir ?? (defined('GLPI_TMP_DIR') ? (string) constant('GLPI_TMP_DIR') : sys_get_temp_dir());
        $path = (string) tempnam($dir, 'grc-ods-');
        $bytes = false;
        $archive = new ZipArchive();
        if ($path !== '' && $archive->open($path, ZipArchive::OVERWRITE) === true) {
            foreach ($this->parts() as $entry => $content) {
                $archive->addFromString($entry, $content);
                // Le type MIME est lu sans décompression par les tableurs (OpenDocument, 3.3).
                $method = $entry === 'mimetype' ? ZipArchive::CM_STORE : ZipArchive::CM_DEFLATE;
                $archive->setCompressionName($entry, $method);
            }
            $archive->close();
            $bytes = file_get_contents($path);
        }
        if ($path !== '') {
            // Fichier temporaire créé ci-dessus par tempnam(), jamais un chemin reçu.
            @unlink($path); // nosemgrep: php.lang.security.unlink-use.unlink-use
        }
        if (!is_string($bytes) || $bytes === '') {
            throw new RuntimeException('The spreadsheet could not be created.');
        }

        return $bytes;
    }
}
