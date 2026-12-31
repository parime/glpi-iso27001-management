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

namespace GlpiPlugin\Grcmanager\Pdf;

use Dompdf\Canvas;
use Dompdf\FontMetrics;

/**
 * Issue #2042 : longs tableaux d'un rapport PDF, écrits directement sur le canevas de Dompdf. La mise en page de
 * Dompdf prend environ six millisecondes par ligne de tableau (22 secondes pour 3 000 risques), quelle que soit
 * la taille des parties ; ici, moins d'une demi-milliseconde.
 *
 * Le contenu reste celui du gabarit : PdfRenderer confie à cette classe ce qui est entre les commentaires
 * « pdf-tables ». Seuls sont compris les titres (h2), les paragraphes et les tableaux « grcmanager-pdf-table » :
 * - colspan ; rowspan dans l'en-tête, répété en haut de chaque page ; largeur en pourcentage ;
 * - data-font et data-padding (vertical puis horizontal), en pixels ;
 * - fond d'une classe, lu dans les règles « background-color » du gabarit ;
 * - une cellule est faite de lignes (br), chacune dans un seul style (strong, grcmanager-pdf-muted).
 *
 * Mesures et couleurs : celles de _pdf_style.html.twig, en points (0,75 par pixel).
 *
 * @phpstan-type Line array{text: string, bold: bool, muted: bool}
 * @phpstan-type Cell array{column: int, colspan: int, rowspan: int, center: bool, percent: float,
 *     fill: list<float>|null, lines: list<Line>}
 * @phpstan-type Row list<Cell>
 */
final class LongTables
{
    private const PX = 0.75;
    private const LEFT = 30.0;
    private const TOP = 67.5;
    private const BOTTOM = 45.0;
    private const FONT = 7.5;
    private const TITLE_FONT = 9.75;
    private const TITLE_MARGIN = 15.0;
    private const BORDER = 0.75;
    /** Hauteur d'une ligne et décalage du texte dans la ligne, pour un point de police. */
    private const LINE = 1.536;
    private const OFFSET = 0.115;

    private const TEXT = [0.102, 0.102, 0.102];
    private const MUTED = [0.424, 0.459, 0.49];
    private const BLUE = [0.125, 0.42, 0.769];
    private const GRID = [0.871, 0.886, 0.902];
    private const HEAD = [0.945, 0.961, 0.976];

    /** Séparateurs de mots de Dompdf : espaces sécables et tirets. */
    private const WORD_BREAK = '/([^\S\x{A0}\x{202F}\x{2007}]+|(?<=-)(?!-))/u';

    private readonly string $regular;
    private readonly string $bold;
    private readonly float $width;
    private readonly float $limit;

    /** @var array<string, list<float>> fond par classe */
    private readonly array $fills;

    /** @var array{title: string, meta: list<string>, footer: string} */
    private readonly array $frame;

    /** @var array<string, float> largeur d'un mot, pour une police d'un point */
    private array $measures = [];

    /** Marge laissée par l'élément précédent ; null en haut de page ou à la reprise du document. */
    private ?float $margin = null;

    /**
     * @param string $html document entier, pour son en-tête, son pied de page et ses couleurs
     * @param float $y où commencer sur la page en cours du canevas
     */
    public function __construct(
        private readonly Canvas $canvas,
        FontMetrics $metrics,
        string $html,
        private float $y
    ) {
        $this->regular = (string) $metrics->getFont('DejaVu Sans', 'normal');
        $this->bold = (string) $metrics->getFont('DejaVu Sans', 'bold');
        $this->width = $canvas->get_width() - 2 * self::LEFT;
        $this->limit = $canvas->get_height() - self::BOTTOM;
        $this->fills = self::fills($html);
        $this->frame = self::frame($html);
    }

    public function draw(string $html): void
    {
        $this->drawChildren(self::body($html));
    }

    private function drawChildren(\DOMNode $parent): void
    {
        foreach ($parent->childNodes as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            match ($node->tagName) {
                'h2'    => $this->heading($node),
                'p'     => $this->paragraph($node),
                'table' => $this->table($node),
                default => $this->drawChildren($node),
            };
        }
    }

