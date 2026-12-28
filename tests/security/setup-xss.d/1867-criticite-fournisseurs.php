<?php

/**
 * Issue #1867 : motif de surcharge et pièce de sécurité piégés du fournisseur de l'entité A. Fragment
 * inclus par tests/security/setup.php xss, vérifié par xss-check.d/1867-criticite-fournisseurs.sh.
 */

use GlpiPlugin\Grcmanager\Install\SupplierCriticalityTables;

$DB->update(
    SupplierCriticalityTables::CRITICALITIES,
    ['override_reason' => $canary],
    ['suppliers_id' => (int) $ids['supplier_criticality_A']]
);
$update('suppliercertifications', [
    'name'    => $canary,
    'issuer'  => $canary,
    'number'  => $canary,
    'scope'   => $canary,
    'service' => $canary,
    'comment' => $canary,
], (int) $ids['supplier_certification_A']);
