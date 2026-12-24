<?php

/**
 * Issue #1832 : tableau QRQC d'équipe. Fragment inclus par tests/security/setup.php, lu par
 * access-matrix.d/1832-qrqc.sh et xss-check.d/1832-qrqc.sh.
 *
 * - dans les entités A et B : un tableau (« Tableau QRQC A ») sur l'unité de travail de l'événement du
 *   fragment 1508-accidents-incidents.php, avec un objectif et une réunion clôturée de la semaine ;
 * - les comptes iso-sst, iso-sst-sans-norme et iso-sst-sans-rubrique du fragment
 *   1508-risques-professionnels.php servent aux contrôles d'accès.
 * La norme ISO 45001 reste inactive dans le jeu de données : le fragment de la matrice l'active le temps
 * de ses contrôles. Rien n'est créé au second passage : tableaux et objectifs sont retrouvés.
 */

use GlpiPlugin\Grcmanager\Install\QrqcTables;

foreach (['A' => $a, 'B' => $b] as $suffixQrqc1832 => $entityQrqc1832) {
    $ids['qrqc_board_' . $suffixQrqc1832] = $insertOnce(QrqcTables::BOARDS, [
        'entities_id'    => $entityQrqc1832,
        'name'           => 'Tableau QRQC ' . $suffixQrqc1832,
        'work_unit'      => 'Unite 1508-' . $suffixQrqc1832,
        'perf_name'      => 'Commandes fictives',
        'perf_target'    => 90,
        'perf_direction' => 'above',
    ]);
    $ids['qrqc_goal_' . $suffixQrqc1832] = $insertOnce(QrqcTables::GOALS, [
        QrqcTables::BOARD_FK => (int) $ids['qrqc_board_' . $suffixQrqc1832],
        'week'               => '2020-W01',
        'name'               => 'Objectif QRQC ' . $suffixQrqc1832,
        'status'             => 'todo',
    ]);
    $ids['qrqc_meeting_' . $suffixQrqc1832] = $insertOnce(QrqcTables::MEETINGS, [
        QrqcTables::BOARD_FK => (int) $ids['qrqc_board_' . $suffixQrqc1832],
        'week'               => '2020-W01',
        'meeting_date'       => '2020-01-02 08:30:00',
        'duration_minutes'   => 15,
        'attendees'          => 6,
        'comment'            => 'Reunion QRQC ' . $suffixQrqc1832,
    ]);
}