    private function heading(\DOMElement $node): void
    {
        $lines = $this->wrap(self::lines($node, true), $this->width, self::TITLE_FONT);
        $height = count($lines) * self::LINE * self::TITLE_FONT + 3 * self::PX + self::BORDER;
        // Jamais un titre seul en bas de page : il garde de quoi montrer le début de ce qui le suit.
        if (self::hasClass($node, 'grcmanager-pdf-section') || $this->y + $height + 60 > $this->limit) {
            $this->newPage();
        }
        $this->space(self::TITLE_MARGIN);
        foreach ($lines as $line) {
            $this->text(self::LEFT, $this->y, $line, self::TITLE_FONT, self::BLUE);
            $this->y += self::LINE * self::TITLE_FONT;
        }
        $this->y += 3 * self::PX + self::BORDER / 2;
        $this->line(self::LEFT, $this->y, self::LEFT + $this->width, $this->y, self::GRID, self::BORDER);
        $this->y += self::BORDER / 2;
        $this->margin = 0.83 * self::TITLE_FONT;
    }

    private function paragraph(\DOMElement $node): void
    {
        $this->space(self::FONT);
        foreach ($this->wrap(self::lines($node), $this->width, self::FONT) as $line) {
            if ($this->y + self::LINE * self::FONT > $this->limit) {
                $this->newPage();
            }
            $this->text(self::LEFT, $this->y, $line, self::FONT);
            $this->y += self::LINE * self::FONT;
        }
        $this->margin = self::FONT;
    }

    // ------------------------------------------------------------------ Tableaux.

    private function table(\DOMElement $node): void
    {
        $font = (float) ($node->getAttribute('data-font') ?: self::FONT / self::PX) * self::PX;
        [$padY, $padX] = array_map(
            static fn (string $value): float => (float) $value * self::PX,
            explode(' ', $node->getAttribute('data-padding') ?: '3 5')
        );
        $header = $this->rows($node, true);
        $rows = $this->rows($node, false);
        $edges = $this->edges(array_merge($header, $rows), $font, 2 * $padX + self::BORDER);
        $wrap = fn (array $row): array => array_map(fn (array $cell): array => ['lines' => $this->wrap(
            $cell['lines'],
            $edges[$cell['column'] + $cell['colspan']] - $edges[$cell['column']] - 2 * $padX - self::BORDER,
            $font
        )] + $cell, $row);
        $style = ['font' => $font, 'padX' => $padX, 'padY' => $padY, 'edges' => $edges];
        $header = array_map($wrap, $header);
        $headerHeight = array_sum($this->headerHeights($header, $style));
        $perPage = $this->fitting($this->limit - self::TOP - $headerHeight, $style);

        $this->space(0.0);
        $fresh = $this->y <= self::TOP;
        if (!$fresh && $this->y + $headerHeight + $this->height(1, $style) > $this->limit) {
            $this->newPage();
            $fresh = true;
        }
        $this->y += self::BORDER / 2;
        $this->header($header, $style);
        foreach ($rows as $row) {
            $row = $wrap($row);
            while (true) {
                $count = max(1, ...array_map(static fn (array $cell): int => count($cell['lines']), $row));
                $fit = $this->fitting($this->limit - $this->y, $style);
                if ($fit >= $count || ($fresh && $fit < 1)) {
                    $this->row($row, $count, $style);
                    $fresh = false;
                    break;
                }
                // Ligne plus haute qu'une page : elle continue sur la suivante.
                if ($count > $perPage && $fit >= 1) {
                    $this->row(self::slice($row, 0, $fit), $fit, $style);
                    $row = self::slice($row, $fit, null);
                }
                $this->closeTable($edges);
                $this->newPage();
                $this->y += self::BORDER / 2;
                $this->header($header, $style);
                $fresh = true;
            }
        }
        $this->closeTable($edges);
        $this->y += self::BORDER / 2;
        $this->margin = 12 * self::PX;
    }

    /**
     * @param array{font: float, padX: float, padY: float, edges: list<float>} $style
     */
    private function height(int $lines, array $style): float
    {
        return $lines * self::LINE * $style['font'] + 2 * $style['padY'] + self::BORDER;
    }

