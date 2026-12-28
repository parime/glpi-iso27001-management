<?php

/**
 * Issue #1899 : chaque champ texte d'une communication de données piégé (liste, fiche, onglet du ticket).
 * Fragment inclus par tests/security/setup.php xss.
 */

$out['disclosure_xss'] = $insert('datadisclosures', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'recipient_name' => $canary,
    'request_reference' => $canary, 'means' => $canary, 'ground_detail' => $canary, 'data_details' => $canary,
    'decision_reason' => $canary, 'subjects_reason' => $canary, 'customer_name' => $canary,
    'customer_reason' => $canary, 'comment' => $canary, 'data_subjects' => '[]', 'data_categories' => '[]',
    'tickets_id' => (int) $ids['disclosure_ticket'],
]);
