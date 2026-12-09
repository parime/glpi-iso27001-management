<?php

/**
 * Issue #1429 : politique piégée à blocs de module et d'entité : aperçu par entité, libellés des
 * entités, texte rendu.
 * Fragment inclus par tests/security/setup.php xss.
 */

$out['policy_entity_block'] = $insert('policies', [
    'title'       => $canary,
    'entities_id' => (int) $ids['a'],
    'description' => $canary . "\n[[if entity_tree:" . (int) $ids['a'] . "]]\n" . $canary . "\n[[endif]]\n"
        . "[[if not module:trust_center]]\n" . $canary . "\n[[endif]]",
    'version'     => '1.0',
    'status'      => 'draft',
]);
