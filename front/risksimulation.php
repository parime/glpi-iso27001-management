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
use GlpiPlugin\Grcmanager\RiskSimulation;

// Issue #1183 : simulation de Monte-Carlo de la perte annuelle (rubrique Analyses de risques), avec
// le droit de lire le registre des risques, dans les entités de la session. L'ouverture de la page
// ne calcule ni n'écrit rien ; le calcul se lance par le bouton (droit de modifier le registre des
// risques, jeton CSRF vérifié par GLPI) et son résultat est gardé pour le périmètre.
Session::checkRight(RiskSimulation::RIGHTNAME, READ);

if (isset($_POST['run_simulation'])) {
    Session::checkRight(RiskSimulation::RIGHTNAME, UPDATE);
    $result = RiskSimulation::run();
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __('Simulation done (risks: %1$d, simulated years: %2$s).', 'grcmanager'),
        count($result['risks']),
        Html::formatNumber($result['iterations'], false, 0)
    )));
    Html::redirect(RiskSimulation::getSearchURL());
}

\GlpiPlugin\Grcmanager\Menu::header(
    RiskSimulation::class,
    RiskSimulation::getTypeName(),
    RiskSimulation::getSearchURL()
);
\GlpiPlugin\Grcmanager\Menu::showSection(RiskSimulation::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('risksimulation');
TemplateRenderer::getInstance()->display('@grcmanager/risk_simulation.html.twig', RiskSimulation::pageData());
Html::footer();
