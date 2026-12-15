<?php

/**
 * Issue #1494 : champs du modèle de registre de la CNIL piégés sur le traitement piégé, et fiche du
 * DPO de l'entité racine piégée (cadre des acteurs du registre, onglet Personnes de la
 * configuration). Rejouable : la ligne de l'acteur est remplacée. Fragment inclus par
 * tests/security/setup.php xss.
 */

$update('processingactivities', ['sub_purposes' => $canary, 'transfer_documentation' => $canary], $out['processing']);
$DB->delete('glpi_plugin_grcmanager_privacyregisteractors', ['entities_id' => 0, 'role' => 'dpo']);
$insert('privacyregisteractors', [
    'entities_id' => 0, 'role' => 'dpo', 'lastname' => $canary, 'firstname' => $canary, 'company' => $canary,
    'address' => $canary, 'town' => $canary, 'email' => 'dpo@example.org',
]);
