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

use GlpiPlugin\Grcmanager\ImportJournal;
use GlpiPlugin\Grcmanager\ImportRecorder;
use GlpiPlugin\Grcmanager\Services\Control\ControlCsvImportService;
use GlpiPlugin\Grcmanager\Services\Export\Csv;

// ROADMAP.md "Version 1.5" (import/export de la SoA au format standard) : contrairement au CSV
// natif de Search::showList() (colonne "Contrôle" combinant code+intitulé, libellés non pensés
// pour un aller-retour), ce contrôleur produit/lit un CSV dédié dont les colonnes sont conçues
// pour être réimportées telles quelles.
$applicabilities = \GlpiPlugin\Grcmanager\Control::getApplicabilities();
$implementationStatuses = \GlpiPlugin\Grcmanager\Control::getImplementationStatuses();

if (($_GET['action'] ?? '') === 'export') {
    Session::checkRight(\GlpiPlugin\Grcmanager\Control::$rightname, READ);

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="soa-annexe-a-' . date('Y-m-d') . '.csv"');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
    // Issue #536 : SoA suivie par l'entité active. Issue #609 : lignes construites par
    // Control::csvExportRows(), testée avec la base.
    foreach (\GlpiPlugin\Grcmanager\Control::csvExportRows() as $line) {
        fputcsv($out, Csv::neutralizeRow($line), ';');
    }

    fclose($out);
    exit;
}

Session::checkRight(\GlpiPlugin\Grcmanager\Control::$rightname, READ);

$importResult = null;

if (isset($_POST['import'])) {
    Session::checkRight(\GlpiPlugin\Grcmanager\Control::$rightname, UPDATE);

    $uploadError = $_FILES['soa_file']['error'] ?? UPLOAD_ERR_NO_FILE;

    if ($uploadError !== UPLOAD_ERR_OK || !is_uploaded_file($_FILES['soa_file']['tmp_name'])) {
        Session::addMessageAfterRedirect(
            __('No valid file was uploaded.', 'grcmanager'),
            false,
            ERROR
        );
    } else {
        $rows = [];
        $handle = fopen($_FILES['soa_file']['tmp_name'], 'r');
        $header = fgetcsv($handle, 0, ';');

        $header = $header === false ? false : ControlCsvImportService::normalizeHeaders($header);

        while (($line = fgetcsv($handle, 0, ';')) !== false) {
            if ($header === false || count($line) !== count($header)) {
                continue;
            }
            $rows[] = array_combine($header, $line);
        }
        fclose($handle);

        global $DB;
        $existingCodes = [];
        // Issue #536 : SoA suivie par l'entité active.
        $existingCodes = array_keys(\GlpiPlugin\Grcmanager\EntityPerimeter::controlIdsByCode());

        $result = ControlCsvImportService::process(
            $rows,
            $existingCodes,
            $applicabilities,
            $implementationStatuses
        );

        $controls = [];
        $codes = \GlpiPlugin\Grcmanager\EntityPerimeter::controlIdsByCode();
        foreach ($result['valid'] as $validRow) {
            $controls[] = (int) ($codes[$validRow['code']] ?? 0);
        }
        // Journal des imports : les valeurs remplacées sont gardées pour pouvoir annuler.
        $recorder = new ImportRecorder(\GlpiPlugin\Grcmanager\Control::class);
        $recorder->watch(\GlpiPlugin\Grcmanager\Control::class, $controls);
        // Par CommonDBTM::update() et non un UPDATE brut : l'historique de chaque mesure garde qui
        // a changé l'applicabilité ou la justification par l'import (preuve d'audit de la SoA).
        foreach ($result['valid'] as $validRow) {
            $control = new \GlpiPlugin\Grcmanager\Control();
            // Issue #536 : mesure de la SoA suivie par l'entité active, modifiable dans cette entité.
            if (
                !$control->getFromDBByCrit(
                    ['code' => $validRow['code']] + \GlpiPlugin\Grcmanager\EntityPerimeter::controlCriteria()
                )
                || !$control->can($control->getID(), UPDATE)
            ) {
                continue;
            }
            $control->update([
                'id'                    => $control->getID(),
                'applicability'         => $validRow['applicability'],
                'implementation_status' => $validRow['implementation_status'],
                'justification'         => $validRow['justification'],
                'is_reviewed'           => 1,
            ]);
        }
        $recorder->collect(\GlpiPlugin\Grcmanager\Control::class, $controls);
        $recorder->save(basename((string) $_FILES['soa_file']['name']));

        $reasonLabels = [
            ControlCsvImportService::REASON_UNKNOWN_CODE            =>
                __('Code unknown in the Annex A catalogue.', 'grcmanager'),
            ControlCsvImportService::REASON_UNKNOWN_APPLICABILITY   =>
                __('Unrecognized applicability value.', 'grcmanager'),
            ControlCsvImportService::REASON_UNKNOWN_STATUS          =>
                __('Unrecognized implementation status value.', 'grcmanager'),
            ControlCsvImportService::REASON_MISSING_JUSTIFICATION   =>
                __('Justification required: this control is not fully applicable.', 'grcmanager'),
        ];

        // Un fichier vide, non-CSV, ou dont l'en-tête ne compte pas exactement les colonnes
        // attendues produit silencieusement 0 ligne exploitable (ni mise à jour, ni rejet à
        // afficher) : distingué explicitement d'un import normal à 0 changement, pour ne jamais
        // laisser un utilisateur croire que son fichier a été traité avec succès alors qu'il n'a
        // pas été lu du tout.
        $importResult = [
            'updated_count'   => count($result['valid']),
            'rejected_count'  => count($result['rejected']),
            'no_rows_found'   => count($rows) === 0,
            'rejected'        => array_map(
                static fn (array $r) => ['code' => $r['code'], 'reason' => $reasonLabels[$r['reason']] ?? $r['reason']],
                $result['rejected']
            ),
        ];
    }
}

\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\Control::class,
    __('CSV import/export: Annex A', 'grcmanager')
);

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/control_csv.html.twig', [
    'can_edit'      => Session::haveRight(\GlpiPlugin\Grcmanager\Control::$rightname, UPDATE),
    'import_result' => $importResult,
    'journal'       => ImportJournal::latest(\GlpiPlugin\Grcmanager\Control::class),
]);

Html::footer();
