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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\Options;
use Glpi\Application\View\TemplateRenderer;
use PHPUnit\Framework\Attributes\DataProvider;

/** En-tête commun des PDF : titre, date et périmètre tiennent au-dessus du filet, quelle que soit leur longueur. */
final class PdfHeaderTest extends GrcmanagerIntegrationTestCase
{
    /** @return iterable<string, array{string, string, int}> titre, périmètre, lignes de titre attendues au moins */
    public static function headers(): iterable
    {
        $entity = 'Groupe exemple > Filiale Ouest > Site de production';
        yield 'titre court' => ['Déclaration d\'applicabilité', $entity, 1];
        yield 'deux lignes' => [
            'Plan de continuité et de reprise de l\'atelier de production et du service de messagerie électronique',
            $entity,
            2,
        ];
        yield 'deux lignes sans périmètre' => [
            'Plan de continuité et de reprise de l\'atelier de production et du service de messagerie électronique',
            '',
            2,
        ];
        yield 'titre et périmètre longs' => [
            rtrim(str_repeat('Procédure de reprise ', 9)),
            rtrim(str_repeat($entity . ' > ', 3), ' >'),
            2,
        ];
        yield 'titre très long' => [rtrim(str_repeat('Procédure de reprise ', 13)), $entity, 2];
    }

    #[DataProvider('headers')]
    public function testTheHeaderStaysAboveItsRule(string $title, string $perimeter, int $lines): void
    {
        $html = TemplateRenderer::getInstance()->render('@grcmanager/pdf/_pdf_style.html.twig', [
            'report_title' => $title, 'generated_at_label' => 'Document 2026-02-03 10:20', 'perimeter' => $perimeter,
        ]) . '<p>Contenu</p>';

        $boxes = [];
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', GLPI_DOC_DIR);
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->setCallbacks([['event' => 'end_frame', 'f' => static function (Frame $frame) use (&$boxes): void {
            $node = $frame->get_node();
            $name = $node instanceof \DOMElement ? ($node->getAttribute('class') ?: $node->tagName) : '';
            if (in_array($name, ['grcmanager-pdf-header', 'h1', 'grcmanager-pdf-meta', 'p'], true)) {
                $box = $frame->get_border_box();
                $boxes[$name] = ['top' => (float) $box['y'], 'bottom' => (float) $box['y'] + (float) $box['h']];
            }
        }]]);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        $this->assertCount(4, $boxes, 'Filet, titre, date et contenu mesurés.');
        $rule = $boxes['grcmanager-pdf-header']['bottom'];
        $this->assertGreaterThan($lines * 9, $boxes['h1']['bottom'] - $boxes['h1']['top'], 'Titre sur assez de lignes.');
        $this->assertLessThanOrEqual($boxes['grcmanager-pdf-meta']['top'], $boxes['h1']['bottom']);
        $this->assertLessThanOrEqual($rule - 1.5, $boxes['grcmanager-pdf-meta']['bottom'], 'Rien sous le filet.');
        $this->assertGreaterThan($rule, $boxes['p']['top']);
        if ($perimeter !== '') {
            $this->assertStringContainsString(htmlspecialchars($perimeter), $html);
        }
    }
}
