<?php

/**
 * Issue #1823 : « Activité d'un compte ». Fragment inclus par tests/security/setup.php (jeu de
 * données) ; lu par access-matrix.d/1823-activite-compte.sh.
 *
 * - iso-enquete-1823-a (entité A) et iso-enquete-1823-b (entité B) : comptes examinés ;
 * - iso-enqueteur-1823 (entité A) : droit des registres sensibles en lecture, lecture des
 *   utilisateurs, des ordinateurs et des documents, et droits du cœur « Historique » et « Journaux
 *   du système » : il voit le détail de ce qui est lisible dans A, jamais ce qui est dans B ;
 * - historique natif (glpi_logs) du compte de A : une modification de « PC securite A » et une de
 *   « PC securite B » (valeur Trace1823) ; journal des événements (glpi_events) : une connexion
 *   réussie et une refusée du compte de A.
 * Les lignes du cœur sont écrites telles que GLPI les écrit, et remplacées à chaque passage.
 */

$cible1823 = $profileId('Securite ISO - cible 1823', ['knowbase' => READ]);
$ids['enquete_1823_a'] = $userId('iso-enquete-1823-a', $a, $cible1823);
$ids['enquete_1823_b'] = $userId('iso-enquete-1823-b', $b, $cible1823);
$ids['enqueteur_1823'] = $userId('iso-enqueteur-1823', $a, $profileId('Securite ISO - enqueteur 1823 A', [
    'plugin_grcmanager_sensitive' => READ,
    'user'                        => READ,
    'computer'                    => READ,
    'document'                    => READ,
    'logs'                        => READ,
    'system_logs'                 => READ,
]));

$DB->delete('glpi_logs', ['new_value' => ['LIKE', 'Trace1823%']]);
foreach (['A', 'B'] as $suffix1823) {
    $DB->insert('glpi_logs', [
        'itemtype'      => 'Computer',
        'items_id'      => (int) $ids['computer_' . $suffix1823],
        'linked_action' => 0,
        'user_name'     => 'iso-enquete-1823-a (' . $ids['enquete_1823_a'] . ')',
        'date_mod'      => date('Y-m-d H:i:s'),
        'old_value'     => 'Avant1823',
        'new_value'     => 'Trace1823 ' . $suffix1823,
    ]);
}
$DB->delete('glpi_events', ['message' => ['LIKE', '%iso-enquete-1823-a%']]);
foreach (
    [
        'iso-enquete-1823-a log in from IP 192.0.2.23',
        'Failed login for iso-enquete-1823-a from IP 192.0.2.24',
    ] as $message1823
) {
    $DB->insert('glpi_events', [
        'items_id' => 0,
        'type'     => 'system',
        'date'     => date('Y-m-d H:i:s'),
        'service'  => 'login',
        'level'    => 3,
        'message'  => $message1823,
    ]);
}
