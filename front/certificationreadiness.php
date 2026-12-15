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
use GlpiPlugin\Grcmanager\CertificationReadiness;
use GlpiPlugin\Grcmanager\Config\Block\CertificationReadinessBlock;
use GlpiPlugin\Grcmanager\Config\SettingsLink;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\StandardReportFilter;

// Issue #619 : préparation à la certification ISO 27001 (étapes, état calculé, lien vers l'écran
// à compléter, score, export PDF). L'état est calculé, jamais modifié ; seuls les réglages de
// l'issue #761 sont enregistrés.
Session::checkRight(CertificationReadiness::RIGHTNAME, READ);

// Issue #761 : réglages (date cible, date de certification, responsable, seuils). Droit de
// modifier le plugin ; jeton CSRF vérifié par GLPI. Issue #1045 : ils sont dans la configuration
// du plugin ; l'ancien envoi reste accepté pendant une version et mène à leur bloc.
if (isset($_POST['save_readiness_settings'])) {
    Session::checkRight(CertificationReadiness::RIGHTNAME, UPDATE);
    CertificationReadiness::saveSettings($_POST);
    SettingsLink::redirectMoved(CertificationReadinessBlock::ANCHOR);
}

// Issue #1505 (lot 3) : préparation d'une norme choisie ; une norme non proposée est refusée.
$standard = StandardReportFilter::fromRequest($_GET);
$report = CertificationReadiness::report(null, $standard);

if (($_GET['format'] ?? '') === 'pdf') {
    $pdf = PdfRenderer::renderHtmlToPdf(CertificationReadiness::renderPdf($report));
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="preparation-certification-'
        . ($standard !== '' ? $standard . '-' : '') . date('Y-m-d') . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

\GlpiPlugin\Grcmanager\Menu::header(
    CertificationReadiness::class,
    CertificationReadiness::getTypeName(),
    CertificationReadiness::getSearchURL()
);
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(CertificationReadiness::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('certificationreadiness');
TemplateRenderer::getInstance()->display('@grcmanager/certification_readiness.html.twig', $report + [
    'styles'   => CertificationReadiness::getStatusStyles(),
    'pdf_url'  => CertificationReadiness::getPdfURL()
        . ($standard !== '' ? '&' . http_build_query([StandardReportFilter::PARAM => $standard]) : ''),
    'standard_choice' => StandardReportFilter::view($standard),
    'form_url' => CertificationReadiness::getSearchURL(),
    'settings_link' => SettingsLink::data(CertificationReadinessBlock::ANCHOR),
]);
Html::footer();
