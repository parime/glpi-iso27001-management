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
use GlpiPlugin\Grcmanager\Config\Block\CustomFrameworkImportBlock;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

// Issue #379 : évaluation de conformité par référentiel (lecture seule).
global $CFG_GLPI;

Session::checkRight(FrameworkAssessment::RIGHTNAME, READ);

$today = date('Y-m-d');
$assessments = FrameworkAssessment::assessAll(FrameworkAssessment::controls($today), $today);
// Issue #789 : référentiel détaillé, retenu pour la session (clé inconnue ignorée).
$selected = FrameworkAssessment::selectedFramework($assessments, $_GET['framework'] ?? null);
$detail = FrameworkAssessment::detail($assessments, $selected);

\GlpiPlugin\Grcmanager\Menu::header(
    FrameworkAssessment::class,
    FrameworkAssessment::getTypeName(),
    FrameworkAssessment::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(FrameworkAssessment::class);
\GlpiPlugin\Grcmanager\PageHelp::show('frameworkassessment');
TemplateRenderer::getInstance()->display('@grcmanager/framework_assessment.html.twig', [
    'assessments'    => $assessments,
    // Issue #1053 : mêmes familles et regroupements que la configuration (NIS2 et ses déclinaisons).
    'families'       => \GlpiPlugin\Grcmanager\Services\Control\FrameworkFamilyRules::arrange(
        \GlpiPlugin\Grcmanager\Config\FrameworkFamilies::describe(),
        $assessments
    ),
    'detail'         => $detail,
    'selected'       => $selected,
    'page_url'       => FrameworkAssessment::getSearchURL(),
    'config_url'     => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/config.php',
    'custom_url'     => CustomFrameworkImportBlock::url(),
    'bases'          => [
        'own'    => FrameworkAssessment::BASIS_OWN,
        'mapped' => FrameworkAssessment::BASIS_MAPPED,
        'none'   => FrameworkAssessment::BASIS_NONE,
    ],
    'nis2_key'       => FrameworkSelection::NIS2,
    // Issue #599 : NIS2 sans registre ReCyF, accès à la classification des entités.
    'recyf'          => [
        // Issue #1053 : sans la déclinaison France cochée sous NIS2, la classification n'est pas affichée.
        'config_url'    => \GlpiPlugin\Grcmanager\Config\ConfigTabs::anchorUrl(
            \GlpiPlugin\Grcmanager\RecyfRequirement::isFrameworkEnabled() ? 'grcmanager-recyf' : 'grc-frameworks-europe'
        ),
        'register_url'  => \GlpiPlugin\Grcmanager\RecyfRequirement::getSearchURL(),
        'enabled'       => \GlpiPlugin\Grcmanager\RecyfRequirement::isFrameworkEnabled(),
        'can_configure' => (bool) Session::haveRight(\GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME, UPDATE),
    ],
    'journal'        => \GlpiPlugin\Grcmanager\ImportJournal::latest(\GlpiPlugin\Grcmanager\CustomFramework::class),
    'iso_key'        => FrameworkSelection::ISO27001,
    // Issue #1047 : lien vers la création et l'import des référentiels personnalisés (configuration),
    // seulement pour qui peut en créer ou en modifier un.
    'settings_link'  => Session::haveRightsOr(\GlpiPlugin\Grcmanager\CustomFramework::RIGHTNAME, [CREATE, UPDATE])
        ? \GlpiPlugin\Grcmanager\Config\SettingsLink::data(CustomFrameworkImportBlock::ANCHOR) : null,
]);
Html::footer();
