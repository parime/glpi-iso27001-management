<?php

/**
 * Issue #1891 : formation des utilisateurs d'un systeme d'IA. Un systeme, un groupe et une personne a
 * former dans A et dans B. Le lecteur de A a le droit « Lire les resultats nominatifs » et voit le nom de
 * la personne de A ; le gestionnaire de A et le profil general ne l'ont pas : ils ne voient que des
 * nombres. Fragment inclus par tests/security/setup.php ; systemes propres a ce test (621 est charge
 * apres).
 */

foreach (
    [
        'Securite ISO - lecteur A'                => READ,
        'Securite ISO - gestionnaire A'           => 0,
        'Securite ISO - sans registres sensibles' => 0,
    ] as $name1891 => $right1891
) {
    $profile1891 = new Profile();
    if ($profile1891->getFromDBByCrit(['name' => $name1891])) {
        ProfileRight::updateProfileRights(
            (int) $profile1891->getID(),
            [\GlpiPlugin\Grcmanager\TrainingResultsPrivacy::RIGHT => $right1891]
        );
    }
}
$noRight1891 = $profileId('Securite ISO - sans droit', []);
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['aisystem_1891_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_aisystems', [
        'name' => 'Systeme IA formation securite ' . $suffix, 'entities_id' => $entity, 'org_role' => 'deployer',
        'risk_category' => 'minimal', 'status' => 'approved', 'review_months' => 0,
    ]);
    $group1891 = $add(new Group(), [
        'name' => 'Utilisateurs IA securite ' . $suffix, 'entities_id' => $entity, 'is_recursive' => 0,
    ]);
    $user1891 = $userId('personne-ia-' . strtolower($suffix), $entity, $noRight1891);
    if (countElementsInTable('glpi_groups_users', ['groups_id' => $group1891, 'users_id' => $user1891]) === 0) {
        (new Group_User())->add(['groups_id' => $group1891, 'users_id' => $user1891]);
    }
    $ids['training_1891_' . $suffix] = $add(new \GlpiPlugin\Grcmanager\Training(), [
        'title' => 'Formation IA securite ' . $suffix, 'entities_id' => $entity,
    ]);
    $ids['group_1891_' . $suffix] = $group1891;
    $insertOnce(\GlpiPlugin\Grcmanager\Install\AiLiteracyTables::GROUPS, [
        'plugin_grcmanager_aisystems_id' => (int) $ids['aisystem_1891_' . $suffix],
        'groups_id'                      => $group1891,
        'role'                           => 'user',
    ]);
    $insertOnce(\GlpiPlugin\Grcmanager\Install\AiLiteracyTables::TRAININGS, [
        'plugin_grcmanager_aisystems_id' => (int) $ids['aisystem_1891_' . $suffix],
        'plugin_grcmanager_trainings_id' => (int) $ids['training_1891_' . $suffix],
    ]);
}
