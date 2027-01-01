<?php

/**
 * Issue #1873 : objets cibles d'IT-Grundschutz. Fragment inclus par tests/security/setup.php (jeu de données),
 * lu par access-matrix.d/1873-grundschutz.sh. Catalogue inventé, sans aucun texte du BSI. L'objet de A contient
 * aussi l'ordinateur et un risque de B : ils ne doivent pas être nommés à qui ne lit que A. Rien n'est recréé
 * au second passage.
 */

use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\CustomRequirement;
use GlpiPlugin\Grcmanager\GrundschutzObject;

$grundschutz = new CustomFramework();
// Catalogue créé et activé avant le relevé des pages du menu : voir 1036-grundschutz-catalogue.php.
$grundschutz->getFromDBByCrit(['name' => 'Catalogue GS securite']);
$grundschutzRequirement = new CustomRequirement();
$grundschutzRequirement->getFromDBByCrit([
    'plugin_grcmanager_customframeworks_id' => $grundschutz->getID(), 'code' => 'XX.1',
]);
$ids['grundschutz_framework'] = (int) $grundschutz->getID();
$ids['grundschutz_requirement'] = (int) $grundschutzRequirement->getID();

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['grundschutz_' . $suffix] = $add(new GrundschutzObject(), [
        'name'                                  => 'Objet cible securite ' . $suffix,
        'entities_id'                           => $entity,
        'plugin_grcmanager_customframeworks_id' => (int) $grundschutz->getID(),
        'categories'                            => ['Serveurs'],
        'security_level'                        => 'high',
    ]);
    $insertOnce('glpi_plugin_grcmanager_grundschutzobjects_items', [
        'plugin_grcmanager_grundschutzobjects_id' => $ids['grundschutz_A'],
        'itemtype'                                => 'Computer',
        'items_id'                                => $ids['computer_' . $suffix],
    ]);
    $insertOnce('glpi_plugin_grcmanager_risks_items', [
        'plugin_grcmanager_risks_id' => $ids['taxonomy_risk_' . $suffix],
        'itemtype'                   => GrundschutzObject::class,
        'items_id'                   => $ids['grundschutz_A'],
    ]);
}
