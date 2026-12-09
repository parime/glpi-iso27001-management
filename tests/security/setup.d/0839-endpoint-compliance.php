<?php

/**
 * Issue #839 : conformité des postes lue dans Microsoft Intune et Defender for Endpoint. Fragment inclus
 * par tests/security/setup.php (jeu de données) : application Entra ID fictive configurée si aucune ne
 * l'est (aucune lecture n'est lancée, la lecture automatique reste désactivée), lecture d'Intune et de
 * Defender cochée (le module n'est actif qu'ainsi) et, par entité, un appareil de chaque source.
 * Rejouable sans doublon. Nommé « 0839 » pour passer avant 1037-menu-sections.php : le menu relevé par
 * ce fragment doit déjà compter l'onglet Conformité des postes.
 */

use GlpiPlugin\Grcmanager\Install\EndpointComplianceTables;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceConfig;

if (!EntraGraphConfig::isConfigured()) {
    EntraGraphConfig::save(
        'securite.onmicrosoft.com',
        '83900000-0000-4000-8000-000000000839',
        'secret-fictif-securite',
        false
    );
}
\Config::setConfigurationValues(EndpointComplianceConfig::CONTEXT, [
    EndpointComplianceConfig::INTUNE_KEY   => '1',
    EndpointComplianceConfig::DEFENDER_KEY => '1',
]);
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    foreach (['intune', 'defender'] as $source) {
        $key = 'securite-839-' . $source . '-' . $suffix;
        if (countElementsInTable(EndpointComplianceTables::TABLE, ['device_key' => $key]) === 0) {
            $DB->insert(EndpointComplianceTables::TABLE, [
                'entities_id' => $entity, 'is_recursive' => 0, 'source' => $source, 'device_key' => $key,
                'name' => 'Poste conformite securite ' . $suffix, 'serial' => '', 'aad_device_id' => '',
                'os' => 'Windows', 'os_version' => '11', 'computers_id' => 0,
                'compliance' => $source === 'intune' ? 'noncompliant' : '',
                'is_encrypted' => $source === 'intune' ? 0 : null, 'owner_type' => '',
                'date_last_sync' => date('Y-m-d H:i:s'), 'health_status' => $source === 'defender' ? 'Inactive' : '',
                'exposure_level' => $source === 'defender' ? 'High' : '', 'risk_score' => '',
                'onboarding_status' => '', 'vuln_total' => 1, 'vuln_critical' => 1, 'vuln_high' => 0,
                'vuln_medium' => 0, 'vuln_low' => 0, 'cves' => 'CVE-2026-0839', 'date_import' => date('Y-m-d H:i:s'),
            ]);
        }
    }
}
