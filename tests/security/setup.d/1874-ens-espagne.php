<?php

/**
 * Issue #1874 : registre ENS (Espagne). Fragment inclus par tests/security/setup.php (jeu de données), lu
 * par access-matrix.d/1874-ens-espagne.sh. Référentiel coché (aussi dans 1037-menu-sections.php, lu
 * avant). Entité A de catégorie BÁSICA, entité B de catégorie ALTA : seul le registre de B contient la
 * mesure op.cont.2. Rien n'est recréé au second passage.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('ens_es', true);
foreach (['A' => [$a, 'BBBBB'], 'B' => [$b, 'AAAAA']] as $suffix => [$entity, $levels]) {
    \GlpiPlugin\Grcmanager\EnsRequirement::setCategory($entity, $levels);
    $ens = new \GlpiPlugin\Grcmanager\EnsRequirement();
    $ens->getFromDBByCrit(['entities_id' => $entity, 'code' => 'op.exp.7']);
    $ids['ens_' . $suffix] = (int) $ens->getID();
    $ids['ens_entity_' . $suffix] = $entity;
}
