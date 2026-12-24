<?php

/**
 * Issue #1824 : personne fictive de l'entité A (profil Self-Service), désignée comme personne
 * concernée par la demande RGPD de A ; une personne de B désignée sur la demande de B. Fragment inclus
 * par tests/security/setup.php (jeu de données). Rien n'est recréé s'il existe déjà.
 */

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['dsr_subject_' . $suffix] = $userId('iso-rgpd-personne-' . strtolower($suffix), $entity, 1);
    $DB->updateOrInsert(
        'glpi_plugin_grcmanager_datasubjectsubjects',
        ['users_id' => $ids['dsr_subject_' . $suffix]],
        ['plugin_grcmanager_datasubjectrequests_id' => $ids['dsr_' . $suffix]]
    );
}
