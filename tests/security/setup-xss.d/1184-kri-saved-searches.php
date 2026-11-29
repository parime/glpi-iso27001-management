<?php

/**
 * Issue #1184 : recherche enregistrée publique au nom piégé et KRI piégé alimenté par elle (fiche du
 * KRI : liste des recherches et libellé de la recherche ; rapport au comité : nom et unité du KRI).
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$DB->insert('glpi_savedsearches', [
    'name' => $canary, 'type' => SavedSearch::SEARCH, 'itemtype' => Computer::class, 'users_id' => 2,
    'is_private' => 0, 'entities_id' => 0, 'is_recursive' => 1,
    'query' => http_build_query(['criteria' => [['field' => 1, 'searchtype' => 'contains', 'value' => $canary]]]),
]);
$xssSearch = (int) $DB->insertId();
$out['kri_search'] = $insert('riskindicators', [
    'name' => $canary, 'description' => $canary, 'unit' => $canary, 'entities_id' => (int) $ids['a'],
    'source' => 'saved_search', 'status' => 'orange', 'last_value' => 3, 'is_active' => 1,
]);
$DB->insert(\GlpiPlugin\Grcmanager\RiskIndicatorSavedSearch::TABLE, [
    'plugin_grcmanager_riskindicators_id' => $out['kri_search'], 'savedsearches_id' => $xssSearch, 'users_id' => 2,
]);
