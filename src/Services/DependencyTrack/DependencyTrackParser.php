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

namespace GlpiPlugin\Grcmanager\Services\DependencyTrack;

/**
 * Issue #1442 : lecture des réponses de l'API REST v1 de Dependency-Track (fonctions pures).
 *
 * Champs lus : ceux des schémas de la spécification OpenAPI 4.14 (About, TeamSelfResponse, Project,
 * ProjectMetrics, PolicyViolation, PolicyCondition, Policy, ViolationAnalysis), et pour les constats
 * (schéma Finding, dont component, vulnerability, analysis et attribution sont des objets libres
 * dans la spécification) les clés relevées dans les réponses réelles d'un serveur 4.14.8 du
 * laboratoire (tests/fixtures/dependency-track/). epssScore et epssPercentile, absents des réponses
 * du laboratoire (miroir EPSS non chargé), sont les clés posées par le serveur lui-même dans la
 * classe officielle Finding :
 * https://github.com/DependencyTrack/dependency-track/blob/4.14.x/src/main/java/org/dependencytrack/model/Finding.java
 * Aucun champ deviné : un champ absent reste vide.
 * Dates : nombres de millisecondes depuis l'époque UNIX (« UNIX epoch timestamp in milliseconds »).
 * États d'analyse : https://docs.dependencytrack.org/triage/analysis-states/ (et RESOLVED, valeur
 * de l'énumération analysisState de la spécification).
 */
final class DependencyTrackParser
{
    /** Énumération analysisState (schéma Analysis). */
    public const ANALYSIS_STATES = [
        'EXPLOITABLE', 'IN_TRIAGE', 'FALSE_POSITIVE', 'NOT_AFFECTED', 'RESOLVED', 'NOT_SET',
    ];

    /** Énumération severity des vulnérabilités. */
    public const SEVERITIES = ['CRITICAL', 'HIGH', 'MEDIUM', 'LOW', 'INFO', 'UNASSIGNED'];

    /** Énumération violationState (schéma Policy). */
    public const VIOLATION_STATES = ['FAIL', 'WARN', 'INFO'];

    /** Énumération type (schéma PolicyViolation). */
    public const VIOLATION_TYPES = ['LICENSE', 'SECURITY', 'OPERATIONAL'];

    /** Énumération analysisState (schéma ViolationAnalysis). */
    public const VIOLATION_ANALYSIS_STATES = ['APPROVED', 'REJECTED', 'NOT_SET'];

    public static function isUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    /** Liste JSON (tableau d'objets) ; null si la réponse n'en est pas une. */
    public static function list(string $body): ?array
    {
        $json = json_decode($body, true);
        if (!is_array($json) || !array_is_list($json)) {
            return null;
        }

        return array_values(array_filter($json, 'is_array'));
    }

    /** Version du serveur (About.version), '' si absente. */
    public static function version(string $body): string
    {
        $json = json_decode($body, true);
        $version = is_array($json) ? ($json['version'] ?? '') : '';

        return is_string($version) ? self::text($version, 50) : '';
    }

    /**
     * Équipe de la clé (TeamSelfResponse) : nom et noms des droits.
     *
     * @return array{name: string, permissions: list<string>}|null
     */
    public static function team(string $body): ?array
    {
        $json = json_decode($body, true);
        if (!is_array($json) || !is_array($json['permissions'] ?? [])) {
            return null;
        }
        $permissions = [];
        foreach ($json['permissions'] ?? [] as $permission) {
            $name = is_array($permission) ? ($permission['name'] ?? null) : null;
            if (is_string($name) && preg_match('/^[A-Z_]{1,64}$/', $name) === 1) {
                $permissions[] = $name;
            }
        }

        return ['name' => self::text($json['name'] ?? '', 255), 'permissions' => $permissions];
    }

    /**
     * Droits qui permettent de modifier Dependency-Track : tous sauf ceux de lecture (VIEW_*).
     *
     * @param list<string> $permissions
     * @return list<string>
     */
    public static function writePermissions(array $permissions): array
    {
        return array_values(array_filter(
            $permissions,
            static fn (string $name): bool => !str_starts_with($name, 'VIEW_')
        ));
    }

