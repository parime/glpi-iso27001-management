<?php

/**
 * Issue #541 : estimation financiere des risques. Fragment inclus par tests/security/setup.php (jeu
 * de donnees), rejouable sans doublon : la fonctionnalite est activee, les risques de A et de B
 * recoivent une estimation (mises a jour, rien n'est cree) et l'action de traitement du risque de B
 * un cout et une part de la reduction.
 */

\Config::setConfigurationValues('plugin:grcmanager', ['financial_estimate_enabled' => '1']);
\GlpiPlugin\Grcmanager\Services\Risk\FinancialEstimateSettings::reset();
foreach (['risk' => 4321, 'risk_B' => 8765] as $riskKey => $likely) {
    $DB->update('glpi_plugin_grcmanager_risks', [
        'financial_frequency'          => 0.5,
        'financial_loss_min'           => 1000,
        'financial_loss_likely'        => $likely,
        'financial_loss_max'           => 20000,
        'financial_residual_frequency' => 0.1,
        'financial_ale'                => round(0.5 * (1000 + 4 * $likely + 20000) / 6, 2),
        'financial_residual_ale'       => round(0.1 * (1000 + 4 * $likely + 20000) / 6, 2),
    ], ['id' => (int) $ids[$riskKey]]);
}
$DB->update(
    'glpi_plugin_grcmanager_risktreatmentactions',
    ['cost' => 750, 'reduction_share' => 60],
    ['id' => (int) $ids['action_B']]
);
