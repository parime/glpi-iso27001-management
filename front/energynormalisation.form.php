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

use GlpiPlugin\Grcmanager\EnergyIndicator;
use GlpiPlugin\Grcmanager\EnergyNormalisation;
use GlpiPlugin\Grcmanager\Services\Export\UploadedCsv;

// Issue #1902 : envois de l'onglet « Référence normalisée » d'un indicateur énergétique (variables,
// valeurs mensuelles, import CSV, validation, changement majeur). Norme ISO 50001 active et accessible,
// droit de la rubrique « Énergie », puis droit de modifier CET indicateur dans son entité (check) pour
// chaque écriture. Jeton CSRF vérifié par GLPI. Sans envoi, la page mène à la liste des indicateurs.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnergyIndicator::class);
Session::checkRight(EnergyIndicator::RIGHTNAME, READ);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Html::redirect(EnergyIndicator::getSearchURL());
}

$indicator = new EnergyIndicator();
$indicator->check((int) ($_POST['energyindicators_id'] ?? 0), UPDATE);

if (isset($_POST['add_variable'])) {
    EnergyNormalisation::addVariable($indicator, $_POST['name'] ?? '', $_POST['unit'] ?? '');
} elseif (isset($_POST['delete_variable'])) {
    EnergyNormalisation::deleteVariable($indicator, (int) $_POST['delete_variable']);
} elseif (isset($_POST['save_month'])) {
    $values = $_POST['values'] ?? [];
    EnergyNormalisation::saveMonth($indicator, $_POST['month'] ?? '', is_array($values) ? $values : []);
} elseif (isset($_POST['delete_month'])) {
    EnergyNormalisation::deleteMonth($indicator, $_POST['delete_month']);
} elseif (isset($_POST['import_values'])) {
    $content = UploadedCsv::read('csv_file');
    if ($content === null) {
        $message = __('Choose a CSV file of 2 MB at most.', 'grcmanager');
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
    } else {
        EnergyNormalisation::importCsv($indicator, $content, !empty($_POST['simulate']));
    }
} elseif (isset($_POST['validate_baseline'])) {
    $chosen = $_POST['variables'] ?? [];
    EnergyNormalisation::validate(
        $indicator,
        array_map('intval', is_array($chosen) ? array_values($chosen) : []),
        $_POST['fingerprint'] ?? '',
        $_POST['comment'] ?? ''
    );
} elseif (isset($_POST['report_change'])) {
    EnergyNormalisation::reportChange($indicator, $_POST['change_date'] ?? '', $_POST['change_comment'] ?? '');
}
Html::back();
