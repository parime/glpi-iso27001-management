<?php

/**
 * Issue #882 : politique piégée à blocs conditionnels (bloc affiché, bloc masqué, repère orphelin) et
 * texte figé à l'approbation piégé : aperçu des blocs, texte rendu, onglet Approbation.
 * Fragment inclus par tests/security/setup.php xss.
 */

$out['policy_conditional'] = $insert('policies', [
    'title'         => $canary,
    'description'   => $canary . "\n[[if framework:iso27001]]\n" . $canary . "\n[[endif]]\n"
        . "[[if not framework:iso27001]]\n" . $canary . "\n[[endif]]\n[[endif]]",
    'version'       => '1.0',
    'status'        => 'approved',
    'approval_date' => date('Y-m-d'),
    'approved_text' => $canary,
]);