    /**
     * Nombre de lignes de texte d'une rangée qui tient dans $height.
     *
     * @param array{font: float, padX: float, padY: float, edges: list<float>} $style
     */
    private function fitting(float $height, array $style): int
    {
        return (int) floor(($height - 2 * $style['padY'] - self::BORDER) / (self::LINE * $style['font']));
    }

    /**
     * @param list<Row> $header
     * @param array{font: float, padX: float, padY: float, edges: list<float>} $style
     * @return list<float>
     */
    private function headerHeights(array $header, array $style): array
    {
        $heights = [];
        foreach ($header as $row) {
            $lines = 1;
            foreach ($row as $cell) {
                $lines = $cell['rowspan'] === 1 ? max($lines, count($cell['lines'])) : $lines;
            }
            $heights[] = $this->height($lines, $style);
        }
        foreach ($header as $index => $row) {
            foreach ($row as $cell) {
                $last = min($index + $cell['rowspan'], count($heights)) - 1;
                $missing = $this->height(count($cell['lines']), $style)
                    - array_sum(array_slice($heights, $index, $last - $index + 1));
                $heights[$last] += max(0.0, $missing);
            }
        }

        return $heights;
    }

    /**
     * @param list<Row> $header
     * @param array{font: float, padX: float, padY: float, edges: list<float>} $style
     */
    private function header(array $header, array $style): void
    {
        $heights = $this->headerHeights($header, $style);
        foreach ($header as $index => $row) {
            foreach ($row as $cell) {
                $this->cell($cell, array_sum(array_slice($heights, $index, $cell['rowspan'])), $style);
            }
            $this->y += $heights[$index];
        }
    }

    /**
     * @param Row $row
     * @param array{font: float, padX: float, padY: float, edges: list<float>} $style
     */
    private function row(array $row, int $lines, array $style): void
    {
        $height = $this->height($lines, $style);
        foreach ($row as $cell) {
            $this->cell($cell, $height, $style);
        }
        $this->y += $height;
    }

    /**
     * @param Cell $cell
     * @param array{font: float, padX: float, padY: float, edges: list<float>} $style
     */
    private function cell(array $cell, float $height, array $style): void
    {
        $left = $style['edges'][$cell['column']];
        $right = $style['edges'][$cell['column'] + $cell['colspan']];
        if ($cell['fill'] !== null) {
            $this->canvas->filled_rectangle($left, $this->y, $right - $left, $height, $cell['fill']);
        }
        $this->line($left, $this->y, $right, $this->y, self::GRID, self::BORDER);
        $this->line($left, $this->y, $left, $this->y + $height, self::GRID, self::BORDER);
        if ($cell['column'] + $cell['colspan'] === count($style['edges']) - 1) {
            $this->line($right, $this->y, $right, $this->y + $height, self::GRID, self::BORDER);
        }
        $y = $this->y + $style['padY'];
        foreach ($cell['lines'] as $line) {
            $x = $left + self::BORDER / 2 + $style['padX'];
            if ($cell['center']) {
                $x = ($left + $right - $this->measure($line['text'], $line['bold']) * $style['font']) / 2;
            }
            $this->text($x, $y, $line, $style['font']);
            $y += self::LINE * $style['font'];
        }
    }

    /**
     * @param list<float> $edges
     */
    private function closeTable(array $edges): void
    {
        $this->line($edges[0], $this->y, $edges[count($edges) - 1], $this->y, self::GRID, self::BORDER);
    }

    /**
     * @param Row $row
     * @return Row
     */
    private static function slice(array $row, int $from, ?int $length): array
    {
        return array_map(
            static fn (array $cell): array => ['lines' => array_slice($cell['lines'], $from, $length)] + $cell,
            $row
        );
    }

