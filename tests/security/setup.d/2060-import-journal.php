<?php

/**
 * Imports qui peuvent être annulés, un par type et par entité. Fragment inclus par tests/security/setup.php (jeu de
 * données) : le même appel deux fois de suite rend les mêmes identifiants.
 */

$journal = static fn (array $run): int => $insertOnce('glpi_plugin_grcmanager_importjournals', $run);
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['importjournal_' . $suffix] = $journal([
        'entities_id' => $entity, 'itemtype' => \GlpiPlugin\Grcmanager\Risk::class,
        'file_name' => 'registre-importe-' . $suffix . '.csv', 'created_count' => 1,
    ]);
    foreach (
        [
            'soa'       => \GlpiPlugin\Grcmanager\Control::class,
            'framework' => \GlpiPlugin\Grcmanager\CustomFramework::class,
            'edr'       => \PluginGrcmanagerSecurityIncident::class,
        ] as $kind => $itemtype
    ) {
        $ids['importjournal_' . $kind . '_' . $suffix] = $journal([
            'entities_id' => $entity, 'itemtype' => $itemtype,
            'file_name'   => $kind . '-importe-' . $suffix . '.csv', 'created_count' => 1,
        ]);
    }
    // Import d'une nomenclature : il suit l'application, pas l'entité active pendant l'import.
    $ids['importjournal_sbom_' . $suffix] = $journal([
        'entities_id' => $entity, 'itemtype' => \GlpiPlugin\Grcmanager\ProductSbom::class,
        'owner_itemtype' => \Appliance::class, 'owner_items_id' => (int) $ids['appliance_' . $suffix],
        'file_name'   => 'sbom-importe-' . $suffix . '.json', 'created_count' => 1,
    ]);
}
// Un risque modifié par l'import de A : la page d'import montre alors le lien vers l'annulation.
$insertOnce('glpi_plugin_grcmanager_importjournalitems', [
    'plugin_grcmanager_importjournals_id' => $ids['importjournal_A'],
    'itemtype' => \GlpiPlugin\Grcmanager\Risk::class, 'items_id' => (int) $ids['risk'],
    'old_values' => '{"title":{"old":"Ancien titre","new":"Titre du fichier"}}',
]);
