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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Pdf;

use Dompdf\Canvas;
use Dompdf\FontMetrics;
use GlpiPlugin\Grcmanager\Pdf\LongTables;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Issue #2042 : longs tableaux des PDF. Le canevas est remplacé par un relevé de ce qui est écrit ; chaque
 * caractère y a une largeur d'un demi-corps de police.
 */
final class LongTablesTest extends TestCase
{
    private const WIDTH = 595.0;
    private const HEIGHT = 842.0;

    /** @var list<array{page: int, x: float, y: float, text: string, font: string, size: float, color: list<float>}> */
    private array $texts = [];

    /** @var list<array{page: int, x: float, y: float, width: float, height: float, color: list<float>}> */
    private array $fills = [];

    private int $page = 1;

    private function draw(string $html, string $style = '', float $y = 67.5): void
    {
        $this->texts = $this->fills = [];
        $this->page = 1;
        $canvas = $this->createStub(Canvas::class);
        $canvas->method('get_width')->willReturn(self::WIDTH);
        $canvas->method('get_height')->willReturn(self::HEIGHT);
        $canvas->method('get_text_width')->willReturnCallback(
            static fn (string $text, string $font, float $size): float => mb_strlen($text) * $size / 2
        );
        $canvas->method('get_page_count')->willReturnCallback(fn (): int => $this->page);
        $canvas->method('new_page')->willReturnCallback(function (): void {
            $this->page++;
        });
        $canvas->method('text')->willReturnCallback(
            function (float $x, float $y, string $text, string $font, float $size, array $color): void {
                $this->texts[] = ['page' => $this->page] + compact('x', 'y', 'text', 'font', 'size', 'color');
            }
        );
        $canvas->method('filled_rectangle')->willReturnCallback(
            function (float $x, float $y, float $width, float $height, array $color): void {
                $this->fills[] = ['page' => $this->page] + compact('x', 'y', 'width', 'height', 'color');
            }
        );
        $metrics = $this->createStub(FontMetrics::class);
        $metrics->method('getFont')->willReturnCallback(static fn (string $family, string $type): string => $type);
        $head = PdfRenderer::HEAD_START
            . '<div class="grcmanager-pdf-header"><h1>Titre é</h1><div class="grcmanager-pdf-meta">Date</div></div>'
            . '<div class="grcmanager-pdf-footer"><span>Pied</span><span class="page-number"></span></div>'
            . PdfRenderer::HEAD_END;
        (new LongTables($canvas, $metrics, $head . $style, $y))->draw($html);
    }

    /** @return list<int> pages où ce texte est écrit */
    private function pagesOf(string $text): array
    {
        return array_column(array_filter($this->texts, static fn (array $t): bool => $t['text'] === $text), 'page');
    }

    /** @return array{page: int, x: float, y: float, text: string, font: string, size: float, color: list<float>} */
    private function first(string $text): array
    {
        foreach ($this->texts as $entry) {
            if ($entry['text'] === $text) {
                return $entry;
            }
        }
        $this->fail("Texte absent : $text");
    }

    public function testEveryRowIsWrittenOnceAndTheHeaderIsRepeatedOnEachPage(): void
    {
        $rows = '';
        for ($i = 0; $i < 200; $i++) {
            $rows .= "<tr><td>Ligne$i</td><td>Fait</td></tr>";
        }
        $this->draw('<h2>Liste</h2><table><thead><tr><th>Nom</th><th>État</th></tr></thead><tbody>' . $rows
            . '</tbody></table>');

        $this->assertGreaterThan(3, $this->page);
        for ($i = 0; $i < 200; $i++) {
            $this->assertCount(1, $this->pagesOf("Ligne$i"));
        }
        $this->assertSame(range(1, $this->page), $this->pagesOf('Nom'));
        // En-tête, pied et numéro du gabarit commun sur les pages ajoutées (la première vient de Dompdf).
        $this->assertSame(range(2, $this->page), $this->pagesOf('Titre é'));
        $this->assertSame(range(2, $this->page), $this->pagesOf('Date'));
        $this->assertSame(range(2, $this->page), $this->pagesOf('Pied'));
        $this->assertSame([3], $this->pagesOf('3'));
        foreach ($this->texts as $entry) {
            $isFrame = in_array($entry['text'], ['Titre é', 'Date', 'Pied', (string) $entry['page']], true);
            if (!$isFrame) {
                $this->assertGreaterThanOrEqual(67.5, $entry['y']);
                $this->assertLessThan(self::HEIGHT - 45, $entry['y'] + $entry['size']);
            }
        }
    }

