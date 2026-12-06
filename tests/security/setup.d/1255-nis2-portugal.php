<?php

/**
 * Issue #1255 : registre NIS2 Portugal (DL n.º 125/2025). Fragment inclus par tests/security/setup.php
 * (jeu de données), lu par access-matrix.d/1255-nis2-portugal.sh. Déclinaison Portugal de NIS2
 * cochée (aussi dans 1037-menu-sections.php, lu avant, pour que la liste des pages du menu ne change
 * pas d'un passage à l'autre). Entité A importante, entité B publique pertinente du groupe A : seul
 * le registre de B contient les mesures du groupe A de l'annexe IV. Rien n'est recréé au second
 * passage (setCategory() ne crée que les fiches absentes).
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('nis2', true);
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('dl125_pt', true);
foreach (['A' => [$a, 'important'], 'B' => [$b, 'public_a']] as $suffix => [$entity, $category]) {
    \GlpiPlugin\Grcmanager\Dl125Requirement::setCategory($entity, $category);
    $dl125 = new \GlpiPlugin\Grcmanager\Dl125Requirement();
    $dl125->getFromDBByCrit(['entities_id' => $entity, 'code' => 'DL125-ART40-1']);
    $ids['dl125_' . $suffix] = (int) $dl125->getID();
    $ids['dl125_entity_' . $suffix] = $entity;
}
