<?php

/**
 * Issue #1870 : registre TISAX / VDA ISA. Fragment inclus par tests/security/setup.php (jeu de
 * données), lu par access-matrix.d/1870-tisax.sh. Référentiel coché (aussi dans
 * 1037-menu-sections.php, lu avant). Entité A avec les données personnelles, entité B avec les
 * prototypes : seul le registre de B contient la question 8.1.1. Rien n'est recréé au second passage.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('tisax', true);
foreach (['A' => [$a, 'al2+info+data'], 'B' => [$b, 'al3+info+proto']] as $suffix => [$entity, $perimeter]) {
    \GlpiPlugin\Grcmanager\TisaxRequirement::setCategory($entity, $perimeter);
    $tisax = new \GlpiPlugin\Grcmanager\TisaxRequirement();
    $tisax->getFromDBByCrit(['entities_id' => $entity, 'code' => '5.2.9']);
    $ids['tisax_' . $suffix] = (int) $tisax->getID();
    $ids['tisax_entity_' . $suffix] = $entity;
}