    public function testARowTallerThanAPageContinuesOnTheNextOne(): void
    {
        $words = array_map(static fn (int $i): string => "mot$i", range(1, 6000));
        $this->draw('<table><tbody><tr><td>Titre court</td><td>' . implode(' ', $words) . '</td></tr>'
            . '<tr><td>Suivante</td><td></td></tr></tbody></table>');

        $written = implode(' ', array_column(
            array_filter($this->texts, static fn (array $t): bool => str_starts_with($t['text'], 'mot')),
            'text'
        ));
        $this->assertSame(implode(' ', $words), $written, 'Aucun mot perdu ni répété.');
        $this->assertSame([$this->page], $this->pagesOf('Suivante'));
        $this->assertGreaterThan(2, $this->page);
    }

    public function testALongWordIsCutToItsColumn(): void
    {
        $word = str_repeat('é', 400);
        $this->draw("<table><tbody><tr><td>$word</td><td>ok</td></tr></tbody></table>");

        $pieces = array_filter($this->texts, static fn (array $t): bool => str_starts_with($t['text'], 'é'));
        $this->assertGreaterThan(1, count($pieces));
        $this->assertSame($word, implode('', array_column($pieces, 'text')));
        foreach ($this->texts as $entry) {
            $right = $entry['x'] + mb_strlen($entry['text']) * $entry['size'] / 2;
            $this->assertLessThanOrEqual(self::WIDTH - 30, $right);
        }
    }

    public function testTheHeaderKeepsItsGroupsAndTheCellsTheirStyle(): void
    {
        $style = '<style>.niveau-haut, .position-haute { background-color: #ff0000; }'
            . ' .autre { color: #00ff00; }</style>';
        $this->draw(
            '<table data-font="8" data-padding="2 3"><thead>'
            . '<tr><th rowspan="2">Nom</th><th colspan="2" class="grcmanager-pdf-group">Groupe</th></tr>'
            . '<tr><th>Un</th><th>Deux</th></tr></thead><tbody><tr>'
            . '<td>A &lt;b&gt; &amp; c<br>  <span class="grcmanager-pdf-muted">note</span></td>'
            . '<td class="position-haute">rouge</td><td><strong>fort</strong></td></tr></tbody></table>',
            $style
        );

        // Le texte est celui de la page, jamais interprété.
        $title = $this->first('A <b> & c');
        $this->assertSame('normal', $title['font']);
        $this->assertSame(6.0, $title['size']);
        $note = $this->first('note');
        $this->assertGreaterThan($title['y'], $note['y']);
        $this->assertNotSame($title['color'], $note['color'], 'Texte discret.');
        $this->assertSame('bold', $this->first('fort')['font']);
        $this->assertSame('bold', $this->first('Nom')['font']);
        // Sous-colonnes sous leur groupe, alignées avec les cellules.
        $this->assertSame($this->first('rouge')['x'], $this->first('Un')['x']);
        $this->assertSame($this->first('fort')['x'], $this->first('Deux')['x']);
        $this->assertGreaterThan($this->first('Un')['x'], $this->first('Groupe')['x']);
        $red = array_values(array_filter($this->fills, static fn (array $f): bool => $f['color'] === [1.0, 0.0, 0.0]));
        $this->assertCount(1, $red);
        $this->assertLessThan($this->first('rouge')['x'], $red[0]['x']);
    }

    public function testPercentagesAndSections(): void
    {
        $table = '<table><tbody><tr><th style="width: 30%;">Clé</th><td>Valeur</td></tr></tbody></table>';
        $this->draw('<h2>Un</h2>' . $table . '<p>Texte</p><h2 class="grcmanager-pdf-section">Deux</h2>' . $table);

        $gap = $this->first('Valeur')['x'] - $this->first('Clé')['x'];
        $this->assertEqualsWithDelta(0.3 * (self::WIDTH - 60), $gap, 1);
        $this->assertSame(1, $this->first('Texte')['page']);
        $this->assertSame(2, $this->first('Deux')['page']);
        // Un titre ne reste pas seul en bas de page.
        $this->draw('<h2>Bas</h2>' . $table, '', self::HEIGHT - 100);
        $this->assertSame(2, $this->first('Bas')['page']);
        $this->assertSame(2, $this->first('Clé')['page']);
    }
}
