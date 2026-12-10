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

use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\Pptx\PptxWriter;
use GlpiPlugin\Grcmanager\Pptx\RiskCommitteeDeck;
use GlpiPlugin\Grcmanager\RiskCommitteeReport;
use GlpiPlugin\Grcmanager\RiskIndicator;

// Issue #1184 : rapport trimestriel des risques au comité de direction, pour l'entité active et ses
// sous-entités. Lecture seule (aucune action qui modifie) ; l'export PDF est tracé comme les autres
// exports des registres sensibles.
Session::checkRight(RiskCommitteeReport::RIGHTNAME, READ);
$entitiesId = Session::getActiveEntity();
if (!RiskCommitteeReport::canViewEntity($entitiesId)) {
    // Le rapport porte sur toute l'entité active et ses sous-entités : il faut les voir toutes.
    throw new AccessDeniedHttpException();
}

$today = date('Y-m-d');
$quarters = RiskCommitteeReport::quarters($entitiesId, $today);
$quarter = is_string($_GET['quarter'] ?? null) && isset($quarters[$_GET['quarter']])
    ? $_GET['quarter'] : (string) array_key_first($quarters);
$report = RiskCommitteeReport::report($entitiesId, $quarter, $today);

if (($_GET['pdf'] ?? '') === '1') {
    \GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification::logExport(
        RiskCommitteeReport::class,
        RiskCommitteeReport::getTypeName() . ' ' . $report['quarter_label'] . ' (PDF)'
    );
    $pdf = RiskCommitteeReport::renderPdf($report);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="rapport-comite-risques-' . $quarter . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

// Issue #1451 : même rapport en PowerPoint (16:9), mêmes données et mêmes droits que le PDF.
if (($_GET['pptx'] ?? '') === '1') {
    \GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification::logExport(
        RiskCommitteeReport::class,
        RiskCommitteeReport::getTypeName() . ' ' . $report['quarter_label'] . ' (PowerPoint)'
    );
    // Liste des actions en retard : trimestre en cours seulement (un trimestre passé n'a que son nombre).
    $overdue = $report['is_live'] && is_array($report['risks'])
        ? RiskCommitteeDeck::overdueActions(['entities_id' => RiskIndicator::perimeter($entitiesId)], $today)
        : null;
    $pptx = RiskCommitteeDeck::build($report, $overdue)->render();
    header('Content-Type: ' . PptxWriter::MIME);
    header('Content-Disposition: attachment; filename="rapport-comite-risques-' . $quarter . '.pptx"');
    header('Content-Length: ' . strlen($pptx));
    echo $pptx;
    exit;
}

\GlpiPlugin\Grcmanager\Menu::header(
    RiskCommitteeReport::class,
    RiskCommitteeReport::getTypeName(),
    RiskCommitteeReport::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(RiskCommitteeReport::class);
\GlpiPlugin\Grcmanager\PageHelp::show('riskcommitteereport');
TemplateRenderer::getInstance()->display('@grcmanager/risk_committee_report.html.twig', $report + [
    'quarters'  => $quarters,
    'page_url'  => RiskCommitteeReport::getSearchURL(),
    'pdf_url'   => RiskCommitteeReport::getSearchURL() . '?' . http_build_query(['quarter' => $quarter, 'pdf' => 1]),
    'pptx_url'  => RiskCommitteeReport::getSearchURL() . '?' . http_build_query(['quarter' => $quarter, 'pptx' => 1]),
    'kri_url'   => \GlpiPlugin\Grcmanager\RiskIndicator::getSearchURL(),
    'risk_url'  => \GlpiPlugin\Grcmanager\Risk::getSearchURL(),
]);
Html::footer();
