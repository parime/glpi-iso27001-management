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

use Glpi\Search\Input\QueryBuilder;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;

// Issue #1198 : liste des actions de traitement des risques (registre sensible), pour ouvrir par
// exemple les actions en retard que compte le tableau de bord. Moteur de recherche de GLPI : seules
// les actions des entités de l'utilisateur. Lecture seule : une action se crée et se modifie depuis
// la fiche de son risque.
Session::checkRight(RiskTreatmentAction::$rightname, READ);

\GlpiPlugin\Grcmanager\Menu::header(
    RiskTreatmentAction::class,
    RiskTreatmentAction::getTypeName(Session::getPluralNumber())
);
// Rubrique « Risques » : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(RiskTreatmentAction::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('risktreatmentaction');

$params = QueryBuilder::manageParams(RiskTreatmentAction::class, $_GET);
\GlpiPlugin\Grcmanager\Services\Ui\RegisterGuide::show(RiskTreatmentAction::class, $params);
\GlpiPlugin\Grcmanager\Services\Ui\SearchPage::show(
    RiskTreatmentAction::class,
    $params,
    RiskTreatmentAction::DEFAULT_COLUMNS
);

Html::footer();
