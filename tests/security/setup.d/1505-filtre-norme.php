<?php

/**
 * Issue #1505 (lot 2) : filtre « Norme » (recherche) et action massive « Rattacher à une norme ».
 * Fragment inclus par tests/security/setup.php, lu par access-matrix.d/1505-filtre-norme.sh.
 *
 * - « Filtre norme SMSI 1505 » rattachée au SMSI, « Filtre norme qualite 1505 » à ISO 9001,
 *   « Filtre norme libre 1505 » sans rattachement ;
 * - les comptes iso-org-qualite et iso-org-smsi viennent de setup.d/1505-normes-contexte.php.
 * Rien n'est créé au second passage : les fiches sont retrouvées, leurs rattachements remis.
 */

use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

$filter1505 = [
    'filter_isms_1505'    => ['Filtre norme SMSI 1505', [StandardRules::ISO27001]],
    'filter_quality_1505' => ['Filtre norme qualite 1505', [StandardRules::ISO9001]],
    'filter_free_1505'    => ['Filtre norme libre 1505', []],
];
foreach ($filter1505 as $key => [$title, $standards]) {
    $ids[$key] = $add(new ComplianceObligation(), ['title' => $title, 'type' => 'legal', 'entities_id' => $a]);
    ItemStandard::set(ComplianceObligation::class, (int) $ids[$key], $standards);
}
