<?php

/**
 * Issue #1904 : méthodes de cotation. Fragment inclus par tests/security/setup.php (jeu de données).
 *
 * Les trois méthodes activées ; un risque dans A et un dans B, chacun avec un calcul CVSS à appliquer.
 */

\GlpiPlugin\Grcmanager\Services\Risk\ScoringMethodSettings::save(
    \GlpiPlugin\Grcmanager\Services\Risk\ScoringProjection::METHODS,
    []
);
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $scoringKey = 'scoring_risk_' . $suffix;
    $ids[$scoringKey] = $add(new \GlpiPlugin\Grcmanager\Risk(), [
        'title'       => 'Risque methode securite ' . $suffix,
        'entities_id' => $entity,
        'probability' => 'possible',
        'impact'      => 'medium',
        'treatment'   => 'mitigate',
    ]);
    $scoringInput = ['vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H/E:P'];
    $scoringResult = \GlpiPlugin\Grcmanager\Services\Risk\ScoringProjection::evaluate('cvss', $scoringInput);
    $ids['scoring_assessment_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_riskscoringassessments', [
        'plugin_grcmanager_risks_id' => (int) $ids[$scoringKey],
        'method'          => 'cvss',
        'inputs'          => (string) json_encode($scoringInput),
        'result'          => (string) json_encode($scoringResult),
        'justification'   => 'Calcul securite ' . $suffix,
        'status'          => 'proposed',
        'proposed_impact' => 'high',
        'users_id'        => 2,
        'date_creation'   => '2026-12-01 10:00:00',
    ]);
}
