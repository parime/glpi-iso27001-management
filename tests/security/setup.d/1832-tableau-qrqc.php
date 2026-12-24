<?php

/**
 * Issue #1832 : tableau QRQC d'équipe. Fragment inclus par tests/security/setup.php, lu par
 * access-matrix.d/1832-tableau-qrqc.sh et xss-check.d/1832-tableau-qrqc.sh.
 *
 * - un tableau dans l'entité A (« Tableau QRQC A ») et un dans l'entité B ;
 * - le constat de A suivi comme action par le tableau de A, celui de B par le tableau de B, et
 *   l'événement SST de B lié au tableau de B ;
 * - iso-sst-lecteur : rubrique « Santé et sécurité au travail » en lecture seule, accès ISO 45001,
 *   entité A. Les comptes iso-sst, iso-sst-sans-norme et iso-sst-sans-rubrique viennent du fragment
 *   1508-risques-professionnels.php.
 * Rien n'est créé au second passage.
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\QrqcBoardTables;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;
use GlpiPlugin\Grcmanager\WorkIncident;

foreach (['A' => $a, 'B' => $b] as $suffixBoard1832 => $entityBoard1832) {
    $ids['qrqc_board_' . $suffixBoard1832] = $insertOnce(QrqcBoardTables::TABLE, [
        'entities_id' => $entityBoard1832,
        'name'        => 'Tableau QRQC ' . $suffixBoard1832,
        'start_date'  => '2026-01-01',
    ]);
    $insertOnce(QrqcBoardTables::ITEMS, [
        QrqcBoardTables::FK => $ids['qrqc_board_' . $suffixBoard1832],
        'itemtype'          => Nonconformity::class,
        'items_id'          => $ids['nc_' . $suffixBoard1832],
    ]);
}
$insertOnce(QrqcBoardTables::ITEMS, [
    QrqcBoardTables::FK => $ids['qrqc_board_B'],
    'itemtype'          => WorkIncident::class,
    'items_id'          => $ids['work_incident_B'],
]);

$ids['user_hse_reader'] = $userId(
    'iso-sst-lecteur',
    $a,
    $profileId(
        'Securite ISO - sante et securite en lecture',
        [SectionRights::HSE => READ, StandardRights::ISO45001 => READ]
            + array_fill_keys(SectionRights::names(), 0) + array_fill_keys(StandardRights::names(), 0)
            + [Installer::RIGHT_NAME => 0, Installer::SENSITIVE_RIGHT => 0, Installer::GDPR_RIGHT => 0]
    )
);
$DB->update('glpi_users', ['realname' => 'Sst fictif', 'firstname' => 'lecteur'], ['id' => $ids['user_hse_reader']]);
