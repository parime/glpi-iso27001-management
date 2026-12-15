<?php

/**
 * Issue #1505 (lot 3) : rapports par norme (stock d'écarts, préparation, programme d'audit).
 * Fragment inclus par tests/security/setup.php, lu par access-matrix.d/1505-revue-rapports-norme.sh.
 *
 * - « Ecart SMSI 1505 securite » rattaché au SMSI, « Ecart qualite 1505 securite » à ISO 9001,
 *   « Ecart libre 1505 securite » sans rattachement (non-conformités ouvertes de l'entité A) ;
 * - iso-amel-qualite : rubriques « Non-conformités et amélioration », « Audits » et « Pilotage » en
 *   lecture, accès ISO 9001 seul.
 * Rien n'est créé au second passage : fiches et profil sont retrouvés, rattachements remis.
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;

$gaps1505 = [
    'gap_isms_1505'    => ['Ecart SMSI 1505 securite', [StandardRules::ISO27001]],
    'gap_quality_1505' => ['Ecart qualite 1505 securite', [StandardRules::ISO9001]],
    'gap_free_1505'    => ['Ecart libre 1505 securite', []],
];
foreach ($gaps1505 as $key => [$title, $standards]) {
    $ids[$key] = $add(new Nonconformity(), ['title' => $title, 'status' => 'open', 'entities_id' => $a]);
    ItemStandard::set(Nonconformity::class, (int) $ids[$key], $standards);
}

$reports1505 = array_fill_keys(SectionRights::names(), 0) + array_fill_keys(StandardRights::names(), 0) + [
    Installer::RIGHT_NAME      => 0,
    Installer::SENSITIVE_RIGHT => 0,
    Installer::GDPR_RIGHT      => 0,
];
foreach ([SectionRights::IMPROVEMENT, SectionRights::AUDIT, SectionRights::PILOTAGE] as $section) {
    $reports1505[$section] = READ;
}
$reports1505[StandardRights::ISO9001] = READ;
$ids['user_reports_quality'] = $userId(
    'iso-amel-qualite',
    $a,
    $profileId('Securite ISO - rapports qualite', $reports1505)
);
