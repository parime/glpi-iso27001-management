<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Pptx;

use DOMDocument;
use DOMXPath;
use GlpiPlugin\Grcmanager\Pptx\DeckLayout;
use GlpiPlugin\Grcmanager\Pptx\PptxWriter;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Issue #1451 : la présentation PowerPoint est une archive ZIP valide, dont chaque partie XML est
 * bien formée, chaque relation pointe vers une partie présente, et dont le format est 16:9.
 */
final class PptxWriterTest extends TestCase
{
    private const NS_P = 'http://schemas.openxmlformats.org/presentationml/2006/main';
    private const NS_A = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    private function sampleDeck(): PptxWriter
    {
        $writer = new PptxWriter('Rapport fictif <test> & "essai"', 'Auteur fictif', 'fr-FR');
        $layout = new DeckLayout($writer, 'Pied de page fictif', '(%d/%d)');
        $layout->titleSlide('Revue fictive', 'Sous-titre', ['Ligne 1', "Caractère de contrôle\x01 retiré"]);
        $slide = $layout->contentSlide('Chiffres clés', 'Période fictive');
        $layout->tiles($slide, [
            ['label' => 'Risques ouverts', 'value' => '12'],
            ['label' => 'Au-delà de l\'appétence', 'value' => '3', 'tone' => 'danger', 'hint' => 'indice'],
        ]);
        $rows = [];
        for ($i = 1; $i <= 20; $i++) {
            $due = '2026-01-' . sprintf('%02d', $i);
            $rows[] = ['Action fictive ' . $i, ['text' => $due, 'align' => 'ctr', 'fill' => 'FBD9D3']];
        }
        $layout->tableSlides('Actions en retard', '', ['Action', 'Échéance'], $rows, [3.0, 1.0], 'Aucune', ['Note']);
        $layout->tableSlides('Tableau vide', '', ['A', 'B'], [], [1.0, 1.0], 'Rien à montrer');
        $map = $layout->contentSlide('Carte des risques');
        $layout->heatmap(
            $map,
            'P \\ I',
            ['rare' => 'Rare', 'likely' => 'Probable'],
            ['minor' => 'Mineur', 'major' => 'Majeur'],
            [
                'rare'   => [
                    'minor' => ['level' => 'low', 'count' => 0],
                    'major' => ['level' => 'medium', 'count' => 2],
                ],
                'likely' => [
                    'minor' => ['level' => 'high', 'count' => 1],
                    'major' => ['level' => 'critical', 'count' => 4],
                ],
            ]
        );
        $decisions = $layout->contentSlide('Décisions attendues');
        $layout->bullets($decisions, ['Décision fictive', ['text' => 'En-tête', 'bullet' => false, 'bold' => true]]);

        return $writer;
    }

