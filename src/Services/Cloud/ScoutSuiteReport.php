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
 * Issue #857 : résultats de ScoutSuite (NCC Group), fichier
 * « scoutsuite-report/scoutsuite-results/scoutsuite_results_<rapport>.js ».
 *
 * Sources officielles, lues au commit 7909f2fc6186063e5c9e7ddef8c4d7d1072c8f3d (version 5.14.0) du
 * dépôt https://github.com/nccgroup/ScoutSuite (liens courts : .../ScoutSuite/blob/7909f2f/<fichier>) :
 * - ScoutSuite/output/utils.py, get_filename() : fichier « RESULTS » d'extension « js » dont la
 *   première ligne est « scoutsuite_results = » ;
 * - ScoutSuite/output/result_encoder.py, JavaScriptEncoder.save_to_file() : cette ligne, puis le
 *   JSON (json.dumps) de l'objet du fournisseur ; load_from_file() relit le fichier en retirant la
 *   première ligne : c'est ce que fait extractJson(), sans jamais exécuter de JavaScript ;
 * - ScoutSuite/providers/base/provider.py : provider_code, provider_name, account_id, last_run
 *   (time au format « %Y-%m-%d %H:%M:%S%z », ruleset_name, version, summary par service) ;
 *   ScoutSuite/providers/{aws,azure,gcp}/provider.py : codes « aws », « azure », « gcp » ;
 * - ScoutSuite/core/processingengine.py : services.<service>.findings.<règle> avec description,
 *   level, items (chemins des ressources signalées), checked_items, flagged_items, service,
 *   rationale, remediation, compliance, references ;
 * - ScoutSuite/core/rule.py (clé de la règle = nom du fichier de règle) et les règles
 *   ScoutSuite/providers/aws/rules/findings/*.json : compliance = liste de { name, version,
 *   reference } (par exemple « CIS Amazon Web Services Foundations », « 1.2.0 », « 1.13 ») ;
 * - ScoutSuite/providers/aws/rules/rulesets/default.json : niveaux « danger » et « warning ».
 *
 * Un constat = une règle dont au moins une ressource est signalée (flagged_items > 0) ; une règle
 * sans ressource signalée est conforme. ScoutSuite n'a que deux niveaux : « danger » est lu comme
 * élevé, « warning » comme moyen ; un autre niveau (non documenté) comme information.
 *
 * Non documenté, donc non deviné : aucune région par constat (les chemins des ressources sont
 * gardés comme exemples, sans en extraire de région) ; aucun nom de compte (seul account_id).
 */
final class ScoutSuiteReport
{
    /** Première ligne écrite par get_filename('RESULTS'). */
    public const JS_PREFIX = 'scoutsuite_results';

    /**
     * JSON d'un fichier de résultats de ScoutSuite (« scoutsuite_results = {...} »), extrait par
     * analyse du texte ; null si le fichier ne commence pas par cette affectation.
     */
    public static function extractJson(string $content): ?string
    {
        $content = ltrim($content);
        if (!str_starts_with($content, self::JS_PREFIX)) {
            return null;
        }
        $rest = ltrim(substr($content, strlen(self::JS_PREFIX)), " \t");
        if (!str_starts_with($rest, '=')) {
            return null;
        }
        $json = trim(substr($rest, 1));
        // Point-virgule final éventuel d'une affectation JavaScript.
        if (str_ends_with($json, ';')) {
            $json = rtrim(substr($json, 0, -1));
        }

        return $json;
    }

    /**
     * Objet de résultats de ScoutSuite : code du fournisseur et services.
     *
     * @param array<mixed> $data
     */
    public static function matches(array $data): bool
    {
        return !array_is_list($data)
            && is_string($data['provider_code'] ?? null)
            && is_array($data['services'] ?? null)
            && array_key_exists('last_run', $data);
    }

