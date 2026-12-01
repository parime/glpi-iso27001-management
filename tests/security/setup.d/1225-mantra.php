<?php

/**
 * Issue #1225 : avancement Mantra d'un collaborateur de A et d'un collaborateur de B (en decrochage,
 * donc listes dans « Personnes a accompagner »), lu par la page Personnes et sensibilisation >
 * Sensibilisation (Mantra) et l'onglet de la fiche utilisateur. Fragment inclus par
 * tests/security/setup.php.
 */

$mantraUser = static fn (string $key): int => $insertOnce('glpi_plugin_grcmanager_mantrausers', [
    'entities_id'                => $key === 'A' ? $a : $b,
    'is_recursive'               => 0,
    'users_id'                   => (int) $ids['collab_' . $key],
    'identifier'                 => '',
    'mantra_user_id'             => $key === 'A' ? 91225 : 91226,
    'status'                     => 'drop_off',
    'subscribed_count'           => 4,
    'completed_subscribed_count' => 1,
    'completed_count'            => 1,
    'last_activity_date'         => '2026-01-05',
]);
$ids['mantra_user_A'] = $mantraUser('A');
$ids['mantra_user_B'] = $mantraUser('B');
