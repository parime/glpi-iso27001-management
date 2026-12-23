<?php

/**
 * Issue #1783 : bibliothèque « Mes politiques » (front/policylibrary.php). Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1783-bibliotheque-politiques.sh.
 *
 * - « Politique brouillon securite » (setup.d/1555, campagne ouverte dont iso-sans-droit est membre)
 *   reçoit le code POL-SEC-1783 : dans la bibliothèque d'iso-sans-droit, en version 1.0 approuvée ;
 * - « Politique direction securite » : approuvée, diffusée au seul compte glpi (iso-sans-droit n'est
 *   pas dans son public) ;
 * - « Politique retiree securite » : diffusée à iso-sans-droit puis archivée (retirée).
 * Remis dans cet état à chaque passage, sans rien recréer.
 */

$libraryReader = new User();
$libraryReader->getFromDBbyName('iso-sans-droit');
$DB->update('glpi_plugin_grcmanager_policies', ['code' => 'POL-SEC-1783'], ['id' => (int) $ids['draft_policy']]);

$libraryPolicy = static function (
    string $title,
    string $text,
    string $code,
    array $users
) use (
    $add,
    $insertOnce,
    $DB
): array {
    $policyId = $add(new \GlpiPlugin\Grcmanager\Policy(), [
        'title'            => $title,
        'description'      => $text,
        'version'          => '1.0',
        'status'           => 'approved',
        'approval_date'    => date('Y-m-d'),
        // Comme au terme du circuit d'approbation, quel que soit son réglage sur l'instance.
        '_policy_approval' => true,
    ]);
    $DB->update('glpi_plugin_grcmanager_policies', ['code' => $code], ['id' => $policyId]);
    $campaignId = $insertOnce('glpi_plugin_grcmanager_policycampaigns', [
        'plugin_grcmanager_policies_id' => $policyId,
        'version'                       => '1.0',
        'status'                        => 'open',
        'users_id'                      => 2,
        'date_launch'                   => date('Y-m-d H:i:s'),
        'due_date'                      => date('Y-m-d', strtotime('+30 days')),
    ]);
    foreach ($users as $usersId) {
        $insertOnce('glpi_plugin_grcmanager_policycampaigns_users', [
            'plugin_grcmanager_policycampaigns_id' => $campaignId,
            'users_id'                             => $usersId,
            'entities_id'                          => 0,
        ]);
    }

    return [$policyId, $campaignId];
};

[$ids['library_direction_policy']] = $libraryPolicy(
    'Politique direction securite',
    'Texte1783 direction',
    'POL-DIR-1783',
    [2]
);
[$ids['library_retired_policy']] = $libraryPolicy(
    'Politique retiree securite',
    'Texte1783 retire',
    'POL-RET-1783',
    [(int) $libraryReader->getID()]
);
$DB->update('glpi_plugin_grcmanager_policies', ['status' => 'archived'], ['id' => $ids['library_retired_policy']]);
