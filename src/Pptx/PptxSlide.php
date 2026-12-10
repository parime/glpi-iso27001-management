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

/**
 * Issue #1451 : une diapositive PowerPoint (PresentationML), réduite à ce dont les rapports ont
 * besoin : zones de texte, rectangles colorés et tableaux. Les positions et tailles sont en EMU
 * (914 400 par pouce, PptxWriter::inch()). Les couleurs sont des codes RRGGBB.
 *
 * Paragraphe : ['text' => string, 'size' => points, 'bold' => bool, 'color' => RRGGBB,
 * 'align' => l|ctr|r, 'bullet' => bool]. Cellule de tableau : même chose plus 'fill' (RRGGBB).
 */
final class PptxSlide
{
    /** @var list<string> */
    private array $shapes = [];

    private int $nextId = 2;

    public function __construct(private readonly string $lang = 'en-US', private readonly ?string $background = null)
    {
    }

    /**
     * Zone de texte (fond transparent, ou coloré avec $fill).
     *
     * @param list<array<string, mixed>|string> $paragraphs
     * @param array{fill?: string|null, anchor?: string, round?: bool, border?: string|null} $options
     */
    public function text(int $x, int $y, int $width, int $height, array $paragraphs, array $options = []): self
    {
        $id = $this->nextId++;
        $fill = isset($options['fill']) && $options['fill'] !== null
            ? '<a:solidFill><a:srgbClr val="' . self::color($options['fill']) . '"/></a:solidFill>'
            : '<a:noFill/>';
        $line = isset($options['border']) && $options['border'] !== null
            ? '<a:ln w="12700"><a:solidFill><a:srgbClr val="' . self::color($options['border'])
                . '"/></a:solidFill></a:ln>'
            : '<a:ln><a:noFill/></a:ln>';
        $geometry = ($options['round'] ?? false) ? 'roundRect' : 'rect';
        $anchor = in_array($options['anchor'] ?? 't', ['t', 'ctr', 'b'], true) ? ($options['anchor'] ?? 't') : 't';

        $this->shapes[] = '<p:sp><p:nvSpPr><p:cNvPr id="' . $id . '" name="Text ' . $id . '"/>'
            . '<p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr>'
            . '<p:spPr>' . self::xfrm($x, $y, $width, $height)
            . '<a:prstGeom prst="' . $geometry . '"><a:avLst/></a:prstGeom>' . $fill . $line . '</p:spPr>'
            . '<p:txBody><a:bodyPr wrap="square" lIns="91440" tIns="45720" rIns="91440" bIns="45720" anchor="'
            . $anchor . '"><a:normAutofit/></a:bodyPr><a:lstStyle/>'
            . $this->paragraphs($paragraphs) . '</p:txBody></p:sp>';

        return $this;
    }

    /**
     * Rectangle plein, sans texte (bandeau, filet).
     */
    public function rect(int $x, int $y, int $width, int $height, string $fill): self
    {
        $id = $this->nextId++;
        $this->shapes[] = '<p:sp><p:nvSpPr><p:cNvPr id="' . $id . '" name="Shape ' . $id . '"/>'
            . '<p:cNvSpPr/><p:nvPr/></p:nvSpPr>'
            . '<p:spPr>' . self::xfrm($x, $y, $width, $height)
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
            . '<a:solidFill><a:srgbClr val="' . self::color($fill) . '"/></a:solidFill><a:ln><a:noFill/></a:ln>'
            . '</p:spPr></p:sp>';

        return $this;
    }

