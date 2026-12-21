<?php

/**
 * Issue #1688 : une menace STRIDE et une revue de l'analyse pour l'application de A et celle de B.
 * Fragment inclus par tests/security/setup.php (jeu de données) ; rejouable sans doublon.
 */

foreach (['A', 'B'] as $suffix) {
    $appliance = (int) $ids['appliance_' . $suffix];
    if (countElementsInTable('glpi_plugin_grcmanager_threats', ['appliances_id' => $appliance]) === 0) {
        $DB->insert('glpi_plugin_grcmanager_threats', [
            'appliances_id' => $appliance, 'component' => 'API ' . $suffix, 'category' => 'tampering',
            'description' => 'Menace STRIDE securite ' . $suffix, 'mitigation' => 'Signature des messages',
            'status' => 'planned', 'users_id' => 2, 'date_creation' => date('Y-m-d H:i:s'),
            'date_mod' => date('Y-m-d H:i:s'),
        ]);
        $DB->insert('glpi_plugin_grcmanager_threatreviews', [
            'appliances_id' => $appliance, 'users_id' => 2, 'date_review' => date('Y-m-d H:i:s'),
            'comment' => 'Revue STRIDE ' . $suffix, 'threat_count' => 1, 'open_count' => 1,
        ]);
    }
}
