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
 * Issue #1451 : mise en page commune des présentations (revue de direction, rapport au comité des
 * risques) : page de titre, diapositive de rubrique avec titre et pied de page, cartes
 * d'indicateurs, tableaux découpés sur plusieurs diapositives, listes à puces et carte des risques
 * en tableau coloré. Ne connaît pas GLPI : tous les textes arrivent déjà traduits.
 */
final class DeckLayout
{
    /** Teintes des cartes et des cases : fond, texte. */
    public const TONES = [
        'neutral' => ['EEF2F7', '1F2A44'],
        'success' => ['D4F4E2', '1E6B34'],
        'warning' => ['FDF0CF', '7A4E00'],
        'danger'  => ['FBD9D3', '9B1C1C'],
    ];

    /** Couleur des cases de la carte des risques, par niveau (mêmes teintes que le PDF, plus soutenues). */
    public const LEVEL_FILLS = [
        'low'      => 'C8EED6',
        'medium'   => 'FCE8B2',
        'high'     => 'F9CBA7',
        'critical' => 'F4A6A0',
    ];

    public const DARK = '1F2A44';
    public const ACCENT = '206BC4';
    public const MUTED = '5B6472';

    /** Lignes de tableau par diapositive (en-tête non compris). */
    public const ROWS_PER_SLIDE = 9;

    public function __construct(
        private readonly PptxWriter $writer,
        private readonly string $footer,
        private readonly string $continued = '(%d/%d)'
    ) {
    }

    public function writer(): PptxWriter
    {
        return $this->writer;
    }

    /**
     * Page de titre : bandeau sombre, titre, sous-titre et lignes d'information.
     *
     * @param list<string> $lines
     */
    public function titleSlide(string $title, string $subtitle, array $lines): void
    {
        $slide = $this->writer->newSlide(self::DARK);
        $slide->rect(PptxWriter::inch(0.6), PptxWriter::inch(2.0), PptxWriter::inch(1.2), PptxWriter::inch(0.08), self::ACCENT);
        $slide->text(PptxWriter::inch(0.6), PptxWriter::inch(2.2), PptxWriter::inch(12.1), PptxWriter::inch(1.4), [
            ['text' => $title, 'size' => 40, 'bold' => true, 'color' => 'FFFFFF'],
        ], ['anchor' => 'b']);
        $slide->text(PptxWriter::inch(0.6), PptxWriter::inch(3.7), PptxWriter::inch(12.1), PptxWriter::inch(0.7), [
            ['text' => $subtitle, 'size' => 24, 'color' => 'D6E4F5'],
        ]);
        $paragraphs = [];
        foreach ($lines as $line) {
            $paragraphs[] = ['text' => $line, 'size' => 16, 'color' => 'B8C4D6'];
        }
        $slide->text(PptxWriter::inch(0.6), PptxWriter::inch(4.6), PptxWriter::inch(12.1), PptxWriter::inch(2.3), $paragraphs);
    }

    /**
     * Diapositive de rubrique : titre, filet, pied de page. Le contenu se place entre 1,45 et
     * 6,85 pouces de haut.
     */
    public function contentSlide(string $title, string $subtitle = ''): PptxSlide
    {
        $slide = $this->writer->newSlide();
        $slide->text(PptxWriter::inch(0.5), PptxWriter::inch(0.3), PptxWriter::inch(12.33), PptxWriter::inch(0.75), [
            ['text' => $title, 'size' => 28, 'bold' => true, 'color' => self::DARK],
        ], ['anchor' => 'b']);
        $slide->rect(PptxWriter::inch(0.5), PptxWriter::inch(1.08), PptxWriter::inch(12.33), PptxWriter::inch(0.04), self::ACCENT);
        if ($subtitle !== '') {
            $slide->text(PptxWriter::inch(0.5), PptxWriter::inch(1.13), PptxWriter::inch(12.33), PptxWriter::inch(0.35), [
                ['text' => $subtitle, 'size' => 12, 'color' => self::MUTED],
            ]);
        }
        $slide->text(PptxWriter::inch(0.5), PptxWriter::inch(7.0), PptxWriter::inch(10.5), PptxWriter::inch(0.35), [
            ['text' => $this->footer, 'size' => 10, 'color' => self::MUTED],
        ]);
        $slide->text(PptxWriter::inch(11.0), PptxWriter::inch(7.0), PptxWriter::inch(1.83), PptxWriter::inch(0.35), [
            ['text' => (string) $this->writer->count(), 'size' => 10, 'color' => self::MUTED, 'align' => 'r'],
        ]);

        return $slide;
    }

    /**
     * Cartes d'indicateurs, quatre par ligne : grand chiffre, libellé, teinte (TONES).
     *
     * @param list<array{label: string, value: string, tone?: string, hint?: string}> $tiles
     */
    public function tiles(PptxSlide $slide, array $tiles, float $top = 1.6, float $height = 1.55): void
    {
        $perRow = 4;
        $gap = 0.25;
        $width = (12.33 - ($perRow - 1) * $gap) / $perRow;
        foreach (array_values($tiles) as $i => $tile) {
            [$fill, $color] = self::TONES[$tile['tone'] ?? 'neutral'] ?? self::TONES['neutral'];
            $x = 0.5 + ($i % $perRow) * ($width + $gap);
            $y = $top + intdiv($i, $perRow) * ($height + $gap);
            $paragraphs = [
                ['text' => $tile['value'], 'size' => 36, 'bold' => true, 'color' => $color, 'align' => 'ctr'],
                ['text' => $tile['label'], 'size' => 14, 'color' => self::DARK, 'align' => 'ctr'],
            ];
            if (($tile['hint'] ?? '') !== '') {
                $paragraphs[] = ['text' => $tile['hint'], 'size' => 11, 'color' => self::MUTED, 'align' => 'ctr'];
            }
            $slide->text(
                PptxWriter::inch($x),
                PptxWriter::inch($y),
                PptxWriter::inch($width),
                PptxWriter::inch($height),
                $paragraphs,
                ['fill' => $fill, 'anchor' => 'ctr', 'round' => true]
            );
        }
    }

