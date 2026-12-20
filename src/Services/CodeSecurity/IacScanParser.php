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

namespace GlpiPlugin\Grcmanager\Services\CodeSecurity;

/**
 * Issue #1447 : lecture des rapports d'analyse d'infrastructure as code (Terraform, CloudFormation,
 * Kubernetes...), sans dépendance à GLPI. Le format est reconnu d'après le contenu, jamais d'après le
 * nom du fichier. Le fichier est seulement décodé comme du JSON : rien n'y est exécuté, aucun extrait
 * de code qu'il contient n'est conservé (seuls le fichier, la ligne et la ressource en cause).
 *
 * Formats lus, d'après leur documentation officielle uniquement :
 * - SARIF 2.1.0 (OASIS) : https://docs.oasis-open.org/sarif/sarif/v2.1.0/os/sarif-v2.1.0-os.html
 *   (runs[].tool.driver, results[] : ruleId, ruleIndex, kind §3.27.9, level §3.27.10, message,
 *   locations, partialFingerprints §3.27.17, fingerprints §3.27.16 ; invocations[].startTimeUtc).
 *   C'est la sortie de Checkov (`checkov -o sarif`,
 *   https://www.checkov.io/8.Outputs/SARIF.html), de KICS (`--report-formats sarif`) et de Trivy
 *   (`--format sarif`). La propriété « security-severity » d'une règle (montrée par la documentation de
 *   Checkov) suit l'échelle de GitHub :
 *   https://docs.github.com/en/code-security/code-scanning/integrating-with-code-scanning/sarif-support-for-code-scanning
 * - JSON de KICS : https://docs.kics.io/latest/results/ (kics_version, start, end, queries[] :
 *   query_name, query_id, query_url, severity, files[] : file_name, similarity_id, line,
 *   resource_type, resource_name, search_key, actual_value).
 * - JSON de Trivy (`trivy config -f json`) : https://trivy.dev/latest/docs/configuration/reporting/,
 *   exemple de https://github.com/aquasecurity/trivy/blob/main/docs/guide/target/kubernetes.md et
 *   définition publiée https://github.com/aquasecurity/trivy/blob/main/pkg/types/misconfiguration.go
 *   (SchemaVersion, ArtifactName, CreatedAt, Results[] : Target, Class, Type, Misconfigurations[] :
 *   ID, AVDID, Title, Message, Severity, PrimaryURL, Status PASS / FAIL / EXCEPTION, CauseMetadata, ou
 *   IacMetadata des versions précédentes : Resource, StartLine).
 *
 * Le JSON natif de Checkov (`-o json`) n'est pas décrit par la documentation de Checkov : il n'est pas
 * lu, la sortie SARIF de Checkov l'est.
 */
final class IacScanParser
{
    public const ERROR_NONE = '';
    public const ERROR_UNREADABLE = 'unreadable';
    public const ERROR_TOO_LARGE = 'too_large';
    public const ERROR_JSON = 'json';
    public const ERROR_FORMAT = 'format';

    public const FORMAT_SARIF = 'sarif';
    public const FORMAT_KICS = 'kics';
    public const FORMAT_TRIVY = 'trivy';

    /** Outils reconnus (colonne « tool ») ; un autre outil SARIF prend « sarif-<nom> ». */
    public const TOOL_CHECKOV = 'checkov';
    public const TOOL_KICS = 'kics';
    public const TOOL_TRIVY = 'trivy';

    public const KNOWN_TOOLS = [self::TOOL_CHECKOV, self::TOOL_KICS, self::TOOL_TRIVY];

    /** Extensions acceptées à l'envoi. */
    public const EXTENSIONS = ['json', 'sarif'];

    /** Taille maximale d'un rapport. */
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** Constats gardés au plus par rapport (les suivants sont ignorés, signalé). */
    public const MAX_FINDINGS = 5000;

    /** Profondeur maximale du JSON (le rapport le plus profond, Trivy, reste sous 10). */
    private const MAX_DEPTH = 64;

    public static function acceptedName(string $name): bool
    {
        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    /**
     * @return array{error: string, format: string, tool: string, tool_label: string, scan_date: string,
     *     findings: list<array{key: string, rule_id: string, title: string, severity: string, file: string,
     *     resource: string, line: int, message: string, url: string}>, truncated: bool}
     */
    public static function parseFile(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return self::failure(self::ERROR_UNREADABLE);
        }
        $size = (int) filesize($path);
        if ($size > self::MAX_BYTES) {
            return self::failure(self::ERROR_TOO_LARGE);
        }
        $content = file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if ($content === false || $content === '') {
            return self::failure(self::ERROR_UNREADABLE);
        }

        return self::parse($content);
    }

