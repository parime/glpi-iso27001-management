<?php

/**
 * Issue #857 : compte, import et constat cloud piégés (nom du compte, fichier, contrôle, titre,
 * service, région, ressource, référentiels, détail, risque et correction), page de la sécurité du
 * cloud public, détail du constat, preuve A.5.23. Fragment inclus par tests/security/setup.php xss.
 */

use GlpiPlugin\Grcmanager\Install\CloudSecurityTables;

$entityCloud = (int) ($DB->request([
    'SELECT' => 'entities_id', 'FROM' => 'glpi_computers', 'WHERE' => ['id' => (int) $ids['computer_A']],
])->current()['entities_id'] ?? 0);
$DB->insert(CloudSecurityTables::ACCOUNTS, [
    'entities_id' => $entityCloud, 'provider' => mb_substr($canary, 0, 32), 'account_uid' => 'xss-' . uniqid(),
    'name' => mb_substr($canary, 0, 255), 'last_scan' => date('Y-m-d H:i:s'),
]);
$xssCloudAccount = (int) $DB->insertId();
$DB->insert(CloudSecurityTables::IMPORTS, [
    'entities_id' => $entityCloud, CloudSecurityTables::ACCOUNT_FK => $xssCloudAccount,
    'tool' => mb_substr($canary, 0, 32), 'scan_date' => date('Y-m-d H:i:s'),
    'file_name' => mb_substr($canary, 0, 255), 'file_sha256' => hash('sha256', uniqid('xss', true)),
    'date_import' => date('Y-m-d H:i:s'),
]);
$xssCloudImport = (int) $DB->insertId();
$DB->insert(CloudSecurityTables::FINDINGS, [
    'entities_id' => $entityCloud, CloudSecurityTables::ACCOUNT_FK => $xssCloudAccount,
    CloudSecurityTables::IMPORT_FK => $xssCloudImport, 'tool' => 'prowler',
    'finding_key' => hash('sha256', uniqid('xss-cloud', true)), 'check_id' => mb_substr($canary, 0, 255),
    'title' => mb_substr($canary, 0, 255), 'service' => mb_substr($canary, 0, 64),
    'region' => mb_substr($canary, 0, 64), 'resource_uid' => mb_substr($canary, 0, 500),
    'resource_name' => mb_substr($canary, 0, 255), 'resource_type' => mb_substr($canary, 0, 128),
    'resource_count' => 2, 'resource_sample' => $canary, 'severity' => 'critical',
    'frameworks' => 'ISO27001-2022: ' . mb_substr($canary, 0, 200), 'iso_controls' => mb_substr($canary, 0, 255),
    'detail' => $canary, 'risk' => $canary, 'remediation' => $canary,
    'first_seen' => date('Y-m-d H:i:s'), 'opened_at' => date('Y-m-d H:i:s'), 'last_seen' => date('Y-m-d H:i:s'),
]);
$out['cloud_xss_finding'] = (int) $DB->insertId();
$out['control_a523'] = (int) ($DB->request([
    'SELECT' => 'id', 'FROM' => 'glpi_plugin_grcmanager_controls', 'WHERE' => ['code' => 'A.5.23'], 'LIMIT' => 1,
])->current()['id'] ?? 0);
