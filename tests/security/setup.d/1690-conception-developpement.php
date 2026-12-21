<?php

/**
 * Issue #1690 : registre de conception et développement (ISO 9001, 8.3). Fragment inclus par
 * tests/security/setup.php, lu par access-matrix.d/1690-conception-developpement.sh et
 * xss-check.d/1690-conception-developpement.sh.
 *
 * - un dossier de conception dans l'entité A (« Conception A ») et un dans l'entité B, chacun avec une
 *   revue enregistrée ;
 * - les profils de contrôle sont ceux du fragment setup.d/1507-elements-non-conformes.php
 *   (iso-sortie-nc, iso-sortie-nc-sans-norme, iso-sortie-nc-sans-rubrique) : mêmes droits attendus.
 * Rien n'est créé au second passage : dossiers et enregistrements sont retrouvés.
 */

use GlpiPlugin\Grcmanager\DesignProject;
use GlpiPlugin\Grcmanager\Install\DesignProjectTables;

foreach (['A' => $a, 'B' => $b] as $suffixDesign1690 => $entityDesign1690) {
    $ids['design_' . $suffixDesign1690] = $insertOnce(DesignProjectTables::TABLE, [
        'entities_id'    => $entityDesign1690,
        'name'           => 'Conception ' . $suffixDesign1690,
        'status'         => 'in_progress',
        'planned_stages' => 'Maquette 1690-' . $suffixDesign1690,
    ]);
    $ids['design_record_' . $suffixDesign1690] = $insertOnce(DesignProjectTables::RECORDS, [
        DesignProject::FK => $ids['design_' . $suffixDesign1690],
        'kind'            => 'review',
        'record_date'     => '2020-01-01',
        'summary'         => 'Revue 1690-' . $suffixDesign1690,
        'result'          => 'conform',
    ]);
}
