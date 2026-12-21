<?php

/**
 * Issue #1507 (lot 7) : évaluation qualité piégée (conditions, commentaire) du fournisseur de l'entité A.
 * Fragment inclus par tests/security/setup.php xss, vérifié par xss-check.d/1507-fournisseurs-qualite.sh
 * (liste et onglet « Qualité » du fournisseur).
 */

$update('supplierqualityevaluations', [
    'justification' => $canary,
    'comment'       => $canary,
], (int) $ids['supplier_quality_eval_A']);
