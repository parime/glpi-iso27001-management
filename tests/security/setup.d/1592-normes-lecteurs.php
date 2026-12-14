<?php

/**
 * Issue #1592 : les autres lecteurs des objets communs suivent les normes de la session.
 * Fragment inclus par tests/security/setup.php, lu par access-matrix.d/1592-normes-lecteurs.sh.
 *
 * Deux audits prévus dont iso-qualite (fragment 1529-normes-objets.php) est l'auditeur : « Audit
 * qualite 1592 » rattaché à ISO 9001, « Audit SMSI 1592 » rattaché au SMSI. Mon espace de
 * iso-qualite ne montre que le premier. Rien n'est créé au second passage.
 */

use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

$plannedOn = date('Y-m-d', strtotime('+30 days'));
$audits1592 = [
    'audit_quality_1592' => ['Audit qualite 1592', StandardRules::ISO9001],
    'audit_isms_1592'    => ['Audit SMSI 1592', StandardRules::ISO27001],
];
foreach ($audits1592 as $key => [$title, $standard]) {
    $ids[$key] = $add(new Audit(), [
        'title'        => $title,
        'status'       => 'planned',
        'planned_date' => $plannedOn,
        'users_id'     => (int) $ids['user_quality_only'],
        'entities_id'  => $a,
    ]);
    ItemStandard::set(Audit::class, (int) $ids[$key], [$standard]);
}
