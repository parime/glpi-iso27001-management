<?php

/**
 * Issue #1872 : registre BSI C5. Fragment inclus par tests/security/setup.php (jeu de données), lu par
 * access-matrix.d/1872-bsi-c5.sh. Référentiel coché (aussi dans 1037-menu-sections.php, lu avant).
 * Entité A cliente, entité B prestataire avec les critères complémentaires : seul le registre de B
 * contient les sous-critères AM-07.01B. Rien n'est recréé au second passage.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('bsi_c5', true);
foreach (['A' => [$a, 'customer'], 'B' => [$b, 'provider_plus']] as $suffix => [$entity, $role]) {
    \GlpiPlugin\Grcmanager\C5Requirement::setCategory($entity, $role);
    $c5 = new \GlpiPlugin\Grcmanager\C5Requirement();
    $c5->getFromDBByCrit(['entities_id' => $entity, 'code' => $role === 'customer' ? 'AM-09-CUST' : 'AM-09']);
    $ids['c5_' . $suffix] = (int) $c5->getID();
    $ids['c5_entity_' . $suffix] = $entity;
}
