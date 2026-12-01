<?php

/**
 * Issue #1181 : taxonomie hiérarchique des risques. Fragment inclus par tests/security/setup.php
 * (jeu de donnees).
 *
 * - une famille ajoutee et une sous-categorie (taxonomie commune a toutes les entites, registre
 *   sensible) ;
 * - un risque de cette sous-categorie dans A et un dans B : la page d'appetence ne compte que les
 *   risques des entites de la session.
 */

$ids['taxonomy_family'] = $add(new \GlpiPlugin\Grcmanager\RiskCategory(), [
    'name' => 'Famille securite taxonomie',
    'code' => 'FST',
]);
$ids['taxonomy_sub'] = $add(new \GlpiPlugin\Grcmanager\RiskCategory(), [
    'name'                                => 'Sous-categorie securite taxonomie',
    'plugin_grcmanager_riskcategories_id' => (int) $ids['taxonomy_family'],
]);
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['taxonomy_risk_' . $suffix] = $add(new \GlpiPlugin\Grcmanager\Risk(), [
        'title'                               => 'Risque taxonomie securite ' . $suffix,
        'entities_id'                         => $entity,
        'plugin_grcmanager_riskcategories_id' => (int) $ids['taxonomy_sub'],
        'probability'                         => 'probable',
        'impact'                              => 'high',
        'velocity'                            => 'weeks',
        'trend'                               => 'increasing',
    ]);
}
