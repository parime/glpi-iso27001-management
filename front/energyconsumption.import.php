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
use GlpiPlugin\Grcmanager\EnergyConsumption;
use GlpiPlugin\Grcmanager\EnergyUse;

// Issue #1812, lot 3 : import CSV de relevés de consommation d'énergie, simulation d'abord. Norme
// ISO 50001 active et accessible, droit de création de la rubrique « Énergie » ; jeton CSRF vérifié
// par GLPI. Le fichier n'est pas gardé.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(EnergyConsumption::class);
Session::checkRight(EnergyConsumption::RIGHTNAME, CREATE);

$result = null;
$simulate = true;
if (isset($_POST['import'])) {
    $simulate = !empty($_POST['simulate']);
    $file = $_FILES['csv_file'] ?? null;
    $uploaded = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
        && is_uploaded_file((string) $file['tmp_name']) && (int) $file['size'] <= 2 * 1024 * 1024;
    if (!$uploaded) {
        $message = __('Choose a CSV file of 2 MB at most.', 'grcmanager');
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
        Html::redirect(EnergyConsumption::getImportURL());
    }
    $content = (string) file_get_contents((string) $file['tmp_name']);
    if (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }
    $result = EnergyConsumption::importCsv($content, $simulate);
    unset($content);
}

$rows = [];
$energies = EnergyUse::energyLabels();
$units = EnergyConsumption::unitLabels();
foreach ($result['rows'] ?? [] as $row) {
    $skipped = $row['status'] === 'skipped';
    $rows[] = [
        'line'        => (int) $row['line'],
        'period'      => Html::convDate($row['period_start']) . ' - ' . Html::convDate($row['period_end']),
        'energy'      => $energies[$row['energy_type']] ?? '',
        'quantity'    => \GlpiPlugin\Grcmanager\EnvironmentalIndicator::formatNumber((float) $row['quantity'])
            . ' ' . ($units[$row['unit']] ?? ''),
        'kwh'         => \GlpiPlugin\Grcmanager\EnvironmentalIndicator::formatNumber((float) $row['kwh']),
        'use'         => $row['use'],
        'state_class' => $skipped ? 'bg-secondary-subtle text-secondary-emphasis' : 'bg-blue-subtle text-blue-emphasis',
        'state_label' => $skipped
            ? __('Already present', 'grcmanager')
            : ($simulate ? __('To create', 'grcmanager') : __('Created', 'grcmanager')),
    ];
}

$title = __('Import energy consumption readings', 'grcmanager');
\GlpiPlugin\Grcmanager\Menu::header(EnergyConsumption::class, $title, EnergyConsumption::getSearchURL());
TemplateRenderer::getInstance()->display('@grcmanager/energy_consumption_import.html.twig', [
    'title'    => $title,
    'example'  => implode("\n", [
        'debut;fin;energie;quantite;unite;kwh;usage;lieu;materiel;commentaire',
        __(
            '2026-01-01;2026-01-31;electricity;18.4;MWh;;Main server room;Building A > Server room;;Supplier invoice',
            'grcmanager'
        ),
        __(
            '2026-01-01;2026-01-31;natural_gas;2350;m3;24675;Heating of building A;Building A;;Gas invoice',
            'grcmanager'
        ),
    ]),
    'action'   => EnergyConsumption::getImportURL(),
    'list_url' => EnergyConsumption::getSearchURL(),
    'simulate' => $simulate,
    'result'   => $result,
    'total_kwh' => $result === null ? '' : \GlpiPlugin\Grcmanager\EnvironmentalIndicator::formatNumber($result['kwh']),
    'rows'     => $rows,
    'use_header' => EnergyUse::getTypeName(1),
]);

Html::footer();
