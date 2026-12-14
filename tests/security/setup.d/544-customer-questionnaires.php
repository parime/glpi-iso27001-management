<?php

/**
 * Issue #544 : reponses aux questionnaires des clients. Fragment inclus par tests/security/setup.php
 * (jeu de donnees). Rien ne change le menu (la page suit le seul droit general du plugin) : sans
 * effet sur 1037-menu-sections, charge avant ce fragment.
 *
 * - reponse validee de A et reponse de B (bibliotheque, fiche) ;
 * - questionnaire de A, client = fournisseur commun, avec une question repondue (fiche, onglets,
 *   ecran des reponses, export) ; questionnaire de B, meme client (jamais montre aux profils de A).
 */

$ids['qanswer_A'] = $insertOnce('glpi_plugin_grcmanager_questionnaireanswers', [
    'name' => 'Reponse fictive securite A', 'entities_id' => $a, 'status' => 'validated', 'version' => 1,
    'answer' => 'Donnees chiffrees au repos (texte fictif).', 'keywords' => 'chiffrement, repos',
    'review_date' => date('Y-m-d', strtotime('+300 days')),
]);
$ids['qanswer_B'] = $insertOnce('glpi_plugin_grcmanager_questionnaireanswers', [
    'name' => 'Reponse fictive securite B', 'entities_id' => $b, 'status' => 'validated', 'version' => 1,
    'answer' => 'Texte fictif de B.', 'keywords' => 'sauvegarde',
]);
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['cquestionnaire_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_customerquestionnaires', [
        'name' => 'Questionnaire client fictif securite ' . $suffix, 'entities_id' => $entity,
        'customer_type' => 'supplier', 'suppliers_id' => (int) $ids['supplier'], 'status' => 'in_progress',
        'source_name' => 'client.csv', 'source_header' => '["Ref","Question","Reponse"]',
        'column_code' => 0, 'column_section' => -1, 'column_question' => 1, 'column_answer' => 2,
    ]);
    $ids['cquestion_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_customerquestionnairequestions', [
        'plugin_grcmanager_customerquestionnaires_id' => $ids['cquestionnaire_' . $suffix],
        'match_key' => 'c:1', 'code' => '1', 'position' => 10,
        'question' => 'Les donnees sont-elles chiffrees au repos ? (fictif ' . $suffix . ')',
        'source_cells' => '["1","Question fictive",""]', 'response' => 'Reponse donnee fictive ' . $suffix,
    ]);
}
