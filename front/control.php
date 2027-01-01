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
use Glpi\Search\Input\QueryBuilder;
use GlpiPlugin\Grcmanager\Services\Control\SoaApprovalLogic;
use GlpiPlugin\Grcmanager\Services\DefaultSearchColumns;

Session::checkRight(\GlpiPlugin\Grcmanager\Control::$rightname, READ);

\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\Control::class,
    \GlpiPlugin\Grcmanager\Control::getTypeName(2)
);
// Encadré « À quoi sert cette page ? ».
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\Control::class);
\GlpiPlugin\Grcmanager\PageHelp::show('control');

// Intro, exports et rappels d'approbation de la SoA (issue #112).
global $CFG_GLPI;
$front = $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/';
$myPendingVersions = \GlpiPlugin\Grcmanager\SoaVersion::pendingForUser((int) Session::getLoginUserID());
$lastApprovedVersion = \GlpiPlugin\Grcmanager\SoaVersion::latest(SoaApprovalLogic::VERSION_APPROVED);
$changedSince = $lastApprovedVersion !== null
    && SoaApprovalLogic::currentState(
        (string) $lastApprovedVersion['fingerprint'],
        \GlpiPlugin\Grcmanager\SoaVersion::currentFingerprint()
    ) === 'changed';
TemplateRenderer::getInstance()->display('@grcmanager/control_list_header.html.twig', [
    'report_url'      => $front . 'control.report.php',
    'csv_url'         => $front . 'control.csv.php',
    'approval_url'    => $front . 'soaapproval.php',
    // Issue #1693 : sans ISO 27001, en-tête neutre et ni bouton ni rappel d'approbation de la SoA.
    'intro'            => \GlpiPlugin\Grcmanager\ControlWording::listHeader(),
    'approval_offered' => \GlpiPlugin\Grcmanager\ControlWording::soaApprovalOffered(),
    'pending_version' => $myPendingVersions !== [] ? (int) $myPendingVersions[0]['version'] : 0,
    'changed_since'   => $changedSince ? (int) $lastApprovedVersion['version'] : 0,
    // Issue #536 : SoA de quelle entité, et création de la SoA propre à l'entité active.
    'perimeter'       => \GlpiPlugin\Grcmanager\EntityPerimeter::soaBanner(),
    'perimeter_texts' => \GlpiPlugin\Grcmanager\ControlWording::perimeterTexts(),
    // Issue #610 : synthèse de la SoA par attribut des mesures (type, propriété, concept...).
    'attribute_summary' => \GlpiPlugin\Grcmanager\Control::attributeSummary(),
    // Issue #609 : synthèse par thème (applicables, exclues, mises en œuvre, en cours, prévues).
    'theme_summary'     => \GlpiPlugin\Grcmanager\Control::themeSummary(),
    // Issue #884 : export OSCAL du catalogue et de la SoA (profil, plan de sécurité du système).
    'oscal_menu'        => \GlpiPlugin\Grcmanager\OscalExport::menu([
        \GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder::MODEL_CATALOG,
        \GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder::MODEL_PROFILE,
        \GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder::MODEL_SSP,
    ]),
]);

// Same URL-driven search fix as front/risk.php (Search::showList()'s $params must be pre-merged
// with $_GET via QueryBuilder::manageParams(), unlike Search::show() which does this internally),
// see that file's own docblock for the full rationale.
$params = QueryBuilder::manageParams(\GlpiPlugin\Grcmanager\Control::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\RegisterGuide::show(\GlpiPlugin\Grcmanager\Control::class, $params);

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    \GlpiPlugin\Grcmanager\Control::class,
    $params,
    DefaultSearchColumns::COLUMNS[\GlpiPlugin\Grcmanager\Control::class]
);

Html::footer();
