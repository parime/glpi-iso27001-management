<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Services\Cloud;

/**
 * Issue #857 : rapport de Prowler au format JSON-OCSF (option « -M json-ocsf », fichier
 * « *.ocsf.json »), une liste d'objets « Detection Finding » (classe OCSF 2004).
 *
 * Sources officielles, lues au commit a38d6d62a563ff88646ccc102f682120ea10e72b du dépôt
 * https://github.com/prowler-cloud/prowler (lien court d'un fichier :
 * https://github.com/prowler-cloud/prowler/blob/a38d6d6/<fichier>) :
 * - format et correspondance des champs : https://docs.prowler.com/user-guide/cli/tutorials/reporting
 *   (docs/user-guide/cli/tutorials/reporting.mdx), section « JSON-OCSF » et tableau « V4 Deprecations » ;
 * - code qui écrit le fichier : prowler/lib/outputs/ocsf/ocsf.py ;
 * - exemples : examples/output/example_output_{aws,azure,gcp}.ocsf.json (même commit) ;
 * - clés des référentiels (« CIS-3.0 », « ISO27001-2022 » : « Framework-Version ») :
 *   prowler/lib/outputs/compliance/compliance_check.py et prowler/compliance/<fournisseur>/
 *   iso27001_2022_<fournisseur>.json (exigences « A.5.23 »...) ;
 * - schéma OCSF « Detection Finding » : https://schema.ocsf.io/1.4.0/classes/detection_finding
 *   (severity_id 0 Unknown, 1 Informational, 2 Low, 3 Medium, 4 High, 5 Critical, 6 Fatal, 99 Other ;
 *   status_id 1 New, 3 Suppressed...).
 *
 * Champs lus : status_code (PASS, FAIL, MANUAL : statut du contrôle), status (« Suppressed » pour un
 * constat mis en sourdine dans Prowler), severity_id et severity, metadata.event_code (identifiant
 * du contrôle), finding_info.title, status_detail, risk_details, remediation.desc et references,
 * resources[0] (uid, name, region, group.name = service), cloud.provider, cloud.account (uid,
 * name), unmapped.provider_uid (compte sans objet « cloud », Kubernetes), unmapped.compliance, time.
 *
 * Non documenté, donc non deviné : le fuseau de « time_dt » (sans décalage) ; seul « time »
 * (horodatage Unix) est lu.
 */
final class ProwlerOcsfReport
{
    /** Classe OCSF « Detection Finding ». */
    public const OCSF_CLASS_DETECTION_FINDING = 2004;

    /**
     * Un rapport JSON-OCSF de Prowler : une liste dont le premier élément est un Detection Finding
     * produit par Prowler.
     *
     * @param array<mixed> $data
     */
    public static function matches(array $data): bool
    {
        if (!array_is_list($data)) {
            return false;
        }
        if ($data === []) {
            return true;
        }
        $first = $data[0];

        return is_array($first) && self::isProwlerFinding($first);
    }

    /**
     * @param array<mixed> $item
     */
    private static function isProwlerFinding(array $item): bool
    {
        $product = $item['metadata']['product'] ?? null;

        return (int) ($item['class_uid'] ?? 0) === self::OCSF_CLASS_DETECTION_FINDING
            && is_array($product)
            && (strtolower((string) ($product['uid'] ?? '')) === 'prowler'
                || strtolower((string) ($product['name'] ?? '')) === 'prowler');
    }

