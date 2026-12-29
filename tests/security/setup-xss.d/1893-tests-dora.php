<?php

/**
 * Issue #1893 : test DORA et TLPT piégés (textes libres) de l'entité A. Fragment inclus par
 * tests/security/setup.php xss, vérifié par xss-check.d/1893-tests-dora.sh. Le super-admin reçoit le droit
 * dédié au TLPT, sans lequel la page lui est refusée.
 */

$update('doratests', [
    'name'        => mb_substr($canary, 0, 255),
    'tester_name' => mb_substr($canary, 0, 255),
    'scope'       => $canary,
    'summary'     => $canary,
], (int) $ids['doratest_A']);
$update('doratlpts', [
    'name'      => mb_substr($canary, 0, 255),
    'authority' => mb_substr($canary, 0, 255),
    'scope'     => $canary,
], (int) $ids['doratlpt_A']);
ProfileRight::updateProfileRights(4, ['plugin_grcmanager_doratlpt' => READ | UPDATE | CREATE | PURGE]);
