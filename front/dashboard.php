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
use Glpi\Dashboard\Dashboard;
use Glpi\Dashboard\Grid;

// Issue #247 : tableau de bord du menu GRC & Conformité (même rendu que Parc > Tableau de bord).
// Issue #1481 : ouvert à tout profil qui a au moins une rubrique du plugin.
Session::checkLoginUser();
if (!\GlpiPlugin\Grcmanager\Dashboard::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\Dashboard::class,
    \GlpiPlugin\Grcmanager\Dashboard::getTypeName(),
    \GlpiPlugin\Grcmanager\Dashboard::getSearchURL()
);
// Encadré « À quoi sert cette page ? ».
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\Dashboard::class);
\GlpiPlugin\Grcmanager\PageHelp::show('dashboard');

// Issue #143 : vue « Incidents de sécurité », proposée seulement à qui peut voir ses cartes.
$views = \GlpiPlugin\Grcmanager\Dashboard::getViews();
$view = is_string($_GET['view'] ?? null) && isset($views[$_GET['view']]) ? $_GET['view'] : 'isms';
TemplateRenderer::getInstance()->display('@grcmanager/dashboard_views.html.twig', [
    'views'  => $views,
    'active' => $view,
    'url'    => \GlpiPlugin\Grcmanager\Dashboard::getSearchURL(),
]);

// Rien d'inscrit : par où commencer, plutôt que des cartes à zéro.
if ($view === 'isms') {
    TemplateRenderer::getInstance()->display('@grcmanager/dashboard_first_steps.html.twig', [
        'steps' => \GlpiPlugin\Grcmanager\Services\Ui\FirstSteps::steps(),
    ]);
    // Issue #2057 : normes inactives, et où les activer.
    TemplateRenderer::getInstance()->display('@grcmanager/_available_standards.html.twig', [
        'available' => \GlpiPlugin\Grcmanager\AvailableStandards::data(),
    ]);
}

$key = $views[$view]['key'];
if ($view === 'perimeters') {
    // Issue #536 : consolidé de l'entité active, par entité enfant (entités de la session seules).
    $perimeterRows = \GlpiPlugin\Grcmanager\EntityPerimeter::consolidation();
    TemplateRenderer::getInstance()->display('@grcmanager/dashboard_perimeters.html.twig', [
        'rows'       => $perimeterRows,
        // Issue #1500 : taux d'auto-évaluation des référentiels personnalisés, par entité.
        'custom_rates' => Session::haveRight(\GlpiPlugin\Grcmanager\CustomFramework::RIGHTNAME, READ)
            ? array_filter(\GlpiPlugin\Grcmanager\CustomAssessment::perimeterRates(
                array_map('intval', array_column($perimeterRows, 'entities_id'))
            ))
            : [],
        'can_risks'  => \GlpiPlugin\Grcmanager\Risk::canView(),
        'levels'     => \GlpiPlugin\Grcmanager\Risk::getRiskLevels(),
        'soa_url'    => \GlpiPlugin\Grcmanager\Control::getSearchURL(),
        'risk_url'   => \GlpiPlugin\Grcmanager\Risk::getSearchURL(),
        // Lot 2 : non-conformités ouvertes par entité enfant.
        'can_findings'   => \GlpiPlugin\Grcmanager\Nonconformity::canView(),
        'severities'     => \GlpiPlugin\Grcmanager\Nonconformity::getSeverities(),
        'findings_url'   => \GlpiPlugin\Grcmanager\Nonconformity::getSearchURL(),
        'findings_label' => \GlpiPlugin\Grcmanager\Nonconformity::getTypeName(Session::getPluralNumber()),
    ]);
} elseif (!Session::haveRight(Dashboard::$rightname, READ)) {
    // Issue #1600 : sans la lecture des tableaux de bord de GLPI, la grille ne s'afficherait pas : on
    // dit pourquoi et où se règle ce droit, plutôt que « tableau de bord indisponible ».
    TemplateRenderer::getInstance()->display('@grcmanager/dashboard_no_glpi_right.html.twig');
} elseif ((new Dashboard($key))->canViewCurrent() && \GlpiPlugin\Grcmanager\Dashboard::visibleCards($key) === []) {
    // Issue #1481 : aucune carte de ce tableau de bord n'est permise par les droits du profil.
    TemplateRenderer::getInstance()->display('@grcmanager/dashboard_no_cards.html.twig');
} elseif ((new Dashboard($key))->canViewCurrent()) {
    // Vue d'ensemble ISMS : 48 rangées, au-delà des 24 par défaut (sans quoi GLPI les superpose).
    // Issue #1253 : plus si une carte est posée plus bas (sinon la grille ne s'affiche pas).
    $rows = \GlpiPlugin\Grcmanager\Services\Dashboard\DefaultDashboardService::rowsNeeded($key, 48);
    (new Grid($key, 26, $rows))->showDefault();
} else {
    // Tableau de bord supprimé ou non partagé avec ce profil.
    TemplateRenderer::getInstance()->display('@grcmanager/dashboard_unavailable.html.twig', [
        'dashboard_name' => \GlpiPlugin\Grcmanager\Services\Dashboard\DefaultDashboardService::nameOf($key),
    ]);
}

Html::footer();
