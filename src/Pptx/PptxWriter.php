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

namespace GlpiPlugin\Grcmanager\Pptx;

use RuntimeException;
use ZipArchive;

/**
 * Issue #1451 : présentation PowerPoint (.pptx, Office Open XML, ECMA-376) générée sur le serveur,
 * sans bibliothèque tierce ni service externe : une archive ZIP (ZipArchive) qui contient le strict
 * nécessaire (types de contenu, relations, propriétés du document, présentation 16:9, un masque, une
 * disposition vide, un thème et les diapositives).
 *
 * Choix d'une génération maison plutôt que phpoffice/phppresentation : les rapports n'ont besoin que
 * de textes, de rectangles colorés et de tableaux ; pas de dépendance de plus à suivre (licence,
 * failles, compatibilité PHP 8.2 à 8.5, extensions gd ou xml supplémentaires).
 */
final class PptxWriter
{
    public const MIME = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

    /** Format 16:9 (13,333 x 7,5 pouces). */
    public const WIDTH = 12192000;
    public const HEIGHT = 6858000;

    public const XML_HEADER = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";

    public const NAMESPACES = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
        . 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
    private const PML = 'application/vnd.openxmlformats-officedocument.presentationml.';

    /** @var list<PptxSlide> */
    private array $slides = [];

    public function __construct(
        private readonly string $title,
        private readonly string $author = '',
        private readonly string $lang = 'en-US'
    ) {
    }

    /** Pouces en EMU. */
    public static function inch(float $inches): int
    {
        return (int) round($inches * 914400);
    }

