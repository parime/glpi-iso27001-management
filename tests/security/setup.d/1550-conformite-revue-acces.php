<?php

/**
 * Issue #1550 : écarts de conformité du personnel dans la revue des accès. Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1550-conformite-revue-acces.sh.
 *
 * Campagne ouverte de A « Revue conformite securite » : le compte iso-compte-conformite est confié à
 * iso-sans-droit (aucun droit sur le plugin, pas son responsable). Sa ligne porte une suggestion
 * « à examiner » dont les raisons sont un écart de formation et un écart de prise de connaissance des
 * politiques, avec des titres reconnaissables : le relecteur ne doit voir aucun des deux titres.
 *
 * Rien n'est créé au second passage : campagne, compte et ligne sont retrouvés.
 */

$complianceNoRight = new Profile();
$complianceNoRight->getFromDBByCrit(['name' => 'Securite ISO - sans droit']);
$complianceReviewer = new User();
$complianceReviewer->getFromDBbyName('iso-sans-droit');
$complianceAccount = $userId('iso-compte-conformite', $a, (int) $complianceNoRight->getID());
$DB->update('glpi_users', ['users_id_supervisor' => 0], ['id' => $complianceAccount]);

$complianceCampaign = $add(new \GlpiPlugin\Grcmanager\AccessReview(), [
    'name'                          => 'Revue conformite securite',
    'entities_id'                   => $a,
    'plugin_grcmanager_controls_id' => (int) $ids['control'],
    'date_start'                    => date('Y-m-d'),
    'due_date'                      => date('Y-m-d', strtotime('+30 days')),
]);
$DB->update('glpi_plugin_grcmanager_accessreviews', ['status' => 'open'], ['id' => $complianceCampaign]);
$ids['compliance_campaign'] = $complianceCampaign;
$ids['compliance_line'] = $insertOnce('glpi_plugin_grcmanager_accessreviews_users', [
    'plugin_grcmanager_accessreviews_id' => $complianceCampaign,
    'users_id'                           => $complianceAccount,
    'reviewers_id'                       => (int) $complianceReviewer->getID(),
]);
// Suggestion figée comme au lancement, remise à chaque passage (aucune ligne ajoutée).
$DB->update('glpi_plugin_grcmanager_accessreviews_users', [
    'decision'           => 'pending',
    'suggestion'         => 'examine',
    'suggestion_reasons' => json_encode([
        ['code' => 'compliance_gap', 'params' => [
            'component' => 'training', 'detail' => 'pending', 'titles' => ['Formation1550 confidentielle'],
        ]],
        ['code' => 'compliance_gap', 'params' => [
            'component' => 'policies', 'detail' => 'pending', 'titles' => ['Politique1550 confidentielle'],
        ]],
    ]),
], ['id' => $ids['compliance_line']]);
