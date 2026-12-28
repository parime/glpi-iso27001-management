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

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Search\Input\QueryBuilder;
use GlpiPlugin\Grcmanager\DoraTest;
use GlpiPlugin\Grcmanager\DoraTestingOverview;
use GlpiPlugin\Grcmanager\Services\Dora\ResilienceTestRules;

// Issue #1893 : programme annuel de tests de résilience (DORA, articles 24 et 25). Droit de la rubrique
// « Réglementations » et référentiel DORA activé, entités de la session.
Session::checkRight(DoraTest::RIGHTNAME, READ);
if (!DoraTest::canView()) {
    throw new AccessDeniedHttpException();
}

// Reprise du programme de l'année précédente, à la demande ; jeton CSRF vérifié par GLPI.
if (isset($_POST['copy_programme'])) {
    if (!DoraTest::canCreate()) {
        throw new AccessDeniedHttpException();
    }
    $year = ResilienceTestRules::requestedYear($_POST['programme_year'] ?? null, date('Y-m-d'));
    $added = DoraTestingOverview::copyPreviousYear($year);
    Session::addMessageAfterRedirect(htmlescape($added > 0
        ? sprintf(
            _n('%d test added to the programme.', '%d tests added to the programme.', $added, 'grcmanager'),
            $added
        )
        : __('No test to add: the tests of the previous year are already in the programme.', 'grcmanager')));
    Html::redirect(DoraTest::getSearchURL() . '?programme_year=' . $year);
}

\GlpiPlugin\Grcmanager\Menu::header(DoraTest::class, DoraTest::getMenuName());
\GlpiPlugin\Grcmanager\Menu::showSection(DoraTest::class);
\GlpiPlugin\Grcmanager\PageHelp::show('doratest');
DoraTestingOverview::show($_GET['programme_year'] ?? null);

\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    DoraTest::class,
    QueryBuilder::manageParams(DoraTest::class, $_GET),
    [1, 4, DoraTest::SEARCH_PLANNED, DoraTest::SEARCH_PERFORMED, 7, 8, 12]
);

Html::footer();
