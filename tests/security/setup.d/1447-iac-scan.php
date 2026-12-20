<?php

/**
 * Issue #1447 : rapport d'analyse d'infrastructure as code (KICS) importé pour l'application de A et
 * celle de B, avec un constat ouvert chacun. Fragment inclus par tests/security/setup.php (jeu de
 * données) ; rejouable sans doublon.
 */

foreach (['A', 'B'] as $suffix) {
    $appliance = (int) $ids['appliance_' . $suffix];
    $pair = ['appliances_id' => $appliance, 'tool' => 'kics'];
    if (countElementsInTable('glpi_plugin_grcmanager_iacimports', $pair) === 0) {
        $DB->insert('glpi_plugin_grcmanager_iacimports', $pair + [
            'tool_label' => 'KICS development', 'file_name' => 'kics-securite-' . $suffix . '.json',
            'file_hash' => hash('sha256', 'iac-securite-' . $suffix), 'scan_date' => date('Y-m-d H:i:s'),
            'finding_count' => 1, 'new_count' => 1, 'date_import' => date('Y-m-d H:i:s'),
        ]);
        $import = (int) $DB->insertId();
        $DB->insert('glpi_plugin_grcmanager_iacfindings', $pair + [
            'finding_key' => hash('sha256', 'iac-constat-' . $suffix),
            'rule_id' => 'f81d63d2-c5d7-43a4-a5b5-66717a41c895',
            'title' => 'Constat IaC securite ' . $suffix, 'severity' => 'high', 'file_path' => 'infra/main.tf',
            'resource' => 'exemple_' . strtolower($suffix), 'line' => 12, 'status' => 'open',
            'first_seen' => date('Y-m-d H:i:s'), 'last_seen' => date('Y-m-d H:i:s'),
            'first_import_id' => $import, 'last_import_id' => $import,
        ]);
    }
}