    /**
     * @param array<mixed> $data
     * @return array{error: string, tool: string, accounts: list<array<string, mixed>>, truncated: bool,
     *     skipped: int}
     */
    public static function parse(array $data): array
    {
        $provider = (string) $data['provider_code'];
        $uid = CloudReports::text($data['account_id'] ?? '', 255);
        if ($uid === '' || CloudReports::provider($provider) === '') {
            return CloudReports::failure(CloudReports::ERROR_UNKNOWN_FORMAT);
        }
        $account = CloudReports::newAccount($provider, $uid, '');
        $lastRun = is_array($data['last_run'] ?? null) ? $data['last_run'] : [];
        $account['scan_date'] = CloudReports::date($lastRun['time'] ?? '');
        $truncated = false;
        $skipped = 0;
        $stored = 0;
        foreach ($data['services'] as $service => $config) {
            if (!is_string($service) || !is_array($config) || !is_array($config['findings'] ?? null)) {
                continue;
            }
            $serviceCode = CloudReports::text($service, 64);
            $account['services'][] = $serviceCode;
            foreach ($config['findings'] as $ruleKey => $rule) {
                if (!is_string($ruleKey) || !is_array($rule)) {
                    $skipped++;
                    continue;
                }
                $items = is_array($rule['items'] ?? null) ? array_values($rule['items']) : [];
                $flagged = is_int($rule['flagged_items'] ?? null) ? (int) $rule['flagged_items'] : count($items);
                if ($flagged <= 0) {
                    $account['pass']++;
                    continue;
                }
                $account['fail']++;
                if ($stored >= CloudReports::MAX_FINDINGS) {
                    $truncated = true;
                    continue;
                }
                $account['findings'][] = self::finding($ruleKey, $rule, $serviceCode, $items, $flagged);
                $stored++;
            }
        }

        return [
            'error'     => CloudReports::ERROR_NONE,
            'tool'      => CloudReports::TOOL_SCOUTSUITE,
            'accounts'  => [$account],
            'truncated' => $truncated,
            'skipped'   => $skipped,
        ];
    }

    /**
     * @param array<mixed> $rule
     * @param list<mixed>  $items
     * @return array<string, mixed>
     */
    private static function finding(string $ruleKey, array $rule, string $service, array $items, int $flagged): array
    {
        $sample = [];
        foreach ($items as $item) {
            $item = CloudReports::text($item, 300);
            if ($item !== '' && count($sample) < CloudReports::MAX_SAMPLE) {
                $sample[] = $item;
            }
        }
        $frameworks = [];
        foreach ((array) ($rule['compliance'] ?? []) as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $name = trim(
                CloudReports::text($entry['name'] ?? '', 100) . ' ' . CloudReports::text($entry['version'] ?? '', 20)
            );
            $reference = CloudReports::text($entry['reference'] ?? '', 40);
            if ($name !== '' && $reference !== '') {
                $frameworks[$name][] = $reference;
            }
        }
        $references = [];
        foreach ((array) ($rule['references'] ?? []) as $reference) {
            $reference = CloudReports::text($reference, 500);
            if ($reference !== '' && count($references) < 5) {
                $references[] = $reference;
            }
        }
        $remediation = CloudReports::text($rule['remediation'] ?? '', 4000, true);
        if ($references !== []) {
            $remediation = trim($remediation . "\n\n" . implode("\n", $references));
        }

        return [
            'check_id'        => CloudReports::text($ruleKey, 255),
            'title'           => CloudReports::text($rule['description'] ?? '', 255),
            'service'         => $service,
            'region'          => '',
            'resource_uid'    => '',
            'resource_name'   => '',
            'resource_type'   => '',
            'resource_count'  => $flagged,
            'resource_sample' => implode("\n", $sample),
            'severity'        => self::severity((string) ($rule['level'] ?? '')),
            'frameworks'      => CloudReports::keepFrameworks($frameworks),
            'detail'          => '',
            'risk'            => CloudReports::text($rule['rationale'] ?? '', 4000, true),
            'remediation'     => mb_substr($remediation, 0, 6000),
        ];
    }

    public static function severity(string $level): string
    {
        return match (strtolower(trim($level))) {
            'danger'  => CloudReports::SEVERITY_HIGH,
            'warning' => CloudReports::SEVERITY_MEDIUM,
            default   => CloudReports::SEVERITY_INFO,
        };
    }
}
