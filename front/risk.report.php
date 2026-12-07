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

use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Pdf\RiskRegisterReport;
use GlpiPlugin\Grcmanager\Services\Dashboard\DashboardCardService;

// Export à la demande, jamais persisté (pas de Document GLPI créé) : ROADMAP.md "Version 1.5".
Session::checkRight(\GlpiPlugin\Grcmanager\Risk::$rightname, READ);
// Registre sensible : chaque export est tracé (Administration > Journaux).
\GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification::logExport(
    'GlpiPlugin\\Grcmanager\\Risk',
    __('Risk register', 'grcmanager') . ' (PDF)'
);

$levels = \GlpiPlugin\Grcmanager\Risk::getRiskLevels(); // low/medium/high/critical, any matrix size
// Issue #1234 : risque résiduel, cible, appétence et acceptations formelles en plus du risque initial.
$register = RiskRegisterReport::build();
$risks    = $register['risks'];

$byLevel = DashboardCardService::risksByLevel();
foreach ($byLevel['data'] as &$entry) {
    $entry['label'] = $levels[$entry['label']] ?? $entry['label'];
}
unset($entry);

$html = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
    '@grcmanager/pdf/risk_register_report.html.twig',
    [
        'report_title'       => __('Risk register', 'grcmanager'),
        'generated_at_label' => sprintf(
            __('Generated on %s', 'grcmanager'),
            Html::convDateTime(date('Y-m-d H:i:s'))
        ),
        'risks'              => $risks,
        'accepted'           => $register['accepted'],
        // Légende : libellés des niveaux et des positions, ceux des écrans du registre.
        'levels'             => $levels,
        'positions'          => \GlpiPlugin\Grcmanager\RiskAppetite::getPositions(),
        'by_level'           => $byLevel,
        'matrix_size'        => \GlpiPlugin\Grcmanager\RiskScaleChange::sizeName(
            \GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig::size()
        ),
        'open_count'         => DashboardCardService::openRisksCount(),
        'total_count'        => count($risks),
        // Issue #541 : exposition financière estimée par catégorie (null si l'estimation est désactivée).
        'financial_exposure' => \GlpiPlugin\Grcmanager\RiskFinancialEstimate::reportData(),
    ]
);

// Issue #1234 : paysage, le tableau détaillé compte seize colonnes.
$pdf = PdfRenderer::renderHtmlToPdf($html, 'landscape');

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="registre-risques-' . date('Y-m-d') . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
