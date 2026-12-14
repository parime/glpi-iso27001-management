<?php

/**
 * Issue #857 : sécurité du cloud public (Prowler, ScoutSuite). Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/857-cloud-security.sh : dans
 * chaque entité, un compte cloud fictif, un import et un constat ouvert. Rejouable sans doublon
 * (compte, import et constat retrouvés par leur clé).
 */

use GlpiPlugin\Grcmanager\Install\CloudSecurityTables;

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $accountUid = $suffix === 'A' ? '111111111111' : '222222222222';
    $account = $DB->request([
        'SELECT' => 'id', 'FROM' => CloudSecurityTables::ACCOUNTS,
        'WHERE'  => ['entities_id' => $entity, 'provider' => 'aws', 'account_uid' => $accountUid],
    ])->current();
    if ($account === null) {
        $DB->insert(CloudSecurityTables::ACCOUNTS, [
            'entities_id' => $entity, 'provider' => 'aws', 'account_uid' => $accountUid,
            'name' => 'Compte cloud securite ' . $suffix, 'last_scan' => date('Y-m-d H:i:s'),
            'date_creation' => date('Y-m-d H:i:s'), 'date_mod' => date('Y-m-d H:i:s'),
        ]);
        $accountId = (int) $DB->insertId();
    } else {
        $accountId = (int) $account['id'];
    }
    $sha = hash('sha256', 'securite-cloud-' . $suffix);
    $import = $DB->request([
        'SELECT' => 'id', 'FROM' => CloudSecurityTables::IMPORTS, 'WHERE' => ['file_sha256' => $sha],
    ])->current();
    if ($import === null) {
        $DB->insert(CloudSecurityTables::IMPORTS, [
            'entities_id' => $entity, CloudSecurityTables::ACCOUNT_FK => $accountId, 'tool' => 'prowler',
            'scan_date' => date('Y-m-d H:i:s'), 'file_name' => 'cloud-securite-' . $suffix . '.ocsf.json',
            'file_sha256' => $sha, 'fail_count' => 1, 'high_count' => 1, 'new_count' => 1,
            'date_import' => date('Y-m-d H:i:s'),
        ]);
        $importId = (int) $DB->insertId();
    } else {
        $importId = (int) $import['id'];
    }
    if (countElementsInTable(CloudSecurityTables::FINDINGS, ['finding_key' => $sha]) === 0) {
        $now = date('Y-m-d H:i:s');
        $DB->insert(CloudSecurityTables::FINDINGS, [
            'entities_id' => $entity, CloudSecurityTables::ACCOUNT_FK => $accountId,
            CloudSecurityTables::IMPORT_FK => $importId, 'tool' => 'prowler', 'finding_key' => $sha,
            'check_id' => 's3_bucket_public_access', 'title' => 'Constat cloud securite ' . $suffix,
            'service' => 's3', 'region' => 'eu-west-3', 'resource_name' => 'bucket-securite-' . strtolower($suffix),
            'resource_uid' => 'arn:aws:s3:::bucket-securite-' . strtolower($suffix), 'severity' => 'high',
            'frameworks' => 'CIS-3.0: 2.1.4 | ISO27001-2022: A.8.9', 'iso_controls' => 'A.8.9',
            'first_seen' => $now, 'opened_at' => $now, 'last_seen' => $now,
        ]);
    }
    $ids['cloudaccount_' . $suffix] = $accountId;
    $ids['cloudimport_' . $suffix] = $importId;
    $ids['cloudfinding_' . $suffix] = (int) ($DB->request([
        'SELECT' => 'id', 'FROM' => CloudSecurityTables::FINDINGS, 'WHERE' => ['finding_key' => $sha],
    ])->current()['id'] ?? 0);
}
