<?php

/**
 * Issue #1783 (lots 2 à 4) : catalogue par type, plein texte, classification, journal de
 * consultation de « Mes politiques ». Fragment inclus par tests/security/setup.php (jeu de données),
 * après setup.d/1783-mes-politiques.php ; lu par access-matrix.d/1783-catalogue-classification.sh.
 *
 * - « Politique fournisseurs 1783 » (interne, diffusée au seul iso-lecteur) : son texte approuvé
 *   contient le mot Motsecret1783, absent de toute autre politique. iso-sans-droit qui le cherche
 *   ne doit rien voir, ni résultat, ni compteur, ni extrait.
 * - « Politique publique 1783 » (PUB-1783), publique, jamais diffusée : visible de tous.
 * - « Politique restreinte 1783 » (RES-1783), restreinte, jamais diffusée : seulement les
 *   gestionnaires (super-admin).
 * - « Politique journalisee 1783 » (LOG-1783), publique, journal de consultation coché : texte
 *   seulement sur sa page de lecture, qui note l'ouverture.
 * Remis dans cet état à chaque passage, sans rien recréer.
 */

$supplierText = 'Texte1783 FRN-1783 : tout Motsecret1783 critique est evalue chaque annee.';
$DB->update('glpi_plugin_grcmanager_policies', [
    'description'     => $supplierText,
    'approved_text'   => $supplierText,
    'policy_type'     => 'information_security',
    'confidentiality' => 'internal',
], ['id' => (int) $ids['library_supplier_policy']]);
$DB->update('glpi_plugin_grcmanager_policies', ['policy_type' => 'information_security'], [
    'id' => (int) $ids['draft_policy'],
]);

$catalogPolicies = [
    'library_public_policy'     => ['Politique publique 1783 securite', 'PUB-1783', 'public', 0, 'health_safety'],
    'library_restricted_policy' => ['Politique restreinte 1783 securite', 'RES-1783', 'restricted', 0, 'governance'],
    'library_logged_policy'     => ['Politique journalisee 1783 securite', 'LOG-1783', 'public', 1, 'human_resources'],
];
foreach ($catalogPolicies as $key => [$title, $code, $confidentiality, $logged, $type]) {
    $text = 'Texte ' . $code . ' de la bibliotheque.';
    $policyId = $add(new \GlpiPlugin\Grcmanager\Policy(), [
        'title'            => $title,
        'description'      => $text,
        'version'          => '1.0',
        'status'           => 'approved',
        'approval_date'    => date('Y-m-d'),
        'entities_id'      => 0,
        'is_recursive'     => 1,
        '_policy_approval' => true,
    ]);
    $DB->update('glpi_plugin_grcmanager_policies', [
        'code'              => $code,
        'approved_text'     => $text,
        'confidentiality'   => $confidentiality,
        'log_consultations' => $logged,
        'policy_type'       => $type,
    ], ['id' => $policyId]);
    $ids[$key] = $policyId;
}
