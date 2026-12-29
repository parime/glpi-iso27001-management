<?php

/**
 * Issue #1881 : anticorruption. Fragment inclus par tests/security/setup.php, lu par
 * access-matrix.d/1881-anticorruption.sh et xss-check.d/1881-anticorruption.sh.
 *
 * - évaluation de la mesure 17.3 (Sapin II) par les entités A (« Evaluation corruption A ») et B ;
 * - iso-anticorruption : rubrique « Anticorruption » et accès aux deux normes, entité A, sans aucun autre
 *   registre ;
 * - iso-anticorruption-lecture : même accès, en lecture seule ;
 * - iso-anticorruption-sans-norme : rubrique sans l'accès aux normes.
 * Les normes restent inactives dans le jeu de données : le fragment de la matrice les active le temps de
 * ses contrôles. Rien n'est créé au second passage.
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\StandardAssessmentTables;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;

foreach (['A' => $a, 'B' => $b] as $suffix1881 => $entity1881) {
    $ids['entity_1881_' . $suffix1881] = (int) $entity1881;
    $key1881 = ['entities_id' => $entity1881, 'standard' => 'sapin2', 'code' => '17.3'];
    $DB->updateOrInsert(StandardAssessmentTables::TABLE, $key1881 + [
        'status'   => 'partial',
        'comment'  => 'Evaluation corruption ' . $suffix1881,
        'date_mod' => '2026-01-15 09:00:00',
    ], $key1881);
    $ids['bribery_assessment_' . $suffix1881] = (int) $DB->request([
        'FROM' => StandardAssessmentTables::TABLE, 'WHERE' => $key1881,
    ])->current()['id'];
}

$rights1881 = static fn (array $granted): array => $granted + array_fill_keys(SectionRights::names(), 0)
    + array_fill_keys(StandardRights::names(), 0) + [
        Installer::RIGHT_NAME      => 0,
        Installer::SENSITIVE_RIGHT => 0,
        Installer::GDPR_RIGHT      => 0,
    ];
$standards1881 = [StandardRights::ISO37001 => READ, StandardRights::SAPIN2 => READ];
$accounts1881 = [
    'iso-anticorruption'            => [SectionRights::ANTIBRIBERY => ALLSTANDARDRIGHT] + $standards1881,
    'iso-anticorruption-lecture'    => [SectionRights::ANTIBRIBERY => READ] + $standards1881,
    'iso-anticorruption-sans-norme' => [SectionRights::ANTIBRIBERY => ALLSTANDARDRIGHT],
];
foreach ($accounts1881 as $login1881 => $granted1881) {
    $user1881 = $userId($login1881, $a, $profileId('Securite ISO - ' . $login1881, $rights1881($granted1881)));
    $ids['user_' . str_replace('-', '_', $login1881)] = $user1881;
    $DB->update(
        'glpi_users',
        ['realname' => 'Corruption fictif', 'firstname' => $login1881],
        ['id' => $user1881]
    );
}
