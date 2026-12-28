<?php

/**
 * Issue #1898 : traitement et analyse d'intérêt légitime piégés, pour l'onglet de la fiche. Fragment inclus
 * par tests/security/setup.php xss.
 */

$out['lia_activity_xss'] = $insert('processingactivities', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'purpose' => $canary, 'status' => 'active',
    'legal_basis' => 'legitimate_interests', 'data_subjects' => '[]', 'data_categories' => '[]',
    'sensitive_data' => '[]',
]);
$insert('legitimateinterests', [
    'plugin_grcmanager_processingactivities_id' => (int) $out['lia_activity_xss'],
    'answers'                                   => (string) json_encode([
        'interest' => $canary, 'alternatives' => $canary, 'impact' => $canary,
    ]),
    'safeguards'                                => $canary,
    'conclusion_detail'                         => $canary,
    'dpo_opinion'                               => $canary,
]);
