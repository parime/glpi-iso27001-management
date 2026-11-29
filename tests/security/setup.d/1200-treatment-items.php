<?php

/**
 * Issue #1200 : projet GLPI, politique et procedure comme elements du plan de traitement d'un
 * risque. Fragment inclus par tests/security/setup.php (jeu de donnees).
 *
 * Deux risques a reduire (le plan de traitement n'est montre que pour « reduire » ou
 * « transferer ») : un projet dans A relie au risque de A, un projet dans B relie au risque de B ;
 * la politique de A (globale) est reliee aux deux risques : l'onglet « Risques traites » de la
 * politique ne montre le risque de B qu'aux profils qui voient B.
 */

$projects1200 = ['project_1200_A' => ['A', $a, 'treatment_risk_A'], 'project_1200_B' => ['B', $b, 'treatment_risk_B']];
foreach ($projects1200 as $key => [$suffix, $entity, $riskKey]) {
    $ids[$riskKey] = $add(new \GlpiPlugin\Grcmanager\Risk(), [
        'title'       => 'Risque traite securite ' . $suffix,
        'entities_id' => $entity,
        'probability' => 'probable',
        'impact'      => 'high',
        'treatment'   => 'mitigate',
        'status'      => 'in_treatment',
    ]);
    $ids[$key] = $add(new Project(), [
        'name'         => 'Projet traitement securite ' . $suffix,
        'entities_id'  => $entity,
        'is_recursive' => 0,
        'percent_done' => 40,
    ]);
    $ids[$key . '_action'] = $add(new \GlpiPlugin\Grcmanager\RiskTreatmentAction(), [
        'plugin_grcmanager_risks_id' => (int) $ids[$riskKey],
        'itemtype'                   => 'Project',
        'items_id'                   => (int) $ids[$key],
        'description'                => 'Traitement par projet securite ' . $suffix,
        'users_id'                   => 2,
    ]);
    $ids['policy_1200_action_' . $suffix] = $add(new \GlpiPlugin\Grcmanager\RiskTreatmentAction(), [
        'plugin_grcmanager_risks_id' => (int) $ids[$riskKey],
        'itemtype'                   => \GlpiPlugin\Grcmanager\Policy::class,
        'items_id'                   => (int) $ids['policy_A'],
        'description'                => 'Traitement par politique securite ' . $suffix,
        'users_id'                   => 2,
    ]);
}
