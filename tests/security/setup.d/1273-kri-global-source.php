<?php

/**
 * Issue #1273 : fragment inclus par tests/security/setup.php (jeu de données). KRI de sources
 * globales et profil qui lit les registres sensibles sans le droit général du SMSI.
 *
 * - Profil « Securite ISO - registres sensibles seuls » (compte iso-sensible-seul, entité A) : lecture
 *   des registres sensibles (indicateurs de risque), aucun droit général du SMSI, donc ni les mesures
 *   ni les non-conformités.
 * - KRI de A sur deux sources globales : « tests d'efficacité en retard » (exige la lecture des
 *   mesures) et « risques au-delà de la tolérance » (aucun droit propre, registre des risques).
 *   Insertion directe avec une dernière valeur : seule la visibilité est contrôlée. KRI inactifs :
 *   la tâche planifiée de relevé ne les mesure pas pendant le passage des profils en lecture seule.
 */

$ids['user_sensitive_only'] = $userId('iso-sensible-seul', $a, $profileId('Securite ISO - registres sensibles seuls', [
    'plugin_grcmanager'                  => 0,
    'plugin_grcmanager_sensitive'        => READ,
    'plugin_grcmanager_gdpr'             => 0,
    'plugin_grcmanager_continuity'       => 0,
    'plugin_grcmanager_securityincident' => 0,
]));

$kriGlobal = static function (string $name, string $source) use ($insertOnce, $a): int {
    return $insertOnce('glpi_plugin_grcmanager_riskindicators', [
        'name' => $name, 'entities_id' => $a, 'source' => $source, 'is_active' => 0,
        'last_value' => 7, 'last_value_date' => date('Y-m-d'), 'status' => 'none',
    ]);
};
$ids['kri_global_controls_A'] = $kriGlobal('KRI tests en retard securite A', 'overdue_control_tests');
$ids['kri_global_risks_A'] = $kriGlobal('KRI risques hors tolerance securite A', 'risks_above_tolerance');
