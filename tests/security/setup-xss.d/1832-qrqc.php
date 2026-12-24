<?php

/**
 * Issue #1832 : tableau QRQC piégé (équipe, unité de travail, indicateur, unité, commentaire) et objectif de
 * la semaine et commentaire de réunion piégés, sur la liste, la fiche, le tableau de la semaine du
 * 1er janvier 2020 et son compte rendu.
 */

$update('qrqcboards', [
    'name'      => mb_substr($canary, 0, 255),
    'work_unit' => mb_substr($canary, 0, 255),
    'perf_name' => mb_substr($canary, 0, 255),
    'perf_unit' => mb_substr($canary, 0, 64),
    'comment'   => $canary,
], (int) $ids['qrqc_board_A']);
$update('qrqcgoals', ['name' => mb_substr($canary, 0, 255)], (int) $ids['qrqc_goal_A']);
$update('qrqcmeetings', ['comment' => $canary], (int) $ids['qrqc_meeting_A']);
