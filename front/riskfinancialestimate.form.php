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

// Issue #541 : enregistre l'onglet « Estimation financière » d'un risque (estimation avant et après
// traitement, coût et part de chaque action du plan), puis revient sur la fiche du risque. Ni menu ni
// écran propres. Droit de modifier le registre des risques ET ce risque (entité), jeton CSRF vérifié
// par GLPI ; estimation désactivée : rien n'est enregistré.
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskFinancialEstimate;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialEstimateSettings;

Session::checkRight(Risk::$rightname, READ);

if (!isset($_POST['save_financial_estimate'])) {
    Html::redirect(Risk::getSearchURL());
}

Session::checkRight(Risk::$rightname, UPDATE);
$riskId = (int) ($_POST['id'] ?? 0);
$risk = new Risk();
$risk->check($riskId, UPDATE);
if (!FinancialEstimateSettings::enabled()) {
    Session::addMessageAfterRedirect(
        htmlescape(__('The financial estimate of the risks is disabled.', 'grcmanager')),
        false,
        ERROR
    );
} else {
    RiskFinancialEstimate::save($risk, $_POST);
}

Html::redirect(Risk::getFormURLWithID($riskId) . '&forcetab=' . rawurlencode(RiskFinancialEstimate::class . '$1'));
