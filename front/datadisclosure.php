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
use GlpiPlugin\Grcmanager\DataDisclosure;
use GlpiPlugin\Grcmanager\Services\Ui\SearchPage;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(DataDisclosure::class);

// Issue #1899 : registre des communications de données à des tiers et aux autorités. Droit dédié.
Session::checkRight(DataDisclosure::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(
    DataDisclosure::class,
    DataDisclosure::getTypeName(Session::getPluralNumber())
);
\GlpiPlugin\Grcmanager\Menu::showSection(DataDisclosure::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('datadisclosure');

TemplateRenderer::getInstance()->display('@grcmanager/_list_toolbar.html.twig', [
    'buttons' => [
        [
            'url'     => DataDisclosure::getExportURL('pdf'),
            'icon'    => 'ti-file-type-pdf',
            'label'   => __('Export PDF', 'grcmanager'),
            'new_tab' => true,
        ],
        [
            'url'   => DataDisclosure::getExportURL('csv'),
            'icon'  => 'ti-file-type-csv',
            'label' => __('Export CSV', 'grcmanager'),
        ],
    ],
]);
DataDisclosure::showOverview();

SearchPage::show(
    DataDisclosure::class,
    QueryBuilder::manageParams(DataDisclosure::class, $_GET),
    [1, 3, 4, 5, 6, 7, 8, 14, 80]
);

Html::footer();
