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
use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\Options;
use Glpi\Application\View\TemplateRenderer;

/**
 * Rendu HTML -> PDF réutilisable par les 3 rapports d'audit externe (SoA, registre de risques,
 * programme d'audit/CAPA : ROADMAP.md "Version 1.5"). Même configuration Dompdf que le plugin
 * jumeau assetsign-glpi (`GlpiPlugin\Assetsign\Pdf\PdfRenderingHelpers::renderPdf()`, même auteur)
 * - le *pattern* est repris à l'identique, pas le code lui-même (dépendance Composer indépendante
 * par plugin) : réseau désactivé (`isRemoteEnabled = false`, aucune image externe ne doit pouvoir
 * être chargée dans un rapport de conformité), racine de fichiers restreinte à GLPI_DOC_DIR
 * (`chroot`), police DejaVu Sans (supporte les accents français sans configuration supplémentaire,
 * contrairement aux polices PDF standard).
 *
 * NOTE : dépend de la constante GLPI_DOC_DIR (définie par le cœur GLPI au chargement), pas testé
 * unitairement : voir phpstan.neon.dist pour l'exclusion, même rationale que RiskMatrixConfig.php.
 */
final class PdfRenderer
{
    /** Longs tableaux d'un gabarit, écrits par LongTables. */
    private const TABLES_START = '<!-- pdf-tables -->';
    private const TABLES_END = '<!-- /pdf-tables -->';
    /** Début des textes de l'en-tête et du pied de page communs (_pdf_style.html.twig). */
    public const HEAD_START = '<!-- pdf-head -->';
    /** Fin du style, de l'en-tête et du pied de page communs (_pdf_style.html.twig). */
    public const HEAD_END = '<!-- /pdf-head -->';

    private const MARK = 'grcmanager-pdf-rest';

    /**
     * @param 'portrait'|'landscape' $orientation issue #1234 : paysage pour les tableaux larges.
     */
    public static function renderHtmlToPdf(string $html, string $orientation = 'portrait'): string
    {
        $canvas = null;
        $rest = $html;
        $head = strstr($html, self::HEAD_END, true) ?: '';
        preg_match_all('~<style>.*?</style>~s', substr($html, strlen($head)), $styles);
        $head .= implode('', $styles[0]);
        // Issue #2042 : avant, tableaux, après ; ce qui suit des tableaux commence sur une nouvelle page.
        while (str_contains($rest, self::TABLES_START)) {
            [$before, $rest] = explode(self::TABLES_START, $rest, 2);
            [$tables, $rest] = explode(self::TABLES_END, $rest, 2) + [1 => ''];
            $y = 0.0;
            $dompdf = self::renderPart(
                $canvas === null ? $before : $head . $before,
                $orientation,
                $canvas,
                $y
            );
            $canvas = $dompdf->getCanvas();
            (new LongTables($canvas, $dompdf->getFontMetrics(), $html, $y))->draw($tables);
        }
        if ($canvas !== null && trim($rest) === '') {
            return $canvas->output();
        }

        return self::renderPart($canvas === null ? $rest : $head . $rest, $orientation, $canvas)->output();
    }

    /**
     * Un seul PDF (A4) à partir de plusieurs documents HTML, mis en page l'un après l'autre sur le
     * même canevas : la mémoire dépend de la plus longue partie, pas de la longueur du rapport. Chaque
     * partie commence sur une nouvelle page, la numérotation continue.
     *
     * @param non-empty-list<string> $parts
     * @param 'portrait'|'landscape' $orientation
     */
    public static function renderPartsToPdf(array $parts, string $orientation = 'portrait'): string
    {
        // Issue #2042 : un dossier de plusieurs milliers de lignes demande plus que le délai par défaut.
        if (count($parts) > 5 && function_exists('set_time_limit')) {
            set_time_limit(600);
        }
        $canvas = null;
        foreach ($parts as $html) {
            $canvas = self::renderPart($html, $orientation, $canvas)->getCanvas();
            // Les objets de Dompdf se référencent en boucle : libérés avant la partie suivante.
            gc_collect_cycles();
        }

        return $canvas->output();
    }

    /**
     * @param 'portrait'|'landscape' $orientation
     * @param Canvas|null $canvas document à continuer, sur une nouvelle page
     * @param float|null $end reçoit la hauteur où la partie se termine
     */
    private static function renderPart(string $html, string $orientation, ?Canvas $canvas, ?float &$end = null): Dompdf
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', GLPI_DOC_DIR);
        $dompdf = new Dompdf($options);
        if ($end !== null) {
            $html .= TemplateRenderer::getInstance()->render('@grcmanager/pdf/_part_end.html.twig', [
                'mark' => self::MARK,
            ]);
            $dompdf->setCallbacks([['event' => 'end_frame', 'f' => static function (Frame $frame) use (&$end): void {
                $node = $frame->get_node();
                if ($node instanceof \DOMElement && $node->getAttribute('class') === self::MARK) {
                    $end = (float) $frame->get_position('y');
                }
            }]]);
        }
        if ($canvas === null) {
            $dompdf->setPaper('A4', $orientation === 'landscape' ? 'landscape' : 'portrait');
        } else {
            // Suite de la numérotation : Dompdf compte les pages sur le corps du document.
            $html .= sprintf('<style>body { counter-reset: page %d; }</style>', $canvas->get_page_count());
            $canvas->new_page();
            $dompdf->setCanvas($canvas);
            $dompdf->getFontMetrics()->setCanvas($canvas);
        }
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        return $dompdf;
    }
}
