<?php

/**
 * Issue #1783 (lots 2 à 4) : type piégé (catalogue, filtre, badge) et texte approuvé piégé (extrait
 * de la recherche plein texte) de la politique piégée, diffusée à glpi ; une ligne de journal de
 * consultation au nom de glpi (onglet de la politique). Journal non coché : l'extrait reste affiché.
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$update('policies', [
    'policy_type'       => $canary,
    'approved_text'     => 'Avant ' . $canary . ' xsscherche1783 ' . $canary . ' apres',
    'confidentiality'   => 'restricted',
], (int) $out['policy']);
$consultations = ['plugin_grcmanager_policies_id' => (int) $out['policy']];
if (countElementsInTable('glpi_plugin_grcmanager_policyconsultations', $consultations) === 0) {
    $insert('policyconsultations', [
        'plugin_grcmanager_policies_id' => (int) $out['policy'],
        'users_id'                      => 2,
        'version'                       => '1.0',
        'date_consultation'             => date('Y-m-d H:i:s'),
    ]);
}
