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

namespace GlpiPlugin\Grcmanager\Services\PrivacyRegister;

use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\Export\Csv;
use Html;
use Session;

/**
 * Export d'un registre RGPD tenu fiche par fiche (violations #620, communications #1899), en CSV ou en
 * PDF, à la demande et jamais persisté. La page appelante contrôle le droit et trace l'export.
 */
final class RegisterExport
{
    /**
     * @param array<string, string>       $columns clé => libellé
     * @param list<array<string, string>> $rows
     * @param array{title: string, count: string, empty: string} $labels textes du PDF
     */
    public static function send(string $format, string $filename, array $columns, array $rows, array $labels): void
    {
        $isCsv = $format === 'csv';
        $content = $isCsv ? self::csv($columns, $rows) : self::pdf($columns, $rows, $labels);
        header('Content-Type: ' . ($isCsv ? 'text/csv; charset=UTF-8' : 'application/pdf'));
        header('Content-Disposition: attachment; filename="' . $filename . ($isCsv ? '.csv' : '.pdf') . '"');
        header('Content-Length: ' . strlen($content));
        echo $content;
    }

    /**
     * Textes saisis librement : neutralisés contre l'injection de formules par Csv::neutralizeRow().
     *
     * @param array<string, string>       $columns
     * @param list<array<string, string>> $rows
     */
    public static function csv(array $columns, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
        fputcsv($out, Csv::neutralizeRow(array_values($columns)), ';', '"', '');
        foreach ($rows as $row) {
            $cells = array_map(static fn (string $key): string => $row[$key] ?? '', array_keys($columns));
            fputcsv($out, Csv::neutralizeRow($cells), ';', '"', '');
        }
        rewind($out);
        $content = (string) stream_get_contents($out);
        fclose($out);

        return $content;
    }

    /**
     * @param array<string, string>       $columns
     * @param list<array<string, string>> $rows
     * @param array{title: string, count: string, empty: string} $labels
     */
    private static function pdf(array $columns, array $rows, array $labels): string
    {
        $entity = new Entity();
        $entity->getFromDB(Session::getActiveEntity());

        return PdfRenderer::renderHtmlToPdf(
            TemplateRenderer::getInstance()->render('@grcmanager/pdf/privacy_register.html.twig', [
                'report_title'       => $labels['title'],
                'count_label'        => $labels['count'],
                'empty_label'        => $labels['empty'],
                'generated_at_label' => sprintf(
                    __('Generated on %s', 'grcmanager'),
                    Html::convDateTime(date('Y-m-d H:i:s'))
                ),
                'organisation'       => [
                    'name' => (string) ($entity->fields['completename'] ?? ''),
                    'dpo'  => ProcessingActivity::dpoContact(),
                ],
                'columns'            => $columns,
                'rows'               => $rows,
            ])
        );
    }
}
