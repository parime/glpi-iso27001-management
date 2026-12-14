<?php

/**
 * Issue #1441 : canal de signalement anonyme. Fragment inclus par tests/security/setup.php (jeu de
 * données).
 *
 * - canal ouvert (désactivé par défaut), signalements reçus dans l'entité A ;
 * - droit dédié donné au seul profil « gestionnaire A » (profil limited de la matrice) : le lecteur,
 *   le profil général et le super-admin ne l'ont pas, comme sur une installation neuve ;
 * - un signalement reçu dans A, un dans B (jamais montré au gestionnaire de A), un clos dans A ;
 *   messages et statut remis à zéro à chaque passage ;
 * - code de suivi du signalement de A recréé à chaque passage (préfixe portal_token_, hors
 *   comparaison) : seule son empreinte est en base ;
 * - compteurs de la limitation de débit vidés.
 */

use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowRules;

\Config::setConfigurationValues('plugin:grcmanager', [
    'whistleblowing_enabled' => 1, 'whistleblowing_entity' => $a, 'whistleblowing_intro' => '',
]);
$wbManager = new Profile();
if ($wbManager->getFromDBByCrit(['name' => 'Securite ISO - gestionnaire A'])) {
    ProfileRight::updateProfileRights((int) $wbManager->getID(), [
        'plugin_grcmanager_whistleblowing' => READ | UPDATE | PURGE,
    ]);
}
$DB->delete('glpi_plugin_grcmanager_whistleblowthrottles', ['id' => ['>', 0]]);
$DB->delete('glpi_plugin_grcmanager_whistleblowsalts', ['id' => ['>', 0]]);

$wbReports = [
    'whistleblow_A'      => ['Signalement anonyme securite A', $a, 'received'],
    'whistleblow_B'      => ['Signalement anonyme securite B', $b, 'received'],
    'whistleblow_closed' => ['Signalement anonyme clos securite A', $a, 'closed'],
];
foreach ($wbReports as $key => [$name, $entity, $status]) {
    $code = WhistleblowRules::generateCode();
    $ids[$key] = $insertOnce('glpi_plugin_grcmanager_whistleblowreports', [
        'name' => $name, 'entities_id' => $entity,
    ]);
    $DB->update('glpi_plugin_grcmanager_whistleblowreports', [
        'category'          => 'security',
        'content'           => 'Situation fictive de controle d acces',
        'code_hash'         => WhistleblowRules::hashCode($code),
        'status'            => $status,
        'outcome'           => $status === 'closed' ? 'unsubstantiated' : '',
        'date_acknowledged' => $status === 'closed' ? date('Y-m-d H:i:s') : null,
        'date_feedback'     => $status === 'closed' ? date('Y-m-d H:i:s') : null,
        'date_closed'       => $status === 'closed' ? date('Y-m-d H:i:s') : null,
        'users_id_handler'  => 0,
        'plugin_grcmanager_securityincidents_id' => 0,
        'plugin_grcmanager_risks_id'             => 0,
        'date_creation'     => date('Y-m-d', strtotime('-2 days')),
        'date_mod'          => date('Y-m-d H:i:s'),
    ], ['id' => $ids[$key]]);
    $DB->delete('glpi_plugin_grcmanager_whistleblowmessages', [
        'plugin_grcmanager_whistleblowreports_id' => $ids[$key],
    ]);
    $ids['portal_token_wb_code_' . $key] = WhistleblowRules::formatCode($code);
}
// Signalements envoyés par la page publique pendant la matrice : retirés.
$DB->delete('glpi_plugin_grcmanager_whistleblowreports', ['name' => ['LIKE', '%matrice securite%']]);