    /**
     * Projet (schéma Project, avec ses métriques ProjectMetrics) ; null sans uuid valable.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>|null
     */
    public static function project(array $item): ?array
    {
        $uuid = $item['uuid'] ?? '';
        if (!is_string($uuid) || !self::isUuid($uuid)) {
            return null;
        }
        $metrics = is_array($item['metrics'] ?? null) ? $item['metrics'] : [];
        $count = static fn (string $key): int => max(0, is_numeric($metrics[$key] ?? null) ? (int) $metrics[$key] : 0);
        $risk = $metrics['inheritedRiskScore'] ?? ($item['lastInheritedRiskScore'] ?? null);

        return [
            'uuid'             => strtolower($uuid),
            'name'             => self::text($item['name'] ?? '', 255),
            'version'          => self::text($item['version'] ?? '', 255),
            'classifier'       => self::code($item['classifier'] ?? '', 32),
            'is_active'        => ($item['active'] ?? true) !== false ? 1 : 0,
            'last_bom_import'  => self::date($item['lastBomImport'] ?? null),
            'last_analysis'    => self::date($item['lastVulnerabilityAnalysis'] ?? null),
            'has_metrics'      => $metrics !== [] ? 1 : 0,
            'critical'         => $count('critical'),
            'high'             => $count('high'),
            'medium'           => $count('medium'),
            'low'              => $count('low'),
            'unassigned'       => $count('unassigned'),
            'findings_total'   => $count('findingsTotal'),
            'findings_audited' => $count('findingsAudited'),
            'suppressed'       => $count('suppressed'),
            'policy_fail'      => $count('policyViolationsFail'),
            'policy_warn'      => $count('policyViolationsWarn'),
            'policy_info'      => $count('policyViolationsInfo'),
            'risk_score'       => is_numeric($risk) ? round((float) $risk, 2) : null,
        ];
    }

    /**
     * Constat (Finding) : composant, vulnérabilité, analyse. null sans les identifiants.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>|null
     */
    public static function finding(array $item): ?array
    {
        $component = is_array($item['component'] ?? null) ? $item['component'] : [];
        $vulnerability = is_array($item['vulnerability'] ?? null) ? $item['vulnerability'] : [];
        $analysis = is_array($item['analysis'] ?? null) ? $item['analysis'] : [];
        $attribution = is_array($item['attribution'] ?? null) ? $item['attribution'] : [];
        $componentUuid = (string) ($component['uuid'] ?? '');
        $vulnUuid = (string) ($vulnerability['uuid'] ?? '');
        $vulnId = self::text($vulnerability['vulnId'] ?? '', 100);
        if (!self::isUuid($componentUuid) || !self::isUuid($vulnUuid) || $vulnId === '') {
            return null;
        }
        $severity = strtoupper((string) ($vulnerability['severity'] ?? ''));
        $state = strtoupper((string) ($analysis['state'] ?? 'NOT_SET'));

        return [
            'component_uuid'    => strtolower($componentUuid),
            'vulnerability_uuid' => strtolower($vulnUuid),
            'component_name'    => self::text($component['name'] ?? '', 255),
            'component_version' => self::text($component['version'] ?? '', 255),
            'purl'              => self::text($component['purl'] ?? '', 255),
            'latest_version'    => self::text($component['latestVersion'] ?? '', 100),
            'vuln_id'           => $vulnId,
            'cve_id'            => self::cveOf($vulnId, $vulnerability['aliases'] ?? []),
            'source'            => self::code($vulnerability['source'] ?? '', 32),
            'title'             => self::text($vulnerability['title'] ?? '', 255),
            'severity'          => in_array($severity, self::SEVERITIES, true) ? $severity : 'UNASSIGNED',
            'cvss'              => self::score($vulnerability['cvssV3BaseScore'] ?? null, 10.0),
            'epss'              => self::score($vulnerability['epssScore'] ?? null, 1.0),
            'epss_percentile'   => self::score($vulnerability['epssPercentile'] ?? null, 1.0),
            'analysis_state'    => in_array($state, self::ANALYSIS_STATES, true) ? $state : 'NOT_SET',
            'is_suppressed'     => ($analysis['isSuppressed'] ?? false) === true ? 1 : 0,
            'date_attributed'   => self::date($attribution['attributedOn'] ?? null),
        ];
    }