    /**
     * Bords des colonnes. Mêmes règles que Dompdf : pourcentages d'abord ; sinon chaque colonne a de quoi
     * écrire son plus long mot, et le reste va à celles dont le texte est le plus long.
     *
     * @param list<Row> $rows
     * @return list<float>
     */
    private function edges(array $rows, float $font, float $around): array
    {
        $count = 1;
        $min = $max = $percent = [];
        foreach ($rows as $row) {
            foreach ($row as $cell) {
                $count = max($count, $cell['column'] + $cell['colspan']);
                if ($cell['colspan'] > 1) {
                    continue;
                }
                $column = $cell['column'];
                $percent[$column] = max($percent[$column] ?? 0.0, $cell['percent']);
                foreach ($cell['lines'] as $line) {
                    $width = 0.0;
                    foreach (self::words($line['text']) as $word) {
                        $size = $this->measure($word, $line['bold']) * $font;
                        $width += $size;
                        $min[$column] = max($min[$column] ?? 0.0, $size + $around);
                    }
                    $max[$column] = max($max[$column] ?? 0.0, $width + $around);
                }
            }
        }
        $total = $this->width - self::BORDER;
        $columns = range(0, $count - 1);
        $min = array_map(static fn (int $column): float => $min[$column] ?? $around, $columns);
        $max = array_map(static fn (int $column): float => max($max[$column] ?? $around, $min[$column]), $columns);
        $percent = array_map(static fn (int $column): float => $percent[$column] ?? 0.0, $columns);
        $widths = $max;
        if (array_sum($percent) > 0) {
            $auto = count(array_filter($percent, static fn (float $value): bool => $value <= 0));
            $share = $auto > 0 ? max(0.0, 100 - array_sum($percent)) / $auto : 0.0;
            $widths = array_map(
                static fn (int $column): float => max(
                    $min[$column],
                    ($percent[$column] > 0 ? $percent[$column] : $share) * $total / 100
                ),
                $columns
            );
        }
        // Trop large, le tableau perd d'abord ce qui dépasse le plus long mot de chaque colonne ; si cela ne suffit
        // pas, les colonnes les plus larges sont réduites à parts égales et leurs mots coupés (wrap()).
        $spare = array_sum($widths) - array_sum($min);
        if (array_sum($min) > $total) {
            asort($min);
            $left = $total;
            foreach (array_keys($min) as $rank => $column) {
                $widths[$column] = min($min[$column], $left / ($count - $rank));
                $left -= $widths[$column];
            }
        } elseif (array_sum($widths) > $total && $spare > 0) {
            $ratio = ($total - array_sum($min)) / $spare;
            $widths = array_map(
                static fn (int $column): float => $min[$column] + $ratio * ($widths[$column] - $min[$column]),
                $columns
            );
        }
        // Le tableau prend toute la largeur.
        $scale = $total / array_sum($widths);
        $edges = [self::LEFT + self::BORDER / 2];
        foreach ($widths as $width) {
            $edges[] = $edges[count($edges) - 1] + $width * $scale;
        }

        return $edges;
    }

    // ------------------------------------------------------------------ Lecture du gabarit.

