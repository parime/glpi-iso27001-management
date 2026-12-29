<?php

/**
 * Issue #1555 : « Politiques à lire » montre le texte figé à la dernière approbation, jamais le
 * brouillon d'une nouvelle version. Fragment inclus par tests/security/setup.php (jeu de données), lu
 * par access-matrix.d/1555-politique-texte-approuve.sh.
 *
 * Politique « Politique brouillon securite » approuvée en version 1.0 (texte figé reconnaissable),
 * campagne de prise de connaissance ouverte dont iso-sans-droit (aucun droit sur le plugin) est
 * membre, puis politique repassée en brouillon 2.0 avec un autre texte. Remis dans cet état à chaque
 * passage, sans rien recréer.
 */

$draftReader = new User();
$draftReader->getFromDBbyName('iso-sans-droit');
$draftPolicy = $add(new \GlpiPlugin\Grcmanager\Policy(), [
    'title'         => 'Politique brouillon securite',
    'description'   => 'Texte1555 approuve',
    'version'       => '1.0',
    'status'        => 'approved',
    'approval_date' => date('Y-m-d'),
    'entities_id'   => 0,
    'is_recursive'  => 1,
    // Comme au terme du circuit d'approbation, quel que soit son réglage sur l'instance.
    '_policy_approval' => true,
]);
$ids['draft_policy'] = $draftPolicy;
$ids['draft_policy_campaign'] = $insertOnce('glpi_plugin_grcmanager_policycampaigns', [
    'plugin_grcmanager_policies_id' => $draftPolicy,
    'version'                       => '1.0',
    'status'                        => 'open',
    'users_id'                      => 2,
    'date_launch'                   => date('Y-m-d H:i:s'),
    'due_date'                      => date('Y-m-d', strtotime('+30 days')),
]);
$insertOnce('glpi_plugin_grcmanager_policycampaigns_users', [
    'plugin_grcmanager_policycampaigns_id' => $ids['draft_policy_campaign'],
    'users_id'                             => (int) $draftReader->getID(),
    'entities_id'                          => $a,
]);
// L'accès suit le public du moment : un groupe dont le lecteur est le seul membre.
$draftGroup = $insertOnce('glpi_groups', [
    'name' => 'Lecteurs politique brouillon 1555', 'completename' => 'Lecteurs politique brouillon 1555',
    'level' => 1, 'entities_id' => 0, 'is_recursive' => 1,
]);
$insertOnce('glpi_groups_users', ['groups_id' => $draftGroup, 'users_id' => (int) $draftReader->getID()]);
$insertOnce('glpi_plugin_grcmanager_policyaudiences', [
    'plugin_grcmanager_policies_id' => $draftPolicy, 'itemtype' => 'Group', 'items_id' => $draftGroup,
]);
// Nouvelle version en préparation : brouillon, texte figé de la version 1.0 conservé.
$DB->update('glpi_plugin_grcmanager_policies', [
    'status'        => 'draft',
    'version'       => '2.0',
    'description'   => 'Brouillon1555 confidentiel',
    'approved_text' => 'Texte1555 approuve',
], ['id' => $draftPolicy]);
