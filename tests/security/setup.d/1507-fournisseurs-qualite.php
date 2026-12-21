<?php

/**
 * Issue #1507 (lot 7) : évaluations qualité des fournisseurs (ISO 9001, 8.4). Fragment inclus par
 * tests/security/setup.php, lu par access-matrix.d/1507-fournisseurs-qualite.sh et
 * xss-check.d/1507-fournisseurs-qualite.sh.
 *
 * - un fournisseur évalué dans l'entité A (« Fournisseur qualite A ») et un dans l'entité B ;
 * - iso-fournisseur-qualite : rubrique « Qualité » complète, accès ISO 9001, lecture des fournisseurs,
 *   entité A ;
 * - iso-fournisseur-qualite-sans-norme : même profil, sans l'accès à ISO 9001.
 * La norme ISO 9001 reste inactive dans le jeu de données : le fragment de la matrice l'active le temps
 * de ses contrôles. Rien n'est créé au second passage : fournisseurs, évaluations, profils et comptes
 * sont retrouvés.
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SupplierQualityTables;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;

foreach (['A' => $a, 'B' => $b] as $suffixQuality1507 => $entityQuality1507) {
    $ids['supplier_quality_' . $suffixQuality1507] = $add(new Supplier(), [
        'name' => 'Fournisseur qualite ' . $suffixQuality1507, 'entities_id' => $entityQuality1507, 'is_recursive' => 0,
    ]);
    $ids['supplier_quality_eval_' . $suffixQuality1507] = $insertOnce(SupplierQualityTables::TABLE, [
        'entities_id'      => $entityQuality1507,
        'suppliers_id'     => (int) $ids['supplier_quality_' . $suffixQuality1507],
        'kind'             => 'selection',
        'evaluation_date'  => '2020-01-01',
        'score_conformity' => 3,
        'score'            => 67,
        'decision'         => 'conditional',
        'justification'    => 'Conditions fournisseur qualite ' . $suffixQuality1507,
        'next_review_date' => '2021-01-01',
    ]);
}

$qualityRights1507 = static function (array $granted): array {
    return $granted + array_fill_keys(SectionRights::names(), 0) + array_fill_keys(StandardRights::names(), 0) + [
        Installer::RIGHT_NAME      => 0,
        Installer::SENSITIVE_RIGHT => 0,
        Installer::GDPR_RIGHT      => 0,
    ];
};
$ids['user_supplier_quality'] = $userId(
    'iso-fournisseur-qualite',
    $a,
    $profileId('Securite ISO - fournisseurs qualite', $qualityRights1507([
        SectionRights::QUALITY  => ALLSTANDARDRIGHT,
        StandardRights::ISO9001 => READ,
        'contact_enterprise'    => READ,
    ]))
);
$ids['user_supplier_quality_no_standard'] = $userId(
    'iso-fournisseur-qualite-sans-norme',
    $a,
    $profileId('Securite ISO - fournisseurs qualite sans norme', $qualityRights1507([
        SectionRights::QUALITY => ALLSTANDARDRIGHT,
        'contact_enterprise'   => READ,
    ]))
);
