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

use Dompdf\Dompdf;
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
    /**
     * @param 'portrait'|'landscape' $orientation issue #1234 : paysage pour les tableaux larges.
     */
    public static function renderHtmlToPdf(string $html, string $orientation = 'portrait'): string
    {
        $dompdf = self::dompdf();
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation === 'landscape' ? 'landscape' : 'portrait');
        $dompdf->render();

        return $dompdf->output();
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
        // Issue #2042 : un registre de plusieurs milliers de lignes demande plus que le délai par défaut.
        if (count($parts) > 5 && function_exists('set_time_limit')) {
            set_time_limit(600);
        }
        $canvas = null;
        foreach ($parts as $html) {
            $dompdf = self::dompdf();
            if ($canvas === null) {
                $dompdf->setPaper('A4', $orientation);
            } else {
                // Suite de la numérotation : Dompdf compte les pages sur le corps du document.
                $html .= sprintf('<style>body { counter-reset: page %d; }</style>', $canvas->get_page_count());
                $canvas->new_page();
                $dompdf->setCanvas($canvas);
                $dompdf->getFontMetrics()->setCanvas($canvas);
            }
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->render();
            $canvas = $dompdf->getCanvas();
            // Les objets de Dompdf se référencent en boucle : libérés avant la partie suivante.
            unset($dompdf);
            gc_collect_cycles();
        }

        return $canvas->output();
    }

    /**
     * Issue #2042 : rapport dont la liste $context[$key] est longue, mis en page par parties de $size lignes.
     * Le gabarit montre son introduction seulement si first_part, et le nombre total dans total_count.
     *
     * @param array<string, mixed> $context
     */
    public static function renderListToPdf(string $template, array $context, string $key, int $size = 50): string
    {
        $parts = [];
        foreach (array_chunk($context[$key], $size) ?: [[]] as $index => $rows) {
            $parts[] = TemplateRenderer::getInstance()->render(
                $template,
                [$key => $rows, 'first_part' => $index === 0, 'total_count' => count($context[$key])] + $context
            );
        }

        return self::renderPartsToPdf($parts);
    }

    private static function dompdf(): Dompdf
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', GLPI_DOC_DIR);

        return new Dompdf($options);
    }
}
