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
use GlpiPlugin\Grcmanager\IsmsResources;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceRules;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceSettings;

/**
 * Issue #1865 : ressources du SMSI (exigence 7.1). Lecture : rubrique « Organisation du SMSI » et accès
 * au SMSI ; montants et saisie : droit « Budget du SMSI » en plus. Le jeton CSRF est contrôlé par GLPI
 * sur tout POST.
 */
Session::checkRight(IsmsResources::RIGHTNAME, READ);
if (!IsmsResources::canView()) {
    throw new AccessDeniedHttpException();
}

$selfUrl = IsmsResources::getSearchURL();

if (isset($_POST['save_envelope'])) {
    if (!IsmsResources::canEditEnvelope()) {
        throw new AccessDeniedHttpException();
    }
    if (IsmsResources::saveEnvelope($_POST)) {
        Session::addMessageAfterRedirect(htmlescape(__('Budget and staff saved.', 'grcmanager')));
    }
    $year = IsmsResourceRules::normalizeYear($_POST['fiscal_year'] ?? null) ?? IsmsResourceSettings::currentYear();
    Html::redirect($selfUrl . '?year=' . $year);
}

$year = IsmsResourceRules::normalizeYear($_GET['year'] ?? null) ?? IsmsResourceSettings::currentYear();

Menu::header(IsmsResources::class, IsmsResources::getTypeName(1), $selfUrl);
Menu::showSection(IsmsResources::class);
PageHelp::show('ismsresources');

TemplateRenderer::getInstance()->display('@grcmanager/isms_resources.html.twig', IsmsResources::overview($year) + [
    'years'    => IsmsResources::years() + [
        $year => IsmsResourceRules::yearLabel($year, IsmsResourceSettings::startMonth()),
    ],
    'year'     => $year,
    'envelope' => IsmsResources::envelopeForm($year),
    'can_edit' => IsmsResources::canEditEnvelope(),
    'working_days' => IsmsResourceSettings::workingDays(),
    'self_url' => $selfUrl,
]);

Html::footer();
