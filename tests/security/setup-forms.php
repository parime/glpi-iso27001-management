<?php

/**
 * Mode « forms » de tests/security/setup.php : complète le jeu de données pour que forms-tour.py affiche
 * tous les formulaires du plugin, puis donne la liste des fiches à ouvrir (JSON). Relançable.
 *
 * Variables reçues : celles des fragments de setup.d/ ($DB, $ids, $a, $b, $add, $insertOnce).
 */

use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;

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

// Le compte de test ouvre aussi les pages à droit dédié (canal d'alerte, tests TLPT, sort des données échues).
\ProfileRight::updateProfileRights(4, array_fill_keys(array_column(iterator_to_array($DB->request([
    'SELECT' => ['name'], 'FROM' => 'glpi_profilerights',
    'WHERE'  => ['profiles_id' => 4, 'rights' => 0, 'name' => ['LIKE', 'plugin_grcmanager%']],
])), 'name'), ALLSTANDARDRIGHT));
\GlpiPlugin\Grcmanager\Config\EvidenceSourceSettings::save('preuves-formulaires', '', 10, false);

// Connecteur réglé sur une adresse qui n'existe pas : seul son formulaire est affiché, rien n'est lu.
\Config::setConfigurationValues('plugin:grcmanager', [
    'tenablesc_url'        => 'https://tenable-sc.invalid',
    'tenablesc_access_key' => (new \GLPIKey())->encrypt(bin2hex(random_bytes(16))),
    'tenablesc_secret_key' => (new \GLPIKey())->encrypt(bin2hex(random_bytes(16))),
]);

// Quiz à passer par le compte de test, dans « Mes formations » de ses préférences.
$formsTraining = $add(new \GlpiPlugin\Grcmanager\Training(), [
    'title' => 'Formation du parcours des formulaires', 'entities_id' => 0, 'participants' => [2],
]);
$insertOnce('glpi_plugin_grcmanager_trainingquestions', [
    'plugin_grcmanager_trainings_id' => $formsTraining, 'question' => 'Question du parcours', 'theme' => 'Essai',
    'choices' => '["Oui","Non"]', 'correct_choice' => 0, 'is_active' => 1,
]);
\GlpiPlugin\Grcmanager\TrainingCycle::saveSettings($formsTraining, [
    'questions_per_attempt' => 1, 'draw_by_theme' => 0, 'cycle_months' => 12, 'cycle_due_days' => 30,
]);
if (\GlpiPlugin\Grcmanager\TrainingCycle::cycles($formsTraining) === []) {
    \GlpiPlugin\Grcmanager\TrainingCycle::open($formsTraining, 2);
}

// Responsabilité à confirmer dans « Mon espace GRC ».
$insertOnce('glpi_plugin_grcmanager_responsibilityassignments', [
    'plugin_grcmanager_responsibilityactivities_id' => (int) $ids['responsibility_A'], 'itemtype' => 'User',
    'items_id' => 2, 'role' => 'responsible',
]);

// Preuve scellée d'un incident.
$formsProof = $DB->request([
    'FROM' => 'glpi_documents', 'WHERE' => ['name' => 'Preuve du parcours des formulaires'], 'LIMIT' => 1,
])->current();
if ($formsProof === null) {
    $formsPath = 'TXT/parcours-formulaires.txt';
    @mkdir(GLPI_DOC_DIR . '/TXT', 0o755, true);
    file_put_contents(GLPI_DOC_DIR . '/' . $formsPath, 'Preuve fictive');
    $DB->insert('glpi_documents', [
        'name' => 'Preuve du parcours des formulaires', 'filename' => 'preuve.txt', 'filepath' => $formsPath,
        'mime' => 'text/plain', 'sha1sum' => sha1('Preuve fictive'), 'date_creation' => date('Y-m-d H:i:s'),
    ]);
    (new \Document_Item())->add([
        'documents_id' => (int) $DB->insertId(), 'itemtype' => 'PluginGrcmanagerSecurityIncident',
        'items_id' => (int) $ids['incident_A'],
    ]);
}

