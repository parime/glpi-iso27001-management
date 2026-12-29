<?php

/**
 * Issue #1956 : formation en attente de glpi, titre, description et lieu piégés, et une autre dont le
 * « lien » est un javascript: (jamais cliquable) : encart de l'accueil et « Mes formations ».
 * Fragment inclus par tests/security/setup.php xss.
 */

foreach ([$canary, 'javascript:alert(1956)'] as $location) {
    $insert('trainings_users', [
        'plugin_grcmanager_trainings_id' => $insert('trainings', [
            'title' => $canary, 'description' => $canary, 'location' => $location, 'format' => 'e_learning',
        ]),
        'users_id' => 2, 'completion_status' => 'pending', 'assessment_result' => 'not_applicable',
    ]);
}