    /**
     * Tableau sur une ou plusieurs diapositives (ROWS_PER_SLIDE lignes chacune), avec un message
     * quand il est vide.
     *
     * @param list<array<string, mixed>|string>       $header
     * @param list<list<array<string, mixed>|string>> $rows
     * @param list<float>                             $widths largeur relative de chaque colonne
     * @param list<string>                            $notes  lignes affichées sous le tableau (première diapositive)
     */
    public function tableSlides(
        string $title,
        string $subtitle,
        array $header,
        array $rows,
        array $widths,
        string $empty,
        array $notes = []
    ): void {
        $total = array_sum($widths) ?: 1;
        $columns = array_map(static fn (float $w): int => PptxWriter::inch(12.33 * $w / $total), $widths);
        $pages = $rows === [] ? [[]] : array_chunk($rows, self::ROWS_PER_SLIDE);
        $count = count($pages);
        foreach ($pages as $index => $page) {
            $slide = $this->contentSlide(
                $count > 1 ? $title . ' ' . sprintf($this->continued, $index + 1, $count) : $title,
                $subtitle
            );
            $top = 1.6;
            if ($index === 0 && $notes !== []) {
                $this->bullets($slide, $notes, $top, 0.3 * count($notes) + 0.2, 14);
                $top += 0.3 * count($notes) + 0.3;
            }
            if ($page === []) {
                $slide->text(PptxWriter::inch(0.5), PptxWriter::inch($top), PptxWriter::inch(12.33), PptxWriter::inch(0.8), [
                    ['text' => $empty, 'size' => 18, 'color' => self::MUTED],
                ], ['fill' => self::TONES['neutral'][0], 'anchor' => 'ctr', 'round' => true]);
                continue;
            }
            $slide->table(PptxWriter::inch(0.5), PptxWriter::inch($top), $columns, array_merge([$header], $page), PptxWriter::inch(0.48), 13);
        }
    }

    /**
     * Liste à puces.
     *
     * @param list<string|array<string, mixed>> $items
     */
    public function bullets(PptxSlide $slide, array $items, float $top = 1.6, float $height = 5.2, int $size = 20): void
    {
        $paragraphs = [];
        foreach ($items as $item) {
            $paragraphs[] = (is_array($item) ? $item : ['text' => $item]) + ['size' => $size, 'bullet' => true, 'color' => self::DARK];
        }
        $slide->text(PptxWriter::inch(0.5), PptxWriter::inch($top), PptxWriter::inch(12.33), PptxWriter::inch($height), $paragraphs);
    }

    /**
     * Carte des risques (probabilité en lignes, impact en colonnes), cases colorées par niveau.
     *
     * @param array<string, string>                                   $probabilities clé => libellé
     * @param array<string, string>                                   $impacts       clé => libellé
     * @param array<string, array<string, array{level: string, count: int}>> $grid   RiskHeatmapGrid::build()
     */
    public function heatmap(
        PptxSlide $slide,
        string $corner,
        array $probabilities,
        array $impacts,
        array $grid,
        float $left = 0.5,
        float $top = 1.6,
        float $width = 7.9
    ): void {
        $columns = count($impacts) + 1;
        $first = $width * 0.24;
        $other = ($width - $first) / max(1, $columns - 1);
        $widths = [PptxWriter::inch($first)];
        $header = [['text' => $corner, 'size' => 11]];
        foreach ($impacts as $label) {
            $widths[] = PptxWriter::inch($other);
            $header[] = ['text' => $label, 'align' => 'ctr', 'size' => 11];
        }
        $rows = [$header];
        // Probabilité la plus forte en haut, comme une carte des risques usuelle.
        foreach (array_reverse($probabilities, true) as $probability => $label) {
            $row = [['text' => $label, 'bold' => true, 'fill' => 'EEF2F7', 'size' => 11]];
            foreach (array_keys($impacts) as $impact) {
                $cell = $grid[$probability][$impact] ?? ['level' => 'low', 'count' => 0];
                $row[] = [
                    'text'  => (string) $cell['count'],
                    'align' => 'ctr',
                    'bold'  => $cell['count'] > 0,
                    'size'  => 18,
                    'color' => $cell['count'] > 0 ? self::DARK : '8A94A6',
                    'fill'  => self::LEVEL_FILLS[$cell['level']] ?? self::LEVEL_FILLS['low'],
                ];
            }
            $rows[] = $row;
        }
        $rowHeight = min(0.85, 5.0 / max(1, count($rows)));
        $slide->table(PptxWriter::inch($left), PptxWriter::inch($top), $widths, $rows, PptxWriter::inch($rowHeight), 12);
    }

    /**
     * Teinte d'un chiffre où « plus » est mauvais : danger au-dessus de zéro, succès à zéro.
     */
    public static function badWhenPositive(int $value, string $positive = 'danger'): string
    {
        return $value > 0 ? $positive : 'success';
    }
}