// Données échues à effacer : durée validée, action finale « suppression ».
$formsRule = $insertOnce('glpi_plugin_grcmanager_retentionrules', [
    'name' => 'Conservation du parcours des formulaires', 'entities_id' => 0, 'is_recursive' => 1,
    'duration_value' => 1, 'duration_unit' => 'year', 'final_action' => 'delete', 'source' => 'document',
    'documentcategories_id' => (int) $retentionCategory, 'last_review_date' => '2026-01-04',
]);

// Catalogue fictif qui porte les numéros de la ligne de base LOW du NIST SP 800-53.
$formsCatalog = new \GlpiPlugin\Grcmanager\CustomFramework();
if (!$formsCatalog->getFromDBByCrit(['name' => 'Catalogue du parcours des formulaires'])) {
    $formsCatalog->add(['name' => 'Catalogue du parcours des formulaires', 'version' => '5']);
    $formsRows = [];
    foreach (\GlpiPlugin\Grcmanager\Services\UsFederal\Nist80053Catalog::baseline('low') as $code) {
        $family = substr($code, 0, 2);
        $formsRows[$family] ??= ['id' => $family, 'title' => 'Famille ' . $family, 'controls' => []];
        $formsRows[$family]['controls'][] = [
            'id' => $code, 'title' => 'Mesure fictive ' . $code,
            'parts' => [['id' => $code . '_smt', 'name' => 'statement', 'prose' => 'Texte fictif.']],
        ];
    }
    $formsParsed = OscalCatalogImport::parse(OscalBuilder::encode(['catalog' => [
        'uuid'     => OscalBuilder::uuid(),
        'metadata' => OscalBuilder::metadata('Parcours', '5', '2026-12-08T09:30:00Z'),
        'groups'   => array_values($formsRows),
    ]]), \GlpiPlugin\Grcmanager\CustomFramework::annexACodes());
    \GlpiPlugin\Grcmanager\CustomFramework::applyPlan(
        $formsCatalog->getID(),
        CustomFrameworkSync::plan([], $formsParsed['rows'])
    );
}
\GlpiPlugin\Grcmanager\UsFederalConfig::save($formsCatalog->getID(), 'low', 2);

// Première et dernière fiche de chaque type du plugin qui a son propre formulaire.
$pages = [
    '/plugins/grcmanager/front/securityincidenttemplate.form.php?id=' . $ids['incident_template'] => true,
    '/plugins/grcmanager/front/retentionrule.php?rule=' . $formsRule => true,
    '/plugins/grcmanager/front/retentionrule.php?rule=' . $formsRule . '&except=' . $ids['retention_doc_A'] => true,
];
$classes = ['PluginGrcmanagerSecurityIncident'];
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
        // Aucune fiche : le formulaire de création.
        $pages['/plugins/grcmanager/front/' . $form . '?id=' . ($row['id'] ?? 0)] = true;
    }
}
// Fiches précises, dont un onglet n'a de formulaire que dans cette situation.
foreach (
    [
        [\GlpiPlugin\Grcmanager\Risk::class, ['title' => ['LIKE', 'Risque cotation securite%']]],
        [\GlpiPlugin\Grcmanager\Risk::class, ['title' => ['LIKE', 'Risque methode securite%']]],
        [\GlpiPlugin\Grcmanager\Audit::class, ['NOT' => ['audit_type' => 'internal']]],
        [\GlpiPlugin\Grcmanager\AiSystem::class, ['risk_category' => 'high']],
    ] as [$class, $where]
) {
    $few = ['SELECT' => ['id'], 'FROM' => $class::getTable(), 'WHERE' => $where, 'LIMIT' => 3];
    foreach ($DB->request($few) as $row) {
        $pages[$class::getFormURL(false) . '?id=' . $row['id']] = true;
    }
}
// Fiches de GLPI qui portent des onglets du plugin.
foreach (
    ['Appliance', 'Change', 'Computer', 'Contract', 'Document', 'Group', 'Location', 'Problem', 'Project', 'Software',
        'Supplier', 'Ticket', 'User'] as $class
) {
    $latest = ['SELECT' => ['id'], 'FROM' => $class::getTable(), 'ORDER' => 'id DESC', 'LIMIT' => 2];
    foreach ($DB->request($latest) as $row) {
        $pages[$class::getFormURL(false) . '?id=' . $row['id']] = true;
    }
}
echo json_encode(array_keys($pages)), "\n";
