<?php

/**
 * Issue #1868 : projet, application liée, commentaire de qualification et motif de visa piégés, pour
 * l'onglet « Sécurité » du projet et la preuve de la mesure A.5.8. Fragment inclus par
 * tests/security/setup.php xss.
 */

$DB->insert('glpi_projects', [
    'name'          => $canary,
    'entities_id'   => (int) $ids['a'],
    'is_recursive'  => 0,
    'date_creation' => date('Y-m-d H:i:s'),
]);
$out['project_1868'] = (int) $DB->insertId();
$DB->insert('glpi_appliances', ['name' => $canary, 'entities_id' => (int) $ids['a'], 'is_recursive' => 0]);
$insert('projectsecurities', [
    'projects_id'            => $out['project_1868'],
    'answers'                => (string) json_encode([
        'data_classification' => 'low', 'personal_data' => 'no', 'new_supplier' => 'no',
        'online_service'      => 'yes', 'internet_exposed' => 'no', 'continuity' => 'no', 'premises' => 'no',
    ]),
    'level'                  => 'light',
    'comment'                => $canary,
    'users_id_qualification' => 2,
    'date_qualification'     => date('Y-m-d H:i:s'),
    'appliances_id'          => (int) $DB->insertId(),
]);
$insert('projectsecuritydecisions', [
    'projects_id'   => $out['project_1868'],
    'gate'          => 'framing',
    'decision'      => 'rejected',
    'comment'       => $canary,
    'users_id'      => 2,
    'date_creation' => date('Y-m-d H:i:s'),
]);
