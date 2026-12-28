<?php

/**
 * Issue #1871 : registre IEC 62443. Fragment inclus par tests/security/setup.php (jeu de données), lu par
 * access-matrix.d/1871-iec-62443.sh. Référentiel coché (aussi dans 1037-menu-sections.php, lu avant).
 * Entité A : exigences système au niveau 1 ; entité B : les deux volets. Seul le registre de B contient
 * AVAIL 2.5. Rien n'est recréé au second passage.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iec62443', true);
foreach (['A' => [$a, 'sl1'], 'B' => [$b, 'sp+sl2']] as $suffix => [$entity, $scope]) {
    \GlpiPlugin\Grcmanager\Iec62443Requirement::setCategory($entity, $scope);
    $iec = new \GlpiPlugin\Grcmanager\Iec62443Requirement();
    $iec->getFromDBByCrit(['entities_id' => $entity, 'code' => 'SR 1.1']);
    $ids['iec62443_' . $suffix] = (int) $iec->getID();
    $ids['iec62443_entity_' . $suffix] = $entity;
}
