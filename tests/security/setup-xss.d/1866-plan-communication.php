<?php

/**
 * Issue #1866 : communication piegee dans A (sujet, contenu, public) et son occurrence piegee (compte
 * rendu) : registre, fiche, onglet, page de l'occurrence.
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$out['ismscommunication_xss'] = $insert('ismscommunications', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'content' => $canary, 'audience' => $canary,
    'users_id' => 2, 'channel' => 'meeting', 'is_active' => 0,
]);
$out['ismscommunicationoccurrence_xss'] = $insert('ismscommunicationoccurrences', [
    'plugin_grcmanager_ismscommunications_id' => (int) $out['ismscommunication_xss'],
    'entities_id' => (int) $ids['a'], 'date_due' => date('Y-m-d'), 'status' => 'open', 'comment' => $canary,
]);
