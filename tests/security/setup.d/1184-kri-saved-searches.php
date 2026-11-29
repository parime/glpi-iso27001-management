<?php

/**
 * Issue #1184 : fragment inclus par tests/security/setup.php (jeu de données). KRI alimentés par une
 * recherche enregistrée de GLPI, et vérification dans un vrai GLPI que le compteur ne fuit rien hors
 * du périmètre du KRI.
 *
 * - Le lecteur de A reçoit le droit de lire les recherches publiques (bookmark_public), sans quoi
 *   aucune recherche publique ne lui serait visible.
 * - Recherches du super-administrateur (glpi, id 2) : une privée et une publique sur les ordinateurs,
 *   une publique sur les tickets (le lecteur ne lit pas les tickets).
 * - KRI de A pour chacune, KRI de B sur la recherche publique ; relevés avec les droits de glpi.
 * - Contrôle : la valeur du KRI public de A est exactement le nombre d'ordinateurs de A trouvés par la
 *   recherche, jamais ceux de B (glpi les voit pourtant tous).
 */

$readerProfile = new Profile();
if ($readerProfile->getFromDBByCrit(['name' => 'Securite ISO - lecteur A'])) {
    ProfileRight::updateProfileRights((int) $readerProfile->getID(), [SavedSearch::$rightname => READ]);
}

$searchQuery = http_build_query([
    'criteria' => [['field' => 1, 'searchtype' => 'contains', 'value' => 'securite']],
]);
$savedSearch = static function (string $name, string $itemtype, int $private) use ($insertOnce, $searchQuery): int {
    return $insertOnce('glpi_savedsearches', [
        'name' => $name, 'type' => SavedSearch::SEARCH, 'itemtype' => $itemtype, 'users_id' => 2,
        'is_private' => $private, 'entities_id' => 0, 'is_recursive' => 1, 'query' => $searchQuery,
    ]);
};
$ids['savedsearch_private'] = $savedSearch('Recherche privee securite', Computer::class, 1);
$ids['savedsearch_public'] = $savedSearch('Recherche publique securite', Computer::class, 0);
$ids['savedsearch_ticket'] = $savedSearch('Recherche tickets securite', Ticket::class, 0);

$kriSearch = static function (string $name, int $entity, int $searchId) use ($add): int {
    $id = $add(new \GlpiPlugin\Grcmanager\RiskIndicator(), [
        'name' => $name, 'entities_id' => $entity, 'source' => 'saved_search',
        'savedsearches_id' => $searchId, 'threshold_warning' => '1', 'threshold_critical' => '50',
    ]);
    // Relevé avec les droits de glpi (session de ce script) : la personne qui mesure est glpi.
    $kri = new \GlpiPlugin\Grcmanager\RiskIndicator();
    if (!$kri->getFromDB($id) || !$kri->measure()) {
        fwrite(STDERR, "Releve impossible du KRI de recherche enregistree $name\n");
        exit(1);
    }

    return $id;
};
$ids['kri_search_private_A'] = $kriSearch('KRI recherche privee securite A', $a, $ids['savedsearch_private']);
$ids['kri_search_public_A'] = $kriSearch('KRI recherche publique securite A', $a, $ids['savedsearch_public']);
$ids['kri_search_ticket_A'] = $kriSearch('KRI recherche tickets securite A', $a, $ids['savedsearch_ticket']);
$ids['kri_search_public_B'] = $kriSearch('KRI recherche publique securite B', $b, $ids['savedsearch_public']);

$computersOf = static fn (int $entity): int => countElementsInTable('glpi_computers', [
    'entities_id' => getSonsOf('glpi_entities', $entity), 'is_deleted' => 0, 'is_template' => 0,
    'name' => ['LIKE', '%securite%'],
]);
$kri = new \GlpiPlugin\Grcmanager\RiskIndicator();
$kri->getFromDB($ids['kri_search_public_A']);
$measured = (int) round((float) $kri->fields['last_value']);
if ($computersOf($b) === 0 || $measured !== $computersOf($a)) {
    fwrite(STDERR, sprintf(
        "KRI de recherche enregistree : %d mesure(s), %d attendu(s) dans A (B en compte %d)\n",
        $measured,
        $computersOf($a),
        $computersOf($b)
    ));
    exit(1);
}
$ids['kri_search_public_A_value'] = $measured;

// Instantanés trimestriels pris ici, comme le ferait l'action automatique « riskcommitteesnapshot » :
// lancée ensuite par le cron du conteneur pendant la matrice, elle ne fait que les mettre à jour
// (même nombre de lignes, la comparaison avant / après des profils en lecture reste juste).
\GlpiPlugin\Grcmanager\RiskCommitteeReport::snapshotAll(date('Y-m-d'));
