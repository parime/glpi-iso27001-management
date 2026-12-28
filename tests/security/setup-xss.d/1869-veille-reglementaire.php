<?php

/**
 * Issue #1869 : evolution reglementaire piegee dans A (textes, lien, commentaires), son action piegee et
 * publication piegee d'une source publique : registre, tri, fiche, onglet « Actions ».
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$out['regulatorychange_xss'] = $insert('regulatorychanges', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'reference' => $canary, 'authority' => $canary,
    'nature' => 'other', 'url' => 'javascript:' . $canary, 'summary' => $canary, 'impact' => $canary,
    'reason' => $canary, 'status' => 'closed', 'closing_comment' => $canary, 'date_closed' => date('Y-m-d'),
    'users_id_qualification' => 2, 'date_qualification' => date('Y-m-d H:i:s'),
]);
$insert('regulatorychangetasks', [
    'plugin_grcmanager_regulatorychanges_id' => (int) $out['regulatorychange_xss'], 'entities_id' => (int) $ids['a'],
    'area' => 'other', 'name' => $canary, 'status' => 'justified', 'justification' => $canary,
]);
$insert('regulatoryfeeditems', [
    'source' => 'cnil', 'hash' => hash('sha256', $canary), 'name' => $canary, 'summary' => $canary,
    'link' => 'javascript:' . $canary, 'status' => 'new', 'published' => date('Y-m-d'), 'last_seen' => date('Y-m-d'),
]);