    private function open(string $bytes): ZipArchive
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'pptx-test-');
        $this->files[] = $path;
        file_put_contents($path, $bytes);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::CHECKCONS));

        return $zip;
    }

    private function xml(ZipArchive $zip, string $name): DOMDocument
    {
        $content = $zip->getFromName($name);
        self::assertIsString($content, $name . ' manquant');
        $dom = new DOMDocument();
        self::assertTrue(@$dom->loadXML($content, LIBXML_NONET), $name . ' : XML mal formé');

        return $dom;
    }

    public function testArchiveIsAValidPresentationPackage(): void
    {
        $writer = $this->sampleDeck();
        $bytes = $writer->render(sys_get_temp_dir());
        self::assertStringStartsWith("PK\x03\x04", $bytes);
        $zip = $this->open($bytes);

        // Toutes les parties XML sont bien formées.
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        self::assertSame('[Content_Types].xml', $names[0]);
        foreach ($names as $name) {
            $this->xml($zip, $name);
        }

        // Chaque partie déclarée dans [Content_Types].xml existe, et réciproquement chaque partie XML
        // hors relations a un type.
        $types = new DOMXPath($this->xml($zip, '[Content_Types].xml'));
        $types->registerNamespace('t', 'http://schemas.openxmlformats.org/package/2006/content-types');
        $declared = [];
        foreach ($types->query('//t:Override') ?: [] as $override) {
            $declared[] = ltrim((string) $override->attributes?->getNamedItem('PartName')?->nodeValue, '/');
        }
        foreach ($declared as $part) {
            self::assertContains($part, $names, "Partie déclarée absente : $part");
        }
        foreach ($names as $name) {
            if (!str_ends_with($name, '.rels') && $name !== '[Content_Types].xml') {
                self::assertContains($name, $declared, "Partie sans type : $name");
            }
        }

        // Chaque relation pointe vers une partie présente.
        foreach ($names as $name) {
            if (!str_ends_with($name, '.rels')) {
                continue;
            }
            $base = dirname(dirname($name));
            $base = $base === '.' ? '' : $base . '/';
            $rels = new DOMXPath($this->xml($zip, $name));
            $rels->registerNamespace('r', 'http://schemas.openxmlformats.org/package/2006/relationships');
            foreach ($rels->query('//r:Relationship') ?: [] as $relation) {
                $target = (string) $relation->attributes?->getNamedItem('Target')?->nodeValue;
                self::assertContains(self::normalize($base . $target), $names, "$name : cible absente $target");
            }
        }
    }

    public function testPresentationIs16By9WithOneEntryPerSlide(): void
    {
        $writer = $this->sampleDeck();
        $zip = $this->open($writer->render(sys_get_temp_dir()));
        $presentation = new DOMXPath($this->xml($zip, 'ppt/presentation.xml'));
        $presentation->registerNamespace('p', self::NS_P);
        $size = $presentation->query('//p:sldSz')?->item(0);
        self::assertNotNull($size);
        $cx = (int) $size->attributes?->getNamedItem('cx')?->nodeValue;
        $cy = (int) $size->attributes?->getNamedItem('cy')?->nodeValue;
        self::assertSame(16 * $cy, 9 * $cx);

        // Titre, chiffres, 3 diapositives pour 20 lignes, tableau vide, carte, décisions.
        self::assertSame(8, $writer->count());
        self::assertSame(8, $presentation->query('//p:sldId')?->length);
        for ($i = 1; $i <= 8; $i++) {
            $this->xml($zip, "ppt/slides/slide$i.xml");
        }
        self::assertFalse($zip->getFromName('ppt/slides/slide9.xml'));
    }

    public function testTextIsEscapedAndControlCharactersRemoved(): void
    {
        $zip = $this->open($this->sampleDeck()->render(sys_get_temp_dir()));
        $core = (string) $zip->getFromName('docProps/core.xml');
        self::assertStringContainsString('Rapport fictif &lt;test&gt; &amp; &quot;essai&quot;', $core);

        $slide = new DOMXPath($this->xml($zip, 'ppt/slides/slide1.xml'));
        $slide->registerNamespace('a', self::NS_A);
        $texts = [];
        foreach ($slide->query('//a:t') ?: [] as $node) {
            $texts[] = $node->textContent;
        }
        self::assertContains('Caractère de contrôle retiré', $texts);
        self::assertTrue(mb_check_encoding(PptxWriter::escape("a\xC3b"), 'UTF-8'));
    }

    public function testHeatmapCellsAreColouredByLevel(): void
    {
        $zip = $this->open($this->sampleDeck()->render(sys_get_temp_dir()));
        $slide = new DOMXPath($this->xml($zip, 'ppt/slides/slide7.xml'));
        $slide->registerNamespace('a', self::NS_A);
        $fills = [];
        foreach ($slide->query('//a:tc') ?: [] as $cell) {
            $text = trim($cell->textContent);
            $fill = $slide->query('a:tcPr/a:solidFill/a:srgbClr', $cell)?->item(0);
            $fills[$text] = (string) $fill?->attributes?->getNamedItem('val')?->nodeValue;
        }
        // Probabilité la plus forte en haut : « Probable » puis « Rare ».
        self::assertSame(DeckLayout::LEVEL_FILLS['critical'], $fills['4']);
        self::assertSame(DeckLayout::LEVEL_FILLS['high'], $fills['1']);
        self::assertSame(DeckLayout::LEVEL_FILLS['medium'], $fills['2']);
        $rows = $slide->query('//a:tr');
        self::assertNotFalse($rows);
        self::assertSame(3, $rows->length);
        self::assertStringStartsWith('Probable', trim((string) $rows->item(1)?->textContent));
    }

    public function testLanguageAndColourAreSanitised(): void
    {
        self::assertSame('fr-FR', PptxWriter::language('fr_FR'));
        self::assertSame('en-US', PptxWriter::language('"><x'));
        self::assertSame('000000', \GlpiPlugin\Grcmanager\Pptx\PptxSlide::color('red"/>'));
        self::assertSame('A61E1E', \GlpiPlugin\Grcmanager\Pptx\PptxSlide::color('#a61e1e'));
        self::assertSame(914400, PptxWriter::inch(1));
    }

    private static function normalize(string $path): string
    {
        $parts = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($parts);
            } elseif ($segment !== '.' && $segment !== '') {
                $parts[] = $segment;
            }
        }

        return implode('/', $parts);
    }
}