    /** Langue de la session GLPI (fr_FR) au format attendu (fr-FR). */
    public static function language(string $glpiLanguage): string
    {
        $lang = str_replace('_', '-', $glpiLanguage);

        return preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $lang) === 1 ? $lang : 'en-US';
    }

    public function lang(): string
    {
        return $this->lang;
    }

    public function newSlide(?string $background = null): PptxSlide
    {
        $slide = new PptxSlide($this->lang, $background);
        $this->slides[] = $slide;

        return $slide;
    }

    public function count(): int
    {
        return count($this->slides);
    }

    /**
     * Texte sûr pour XML 1.0 : UTF-8 valide, sans caractère de contrôle interdit, échappé.
     */
    public static function escape(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $allowed = '\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}';
        $text = (string) preg_replace('/[^' . $allowed . ']/u', '', $text);

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Fichiers de l'archive, dans l'ordre où ils y sont écrits.
     *
     * @return array<string, string> chemin => contenu
     */
    public function parts(): array
    {
        $slides = $this->slides === [] ? [new PptxSlide($this->lang)] : $this->slides;
        $count = count($slides);

        $overrides = [
            '/ppt/presentation.xml'                   => self::PML . 'presentation.main+xml',
            '/ppt/slideMasters/slideMaster1.xml'      => self::PML . 'slideMaster+xml',
            '/ppt/slideLayouts/slideLayout1.xml'      => self::PML . 'slideLayout+xml',
            '/ppt/theme/theme1.xml'                   => 'application/vnd.openxmlformats-officedocument.theme+xml',
            '/ppt/presProps.xml'                      => self::PML . 'presProps+xml',
            '/ppt/viewProps.xml'                      => self::PML . 'viewProps+xml',
            '/ppt/tableStyles.xml'                    => self::PML . 'tableStyles+xml',
            '/docProps/core.xml'                      => 'application/vnd.openxmlformats-package.core-properties+xml',
            '/docProps/app.xml'                       => 'application/vnd.openxmlformats-officedocument.'
                . 'extended-properties+xml',
        ];
        for ($i = 1; $i <= $count; $i++) {
            $overrides['/ppt/slides/slide' . $i . '.xml'] = self::PML . 'slide+xml';
        }
        $types = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>';
        foreach ($overrides as $part => $type) {
            $types .= '<Override PartName="' . $part . '" ContentType="' . $type . '"/>';
        }
        $types .= '</Types>';

        $presentationRels = [
            'rId1' => ['slideMaster', 'slideMasters/slideMaster1.xml'],
            'rId2' => ['theme', 'theme/theme1.xml'],
            'rId3' => ['presProps', 'presProps.xml'],
            'rId4' => ['viewProps', 'viewProps.xml'],
            'rId5' => ['tableStyles', 'tableStyles.xml'],
        ];
        $slideIds = '';
        for ($i = 1; $i <= $count; $i++) {
            $presentationRels['rId' . (10 + $i)] = ['slide', 'slides/slide' . $i . '.xml'];
            $slideIds .= '<p:sldId id="' . (255 + $i) . '" r:id="rId' . (10 + $i) . '"/>';
        }

        $parts = [
            '[Content_Types].xml' => self::XML_HEADER . $types,
            '_rels/.rels'         => self::rels([
                'rId1' => ['officeDocument', 'ppt/presentation.xml'],
                'rId2' => [
                    'http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties',
                    'docProps/core.xml',
                ],
                'rId3' => ['extended-properties', 'docProps/app.xml'],
            ]),
            'docProps/core.xml'   => $this->coreXml(),
            'docProps/app.xml'    => self::XML_HEADER
                . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
                . '<Application>GRC Manager for GLPI</Application><Slides>' . $count . '</Slides></Properties>',
            'ppt/presentation.xml' => self::XML_HEADER . '<p:presentation ' . self::NAMESPACES . ' saveSubsetFonts="1">'
                . '<p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst>'
                . '<p:sldIdLst>' . $slideIds . '</p:sldIdLst>'
                . '<p:sldSz cx="' . self::WIDTH . '" cy="' . self::HEIGHT . '"/>'
                . '<p:notesSz cx="6858000" cy="9144000"/>'
                . '</p:presentation>',
            'ppt/_rels/presentation.xml.rels' => self::rels($presentationRels),
            'ppt/presProps.xml'   => self::XML_HEADER . '<p:presentationPr ' . self::NAMESPACES . '/>',
            'ppt/viewProps.xml'   => self::XML_HEADER . '<p:viewPr ' . self::NAMESPACES . '/>',
            'ppt/tableStyles.xml' => self::XML_HEADER
                . '<a:tblStyleLst xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
                . 'def="{5C22544A-7EE6-4342-B048-85BDC9FD1C3A}"/>',
            'ppt/slideMasters/slideMaster1.xml' => self::masterXml(),
            'ppt/slideMasters/_rels/slideMaster1.xml.rels' => self::rels([
                'rId1' => ['slideLayout', '../slideLayouts/slideLayout1.xml'],
                'rId2' => ['theme', '../theme/theme1.xml'],
            ]),
            'ppt/slideLayouts/slideLayout1.xml' => self::XML_HEADER
                . '<p:sldLayout ' . self::NAMESPACES . ' type="blank" preserve="1">'
                . '<p:cSld name="Blank">' . self::emptyTree() . '</p:cSld>'
                . '<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sldLayout>',
            'ppt/slideLayouts/_rels/slideLayout1.xml.rels' => self::rels([
                'rId1' => ['slideMaster', '../slideMasters/slideMaster1.xml'],
            ]),
            'ppt/theme/theme1.xml' => self::themeXml(),
        ];
        foreach ($slides as $index => $slide) {
            $number = $index + 1;
            $parts['ppt/slides/slide' . $number . '.xml'] = $slide->toXml();
            $parts['ppt/slides/_rels/slide' . $number . '.xml.rels'] = self::rels([
                'rId1' => ['slideLayout', '../slideLayouts/slideLayout1.xml'],
            ]);
        }

        return $parts;
    }

    /**
     * Présentation complète (contenu binaire du fichier .pptx).
     */
    public function render(?string $tmpDir = null): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is missing.');
        }
        $dir = $tmpDir ?? (defined('GLPI_TMP_DIR') ? (string) constant('GLPI_TMP_DIR') : sys_get_temp_dir());
        $path = tempnam($dir, 'grc-pptx-');
        if ($path === false) {
            throw new RuntimeException('Temporary file could not be created.');
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The presentation could not be created.');
            }
            foreach ($this->parts() as $name => $content) {
                $zip->addFromString($name, $content);
            }
            $zip->close();
            $bytes = file_get_contents($path);
            if ($bytes === false) {
                throw new RuntimeException('The presentation could not be read.');
            }

            return $bytes;
        } finally {
            // Fichier temporaire créé ci-dessus par tempnam(), jamais un chemin reçu.
            @unlink($path); // nosemgrep: php.lang.security.unlink-use.unlink-use
        }
    }

    private function coreXml(): string
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');

        return self::XML_HEADER
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            . 'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
            . 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . self::escape($this->title) . '</dc:title>'
            . '<dc:creator>' . self::escape($this->author) . '</dc:creator>'
            . '<dc:language>' . self::escape($this->lang) . '</dc:language>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
            . '</cp:coreProperties>';
    }

    /**
     * @param array<string, array{0: string, 1: string}> $relations identifiant => [type, cible]
     */
    private static function rels(array $relations): string
    {
        $xml = self::XML_HEADER
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($relations as $id => [$type, $target]) {
            $type = str_starts_with($type, 'http') ? $type : self::REL . $type;
            $xml .= '<Relationship Id="' . $id . '" Type="' . $type . '" Target="' . $target . '"/>';
        }

        return $xml . '</Relationships>';
    }

    private static function emptyTree(): string
    {
        return '<p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            . '<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/>'
            . '<a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr></p:spTree>';
    }

    private static function masterXml(): string
    {
        $level = '<a:lvl1pPr><a:defRPr sz="%d"><a:solidFill><a:schemeClr val="tx1"/></a:solidFill>'
            . '<a:latin typeface="+%s-lt"/></a:defRPr></a:lvl1pPr>';

        return self::XML_HEADER . '<p:sldMaster ' . self::NAMESPACES . '>'
            . '<p:cSld><p:bg><p:bgRef idx="1001"><a:schemeClr val="bg1"/></p:bgRef></p:bg>'
            . self::emptyTree() . '</p:cSld>'
            . '<p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" '
            . 'accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" '
            . 'hlink="hlink" folHlink="folHlink"/>'
            . '<p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/></p:sldLayoutIdLst>'
            . '<p:txStyles>'
            . '<p:titleStyle>' . sprintf($level, 3200, 'mj') . '</p:titleStyle>'
            . '<p:bodyStyle>' . sprintf($level, 1800, 'mn') . '</p:bodyStyle>'
            . '<p:otherStyle>' . sprintf($level, 1800, 'mn') . '</p:otherStyle>'
            . '</p:txStyles></p:sldMaster>';
    }

    private static function themeXml(): string
    {
        $colors = [
            'dk1' => '<a:sysClr val="windowText" lastClr="000000"/>',
            'lt1' => '<a:sysClr val="window" lastClr="FFFFFF"/>',
            'dk2' => '<a:srgbClr val="1F2A44"/>',
            'lt2' => '<a:srgbClr val="EEF2F7"/>',
            'accent1' => '<a:srgbClr val="206BC4"/>',
            'accent2' => '<a:srgbClr val="2FB344"/>',
            'accent3' => '<a:srgbClr val="F59F00"/>',
            'accent4' => '<a:srgbClr val="D63939"/>',
            'accent5' => '<a:srgbClr val="4299E1"/>',
            'accent6' => '<a:srgbClr val="AE3EC9"/>',
            'hlink' => '<a:srgbClr val="206BC4"/>',
            'folHlink' => '<a:srgbClr val="6F42C1"/>',
        ];
        $scheme = '';
        foreach ($colors as $name => $value) {
            $scheme .= '<a:' . $name . '>' . $value . '</a:' . $name . '>';
        }
        $font = '<a:latin typeface="Calibri"/><a:ea typeface=""/><a:cs typeface=""/>';
        $fill = '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>';
        $line = '<a:ln w="6350" cap="flat" cmpd="sng" algn="ctr">' . $fill . '<a:prstDash val="solid"/></a:ln>';
        $effect = '<a:effectStyle><a:effectLst/></a:effectStyle>';

        return self::XML_HEADER
            . '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="GRC Manager">'
            . '<a:themeElements><a:clrScheme name="GRC Manager">' . $scheme . '</a:clrScheme>'
            . '<a:fontScheme name="GRC Manager"><a:majorFont>' . $font . '</a:majorFont>'
            . '<a:minorFont>' . $font . '</a:minorFont></a:fontScheme>'
            . '<a:fmtScheme name="GRC Manager">'
            . '<a:fillStyleLst>' . str_repeat($fill, 3) . '</a:fillStyleLst>'
            . '<a:lnStyleLst>' . str_repeat($line, 3) . '</a:lnStyleLst>'
            . '<a:effectStyleLst>' . str_repeat($effect, 3) . '</a:effectStyleLst>'
            . '<a:bgFillStyleLst>' . str_repeat($fill, 3) . '</a:bgFillStyleLst>'
            . '</a:fmtScheme></a:themeElements><a:objectDefaults/><a:extraClrSchemeLst/></a:theme>';
    }
}
