<?php

/**
 * Mode « forms » de tests/security/setup.php : complète le jeu de données pour que forms-tour.py affiche
 * tous les formulaires du plugin, puis donne la liste des fiches à ouvrir (JSON). Relançable.
 *
 * Variables reçues : celles des fragments de setup.d/ ($DB, $ids, $a, $b, $add, $insertOnce).
 */

\GlpiPlugin\Grcmanager\ActiveStandards::save(\GlpiPlugin\Grcmanager\Services\Standard\StandardRules::KNOWN);
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::save(
    \GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::keys()
);
\Config::setConfigurationValues('plugin:grcmanager', array_fill_keys([
    'crisis_alert_enabled', 'dtrack_enabled', 'financial_estimate_enabled', 'policy_approval_enabled',
    'retention_disposal_enabled', 'review_enabled', 'risk_rating_approval_enabled',
    'risk_residual_suggestion_enabled', 'service_status_enabled', 'supplier_portal_enabled',
    'supplier_posture_enabled', 'supplier_report_enabled', 'tenablesc_enabled', 'trust_center_enabled',
    'whistleblowing_enabled',
], '1'));

// Première et dernière fiche de chaque type du plugin qui a son propre formulaire.
$pages = [];
$classes = ['PluginGrcmanagerSecurityIncident', 'PluginGrcmanagerSecurityIncidentTemplate'];
foreach (glob(dirname(__DIR__, 2) . '/src/*.php') ?: [] as $file) {
    $classes[] = 'GlpiPlugin\\Grcmanager\\' . basename($file, '.php');
}
foreach ($classes as $class) {
    if (!is_a($class, CommonDBTM::class, true) || (new ReflectionClass($class))->isAbstract()) {
        continue;
    }
    $form = basename($class::getFormURL(false));
    if (!is_file(dirname(__DIR__, 2) . '/front/' . $form) || !$DB->tableExists($class::getTable())) {
        continue;
    }
    foreach (['ASC', 'DESC'] as $order) {
        $row = $DB->request([
            'SELECT' => ['id'], 'FROM' => $class::getTable(), 'ORDER' => 'id ' . $order, 'LIMIT' => 1,
        ])->current();
        if ($row !== null) {
            $pages['/plugins/grcmanager/front/' . $form . '?id=' . $row['id']] = true;
        }
    }
}
// Fiches de GLPI qui portent des onglets du plugin.
foreach (
    ['Appliance', 'Change', 'Computer', 'Contract', 'Document', 'Group', 'Location', 'Problem', 'Project', 'Software',
        'Supplier', 'Ticket', 'User'] as $class
) {
    foreach ($DB->request(['SELECT' => ['id'], 'FROM' => $class::getTable(), 'ORDER' => 'id DESC', 'LIMIT' => 2]) as $row) {
        $pages[$class::getFormURL(false) . '?id=' . $row['id']] = true;
    }
}
echo json_encode(array_keys($pages)), "\n";
