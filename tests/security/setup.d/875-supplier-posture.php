<?php

/**
 * Issue #875 : posture externe passive des fournisseurs. Fragment inclus par tests/security/setup.php
 * (jeu de données), lu par access-matrix.d/875-supplier-posture.sh : domaine fictif déjà lu pour le
 * fournisseur de A de l'onglet Sécurité (setup.d/1040-supplier-security.php), aucune requête réseau.
 * La fonction est activée (sinon le bloc n'apparaît pas) : la matrice ne clique jamais sur
 * « Vérifier maintenant », aucune connexion n'est donc ouverte.
 */

use GlpiPlugin\Grcmanager\Install\SupplierPostureTables;
use GlpiPlugin\Grcmanager\Services\SupplierPosture\SupplierPostureRules;

$postureSupplier = (int) ($ids['supplier_tab'] ?? 0);
$postureExists = countElementsInTable(SupplierPostureTables::POSTURES, ['suppliers_id' => $postureSupplier]) > 0;
if (!empty($ids['supplier_tab']) && !$postureExists) {
    $DB->insert(SupplierPostureTables::POSTURES, [
        'suppliers_id'  => $ids['supplier_tab'],
        'entities_id'   => $a,
        'domain'        => 'posture-a.example',
        'last_check'    => date('Y-m-d H:i:s'),
        'result'        => (string) json_encode(SupplierPostureRules::analyse(
            ['resolved' => true, 'mx' => ['mx.posture-a.example'], 'txt' => ['v=spf1 +all'],
                'dmarc' => [], 'caa' => []],
            ['status' => 'ok', 'host' => 'www.posture-a.example', 'trusted' => false, 'issuer' => 'Autorite fictive',
                'expires' => date('Y-m-d', strtotime('+200 days')), 'protocol' => 'TLSv1.3'],
            ['status' => 'unavailable', 'expires' => null]
        )),
        'worst'         => 'danger',
        'date_creation' => date('Y-m-d H:i:s'),
        'date_mod'      => date('Y-m-d H:i:s'),
    ]);
}
Config::setConfigurationValues('plugin:grcmanager', [\GlpiPlugin\Grcmanager\SupplierPosture::ENABLED_KEY => 1]);