    /**
     * Tableau : la première ligne est l'en-tête (fond sombre, texte blanc, sauf couleurs données).
     *
     * @param list<int>                                 $columns largeur de chaque colonne (EMU)
     * @param list<list<array<string, mixed>|string>>  $rows    lignes de cellules
     */
    public function table(int $x, int $y, array $columns, array $rows, int $rowHeight, int $fontSize = 12): self
    {
        $id = $this->nextId++;
        $width = array_sum($columns);
        $grid = '';
        foreach ($columns as $column) {
            $grid .= '<a:gridCol w="' . max(1, $column) . '"/>';
        }
        $body = '';
        foreach (array_values($rows) as $index => $row) {
            $header = $index === 0;
            $body .= '<a:tr h="' . $rowHeight . '">';
            $cells = array_values($row);
            for ($c = 0, $n = count($columns); $c < $n; $c++) {
                $cell = self::cell($cells[$c] ?? '');
                $cell += [
                    'size'  => $fontSize,
                    'bold'  => $header,
                    'color' => $header ? 'FFFFFF' : '1F2A44',
                    'fill'  => $header ? '1F2A44' : ($index % 2 === 0 ? 'F5F7FA' : 'FFFFFF'),
                ];
                $body .= '<a:tc><a:txBody><a:bodyPr/><a:lstStyle/>' . $this->paragraph($cell) . '</a:txBody>'
                    . '<a:tcPr marL="68580" marR="68580" marT="34290" marB="34290" anchor="ctr">'
                    . self::border('lnL') . self::border('lnR') . self::border('lnT') . self::border('lnB')
                    . '<a:solidFill><a:srgbClr val="' . self::color((string) $cell['fill']) . '"/></a:solidFill>'
                    . '</a:tcPr></a:tc>';
            }
            $body .= '</a:tr>';
        }

        $this->shapes[] = '<p:graphicFrame><p:nvGraphicFramePr><p:cNvPr id="' . $id . '" name="Table ' . $id . '"/>'
            . '<p:cNvGraphicFramePr><a:graphicFrameLocks noGrp="1"/></p:cNvGraphicFramePr>'
            . '<p:nvPr/></p:nvGraphicFramePr>'
            . '<p:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $width . '" cy="'
            . ($rowHeight * max(1, count($rows))) . '"/></p:xfrm>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/table">'
            . '<a:tbl><a:tblPr firstRow="1" bandRow="1"/><a:tblGrid>' . $grid . '</a:tblGrid>' . $body . '</a:tbl>'
            . '</a:graphicData></a:graphic></p:graphicFrame>';

        return $this;
    }

    /** Document XML de la diapositive. */
    public function toXml(): string
    {
        $background = $this->background === null ? '' : '<p:bg><p:bgPr><a:solidFill><a:srgbClr val="'
            . self::color($this->background) . '"/></a:solidFill><a:effectLst/></p:bgPr></p:bg>';

        return PptxWriter::XML_HEADER
            . '<p:sld ' . PptxWriter::NAMESPACES . '><p:cSld>' . $background . '<p:spTree>'
            . '<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            . '<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/>'
            . '<a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            . implode('', $this->shapes)
            . '</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
    }

    /**
     * @param list<array<string, mixed>|string> $paragraphs
     */
    private function paragraphs(array $paragraphs): string
    {
        if ($paragraphs === []) {
            return '<a:p><a:endParaRPr lang="' . $this->lang . '" dirty="0"/></a:p>';
        }
        $xml = '';
        foreach ($paragraphs as $paragraph) {
            $xml .= $this->paragraph(self::cell($paragraph));
        }

        return $xml;
    }

    /**
     * @param array<string, mixed> $p
     */
    private function paragraph(array $p): string
    {
        $align = in_array($p['align'] ?? 'l', ['l', 'ctr', 'r'], true) ? (string) ($p['align'] ?? 'l') : 'l';
        $pPr = '<a:pPr algn="' . $align . '"';
        if (!empty($p['bullet'])) {
            $pPr .= ' marL="285750" indent="-285750"><a:buFont typeface="Arial"/><a:buChar char="&#8226;"/></a:pPr>';
        } else {
            $pPr .= '><a:buNone/></a:pPr>';
        }
        $size = (int) round(100 * (float) ($p['size'] ?? 18));
        $rPr = ' lang="' . $this->lang . '" sz="' . max(100, min(400000, $size)) . '"'
            . (!empty($p['bold']) ? ' b="1"' : ' b="0"') . ' dirty="0"';
        $color = '<a:solidFill><a:srgbClr val="' . self::color((string) ($p['color'] ?? '1F2A44'))
            . '"/></a:solidFill>';
        $text = PptxWriter::escape((string) ($p['text'] ?? ''));
        if ($text === '') {
            return '<a:p>' . $pPr . '<a:endParaRPr' . $rPr . '/></a:p>';
        }

        return '<a:p>' . $pPr . '<a:r><a:rPr' . $rPr . '>' . $color . '</a:rPr><a:t>' . $text . '</a:t></a:r></a:p>';
    }

    /**
     * @param array<string, mixed>|string $cell
     * @return array<string, mixed>
     */
    private static function cell(array|string $cell): array
    {
        return is_array($cell) ? $cell : ['text' => $cell];
    }

    private static function border(string $side): string
    {
        return '<a:' . $side . ' w="6350"><a:solidFill><a:srgbClr val="D0D5DD"/></a:solidFill></a:' . $side . '>';
    }

    private static function xfrm(int $x, int $y, int $width, int $height): string
    {
        return '<a:xfrm><a:off x="' . max(0, $x) . '" y="' . max(0, $y) . '"/><a:ext cx="' . max(1, $width)
            . '" cy="' . max(1, $height) . '"/></a:xfrm>';
    }

    /** Code couleur RRGGBB sûr (noir sinon). */
    public static function color(string $color): string
    {
        $color = strtoupper(ltrim($color, '#'));

        return preg_match('/^[0-9A-F]{6}$/', $color) === 1 ? $color : '000000';
    }
}
