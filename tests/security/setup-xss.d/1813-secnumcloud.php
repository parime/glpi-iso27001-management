<?php

/**
 * Issue #1813 : qualification SecNumCloud piégée (service qualifié) sur le fournisseur piégé, écrite
 * sans passer par le formulaire. Fragment inclus par tests/security/setup.php xss.
 */

// Rejouable : une seule qualification par fournisseur.
$DB->delete('glpi_plugin_grcmanager_suppliersecnumclouds', ['suppliers_id' => (int) $out['supplier']]);
$insert('suppliersecnumclouds', [
    'suppliers_id' => (int) $out['supplier'], 'entities_id' => 0, 'is_qualified' => 1,
    'qualification_end' => '2020-01-01', 'service' => mb_substr($canary, 0, 255),
]);
