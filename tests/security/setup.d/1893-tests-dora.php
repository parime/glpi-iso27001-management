<?php

/**
 * Issue #1893 : programme de tests DORA et TLPT. Fragment inclus par tests/security/setup.php (jeu de
 * données), lu par access-matrix.d/1893-tests-dora.sh et xss-check.d/1893-tests-dora.sh. Le référentiel DORA
 * est activé par setup.php.
 *
 * - un test réalisé et un TLPT dans l'entité A, les mêmes dans l'entité B ;
 * - établissement désigné : le droit dédié au TLPT existe, donné au seul « gestionnaire A » (profil limited
 *   de la matrice) ; ni le lecteur, ni le profil général, ni le super-admin ne l'ont.
 */

use GlpiPlugin\Grcmanager\DoraTestingConfig;
use GlpiPlugin\Grcmanager\Install\DoraTestingTables;

DoraTestingConfig::save(['designated' => true]);
$tlptManager = new Profile();
if ($tlptManager->getFromDBByCrit(['name' => 'Securite ISO - gestionnaire A'])) {
    ProfileRight::updateProfileRights((int) $tlptManager->getID(), [
        DoraTestingTables::TLPT_RIGHT => READ | UPDATE | CREATE | PURGE,
    ]);
}
foreach (['A' => $a, 'B' => $b] as $suffix1893 => $entity1893) {
    $ids['doratest_' . $suffix1893] = $insertOnce(DoraTestingTables::TESTS, [
        'name' => 'Test DORA fictif securite ' . $suffix1893, 'entities_id' => $entity1893, 'year' => 2026,
        'test_type' => 'penetration', 'tester' => 'internal', 'planned_date' => '2026-01-15',
        'performed_date' => '2026-01-20', 'result' => 'findings',
    ]);
    $ids['doratlpt_' . $suffix1893] = $insertOnce(DoraTestingTables::TLPTS, [
        'name' => 'TLPT fictif securite ' . $suffix1893, 'entities_id' => $entity1893, 'phase' => 'preparation',
        'tester' => 'external', 'frequency_months' => 36,
    ]);
}
