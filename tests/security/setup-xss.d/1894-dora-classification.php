<?php

/**
 * Issue #1894 : évaluations DORA de l'incident de A au texte piégé (motif et réponses libres). Fragment
 * inclus par tests/security/setup.php xss ; le référentiel DORA est activé par setup.php.
 */

$texts = [
    'incident' => ['rep_context', 'geo_context', 'data_context'],
    'threat'   => ['threat_description', 'threat_impact', 'threat_actions', 'threat_informed'],
];
foreach ($texts as $kind => $keys) {
    $out['dora_classification_' . $kind] = $insert('doraclassifications', [
        'plugin_grcmanager_securityincidents_id' => (int) $ids['incident_A'], 'kind' => $kind,
        'answers' => (string) json_encode(array_fill_keys($keys, $canary)), 'thresholds' => '{}',
        'proposal' => 'unknown', 'decision' => $kind === 'incident' ? 'not_major' : 'not_significant',
        'justification' => $canary, 'date_creation' => '2026-01-06 10:00:00',
    ]);
}
