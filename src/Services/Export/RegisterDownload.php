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

use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;

/**
 * Téléchargement d'un registre national (BSI C5 #1872, Cyber Essentials #1884) en CSV ou en PDF, à la
 * demande, jamais enregistré. La page appelante a déjà contrôlé les droits, le référentiel et l'entité.
 * Sert aussi à la vérification d'un objet cible d'IT-Grundschutz (#1873), par le numéro de l'objet.
 */
final class RegisterDownload
{
    /**
     * @param class-string $register registre (csvRows() et reportHtml())
     * @param int $id entité du registre, ou fiche exportée ; reportHtml() rend un document, ou ses parties
     * @param string $filename nom du fichier, sans extension
     */
    public static function send(string $register, int $id, string $filename, bool $pdf): never
    {
        if ($pdf) {
            $html = $register::reportHtml($id);
            $content = is_array($html) ? PdfRenderer::renderPartsToPdf($html) : PdfRenderer::renderHtmlToPdf($html);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
            header('Content-Length: ' . strlen($content));
            echo $content;
            exit;
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
        foreach ($register::csvRows($id) as $line) {
            fputcsv($out, Csv::neutralizeRow($line), ';');
        }
        fclose($out);
        exit;
    }
}
