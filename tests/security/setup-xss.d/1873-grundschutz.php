<?php

/**
 * Issue #1873 : catalogue, objet cible et vérification piégés (nom, module, catégorie, texte, justification).
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$grundschutzXss = $insert('customframeworks', [
    'name' => $canary, 'version' => $canary, 'source' => $canary, 'copyright' => $canary,
]);
$grundschutzRequirement = $insert('customrequirements', [
    'plugin_grcmanager_customframeworks_id' => $grundschutzXss, 'code' => $canary, 'theme' => $canary,
    'title' => $canary, 'description' => $canary, 'module' => $canary, 'obligation' => 'must',
    'security_level' => 'high', 'target_categories' => json_encode([$canary]),
]);
// Catalogue inséré directement en base : relu avant d'être activé.
\GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog::reset();
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('custom_' . $grundschutzXss, true);
$out['grundschutz_xss'] = $insert('grundschutzobjects', [
    'entities_id' => (int) $ids['a'], 'plugin_grcmanager_customframeworks_id' => $grundschutzXss,
    'name' => $canary, 'comment' => $canary, 'security_level' => 'high', 'categories' => json_encode([$canary]),
    'modules' => json_encode([$canary]),
]);
$out['grundschutz_xss_requirement'] = $grundschutzRequirement;
$insert('grundschutzchecks', [
    'plugin_grcmanager_grundschutzobjects_id' => $out['grundschutz_xss'],
    'plugin_grcmanager_customrequirements_id' => $grundschutzRequirement,
    'status' => 'partially_compliant', 'comment' => $canary,
]);
$insert('grundschutzobjects_items', [
    'plugin_grcmanager_grundschutzobjects_id' => $out['grundschutz_xss'], 'itemtype' => 'Computer',
    'items_id' => (int) $ids['computer_A'],
]);
$insert('risks_items', [
    'plugin_grcmanager_risks_id' => (int) $ids['risk'], 'itemtype' => 'GlpiPlugin\\Grcmanager\\GrundschutzObject',
    'items_id' => $out['grundschutz_xss'],
]);
