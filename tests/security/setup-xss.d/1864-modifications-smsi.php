<?php

/**
 * Issue #1864 : modification du SMSI piegee dans A (objet, description, consequences, commentaire
 * d'approbation, revue), et sa tache de mise a jour piegee (nom, justification) : registre, fiche,
 * onglet « Analyse d'impact ».
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$out['ismschange_xss'] = $insert('ismschanges', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'description' => $canary, 'consequences' => $canary,
    'integrity' => $canary, 'resources' => $canary, 'reason' => 'other', 'status' => 'abandoned',
    'users_id_requester' => 2, 'users_id_approval' => 2, 'date_approval' => date('Y-m-d H:i:s'),
    'approval_comment' => $canary,
]);
$insert('ismschangetasks', [
    'plugin_grcmanager_ismschanges_id' => (int) $out['ismschange_xss'], 'entities_id' => (int) $ids['a'],
    'area' => 'other', 'name' => $canary, 'status' => 'justified', 'justification' => $canary,
]);
