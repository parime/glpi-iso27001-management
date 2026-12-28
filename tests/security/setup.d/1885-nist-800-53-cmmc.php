<?php

/**
 * Issue #1885 : registres NIST SP 800-53 et CMMC. Fragment inclus par tests/security/setup.php, lu par
 * access-matrix.d/1885-nist-800-53-cmmc.sh. Les deux référentiels sont cochés dès
 * 1037-menu-sections.php (lu avant), pour que la liste des pages du menu soit toujours la même.
 *
 * Évaluation d'une exigence du CMMC par les entités A et B ; aucun catalogue SP 800-53 importé.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('nist_80053', true);
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('cmmc', true);
foreach (['A' => $a, 'B' => $b] as $suffix1885 => $entity1885) {
    $ids['entity_1885_' . $suffix1885] = (int) $entity1885;
    $key1885 = ['entities_id' => $entity1885, 'standard' => 'cmmc', 'code' => 'AC.L1-b.1.i'];
    $DB->updateOrInsert(\GlpiPlugin\Grcmanager\Install\StandardAssessmentTables::TABLE, $key1885 + [
        'status'   => 'non_compliant',
        'comment'  => 'Evaluation CMMC fictive ' . $suffix1885,
        'date_mod' => '2026-01-15 09:00:00',
    ], $key1885);
}
