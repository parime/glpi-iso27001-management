<?php

/**
 * Issue #1529 (lot C) : objets communs rattachés aux normes et trois profils d'une seule norme.
 * Fragment inclus par tests/security/setup.php, lu par access-matrix.d/1529-normes-objets.sh.
 *
 * - « Audit qualite 1529 » rattaché à ISO 9001, « Audit SMSI 1529 » rattaché au SMSI ;
 * - iso-qualite : rubrique des audits en lecture, accès ISO 9001 seulement ;
 * - iso-smsi : rubrique des audits en lecture, accès SMSI seulement ;
 * - iso-dpo : registre RGPD seulement (aucune rubrique commune, aucune autre norme).
 * Rien n'est créé au second passage : audits et profils sont retrouvés, rattachements remis.
 */

use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;

$ids['audit_quality'] = $add(
    new Audit(),
    ['title' => 'Audit qualite 1529', 'users_id' => 2, 'entities_id' => $a]
);
$ids['audit_isms'] = $add(new Audit(), ['title' => 'Audit SMSI 1529', 'users_id' => 2, 'entities_id' => $a]);
ItemStandard::set(Audit::class, (int) $ids['audit_quality'], [StandardRules::ISO9001]);
ItemStandard::set(Audit::class, (int) $ids['audit_isms'], [StandardRules::ISO27001]);

$standardProfile = static function (): array {
    return array_fill_keys(SectionRights::names(), 0) + array_fill_keys(StandardRights::names(), 0) + [
        Installer::RIGHT_NAME      => 0,
        Installer::SENSITIVE_RIGHT => 0,
        Installer::GDPR_RIGHT      => 0,
    ];
};
$quality = $standardProfile();
$quality[SectionRights::AUDIT] = READ | UPDATE;
$quality[StandardRights::ISO9001] = READ;
$isms = $standardProfile();
$isms[SectionRights::AUDIT] = READ | UPDATE;
$isms[StandardRights::ISO27001] = READ;
$dpo = $standardProfile();
$dpo[Installer::GDPR_RIGHT] = ALLSTANDARDRIGHT;

$ids['user_quality_only'] = $userId('iso-qualite', $a, $profileId('Securite ISO - qualite seule', $quality));
$ids['user_isms_only'] = $userId('iso-smsi', $a, $profileId('Securite ISO - SMSI seul', $isms));
$ids['user_dpo_only'] = $userId('iso-dpo', $a, $profileId('Securite ISO - DPO seul', $dpo));
