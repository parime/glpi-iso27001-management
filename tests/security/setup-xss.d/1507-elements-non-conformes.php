<?php

/**
 * Issue #1507 (lot 5) : élément de sortie non conforme piégé (produit ou service, quantité, description,
 * justification) de l'entité A. Fragment inclus par tests/security/setup.php xss, vérifié par
 * xss-check.d/1507-elements-non-conformes.sh (liste et fiche).
 */

$update('nonconformingoutputs', [
    'name'          => mb_substr($canary, 0, 255),
    'quantity'      => mb_substr($canary, 0, 255),
    'description'   => $canary,
    'justification' => $canary,
], (int) $ids['nc_output_A']);
