<?php

/**
 * Issue #1414 : prise de connaissance des responsabilités. Fragment inclus par
 * tests/security/setup.php (jeu de données), rejouable sans doublon.
 *
 * - le compte sans droit et le lecteur réalisent ou sont informés de l'activité de A : chacun voit
 *   la sienne dans « Mon espace GRC » et la confirme, sans droit sur le plugin ;
 * - le gestionnaire approuve l'activité de B : le compte sans droit ne la voit jamais.
 */

foreach (
    [
        [$ids['responsibility_A'], $noRight, 'responsible'],
        [$ids['responsibility_A'], $reader, 'informed'],
        [$ids['responsibility_B'], $manager, 'accountable'],
    ] as [$activityId, $usersId, $role]
) {
    $insertOnce('glpi_plugin_grcmanager_responsibilityassignments', [
        'plugin_grcmanager_responsibilityactivities_id' => (int) $activityId,
        'itemtype'                                      => 'User',
        'items_id'                                      => (int) $usersId,
        'role'                                          => $role,
    ]);
}
