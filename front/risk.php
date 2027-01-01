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
use GlpiPlugin\Grcmanager\Services\DefaultSearchColumns;

// Les pages front sont incluses depuis une méthode du routeur GLPI : $CFG_GLPI n'y est
// visible qu'après une déclaration globale explicite.
global $CFG_GLPI;

Session::checkRight(\GlpiPlugin\Grcmanager\Risk::$rightname, READ);

\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\Risk::class,
    \GlpiPlugin\Grcmanager\Risk::getTypeName(2)
);
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\Risk::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('risk');

// Le catalogue, l'import et la carte ont leur onglet dans la barre de la rubrique : seul l'export PDF
// (résumé et détail) reste ici, en complément de l'export natif de la liste.
TemplateRenderer::getInstance()->display('@grcmanager/risk_list_actions.html.twig', [
    'report_url' => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/risk.report.php',
]);

// Sprint 1 passed an empty array here, which silently discarded any criteria/sort/pagination in
// the URL: Search::showList() -> SearchEngine::showOutput() uses $params exactly as given, unlike
// Search::show() (used by GLPI core's own itemtypes), which internally merges $_GET via
// QueryBuilder::manageParams() before calling the same showOutput(). Confirmed live: without this
// merge, the "Mes risques" view (and any bookmark/sort/page-2 link) rendered the exact same
// unfiltered first page regardless of its query string. Replicating that same merge here keeps
// showList()'s $forcedisplay argument (the reason Sprint 1 used showList() over show() in the
// first place, see DefaultSearchColumns.php), while restoring URL-driven search behaviour.
$params = QueryBuilder::manageParams(\GlpiPlugin\Grcmanager\Risk::class, $_GET);
// Vues toutes prêtes (« Mes risques », « À traiter en premier »...), ou premiers pas si rien n'est inscrit.
\GlpiPlugin\Grcmanager\Services\Ui\RegisterGuide::show(\GlpiPlugin\Grcmanager\Risk::class, $params);

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    \GlpiPlugin\Grcmanager\Risk::class,
    $params,
    DefaultSearchColumns::COLUMNS[\GlpiPlugin\Grcmanager\Risk::class]
);

Html::footer();
