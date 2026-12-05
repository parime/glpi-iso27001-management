<?php

/**
 * Issue #1269 : compte Portainer figé dans la campagne de revue de A, celui de B dans la campagne
 * de B (le plugin Inventaire Docker n'est pas installé : les lignes figées suffisent à afficher
 * l'onglet). Fragment inclus par tests/security/setup.php.
 */

foreach (['A', 'B'] as $suffix) {
    $campaignId = (int) $ids['campaign_' . $suffix];
    $line = [
        'plugin_grcmanager_accessreviews_id' => $campaignId,
        'account'                            => 'Revue conteneurs securite ' . $suffix,
    ];
    $table = 'glpi_plugin_grcmanager_accessreviews_containeraccounts';
    $row = $DB->request(['SELECT' => 'id', 'FROM' => $table, 'WHERE' => $line])->current();
    if ($row === null) {
        $campaign = $DB->request([
            'SELECT' => 'entities_id', 'FROM' => 'glpi_plugin_grcmanager_accessreviews',
            'WHERE'  => ['id' => $campaignId],
        ])->current();
        $DB->insert($table, $line + [
            'platform' => 'portainer', 'source' => 'portainer-securite-' . strtolower($suffix), 'connections_id' => 1,
            'source_date' => date('Y-m-d H:i:s'), 'kind' => 'user', 'is_privileged' => 1, 'role' => 'Administrator',
            'scope' => 'production', 'findings' => json_encode([]), 'severity' => 'high',
            'entities_id' => (int) ($campaign['entities_id'] ?? 0),
            'url' => '/plugins/dockerinventory/front/portaineraccess.php',
            'suggestion' => 'examine', 'reasons' => json_encode(['container_admin']), 'decision' => 'pending',
            'date_creation' => date('Y-m-d H:i:s'),
        ]);
        $ids['container_review_' . $suffix] = (int) $DB->insertId();
    } else {
        $ids['container_review_' . $suffix] = (int) $row['id'];
    }
}