    /**
     * @return list<Row>
     */
    private function rows(\DOMElement $table, bool $header): array
    {
        $rows = [];
        /** @var array<int, array<int, true>> $taken cases prises par un rowspan */
        $taken = [];
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $parent = $tr->parentNode;
            if (($parent instanceof \DOMElement && $parent->tagName === 'thead') !== $header) {
                continue;
            }
            $index = count($rows);
            $column = 0;
            $row = [];
            foreach ($tr->childNodes as $node) {
                if (!$node instanceof \DOMElement || !in_array($node->tagName, ['td', 'th'], true)) {
                    continue;
                }
                while (isset($taken[$index][$column])) {
                    $column++;
                }
                $colspan = max(1, (int) $node->getAttribute('colspan'));
                $rowspan = $header ? max(1, (int) $node->getAttribute('rowspan')) : 1;
                for ($below = 1; $below < $rowspan; $below++) {
                    $taken[$index + $below] = ($taken[$index + $below] ?? [])
                        + array_fill($column, $colspan, true);
                }
                $isHead = $node->tagName === 'th';
                $row[] = [
                    'column'  => $column,
                    'colspan' => $colspan,
                    'rowspan' => $rowspan,
                    'center'  => self::hasClass($node, 'grcmanager-pdf-group'),
                    'percent' => preg_match('/width:\s*([\d.]+)%/', $node->getAttribute('style'), $match) === 1
                        ? (float) $match[1] : 0.0,
                    'fill'    => $this->fillOf($node) ?? ($isHead ? self::HEAD : null),
                    'lines'   => self::lines($node, $isHead),
                ];
                $column += $colspan;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return list<float>|null */
    private function fillOf(\DOMElement $node): ?array
    {
        foreach (explode(' ', $node->getAttribute('class')) as $class) {
            if (isset($this->fills[$class])) {
                return $this->fills[$class];
            }
        }

        return null;
    }

    private static function hasClass(\DOMElement $node, string $class): bool
    {
        return in_array($class, explode(' ', $node->getAttribute('class')), true);
    }

    /**
     * Lignes de texte d'un élément, séparées par br, espaces réduits comme dans une page.
     *
     * @return list<Line>
     */
    private static function lines(\DOMNode $node, bool $bold = false): array
    {
        $lines = [['text' => '', 'bold' => $bold, 'muted' => false]];
        self::collect($node, $bold, $node instanceof \DOMElement && self::isMuted($node), $lines);

        return array_map(
            static fn (array $line): array => [
                'text' => trim((string) preg_replace('/[^\S\x{A0}\x{202F}\x{2007}]+/u', ' ', $line['text'])),
            ] + $line,
            $lines
        );
    }

    private static function isMuted(\DOMElement $node): bool
    {
        return self::hasClass($node, 'grcmanager-pdf-muted');
    }

    /** @param list<Line> $lines */
    private static function collect(\DOMNode $node, bool $bold, bool $muted, array &$lines): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $last = count($lines) - 1;
                if (trim($lines[$last]['text']) === '') {
                    $lines[$last] = ['text' => '', 'bold' => $bold, 'muted' => $muted];
                }
                $lines[$last]['text'] .= $child->data;
            } elseif ($child instanceof \DOMElement && $child->tagName === 'br') {
                $lines[] = ['text' => '', 'bold' => $bold, 'muted' => $muted];
            } elseif ($child instanceof \DOMElement) {
                self::collect($child, $bold || $child->tagName === 'strong', $muted || self::isMuted($child), $lines);
            }
        }
    }

    private static function body(string $html): \DOMNode
    {
        $document = new \DOMDocument();
        $document->loadHTML(
            '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>',
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET | LIBXML_PARSEHUGE
        );

        return $document->getElementsByTagName('body')->item(0) ?? $document;
    }

    /**
     * @return array<string, list<float>>
     */
    private static function fills(string $html): array
    {
        $fills = [];
        preg_match_all('/([^{}]+)\{\s*background-color:\s*#([0-9a-f]{6});?\s*\}/i', $html, $rules, PREG_SET_ORDER);
        foreach ($rules as [, $selectors, $color]) {
            preg_match_all('/\.([\w-]+)/', $selectors, $classes);
            $rgb = array_map(static fn (string $part): float => hexdec($part) / 255, str_split($color, 2));
            $fills += array_fill_keys($classes[1], $rgb);
        }

        return $fills;
    }

    /**
     * Textes de l'en-tête et du pied de page du gabarit commun, répétés sur chaque page.
     *
     * @return array{title: string, meta: list<string>, footer: string}
     */
    private static function frame(string $html): array
    {
        $frame = ['title' => '', 'meta' => [], 'footer' => ''];
        $start = strpos($html, '<div class="grcmanager-pdf-header">');
        $end = strpos($html, PdfRenderer::HEAD_END);
        if ($start === false || $end === false) {
            return $frame;
        }
        $body = self::body(substr($html, $start, $end - $start));
        foreach ($body instanceof \DOMElement ? $body->getElementsByTagName('*') : [] as $node) {
            $text = self::lines($node)[0]['text'];
            if ($node->tagName === 'h1') {
                $frame['title'] = $text;
            } elseif (self::hasClass($node, 'grcmanager-pdf-meta')) {
                $frame['meta'][] = $text;
            } elseif ($node->tagName === 'span' && $frame['footer'] === '') {
                $frame['footer'] = $text;
            }
        }

        return $frame;
    }

    // ------------------------------------------------------------------ Écriture.

    private function newPage(): void
    {
        $this->canvas->new_page();
        $right = self::LEFT + $this->width;
        $y = 15.15;
        $title = ['text' => $this->frame['title'], 'bold' => true, 'muted' => false];
        foreach ($this->wrap([$title], $this->width, 10.5) as $line) {
            $this->text(self::LEFT, $y - self::OFFSET * 10.5, $line, 10.5, self::BLUE);
            $y += 1.15 * 1.28 * 10.5;
        }
        $y += 1.0;
        foreach ($this->frame['meta'] as $meta) {
            $this->text(self::LEFT, $y, ['text' => $meta, 'bold' => false, 'muted' => true], 6.75);
            $y += self::LINE * 6.75;
        }
        $this->line(self::LEFT, 60.75, $right, 60.75, self::BLUE, 1.5);
        $bottom = $this->canvas->get_height() - 40.87;
        $this->line(self::LEFT, $bottom, $right, $bottom, self::GRID, self::BORDER);
        $footer = ['text' => $this->frame['footer'], 'bold' => false, 'muted' => true];
        $this->text(self::LEFT, $bottom + 3.1, $footer, 6);
        $number = ['text' => (string) $this->canvas->get_page_count()] + $footer;
        $this->text($right - $this->measure($number['text'], false) * 6, $bottom + 3.1, $number, 6);
        $this->y = self::TOP;
        $this->margin = null;
    }

    /** Marge avant un élément, confondue avec celle du précédent. */
    private function space(float $before): void
    {
        if ($this->margin !== null) {
            $this->y += max($this->margin, $before);
        } elseif ($this->y <= self::TOP) {
            $this->y += $before;
        }
        $this->margin = 0.0;
    }

    /**
     * @param Line $line
     * @param list<float>|null $color
     */
    private function text(float $x, float $y, array $line, float $size, ?array $color = null): void
    {
        if ($line['text'] !== '') {
            $this->canvas->text(
                $x,
                $y + self::OFFSET * $size,
                $line['text'],
                $line['bold'] ? $this->bold : $this->regular,
                $size,
                $color ?? ($line['muted'] ? self::MUTED : self::TEXT)
            );
        }
    }

    /** @param list<float> $color */
    private function line(float $x1, float $y1, float $x2, float $y2, array $color, float $width): void
    {
        $this->canvas->line($x1, $y1, $x2, $y2, $color, $width);
    }

    /** @return list<string> mots et espaces */
    private static function words(string $text): array
    {
        return array_values(array_filter(
            preg_split(self::WORD_BREAK, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [],
            static fn (string $word): bool => $word !== ''
        ));
    }

    private function measure(string $text, bool $bold): float
    {
        $key = ($bold ? 'b' : 'r') . $text;
        if (!isset($this->measures[$key])) {
            $font = $bold ? $this->bold : $this->regular;
            // Mesuré à 100 points : Dompdf arrondit.
            $this->measures[$key] = $text === '' ? 0.0 : $this->canvas->get_text_width($text, $font, 100) / 100;
        }

        return $this->measures[$key];
    }

    /**
     * Coupe les lignes à la largeur donnée, entre les mots ; un mot plus large que la colonne est coupé.
     *
     * @param list<Line> $lines
     * @return list<Line>
     */
    private function wrap(array $lines, float $width, float $font): array
    {
        $available = $width / $font + 0.001;
        $result = [];
        foreach ($lines as $line) {
            $current = '';
            $used = 0.0;
            foreach (self::words($line['text']) as $word) {
                $size = $this->measure($word, $line['bold']);
                if ($used + $size > $available && $word !== ' ') {
                    if ($current !== '') {
                        $result[] = ['text' => rtrim($current)] + $line;
                    }
                    [$current, $used] = ['', 0.0];
                    if ($size > $available) {
                        foreach (mb_str_split($word) as $letter) {
                            $letterSize = $this->measure($letter, $line['bold']);
                            if ($current !== '' && $used + $letterSize > $available) {
                                $result[] = ['text' => $current] + $line;
                                [$current, $used] = ['', 0.0];
                            }
                            $current .= $letter;
                            $used += $letterSize;
                        }
                        continue;
                    }
                }
                $current .= $word;
                $used += $size;
            }
            $result[] = ['text' => rtrim($current)] + $line;
        }

        return $result;
    }
}
