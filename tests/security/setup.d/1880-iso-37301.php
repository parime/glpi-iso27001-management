<?php

/**
 * Issue #1880 : ISO 37301. Fragment inclus par tests/security/setup.php, lu par
 * access-matrix.d/1880-iso-37301.sh et xss-check.d/1880-iso-37301.sh.
 *
 * - évaluation de l'exigence 4.5 par les entités A (« Evaluation conformite A ») et B ;
 * - iso-conformite : rubrique « Conformité » et accès ISO 37301, entité A, sans registre des
 *   obligations, des risques ni des alertes ;
 * - iso-conformite-lecture : même accès, en lecture seule ;
 * - iso-conformite-sans-norme : rubrique sans l'accès à la norme.
 * La norme reste inactive dans le jeu de données : le fragment de la matrice l'active le temps de ses
 * contrôles. Rien n'est créé au second passage.
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\StandardAssessmentTables;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;

foreach (['A' => $a, 'B' => $b] as $suffix1880 => $entity1880) {
    $ids['entity_1880_' . $suffix1880] = (int) $entity1880;
    $key1880 = ['entities_id' => $entity1880, 'standard' => 'iso37301', 'code' => '4.5'];
    $DB->updateOrInsert(StandardAssessmentTables::TABLE, $key1880 + [
        'status'   => 'partial',
        'comment'  => 'Evaluation conformite ' . $suffix1880,
        'date_mod' => '2026-01-15 09:00:00',
    ], $key1880);
    $ids['standard_assessment_' . $suffix1880] = (int) $DB->request([
        'FROM' => StandardAssessmentTables::TABLE, 'WHERE' => $key1880,
    ])->current()['id'];
}

$rights1880 = static fn (array $granted): array => $granted + array_fill_keys(SectionRights::names(), 0)
    + array_fill_keys(StandardRights::names(), 0) + [
        Installer::RIGHT_NAME      => 0,
        Installer::SENSITIVE_RIGHT => 0,
        Installer::GDPR_RIGHT      => 0,
    ];
$accounts1880 = [
    'iso-conformite'            => [SectionRights::COMPLIANCE => ALLSTANDARDRIGHT, StandardRights::ISO37301 => READ],
    'iso-conformite-lecture'    => [SectionRights::COMPLIANCE => READ, StandardRights::ISO37301 => READ],
    'iso-conformite-sans-norme' => [SectionRights::COMPLIANCE => ALLSTANDARDRIGHT],
];
foreach ($accounts1880 as $login1880 => $granted1880) {
    $user1880 = $userId($login1880, $a, $profileId('Securite ISO - ' . $login1880, $rights1880($granted1880)));
    $ids['user_' . str_replace('-', '_', $login1880)] = $user1880;
    $DB->update(
        'glpi_users',
        ['realname' => 'Conformite fictif', 'firstname' => $login1880],
        ['id' => $user1880]
    );
}
