<?php

/**
 * Issue #1898 : analyses d'intérêt légitime (RGPD). Un traitement fondé sur l'intérêt légitime dans A et un
 * dans B, avec leur analyse en brouillon. Fragment inclus par tests/security/setup.php.
 */

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['lia_activity_' . $suffix] = $add(new \GlpiPlugin\Grcmanager\ProcessingActivity(), [
        'name'        => 'Traitement LIA securite ' . $suffix,
        'entities_id' => $entity,
        'purpose'     => 'Finalite fictive LIA',
        'legal_basis' => 'legitimate_interests',
    ]);
    $activity1898 = (int) $ids['lia_activity_' . $suffix];
    if (\GlpiPlugin\Grcmanager\LegitimateInterest::forActivity($activity1898) === null) {
        \GlpiPlugin\Grcmanager\LegitimateInterest::saveForm($activity1898, [
            'answers' => ['interest' => 'Interet fictif securite ' . $suffix],
        ]);
    }
}
