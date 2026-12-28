<?php

/**
 * Issue #1877 : registre ISO/IEC 27035. Fragment inclus par tests/security/setup.php (jeu de données),
 * lu par access-matrix.d/1877-iso-27035.sh. Référentiel coché (aussi dans 1037-menu-sections.php, lu
 * avant). Entités A et B suivies : la justification de la fiche de B n'est visible que dans l'export
 * de son registre. Rien n'est recréé au second passage.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iso27035', true);
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    \GlpiPlugin\Grcmanager\Iso27035Requirement::setCategory($entity, 'followed');
    $iso27035 = new \GlpiPlugin\Grcmanager\Iso27035Requirement();
    $iso27035->getFromDBByCrit(['entities_id' => $entity, 'code' => '1-5.4']);
    $iso27035->update([
        'id' => $iso27035->getID(), 'applicability' => 'partial', 'justification' => 'registre-27035-' . $suffix,
    ]);
    $ids['iso27035_' . $suffix] = (int) $iso27035->getID();
    $ids['iso27035_entity_' . $suffix] = $entity;
}
