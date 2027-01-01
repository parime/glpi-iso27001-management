<?php

// Issue #1873 : catalogue fictif d'IT-Grundschutz, créé et activé avant 1037-menu-sections.php, qui relève les
// pages du menu : sinon la page n'y figure qu'à la deuxième exécution. Aucun texte du BSI.

use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\GrundschutzObject;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;

$grundschutz = new CustomFramework();
if (!$grundschutz->getFromDBByCrit(['name' => 'Catalogue GS securite'])) {
    CustomFramework::import(0, ['name' => 'Catalogue GS securite', 'version' => '1'], [
        ['line' => 1, 'code' => 'XX.1', 'theme' => 'Fictif', 'title' => 'Exigence GS securite',
            'description' => 'Texte invente', 'annex_a' => [], 'module' => 'XX Fictif', 'obligation' => 'must',
            'security_level' => 'normal', 'target_categories' => '["Serveurs"]'],
        ['line' => 2, 'code' => 'XX.2', 'theme' => 'Fictif', 'title' => 'Seconde exigence GS securite',
            'description' => 'Texte invente', 'annex_a' => [], 'module' => 'XX Fictif', 'obligation' => 'should',
            'security_level' => 'normal', 'target_categories' => '["Serveurs"]'],
    ]);
    $grundschutz->getFromDBByCrit(['name' => 'Catalogue GS securite']);
}
FrameworkConfig::setEnabled(CustomFrameworkCatalog::key((int) $grundschutz->getID()), true);
GrundschutzObject::resetFrameworks();
