<?php

/**
 * Issue #1876 : registre ISO/IEC 27036 et étapes d'un fournisseur. Fragment inclus par
 * tests/security/setup.php, lu par access-matrix.d/1876-iso-27036.sh. Référentiel coché (aussi dans
 * 1037-menu-sections.php, lu avant). Entités A et B : un registre et un fournisseur chacune. Rien n'est
 * recréé au second passage.
 */

use GlpiPlugin\Grcmanager\Install\Iso27036Tables;
use GlpiPlugin\Grcmanager\Iso27036Requirement;

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iso27036', true);
foreach (['A' => $a, 'B' => $b] as $suffix1876 => $entity1876) {
    Iso27036Requirement::setCategory($entity1876, 'followed');
    $point1876 = new Iso27036Requirement();
    $point1876->getFromDBByCrit(['entities_id' => $entity1876, 'code' => '2-7.3']);
    $point1876->update([
        'id'            => $point1876->getID(),
        'applicability' => 'partial',
        'justification' => 'registre-27036-' . $suffix1876,
    ]);
    $ids['iso27036_' . $suffix1876] = (int) $point1876->getID();
    $ids['iso27036_entity_' . $suffix1876] = $entity1876;

    $supplier1876 = (int) $add(new Supplier(), [
        'name' => 'Fournisseur 27036 ' . $suffix1876, 'entities_id' => $entity1876, 'is_recursive' => 0,
    ]);
    $ids['iso27036_supplier_' . $suffix1876] = $supplier1876;
    if (countElementsInTable(Iso27036Tables::STEPS, ['suppliers_id' => $supplier1876]) === 0) {
        $DB->insert(Iso27036Tables::STEPS, [
            'suppliers_id' => $supplier1876, 'code' => '2-7.1', 'state' => 'partial',
            'comment' => 'Note 27036 ' . $suffix1876,
        ]);
    }
}
