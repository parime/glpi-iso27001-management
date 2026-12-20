<?php

/**
 * Issue #1507 (lot 6) : satisfaction des clients (ISO 9001, 9.1.2). Fragment inclus par
 * tests/security/setup.php, lu par access-matrix.d/1507-satisfaction-client.sh et
 * xss-check.d/1507-satisfaction-client.sh.
 *
 * - une réclamation dans l'entité A (« Retour client A ») et une dans l'entité B.
 * Les comptes iso-sortie-nc, iso-sortie-nc-sans-norme et iso-sortie-nc-sans-rubrique du fragment
 * 1507-elements-non-conformes.php (rubrique « Qualité » et accès ISO 9001, ou l'un des deux) servent
 * aussi à cette page : mêmes droits exigés. Rien n'est créé au second passage.
 */

use GlpiPlugin\Grcmanager\Install\CustomerFeedbackTables;

foreach (['A' => $a, 'B' => $b] as $suffixFeedback1507 => $entityFeedback1507) {
    $ids['customer_feedback_' . $suffixFeedback1507] = $insertOnce(CustomerFeedbackTables::TABLE, [
        'entities_id'   => $entityFeedback1507,
        'name'          => 'Retour client ' . $suffixFeedback1507,
        'feedback_type' => 'complaint',
        'customer'      => 'Client 1507-' . $suffixFeedback1507,
        'feedback_date' => '2020-01-01',
        'status'        => 'new',
    ]);
}
