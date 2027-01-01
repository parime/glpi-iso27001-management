<?php

/**
 * Issue #1868 : sécurité dans les projets GLPI. Un projet dans A et un dans B, qualifiés au niveau
 * léger. Le gestionnaire et le lecteur de A lisent les projets, le profil général n'en lit aucun.
 * Personne n'est dans le groupe RSSI : aucun profil, même super-administrateur, ne peut viser.
 * Fragment inclus par tests/security/setup.php.
 */

foreach (['Securite ISO - gestionnaire A', 'Securite ISO - lecteur A'] as $name1868) {
    $profile1868 = new Profile();
    if ($profile1868->getFromDBByCrit(['name' => $name1868])) {
        ProfileRight::updateProfileRights((int) $profile1868->getID(), ['project' => Project::READALL]);
    }
}
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['project_1868_' . $suffix] = $add(new Project(), [
        'name'         => 'Projet qualifie securite ' . $suffix,
        'entities_id'  => $entity,
        'is_recursive' => 0,
    ]);
    // Une seule qualification par projet (clé unique) : remise à ce niveau si le gestionnaire l'a modifiée,
    // sinon la création d'une seconde ligne arrêtait setup.php.
    $DB->updateOrInsert(\GlpiPlugin\Grcmanager\Install\ProjectSecurityTables::QUALIFICATIONS, [
        'projects_id'            => (int) $ids['project_1868_' . $suffix],
        'answers'                => (string) json_encode([
            'data_classification' => 'low', 'personal_data' => 'no', 'new_supplier' => 'no',
            'online_service'      => 'no', 'internet_exposed' => 'no', 'continuity' => 'no', 'premises' => 'yes',
        ]),
        'level'                  => 'light',
        'comment'                => 'Contexte securite projet ' . $suffix,
        'users_id_qualification' => 2,
        'date_qualification'     => date('Y-m-d H:i:s'),
    ], ['projects_id' => (int) $ids['project_1868_' . $suffix]]);
}
