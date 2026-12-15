<?php

/**
 * Issue #1505 (lot 1) : parties intéressées et obligations légales rattachées aux normes.
 * Fragment inclus par tests/security/setup.php, lu par access-matrix.d/1505-normes-contexte.sh.
 *
 * - « Partie SMSI 1505 » et « Obligation SMSI 1505 » rattachées au SMSI ;
 * - « Partie commune 1505 » et « Obligation commune 1505 » sans rattachement ;
 * - iso-org-qualite : rubrique de l'organisation en lecture et modification, accès ISO 9001 seul ;
 * - iso-org-smsi : même rubrique, accès SMSI seul.
 * Rien n'est créé au second passage : fiches et profils sont retrouvés, rattachements remis.
 */

use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Context\ContextItemRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;

$context1505 = [
    'party_isms_1505' => ['Partie SMSI 1505', [StandardRules::ISO27001]],
    'party_free_1505' => ['Partie commune 1505', []],
];
foreach ($context1505 as $key => [$name, $standards]) {
    $ids[$key] = $add(new ContextItem(), [
        'kind'        => ContextItemRules::KIND_PARTY,
        'name'        => $name,
        'relevance'   => ContextItemRules::RELEVANCE_RETAINED,
        'entities_id' => $a,
    ]);
    ItemStandard::set(ContextItem::class, (int) $ids[$key], $standards);
}
$obligations1505 = [
    'obligation_isms_1505' => ['Obligation SMSI 1505', [StandardRules::ISO27001]],
    'obligation_free_1505' => ['Obligation commune 1505', []],
];
foreach ($obligations1505 as $key => [$title, $standards]) {
    $ids[$key] = $add(new ComplianceObligation(), ['title' => $title, 'type' => 'legal', 'entities_id' => $a]);
    ItemStandard::set(ComplianceObligation::class, (int) $ids[$key], $standards);
}

$organisation1505 = static function (string $standardRight): array {
    $rights = array_fill_keys(SectionRights::names(), 0) + array_fill_keys(StandardRights::names(), 0) + [
        Installer::RIGHT_NAME      => 0,
        Installer::SENSITIVE_RIGHT => 0,
        Installer::GDPR_RIGHT      => 0,
    ];
    $rights[SectionRights::ORGANISATION] = READ | UPDATE;
    $rights[$standardRight] = READ;

    return $rights;
};
$ids['user_org_quality'] = $userId(
    'iso-org-qualite',
    $a,
    $profileId('Securite ISO - organisation qualite', $organisation1505(StandardRights::ISO9001))
);
$ids['user_org_isms'] = $userId(
    'iso-org-smsi',
    $a,
    $profileId('Securite ISO - organisation SMSI', $organisation1505(StandardRights::ISO27001))
);
