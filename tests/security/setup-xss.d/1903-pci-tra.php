<?php

/**
 * Issue #1903 : analyses de risque ciblées piegees (nom, textes, decision), l'une de la liste, l'autre en
 * approche personnalisee. Fragment inclus par tests/security/setup.php xss.
 */

$pciTrap = [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'assets' => $canary, 'threats' => $canary,
    'likelihood_factors' => $canary, 'impact_factors' => $canary, 'decision' => $canary,
    'justification' => $canary, 'customized_control' => $canary, 'analysis_date' => '2026-01-15',
    'next_review_date' => '2027-01-15', 'users_id_approver' => 2,
    'plugin_grcmanager_risks_id' => (int) $ids['risk'],
];
$out['pcitra_xss'] = $insert('pcitras', $pciTrap + ['tra_type' => 'frequency', 'requirement' => '11.6.1']);
$out['pcitra_custom_xss'] = $insert('pcitras', $pciTrap + ['tra_type' => 'customized', 'requirement' => '8.3.6']);
