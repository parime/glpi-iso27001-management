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
use GlpiPlugin\Grcmanager\Services\Dashboard\DashboardCardService;

// Export à la demande, jamais persisté (pas de Document GLPI créé) : ROADMAP.md "Version 1.5".
Session::checkRight(\GlpiPlugin\Grcmanager\Risk::$rightname, READ);
// Registre sensible : chaque export est tracé (Administration > Journaux).
\GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification::logExport(
    'GlpiPlugin\\Grcmanager\\Risk',
    __('Risk register', 'grcmanager') . ' (PDF)'
);

global $DB;

$categories = \GlpiPlugin\Grcmanager\Risk::getCategories();
$treatments = \GlpiPlugin\Grcmanager\Risk::getTreatments();
$statuses   = \GlpiPlugin\Grcmanager\Risk::getStatuses();
$levels     = \GlpiPlugin\Grcmanager\Risk::getRiskLevels(); // low/medium/high/critical, any matrix size
// Issue #706 : libellés de l'échelle configurée (4x4 ou 5x5, libellés personnalisés), toutes tailles
// confondues pour qu'une valeur d'une autre taille reste lisible.
$probabilities = \GlpiPlugin\Grcmanager\Risk::getProbabilities(5);
$impacts       = \GlpiPlugin\Grcmanager\Risk::getImpacts(5);

$risks = [];
foreach (
    $DB->request([
        'FROM'  => \GlpiPlugin\Grcmanager\Risk::getTable(),
        // Issue #536 : risques des entités de la session.
        'WHERE' => \GlpiPlugin\Grcmanager\EntityPerimeter::criteria(\GlpiPlugin\Grcmanager\Risk::getTable()),
        'ORDER' => 'title ASC',
    ]) as $row
) {
    $risks[] = [
        'title'       => $row['title'],
        'category'    => $categories[$row['category']] ?? $row['category'],
        'probability' => $probabilities[$row['probability']] ?? $row['probability'],
        'impact'      => $impacts[$row['impact']] ?? $row['impact'],
        'risk_level'  => $levels[$row['risk_level']] ?? $row['risk_level'],
        'treatment'   => $treatments[$row['treatment']] ?? $row['treatment'],
        'status'      => $statuses[$row['status']] ?? $row['status'],
        'owner'       => $row['users_id'] ? getUserName((int) $row['users_id']) : '',
        'review_date' => $row['review_date'] ? Html::convDate($row['review_date']) : '',
        // Issue #1200 : avancement du plan et éléments liés (projets, politiques, procédures).
        'plan'        => \GlpiPlugin\Grcmanager\RiskTreatmentItem::planSummary((int) $row['id']),
    ];
}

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
        'by_level'           => $byLevel,
        'matrix_size'        => \GlpiPlugin\Grcmanager\RiskScaleChange::sizeName(
            \GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig::size()
        ),
        'open_count'         => DashboardCardService::openRisksCount(),
        'total_count'        => count($risks),
    ]
);

$pdf = PdfRenderer::renderHtmlToPdf($html);

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="registre-risques-' . date('Y-m-d') . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