    /**
     * @param array<mixed> $data
     * @return array{error: string, tool: string, accounts: list<array<string, mixed>>, truncated: bool,
     *     skipped: int}
     */
    public static function parse(array $data): array
    {
        $accounts = [];
        $stored = 0;
        $truncated = false;
        $skipped = 0;
        foreach ($data as $item) {
            if (!is_array($item) || !self::isProwlerFinding($item)) {
                $skipped++;
                continue;
            }
            $cloud = is_array($item['cloud'] ?? null) ? $item['cloud'] : [];
            $account = is_array($cloud['account'] ?? null) ? $cloud['account'] : [];
            $unmapped = is_array($item['unmapped'] ?? null) ? $item['unmapped'] : [];
            $provider = CloudReports::text($cloud['provider'] ?? ($unmapped['provider'] ?? ''), 32);
            $uid = CloudReports::text($account['uid'] ?? '', 255);
            if ($uid === '') {
                $uid = CloudReports::text($unmapped['provider_uid'] ?? '', 255);
            }
            if ($uid === '' || CloudReports::provider($provider) === '') {
                $skipped++;
                continue;
            }
            $key = CloudReports::provider($provider) . '|' . $uid;
            if (!isset($accounts[$key])) {
                if (count($accounts) >= CloudReports::MAX_ACCOUNTS) {
                    $truncated = true;
                    continue;
                }
                $accounts[$key] = CloudReports::newAccount($provider, $uid, (string) ($account['name'] ?? ''));
            }
            $date = CloudReports::date($item['time'] ?? null);
            if ($date !== '' && $date > $accounts[$key]['scan_date']) {
                $accounts[$key]['scan_date'] = $date;
            }
            $resource = is_array($item['resources'][0] ?? null) ? $item['resources'][0] : [];
            $service = CloudReports::text($resource['group']['name'] ?? '', 64);
            if ($service !== '') {
                $accounts[$key]['services'][$service] = true;
            }
            $status = strtoupper(CloudReports::text($item['status_code'] ?? '', 16));
            if ($status === 'PASS') {
                $accounts[$key]['pass']++;
                continue;
            }
            if ($status === 'MANUAL') {
                $accounts[$key]['manual']++;
                continue;
            }
            if ($status !== 'FAIL') {
                $skipped++;
                continue;
            }
            // Constat mis en sourdine dans Prowler (status_id 3 « Suppressed ») : compté, non suivi.
            $suppressed = (int) ($item['status_id'] ?? 0) === 3
                || strtolower((string) ($item['status'] ?? '')) === 'suppressed';
            if ($suppressed) {
                $accounts[$key]['muted']++;
                continue;
            }
            $accounts[$key]['fail']++;
            if ($stored >= CloudReports::MAX_FINDINGS) {
                $truncated = true;
                continue;
            }
            $accounts[$key]['findings'][] = self::finding($item, $resource, $service, $cloud);
            $stored++;
        }
        foreach ($accounts as &$account) {
            $account['services'] = array_keys($account['services']);
        }
        unset($account);

        return [
            'error'     => CloudReports::ERROR_NONE,
            'tool'      => CloudReports::TOOL_PROWLER,
            'accounts'  => array_values($accounts),
            'truncated' => $truncated,
            'skipped'   => $skipped,
        ];
    }

    /**
     * @param array<mixed> $item
     * @param array<mixed> $resource
     * @param array<mixed> $cloud
     * @return array<string, mixed>
     */
    private static function finding(array $item, array $resource, string $service, array $cloud): array
    {
        $info = is_array($item['finding_info'] ?? null) ? $item['finding_info'] : [];
        $remediation = is_array($item['remediation'] ?? null) ? $item['remediation'] : [];
        $references = [];
        foreach ((array) ($remediation['references'] ?? []) as $reference) {
            $reference = CloudReports::text($reference, 500);
            if ($reference !== '' && count($references) < 5) {
                $references[] = $reference;
            }
        }
        $frameworks = [];
        $compliance = $item['unmapped']['compliance'] ?? null;
        if (is_array($compliance)) {
            foreach ($compliance as $name => $requirements) {
                if (is_string($name) && is_array($requirements)) {
                    $frameworks[$name] = array_values(array_filter($requirements, 'is_scalar'));
                }
            }
        }
        $frameworks = CloudReports::keepFrameworks($frameworks);
        $remediationText = CloudReports::text($remediation['desc'] ?? '', 4000, true);
        if ($references !== []) {
            $remediationText = trim($remediationText . "\n\n" . implode("\n", $references));
        }

        return [
            'check_id'       => CloudReports::text($item['metadata']['event_code'] ?? '', 255),
            'title'          => CloudReports::text($info['title'] ?? '', 255),
            'service'        => $service,
            'region'         => CloudReports::text($resource['region'] ?? ($cloud['region'] ?? ''), 64),
            'resource_uid'   => CloudReports::text($resource['uid'] ?? '', 500),
            'resource_name'  => CloudReports::text($resource['name'] ?? '', 255),
            'resource_type'  => CloudReports::text($resource['type'] ?? '', 128),
            'resource_count' => 1,
            'resource_sample' => '',
            'severity'       => self::severity($item),
            'frameworks'     => $frameworks,
            'detail'         => CloudReports::text($item['status_detail'] ?? ($item['message'] ?? ''), 2000, true),
            'risk'           => CloudReports::text($item['risk_details'] ?? '', 4000, true),
            'remediation'    => mb_substr($remediationText, 0, 6000),
        ];
    }

    /**
     * Gravité d'un Detection Finding : d'après severity_id (OCSF), sinon d'après le libellé.
     *
     * @param array<mixed> $item
     */
    public static function severity(array $item): string
    {
        $id = $item['severity_id'] ?? null;
        if (is_int($id)) {
            return match ($id) {
                5, 6    => CloudReports::SEVERITY_CRITICAL,
                4       => CloudReports::SEVERITY_HIGH,
                3       => CloudReports::SEVERITY_MEDIUM,
                2       => CloudReports::SEVERITY_LOW,
                default => CloudReports::SEVERITY_INFO,
            };
        }

        return match (strtolower(CloudReports::text($item['severity'] ?? '', 32))) {
            'critical', 'fatal' => CloudReports::SEVERITY_CRITICAL,
            'high'              => CloudReports::SEVERITY_HIGH,
            'medium'            => CloudReports::SEVERITY_MEDIUM,
            'low'               => CloudReports::SEVERITY_LOW,
            default             => CloudReports::SEVERITY_INFO,
        };
    }
}
