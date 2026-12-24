<?php

/**
 * Issue #1823 : activité d'un compte. Fragment inclus par tests/security/setup.php (jeu de données).
 *
 * Deux lignes de l'historique natif écrites par le gestionnaire de A, l'une sur l'ordinateur de A,
 * l'autre sur celui de B (que le lecteur de A ne voit pas : comptée, jamais nommée), et un compte
 * de l'entité B seulement (activité refusée au lecteur de A).
 */

$managerLogin = (string) $DB->request([
    'SELECT' => 'name', 'FROM' => 'glpi_users', 'WHERE' => ['id' => (int) $ids['manager']],
])->current()['name'];
foreach (['A', 'B'] as $suffix) {
    $row = [
        'itemtype'      => 'Computer',
        'items_id'      => (int) $ids['computer_' . $suffix],
        'linked_action' => 0,
        'user_name'     => $managerLogin . ' (' . (int) $ids['manager'] . ')',
        'date_mod'      => '2026-01-15 10:00:00',
    ];
    if (countElementsInTable('glpi_logs', $row) === 0) {
        $DB->insert('glpi_logs', $row + [
            'itemtype_link' => '', 'id_search_option' => 1, 'old_value' => 'Ancien nom securite',
            'new_value' => 'PC securite ' . $suffix,
        ]);
    }
}
$ids['user_activity_B'] = $userId('iso-activite-b', $b, 1);
