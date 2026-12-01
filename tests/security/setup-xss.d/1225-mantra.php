<?php

/**
 * Issue #1225 : adresse Mantra piegee sur une personne non rapprochee de A (liste « adresses Mantra
 * sans utilisateur GLPI »). Fragment inclus par tests/security/setup.php xss.
 */

$out['mantra_unmatched'] = $insert('mantrausers', [
    'entities_id'    => (int) $ids['a'],
    'is_recursive'   => 0,
    'users_id'       => 0,
    'identifier'     => mb_substr($canary, 0, 250),
    'mantra_user_id' => 91227,
    'status'         => 'on_track',
]);
