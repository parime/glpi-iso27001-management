<?php

/**
 * Issue #1783 : « Mes politiques ». Fragment inclus par tests/security/setup.php (jeu de données), lu
 * par access-matrix.d/1783-mes-politiques.sh.
 *
 * - « Politique brouillon securite » (setup.d/1555-politique-texte-approuve.php), diffusée à
 *   iso-sans-droit, reçoit le code PSSI-1783 : il la retrouve par ce code.
 * - « Politique fournisseurs 1783 » (code FRN-1783), approuvée, diffusée au seul iso-lecteur :
 *   iso-sans-droit ne doit la voir ni dans ses résultats, ni dans ses compteurs, ni dans ses
 *   suggestions, même en cherchant son code.
 * - « Politique retiree 1783 » (code OLD-1783), retirée (archivée) après sa diffusion à
 *   iso-sans-droit, qui l'avait confirmée : elle n'apparaît plus, l'accusé reste.
 * Remis dans cet état à chaque passage, sans rien recréer.
 */

$libraryReader = new User();
$libraryReader->getFromDBbyName('iso-lecteur');
$libraryNoRight = new User();
$libraryNoRight->getFromDBbyName('iso-sans-droit');

$DB->update('glpi_plugin_grcmanager_policies', ['code' => 'PSSI-1783'], ['id' => (int) $ids['draft_policy']]);

$libraryPolicies = [
    'library_supplier_policy' => ['Politique fournisseurs 1783', 'FRN-1783', 'approved', $libraryReader, null],
    'library_withdrawn_policy' => [
        'Politique retiree 1783', 'OLD-1783', 'archived', $libraryNoRight, date('Y-m-d H:i:s', strtotime('-10 days')),
    ],
];
foreach ($libraryPolicies as $key => [$title, $code, $status, $recipient, $acknowledged]) {
    $policyId = $add(new \GlpiPlugin\Grcmanager\Policy(), [
        'title'            => $title,
        'description'      => 'Texte1783 ' . $code,
        'version'          => '1.0',
        'status'           => $status,
        'approval_date'    => date('Y-m-d'),
        'entities_id'      => 0,
        'is_recursive'     => 1,
        '_policy_approval' => true,
    ]);
    $DB->update('glpi_plugin_grcmanager_policies', ['code' => $code], ['id' => $policyId]);
    $ids[$key] = $policyId;
    $campaignId = $insertOnce('glpi_plugin_grcmanager_policycampaigns', [
        'plugin_grcmanager_policies_id' => $policyId,
        'version'                       => '1.0',
        'status'                        => 'open',
        'users_id'                      => 2,
        'date_launch'                   => date('Y-m-d H:i:s'),
        'due_date'                      => date('Y-m-d', strtotime('+30 days')),
    ]);
    $lineId = $insertOnce('glpi_plugin_grcmanager_policycampaigns_users', [
        'plugin_grcmanager_policycampaigns_id' => $campaignId,
        'users_id'                             => (int) $recipient->getID(),
        'entities_id'                          => $a,
    ]);
    // L'accès suit le public du moment : un groupe dont le destinataire est le seul membre.
    $libraryGroup = $insertOnce('glpi_groups', [
        'name' => 'Destinataires ' . $code, 'completename' => 'Destinataires ' . $code, 'level' => 1,
        'entities_id' => 0, 'is_recursive' => 1,
    ]);
    $insertOnce('glpi_groups_users', ['groups_id' => $libraryGroup, 'users_id' => (int) $recipient->getID()]);
    $insertOnce('glpi_plugin_grcmanager_policyaudiences', [
        'plugin_grcmanager_policies_id' => $policyId, 'itemtype' => 'Group', 'items_id' => $libraryGroup,
    ]);
    if ($acknowledged !== null) {
        $DB->update('glpi_plugin_grcmanager_policycampaigns_users', ['date_acknowledged' => $acknowledged], [
            'id' => $lineId,
        ]);
    }
}