    /**
     * Violation d'une règle (PolicyViolation) ; null sans uuid valable.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>|null
     */
    public static function violation(array $item): ?array
    {
        $uuid = (string) ($item['uuid'] ?? '');
        if (!self::isUuid($uuid)) {
            return null;
        }
        $condition = is_array($item['policyCondition'] ?? null) ? $item['policyCondition'] : [];
        $policy = is_array($condition['policy'] ?? null) ? $condition['policy'] : [];
        $component = is_array($item['component'] ?? null) ? $item['component'] : [];
        $analysis = is_array($item['analysis'] ?? null) ? $item['analysis'] : [];
        $type = strtoupper((string) ($item['type'] ?? ''));
        $state = strtoupper((string) ($policy['violationState'] ?? ''));
        $analysisState = strtoupper((string) ($analysis['analysisState'] ?? 'NOT_SET'));

        return [
            'uuid'               => strtolower($uuid),
            'type'               => in_array($type, self::VIOLATION_TYPES, true) ? $type : '',
            'violation_state'    => in_array($state, self::VIOLATION_STATES, true) ? $state : 'INFO',
            'policy_name'        => self::text($policy['name'] ?? '', 255),
            'condition_subject'  => self::code($condition['subject'] ?? '', 32),
            'condition_operator' => self::code($condition['operator'] ?? '', 40),
            'condition_value'    => self::text($condition['value'] ?? '', 255),
            'component_name'     => self::text($component['name'] ?? '', 255),
            'component_version'  => self::text($component['version'] ?? '', 255),
            'analysis_state'     => in_array($analysisState, self::VIOLATION_ANALYSIS_STATES, true)
                ? $analysisState : 'NOT_SET',
            'is_suppressed'      => ($analysis['isSuppressed'] ?? false) === true ? 1 : 0,
            'date_occurred'      => self::date($item['timestamp'] ?? null),
        ];
    }

    /**
     * Identifiant CVE d'une vulnérabilité : le sien, sinon le premier alias cveId (sources GitHub,
     * OSV…), '' sinon.
     */
    public static function cveOf(string $vulnId, mixed $aliases): string
    {
        $isCve = static fn (mixed $id): bool => is_string($id) && preg_match('/^CVE-\d{4}-\d{4,}$/', $id) === 1;
        if ($isCve($vulnId)) {
            return $vulnId;
        }
        foreach (is_array($aliases) ? $aliases : [] as $alias) {
            $cve = is_array($alias) ? ($alias['cveId'] ?? null) : null;
            if ($isCve($cve)) {
                return (string) $cve;
            }
        }

        return '';
    }

    /** Date SQL d'un nombre de millisecondes depuis l'époque, null sinon. */
    public static function date(mixed $milliseconds): ?string
    {
        if (!is_int($milliseconds) && !(is_float($milliseconds) && is_finite($milliseconds))) {
            return null;
        }
        $seconds = intdiv((int) $milliseconds, 1000);

        return $seconds > 0 && $seconds < 4102444800 ? gmdate('Y-m-d H:i:s', $seconds) : null;
    }

    private static function score(mixed $value, float $max): ?float
    {
        return is_numeric($value) && (float) $value >= 0 && (float) $value <= $max ? round((float) $value, 5) : null;
    }

    private static function text(mixed $value, int $length): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value));

        return mb_substr($value, 0, $length);
    }

    private static function code(mixed $value, int $length): string
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9_]{1,' . $length . '}$/', $value) === 1
            ? strtoupper($value) : '';
    }
}
