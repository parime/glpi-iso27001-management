<?php

/**
 * Issue #1201 : vue personnelle des colonnes du registre des risques pour les profils de la matrice
 * (gestionnaire et lecteur de A, profil sans droit, profil sans registres sensibles), avec la
 * référence externe (16) et l'entité (80), absentes des colonnes par défaut. Fragment inclus par
 * tests/security/setup.php, lu par access-matrix.d/1201-display-preferences.sh : la liste montre
 * ces colonnes, sans jamais ouvrir l'accès à la page ni aux risques de l'entité B.
 * Rien n'est recréé quand le jeu de données est relancé.
 */

$riskType    = \GlpiPlugin\Grcmanager\Risk::class;
$riskColumns = [...\GlpiPlugin\Grcmanager\Services\DefaultSearchColumns::COLUMNS[$riskType], 16, 80];
foreach ([$manager, $reader, $noRight, $general] as $prefUserId) {
    $prefWhere = ['itemtype' => $riskType, 'users_id' => $prefUserId, 'interface' => 'central'];
    if (countElementsInTable('glpi_displaypreferences', $prefWhere) > 0) {
        continue;
    }
    foreach ($riskColumns as $prefRank => $prefNum) {
        $DB->insert('glpi_displaypreferences', $prefWhere + ['num' => $prefNum, 'rank' => $prefRank + 1]);
    }
}
