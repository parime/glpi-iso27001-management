<?php

/**
 * Issue #1886 : registre Swift CSCF. Fragment inclus par tests/security/setup.php (jeu de
 * données), lu par access-matrix.d/1886-swift-cscf.sh. Référentiel coché (aussi dans
 * 1037-menu-sections.php, lu avant). Entités A et B suivies. Rien n'est recréé au second passage.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('swift_cscf', true);
foreach (['A' => [$a, 'A1'], 'B' => [$b, 'B']] as $suffix => [$entity, $architecture]) {
    \GlpiPlugin\Grcmanager\SwiftRequirement::setCategory($entity, $architecture);
    $swift = new \GlpiPlugin\Grcmanager\SwiftRequirement();
    $swift->getFromDBByCrit(['entities_id' => $entity, 'code' => '2.7']);
    $ids['swift_' . $suffix] = (int) $swift->getID();
    $ids['swift_entity_' . $suffix] = $entity;
}
