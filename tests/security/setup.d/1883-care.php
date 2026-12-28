<?php

/**
 * Issue #1883 : registre CaRE. Fragment inclus par tests/security/setup.php (jeu de données), lu par
 * access-matrix.d/1883-care.sh. Référentiel coché (aussi dans 1037-menu-sections.php, lu avant). Entité A
 * établissement public, domaine 1 bis ; entité B GHT, domaines 1 et 2 : seul le registre de B contient
 * D2.O4. Rien n'est recréé au second passage.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('care', true);
foreach (['A' => [$a, 'public+1b'], 'B' => [$b, 'ght+1+2']] as $suffix => [$entity, $category]) {
    \GlpiPlugin\Grcmanager\CareObjective::setCategory($entity, $category);
    $care = new \GlpiPlugin\Grcmanager\CareObjective();
    $care->getFromDBByCrit(['entities_id' => $entity, 'code' => 'D1.O3']);
    $ids['care_' . $suffix] = (int) $care->getID();
    $ids['care_entity_' . $suffix] = $entity;
}
