<?php

/**
 * Issue #1884 : registre Cyber Essentials. Fragment inclus par tests/security/setup.php (jeu de
 * données), lu par access-matrix.d/1884-cyber-essentials.sh. Référentiel coché (aussi dans
 * 1037-menu-sections.php, lu avant). Entités A et B suivies. Rien n'est recréé au second passage.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('cyber_essentials', true);
foreach (['A' => [$a, 'whole'], 'B' => [$b, 'subset']] as $suffix => [$entity, $scope]) {
    \GlpiPlugin\Grcmanager\CeRequirement::setCategory($entity, $scope);
    $ce = new \GlpiPlugin\Grcmanager\CeRequirement();
    $ce->getFromDBByCrit(['entities_id' => $entity, 'code' => 'UM-04']);
    $ids['ce_' . $suffix] = (int) $ce->getID();
    $ids['ce_entity_' . $suffix] = $entity;
}
