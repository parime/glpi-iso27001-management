<?php

/**
 * Issue #544 : reponse de la bibliotheque et questionnaire client pieges (nom, textes, mots-cles,
 * cellules du fichier du client), dans l'entite de A, client = fournisseur commun. Fragment inclus
 * par tests/security/setup.php xss.
 */

$out['qanswer_xss'] = $insert('questionnaireanswers', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'question' => $canary, 'answer' => $canary,
    'keywords' => $canary, 'comment' => $canary, 'status' => 'validated', 'version' => 2,
]);
$insert('questionnaireanswerversions', [
    'plugin_grcmanager_questionnaireanswers_id' => $out['qanswer_xss'], 'version' => 1, 'answer' => $canary,
    'status' => 'validated',
]);
$out['cquestionnaire_xss'] = $insert('customerquestionnaires', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'comment' => $canary, 'source_name' => $canary,
    'customer_type' => 'supplier', 'suppliers_id' => (int) $ids['supplier'], 'status' => 'in_progress',
    'source_header' => json_encode([$canary, 'Question', 'Reponse']),
    'column_code' => 0, 'column_section' => -1, 'column_question' => 1, 'column_answer' => 2,
]);
$insert('customerquestionnairequestions', [
    'plugin_grcmanager_customerquestionnaires_id' => $out['cquestionnaire_xss'], 'match_key' => 'c:xss',
    'code' => $canary, 'section' => $canary, 'question' => $canary . ' chiffrement',
    'source_cells' => json_encode([$canary, $canary, '']), 'response' => $canary,
    'plugin_grcmanager_questionnaireanswers_id' => $out['qanswer_xss'], 'answer_version' => 1,
]);