    /**
     * @return array{error: string, format: string, tool: string, tool_label: string, scan_date: string,
     *     findings: list<array{key: string, rule_id: string, title: string, severity: string, file: string,
     *     resource: string, line: int, message: string, url: string}>, truncated: bool}
     */
    public static function parse(string $content): array
    {
        if (strlen($content) > self::MAX_BYTES) {
            return self::failure(self::ERROR_TOO_LARGE);
        }
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        try {
            $data = json_decode($content, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            return self::failure(self::ERROR_JSON);
        }
        if (!is_array($data) || array_is_list($data)) {
            return self::failure(self::ERROR_FORMAT);
        }

        $result = match (self::detect($data)) {
            self::FORMAT_SARIF => self::parseSarif($data),
            self::FORMAT_KICS  => self::parseKics($data),
            self::FORMAT_TRIVY => self::parseTrivy($data),
            default            => self::failure(self::ERROR_FORMAT),
        };
        unset($result['seen']);

        /** @var array{error: string, format: string, tool: string, tool_label: string, scan_date: string,
         *     findings: list<array{key: string, rule_id: string, title: string, severity: string, file: string,
         *     resource: string, line: int, message: string, url: string}>, truncated: bool} $result */
        return $result;
    }

    /**
     * Format reconnu à ses champs obligatoires : SARIF (version « 2.1.0 » et runs), KICS (kics_version
     * et queries), Trivy (SchemaVersion et ArtifactName). '' sinon.
     *
     * @param array<mixed> $data
     */
    public static function detect(array $data): string
    {
        if (is_array($data['runs'] ?? null) && (string) ($data['version'] ?? '') === '2.1.0') {
            return self::FORMAT_SARIF;
        }
        if (isset($data['kics_version']) && is_array($data['queries'] ?? null)) {
            return self::FORMAT_KICS;
        }
        if (isset($data['SchemaVersion']) && array_key_exists('ArtifactName', $data)) {
            return self::FORMAT_TRIVY;
        }

        return '';
    }

    // ------------------------------------------------------------------ SARIF 2.1.0.

    /**
     * @param array<mixed> $data
     * @return array<string, mixed>
     */
    private static function parseSarif(array $data): array
    {
        $out = self::empty(self::FORMAT_SARIF);
        foreach ($data['runs'] as $run) {
            if (!is_array($run)) {
                continue;
            }
            $driver = is_array($run['tool']['driver'] ?? null) ? $run['tool']['driver'] : [];
            $name = self::text($driver['name'] ?? '', 64);
            if ($out['tool'] === '') {
                $out['tool'] = self::toolKey($name);
                $out['tool_label'] = self::label($name, self::text($driver['version'] ?? '', 32));
            }
            if ($out['scan_date'] === '') {
                $invocation = is_array($run['invocations'][0] ?? null) ? $run['invocations'][0] : [];
                $start = $invocation['startTimeUtc'] ?? $invocation['endTimeUtc'] ?? '';
                $out['scan_date'] = self::date(is_string($start) ? $start : '');
            }
            $rules = is_array($driver['rules'] ?? null) ? array_values($driver['rules']) : [];
            $rulesById = [];
            foreach ($rules as $rule) {
                if (is_array($rule) && is_string($rule['id'] ?? null)) {
                    $rulesById[$rule['id']] ??= $rule;
                }
            }
            foreach (is_array($run['results'] ?? null) ? $run['results'] : [] as $result) {
                if (!is_array($result)) {
                    continue;
                }
                // §3.27.9 : kind absent vaut « fail » ; pass, open, informational... ne sont pas des défauts.
                if ((string) ($result['kind'] ?? 'fail') !== 'fail') {
                    continue;
                }
                $rule = self::sarifRule($result, $rules, $rulesById);
                $level = self::sarifLevel($result, $rule);
                if ($level === 'none') {
                    continue;
                }
                $ruleId = self::text($result['ruleId'] ?? ($result['rule']['id'] ?? ($rule['id'] ?? '')), 128);
                $location = is_array($result['locations'][0]['physicalLocation'] ?? null)
                    ? $result['locations'][0]['physicalLocation'] : [];
                $file = self::text($location['artifactLocation']['uri'] ?? '', 255);
                $line = self::int($location['region']['startLine'] ?? 0);
                $message = self::text($result['message']['text'] ?? '', 255);
                $title = self::text(
                    $rule['shortDescription']['text'] ?? ($rule['name'] ?? ($message !== '' ? $message : $ruleId)),
                    255
                );
                $severity = IacScanRules::fromSecuritySeverity($rule['properties']['security-severity'] ?? null)
                    ?? IacScanRules::fromSarifLevel($level);
                $fingerprint = self::fingerprint($result['partialFingerprints'] ?? null)
                    ?: self::fingerprint($result['fingerprints'] ?? null);
                $key = $fingerprint !== ''
                    ? IacScanRules::key([$ruleId, $fingerprint])
                    : IacScanRules::key([$ruleId, $file, (string) $line, $message]);
                if (
                    !self::add($out, [
                    'key'      => $key,
                    'rule_id'  => $ruleId,
                    'title'    => $title,
                    'severity' => $severity,
                    'file'     => $file,
                    'resource' => '',
                    'line'     => $line,
                    'message'  => $message !== $title ? $message : '',
                    'url'      => self::url($rule['helpUri'] ?? ''),
                    ])
                ) {
                    return $out;
                }
            }
        }
        if ($out['tool'] === '') {
            $out['tool'] = self::toolKey('');
        }

        return $out;
    }

    /**
     * Règle d'un résultat : rule.index ou ruleIndex dans driver.rules, sinon par son identifiant.
     *
     * @param array<mixed> $result
     * @param list<mixed> $rules
     * @param array<string, array<mixed>> $rulesById
     * @return array<mixed>
     */
    private static function sarifRule(array $result, array $rules, array $rulesById): array
    {
        $index = $result['rule']['index'] ?? ($result['ruleIndex'] ?? null);
        if (is_int($index) && $index >= 0 && is_array($rules[$index] ?? null)) {
            return $rules[$index];
        }
        $id = $result['ruleId'] ?? ($result['rule']['id'] ?? null);

        return is_string($id) ? ($rulesById[$id] ?? []) : [];
    }

    /**
     * §3.27.10 : level du résultat, sinon defaultConfiguration.level de sa règle, sinon « warning ».
     *
     * @param array<mixed> $result
     * @param array<mixed> $rule
     */
    private static function sarifLevel(array $result, array $rule): string
    {
        $level = $result['level'] ?? ($rule['defaultConfiguration']['level'] ?? 'warning');

        return is_string($level) ? strtolower($level) : 'warning';
    }

    /** Empreinte SARIF (objet de chaînes), triée par nom ; '' si absente. */
    private static function fingerprint(mixed $prints): string
    {
        if (!is_array($prints) || $prints === [] || array_is_list($prints)) {
            return '';
        }
        $parts = [];
        foreach ($prints as $name => $value) {
            if (is_string($value) && $value !== '') {
                $parts[(string) $name] = $value;
            }
        }
        ksort($parts);

        return $parts === [] ? '' : (string) json_encode($parts);
    }

    // ------------------------------------------------------------------ KICS (JSON).

    /**
     * @param array<mixed> $data
     * @return array<string, mixed>
     */
    private static function parseKics(array $data): array
    {
        $out = self::empty(self::FORMAT_KICS);
        $out['tool'] = self::TOOL_KICS;
        $out['tool_label'] = self::label('KICS', self::text($data['kics_version'] ?? '', 32));
        $out['scan_date'] = self::date((string) ($data['end'] ?? $data['start'] ?? ''));
        foreach ($data['queries'] as $query) {
            if (!is_array($query)) {
                continue;
            }
            $ruleId = self::text($query['query_id'] ?? '', 128);
            $title = self::text($query['query_name'] ?? $ruleId, 255);
            $severity = IacScanRules::fromName((string) ($query['severity'] ?? ''));
            $url = self::url($query['query_url'] ?? '');
            foreach (is_array($query['files'] ?? null) ? $query['files'] : [] as $file) {
                if (!is_array($file)) {
                    continue;
                }
                $path = self::text($file['file_name'] ?? '', 255);
                $line = self::int($file['line'] ?? 0);
                $resource = self::text($file['resource_name'] ?? '', 255);
                $similarity = self::text($file['similarity_id'] ?? '', 128);
                $key = $similarity !== ''
                    ? IacScanRules::key([$ruleId, $similarity])
                    : IacScanRules::key([$ruleId, $path, (string) $line, self::text($file['search_key'] ?? '', 255)]);
                if (
                    !self::add($out, [
                    'key'      => $key,
                    'rule_id'  => $ruleId,
                    'title'    => $title,
                    'severity' => $severity,
                    'file'     => $path,
                    'resource' => $resource,
                    'line'     => $line,
                    'message'  => self::text($file['actual_value'] ?? '', 255),
                    'url'      => $url,
                    ])
                ) {
                    return $out;
                }
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ Trivy (JSON).

    /**
     * @param array<mixed> $data
     * @return array<string, mixed>
     */
    private static function parseTrivy(array $data): array
    {
        $out = self::empty(self::FORMAT_TRIVY);
        $out['tool'] = self::TOOL_TRIVY;
        $out['tool_label'] = self::label('Trivy', self::text($data['Trivy']['Version'] ?? '', 32));
        $out['scan_date'] = self::date((string) ($data['CreatedAt'] ?? ''));
        foreach (is_array($data['Results'] ?? null) ? $data['Results'] : [] as $result) {
            if (!is_array($result)) {
                continue;
            }
            $target = self::text($result['Target'] ?? '', 255);
            foreach (is_array($result['Misconfigurations'] ?? null) ? $result['Misconfigurations'] : [] as $misconf) {
                if (!is_array($misconf)) {
                    continue;
                }
                // PASS et EXCEPTION (exception déclarée) ne sont pas des défauts ; absent : FAIL.
                if (!in_array((string) ($misconf['Status'] ?? 'FAIL'), ['FAIL', ''], true)) {
                    continue;
                }
                $cause = is_array($misconf['CauseMetadata'] ?? null) ? $misconf['CauseMetadata']
                    : (is_array($misconf['IacMetadata'] ?? null) ? $misconf['IacMetadata'] : []);
                $ruleId = self::text($misconf['ID'] ?? ($misconf['AVDID'] ?? ''), 128);
                $resource = self::text($cause['Resource'] ?? '', 255);
                $line = self::int($cause['StartLine'] ?? 0);
                $message = self::text($misconf['Message'] ?? '', 255);
                // La ressource identifie le constat mieux que la ligne, qui bouge à chaque modification.
                $key = IacScanRules::key([
                    $ruleId, $target, $resource !== '' ? $resource : (string) $line, $resource !== '' ? '' : $message,
                ]);
                if (
                    !self::add($out, [
                    'key'      => $key,
                    'rule_id'  => $ruleId,
                    'title'    => self::text($misconf['Title'] ?? $ruleId, 255),
                    'severity' => IacScanRules::fromName((string) ($misconf['Severity'] ?? '')),
                    'file'     => $target,
                    'resource' => $resource,
                    'line'     => $line,
                    'message'  => $message,
                    'url'      => self::url($misconf['PrimaryURL'] ?? ''),
                    ])
                ) {
                    return $out;
                }
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ Outils communs.

    /**
     * Ajoute un constat (sans doublon de clé) ; false quand la limite est atteinte.
     *
     * @param array<string, mixed> $out
     * @param array{key: string, rule_id: string, title: string, severity: string, file: string,
     *     resource: string, line: int, message: string, url: string} $finding
     */
    private static function add(array &$out, array $finding): bool
    {
        if (isset($out['seen'][$finding['key']])) {
            return true;
        }
        if (count($out['findings']) >= self::MAX_FINDINGS) {
            $out['truncated'] = true;

            return false;
        }
        $out['seen'][$finding['key']] = true;
        $out['findings'][] = $finding;

        return true;
    }

    /** Outil d'après le nom du pilote SARIF : checkov, kics, trivy ou « sarif-<nom> ». */
    public static function toolKey(string $name): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
        if (in_array($slug, self::KNOWN_TOOLS, true)) {
            return $slug;
        }

        return substr('sarif' . ($slug !== '' ? '-' . $slug : ''), 0, 32);
    }

    /**
     * @return array<string, mixed>
     */
    private static function empty(string $format): array
    {
        return [
            'error' => self::ERROR_NONE, 'format' => $format, 'tool' => '', 'tool_label' => '', 'scan_date' => '',
            'findings' => [], 'truncated' => false, 'seen' => [],
        ];
    }

    /**
     * @return array{error: string, format: string, tool: string, tool_label: string, scan_date: string,
     *     findings: list<array{key: string, rule_id: string, title: string, severity: string, file: string,
     *     resource: string, line: int, message: string, url: string}>, truncated: bool}
     */
    private static function failure(string $error): array
    {
        return [
            'error' => $error, 'format' => '', 'tool' => '', 'tool_label' => '', 'scan_date' => '', 'findings' => [],
            'truncated' => false,
        ];
    }

    private static function text(mixed $value, int $max): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return '';
        }
        // Caractères de contrôle retirés (affichage sur une ligne).
        $text = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value));

        return mb_substr($text, 0, $max);
    }

    private static function int(mixed $value): int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? max(0, min(10000000, (int) $value)) : 0;
    }

    private static function url(mixed $value): string
    {
        return is_string($value) ? CodeSecurityRules::webUrl($value) : '';
    }

    private static function label(string $name, string $version): string
    {
        return mb_substr(trim($name . ' ' . $version), 0, 64);
    }

    /** Date ISO 8601 du rapport en « Y-m-d H:i:s » (UTC), '' si absente ou illisible. */
    private static function date(string $value): string
    {
        return CodeSecurityRules::parseDate(mb_substr($value, 0, 64));
    }
}
