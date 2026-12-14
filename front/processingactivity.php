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
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\DefaultSearchColumns;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(ProcessingActivity::class);

// Issue #375 : registre des activités de traitement (RGPD, article 30). Donnée sensible : droit dédié.
Session::checkRight(ProcessingActivity::$rightname, READ);

\GlpiPlugin\Grcmanager\Menu::header(
    ProcessingActivity::class,
    ProcessingActivity::getTypeName(2),
    ProcessingActivity::getSearchURL()
);
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(ProcessingActivity::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('processingactivity');

// Export du registre pour l'autorité de contrôle (PDF), pour un tableur (CSV) et au format CNIL (ODS).
TemplateRenderer::getInstance()->display('@grcmanager/_list_toolbar.html.twig', [
    'buttons' => [
        [
            'url'     => ProcessingActivity::getExportURL('pdf'),
            'icon'    => 'ti-file-type-pdf',
            'label'   => __('Export PDF', 'grcmanager'),
            'new_tab' => true,
        ],
        [
            'url'   => ProcessingActivity::getExportURL('csv'),
            'icon'  => 'ti-file-type-csv',
            'label' => __('Export CSV', 'grcmanager'),
        ],
        // Issue #1494 : registre au format du modèle de la CNIL (classeur ODS).
        [
            'url'   => ProcessingActivity::getExportURL('ods'),
            'icon'  => 'ti-file-spreadsheet',
            'label' => __('Export in the CNIL format (ODS)', 'grcmanager'),
        ],
        // Issue #1494 : import du modèle de la CNIL rempli, avec aperçu (droit de modifier le registre).
        ...(ProcessingActivity::canUpdate() ? [[
            'url'   => ProcessingActivity::getImportURL(),
            'icon'  => 'ti-file-import',
            'label' => __('Import a register in the CNIL format', 'grcmanager'),
        ]] : []),
    ],
]);

$params = QueryBuilder::manageParams(ProcessingActivity::class, $_GET);

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    ProcessingActivity::class,
    $params,
    DefaultSearchColumns::COLUMNS[ProcessingActivity::class]
);

Html::footer();
