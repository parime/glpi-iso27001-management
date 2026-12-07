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

namespace GlpiPlugin\Grcmanager\Services\Compliance;

/**
 * Issue #933 : lecture des résultats de Lynis (CISOfy, GPL), sans dépendance à GLPI. Deux fichiers
 * produits par `lynis audit system` sont acceptés :
 *
 * - le rapport `lynis-report.dat` : lignes « option=valeur », tableaux « option[]=valeur »,
 *   remarques « # » (documentation officielle, « Reporting and Logging » :
 *   https://cisofy.com/documentation/lynis/). Les constats sont écrits par ReportWarning() et
 *   ReportSuggestion() (include/functions du code source, https://github.com/CISOfy/lynis) sous la
 *   forme « warning[]=TEST|message|détails|solution| » et « suggestion[]=TEST|message|détails|solution| » ;
 * - le journal `lynis.log` : une ligne horodatée par événement, dont « Hostname: », « Performing test
 *   ID TEST (titre) », « Warning: message [test:TEST] [details:...] [solution:...] », « Suggestion: ... »
 *   et « Hardening index : [57] ».
 *
 * Gravité : Lynis n'en donne pas. La documentation officielle (« Suggestions and Warnings ») décrit
 * les avertissements comme des événements qui demandent vraiment une action et les suggestions comme
 * des pistes d'amélioration : un avertissement est gardé en gravité haute, une suggestion en gravité
 * basse.
 *
 * Compteurs : un test exécuté (tests_executed, ou « Performing test ID » du journal) sans constat est
 * conforme ; un test avec au moins un avertissement ou une suggestion est en échec. L'indice de
 * durcissement (hardening_index, sur 100) est gardé comme score de l'outil.
 *
 * Lecture durcie : taille plafonnée, lecture ligne à ligne bornée, nombre de constats et longueur des
 * textes bornés, caractères de contrôle retirés. Aucun chemin ni aucune commande lus dans le fichier
 * ne sont jamais utilisés.
 */
final class LynisParser
{
    /** Taille maximale d'un fichier importé : un journal complet fait moins d'un mégaoctet. */
    public const MAX_BYTES = 16 * 1024 * 1024;

    /** Longueur maximale d'une ligne lue (les lignes plus longues sont coupées). */
    private const MAX_LINE = 65536;

    /** Constats gardés au plus. */
    public const MAX_FINDINGS = 3000;

    /** Tests exécutés comptés au plus. */
    private const MAX_TESTS = 5000;

    /** Longueur maximale d'un texte gardé. */
    private const MAX_TEXT = 255;

    public const FORMAT_REPORT = 'lynis_report';
    public const FORMAT_LOG = 'lynis_log';

    /** Identifiants de référentiel et de profil des analyses Lynis (détection des doublons, tendance). */
    public const BENCHMARK_ID = 'lynis';
    public const PROFILE_ID = 'lynis-audit-system';

    /** Résultats gardés en détail : avertissement et suggestion de Lynis. */
    public const RESULT_WARNING = 'warning';
    public const RESULT_SUGGESTION = 'suggestion';

    /** Identifiant d'un test Lynis : lettres, chiffres et tirets (AUTH-9286, LYNIS, CUST-0001). */
    private const TEST_ID = '/^[A-Z0-9][A-Z0-9_-]{0,31}$/';

    /**
     * Format Lynis reconnu au début du fichier, '' sinon.
     */
    public static function detect(string $head): string
    {
        $head = ltrim(self::stripBom($head));
        if (str_starts_with($head, '# Lynis Report') || preg_match('/^report_version_major=\d+$/m', $head) === 1) {
            return self::FORMAT_REPORT;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} Starting Lynis /m', $head) === 1) {
            return self::FORMAT_LOG;
        }

        return '';
    }

    /**
     * Lit un rapport ou un journal Lynis.
     *
     * @return array{error: string, reports: list<array<string, mixed>>, truncated: bool}
     */
    public static function parseFile(string $path): array
    {
        $empty = ['error' => XccdfParser::ERROR_UNREADABLE, 'reports' => [], 'truncated' => false];
        if (!is_file($path) || !is_readable($path)) {
            return $empty;
        }
        $size = filesize($path);
        if ($size === false || $size === 0) {
            return $empty;
        }
        if ($size > self::MAX_BYTES) {
            return ['error' => XccdfParser::ERROR_TOO_LARGE, 'reports' => [], 'truncated' => false];
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return $empty;
        }
        $lines = [];
        try {
            while (($line = fgets($handle, self::MAX_LINE)) !== false) {
                $lines[] = $line;
            }
        } finally {
            fclose($handle);
        }

        return self::parseLines($lines);
    }

    /**
     * Lit un contenu en mémoire (tests, petits fichiers).
     *
     * @return array{error: string, reports: list<array<string, mixed>>, truncated: bool}
     */
    public static function parseString(string $content): array
    {
        if ($content === '') {
            return ['error' => XccdfParser::ERROR_UNREADABLE, 'reports' => [], 'truncated' => false];
        }
        if (strlen($content) > self::MAX_BYTES) {
            return ['error' => XccdfParser::ERROR_TOO_LARGE, 'reports' => [], 'truncated' => false];
        }
        $lines = preg_split('/\r\n|\n|\r/', $content) ?: [];

        return self::parseLines(array_map(
            static fn (string $line): string => substr($line, 0, self::MAX_LINE),
            $lines
        ));
    }

    /**
     * @param list<string> $lines
     * @return array{error: string, reports: list<array<string, mixed>>, truncated: bool}
     */
    private static function parseLines(array $lines): array
    {
        if ($lines === []) {
            return ['error' => XccdfParser::ERROR_UNREADABLE, 'reports' => [], 'truncated' => false];
        }
        $lines[0] = self::stripBom($lines[0]);

        return match (self::detect(implode("\n", array_slice($lines, 0, 50)))) {
            self::FORMAT_REPORT => self::readReport($lines),
            self::FORMAT_LOG    => self::readLog($lines),
            default             => ['error' => XccdfParser::ERROR_INVALID, 'reports' => [], 'truncated' => false],
        };
    }

    /**
     * Rapport lynis-report.dat.
     *
     * @param list<string> $lines
     * @return array{error: string, reports: list<array<string, mixed>>, truncated: bool}
     */
    private static function readReport(array $lines): array
    {
        $values = [];
        $findings = [];
        $executed = [];
        $addresses = [];
        $truncated = false;
        $finished = false;
        foreach ($lines as $line) {
            $line = rtrim($line, "\r\n");
            if ($line === '' || $line[0] === '#' || $line[0] === '[') {
                continue;
            }
            $equal = strpos($line, '=');
            if ($equal === false || $equal === 0) {
                continue;
            }
            $key = substr($line, 0, $equal);
            $value = substr($line, $equal + 1);
            if ($key === 'warning[]' || $key === 'suggestion[]') {
                $finding = self::reportFinding(
                    $key === 'warning[]' ? self::RESULT_WARNING : self::RESULT_SUGGESTION,
                    $value
                );
                if ($finding !== null) {
                    self::addFinding($findings, $finding, $truncated);
                }
                continue;
            }
            if ($key === 'network_ipv4_address[]' || $key === 'network_ipv6_address[]') {
                $address = trim($value);
                // Adresse de bouclage écartée : elle ne désigne pas la machine.
                if (
                    count($addresses) < 10 && filter_var($address, FILTER_VALIDATE_IP) !== false
                    && !str_starts_with($address, '127.') && $address !== '::1'
                ) {
                    $addresses[] = $address;
                }
                continue;
            }
            if ($key === 'tests_executed') {
                foreach (explode('|', $value) as $test) {
                    $test = trim($test);
                    if (preg_match(self::TEST_ID, $test) === 1 && count($executed) < self::MAX_TESTS) {
                        $executed[$test] = true;
                    }
                }
                continue;
            }
            if ($key === 'finish') {
                $finished = trim($value) === 'true';
                continue;
            }
            if (
                in_array($key, [
                    'report_datetime_start', 'report_datetime_end', 'lynis_version', 'hostname', 'domainname',
                    'os_fullname', 'os_name', 'os_version', 'hardening_index', 'test_category', 'test_group',
                ], true)
                && !isset($values[$key])
            ) {
                $values[$key] = self::text($value);
            }
        }
        if (!isset($values['lynis_version']) && $findings === [] && $executed === []) {
            return ['error' => XccdfParser::ERROR_NO_RESULT, 'reports' => [], 'truncated' => false];
        }
        if (!$finished && $executed === [] && !isset($values['report_datetime_end'])) {
            // Analyse interrompue avant la fin : aucun compteur fiable.
            return ['error' => XccdfParser::ERROR_INVALID, 'reports' => [], 'truncated' => false];
        }
        $hostname = (string) ($values['hostname'] ?? '');
        $domain = (string) ($values['domainname'] ?? '');

        return ['error' => XccdfParser::ERROR_NONE, 'reports' => [self::report([
            'version'   => (string) ($values['lynis_version'] ?? ''),
            'start'     => self::date((string) ($values['report_datetime_start'] ?? '')),
            'end'       => self::date((string) ($values['report_datetime_end'] ?? '')),
            'hostname'  => $hostname,
            'fqdn'      => $hostname !== '' && $domain !== '' && !str_contains($hostname, '.')
                ? $hostname . '.' . $domain : '',
            'os'        => (string) ($values['os_fullname'] ?? trim(($values['os_name'] ?? '') . ' '
                . ($values['os_version'] ?? ''))),
            'index'     => (string) ($values['hardening_index'] ?? ''),
            'addresses' => $addresses,
            'executed'  => $executed,
            'findings'  => $findings,
            'truncated' => $truncated,
        ])], 'truncated' => $truncated];
    }

    /**
     * Journal lynis.log.
     *
     * @param list<string> $lines
     * @return array{error: string, reports: list<array<string, mixed>>, truncated: bool}
     */
    private static function readLog(array $lines): array
    {
        $findings = [];
        $executed = [];
        $titles = [];
        $truncated = false;
        $version = '';
        $hostname = '';
        $os = [];
        $index = '';
        $start = '';
        $end = '';
        $ended = false;
        foreach ($lines as $line) {
            $line = rtrim($line, "\r\n");
            if (preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}) (.*)$/', $line, $match) !== 1) {
                continue;
            }
            [, $time, $message] = $match;
            if ($start === '') {
                $start = $time;
            }
            $end = $time;
            if ($version === '' && preg_match('/^Starting Lynis (\S+)/', $message, $m) === 1) {
                $version = self::text($m[1]);
            } elseif ($hostname === '' && preg_match('/^Hostname:\s+(\S+)\s*$/', $message, $m) === 1) {
                $hostname = self::text($m[1]);
            } elseif (preg_match('/^Operating system (name|version):\s+(.+)$/', $message, $m) === 1) {
                $os[$m[1]] ??= self::text($m[2]);
            } elseif (preg_match('/^Performing test ID (\S+)(?: \((.*)\))?$/', $message, $m) === 1) {
                if (preg_match(self::TEST_ID, $m[1]) === 1 && count($executed) < self::MAX_TESTS) {
                    $executed[$m[1]] = true;
                    if (isset($m[2]) && $m[2] !== '' && count($titles) < self::MAX_TESTS) {
                        $titles[$m[1]] ??= self::text($m[2]);
                    }
                }
            } elseif (preg_match('/^(Warning|Suggestion): (.*)$/', $message, $m) === 1) {
                $finding = self::logFinding(
                    $m[1] === 'Warning' ? self::RESULT_WARNING : self::RESULT_SUGGESTION,
                    $m[2]
                );
                if ($finding !== null) {
                    self::addFinding($findings, $finding, $truncated);
                }
            } elseif ($index === '' && preg_match('/^Hardening index : \[(\d{1,3})\]/', $message, $m) === 1) {
                $index = $m[1];
            } elseif (
                str_starts_with($message, 'Lynis ended successfully') || $message === 'Program ended successfully'
            ) {
                $ended = true;
            }
        }
        if ($version === '' && $executed === []) {
            return ['error' => XccdfParser::ERROR_NO_RESULT, 'reports' => [], 'truncated' => false];
        }
        if (!$ended && $index === '') {
            // Analyse interrompue avant la fin : aucun compteur fiable.
            return ['error' => XccdfParser::ERROR_INVALID, 'reports' => [], 'truncated' => false];
        }

        return ['error' => XccdfParser::ERROR_NONE, 'reports' => [self::report([
            'version'   => $version,
            'start'     => self::date($start),
            'end'       => self::date($end),
            'hostname'  => $hostname,
            'fqdn'      => '',
            'os'        => trim(($os['name'] ?? '') . ' ' . ($os['version'] ?? '')),
            'index'     => $index,
            'addresses' => [],
            'executed'  => $executed,
            'findings'  => $findings,
            'titles'    => $titles,
            'truncated' => $truncated,
        ])], 'truncated' => $truncated];
    }

    /**
     * Résultat au format de XccdfParser, pour le même import.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function report(array $data): array
    {
        /** @var array<string, true> $executed */
        $executed = $data['executed'];
        /** @var array<string, array{rule_id: string, title: string, severity: string, result: string}> $findings */
        $findings = $data['findings'];
        /** @var array<string, string> $titles */
        $titles = $data['titles'] ?? [];
        $failingTests = [];
        foreach ($findings as $finding) {
            $failingTests[$finding['rule_id']] = true;
        }
        $failing = count($failingTests);
        // Tests exécutés sans constat ; certains constats (mise à jour de Lynis) n'ont pas de test exécuté.
        $passing = count(array_diff_key($executed, $failingTests));
        $counts = array_fill_keys([...XccdfParser::RESULTS, 'other'], 0);
        $counts['pass'] = $passing;
        $counts['fail'] = $failing;
        $index = (string) $data['index'];
        $version = (string) $data['version'];
        $os = (string) $data['os'];
        $failed = array_values(array_map(static function (array $finding) use ($titles): array {
            // Titre du test (journal) devant le message, quand il le précise.
            $title = $finding['title'];
            $testTitle = $titles[$finding['rule_id']] ?? '';
            if ($testTitle !== '' && $title === '') {
                $title = $testTitle;
            }

            return ['rule_id' => $finding['rule_id'], 'title' => $title, 'severity' => $finding['severity'],
                'result' => $finding['result']];
        }, $findings));

        return [
            'test_id'          => '',
            'title'            => '',
            'scanner'          => self::text('Lynis' . ($version !== '' ? ' ' . $version : '')),
            'start_time'       => (string) $data['start'],
            'end_time'         => (string) $data['end'],
            'benchmark_id'     => self::BENCHMARK_ID,
            'benchmark_title'  => self::text('Lynis' . ($os !== '' ? ' (' . $os . ')' : '')),
            'profile_id'       => self::PROFILE_ID,
            'profile_title'    => 'Lynis audit system',
            'target'           => '',
            'hostname'         => (string) $data['hostname'],
            'fqdn'             => self::text((string) $data['fqdn']),
            'addresses'        => $data['addresses'],
            'score'            => $index !== '' && ctype_digit($index) && (int) $index <= 100 ? (float) $index : null,
            'score_max'        => $index !== '' && ctype_digit($index) && (int) $index <= 100 ? 100.0 : null,
            'counts'           => $counts,
            'failed'           => $failed,
            'failed_truncated' => (bool) $data['truncated'],
            'high_failed'      => count(array_filter(
                $failed,
                static fn (array $rule): bool => $rule['severity'] === 'high'
            )),
            'source'           => 'lynis',
        ];
    }

    /**
     * « TEST|message|détails|solution| » du rapport.
     *
     * @return array{rule_id: string, title: string, severity: string, result: string}|null
     */
    private static function reportFinding(string $result, string $value): ?array
    {
        $parts = explode('|', $value);
        $test = trim($parts[0]);
        if (preg_match(self::TEST_ID, $test) !== 1) {
            return null;
        }

        return self::finding($result, $test, (string) ($parts[1] ?? ''), (string) ($parts[2] ?? ''));
    }

    /**
     * « message [test:TEST] [details:...] [solution:...] » du journal.
     *
     * @return array{rule_id: string, title: string, severity: string, result: string}|null
     */
    private static function logFinding(string $result, string $text): ?array
    {
        if (preg_match('/^(.*) \[test:([^\]]*)\] \[details:(.*)\] \[solution:(.*)\]\s*$/', $text, $m) !== 1) {
            return null;
        }
        $test = trim($m[2]);
        if (preg_match(self::TEST_ID, $test) !== 1) {
            return null;
        }

        return self::finding($result, $test, $m[1], $m[3]);
    }

    /**
     * @return array{rule_id: string, title: string, severity: string, result: string}
     */
    private static function finding(string $result, string $test, string $message, string $details): array
    {
        $message = self::text($message);
        $details = self::text($details);
        if ($details !== '' && $details !== '-') {
            $message = $message === '' ? $details : $message . ' (' . $details . ')';
        }

        return [
            'rule_id'  => $test,
            'title'    => self::text($message),
            'severity' => $result === self::RESULT_WARNING ? 'high' : 'low',
            'result'   => $result,
        ];
    }

    /**
     * Ajoute un constat, sans doublon (même test, même message, même résultat).
     *
     * @param array<string, array{rule_id: string, title: string, severity: string, result: string}> $findings
     * @param array{rule_id: string, title: string, severity: string, result: string} $finding
     */
    private static function addFinding(array &$findings, array $finding, bool &$truncated): void
    {
        $key = $finding['result'] . '|' . $finding['rule_id'] . '|' . $finding['title'];
        if (isset($findings[$key])) {
            return;
        }
        if (count($findings) >= self::MAX_FINDINGS) {
            $truncated = true;

            return;
        }
        $findings[$key] = $finding;
    }

    private static function stripBom(string $text): string
    {
        return str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
    }

    private static function text(string $value): string
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
        }
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));
        $value = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $value);

        return mb_substr($value, 0, self::MAX_TEXT);
    }

    /**
     * Date « AAAA-MM-JJ HH:MM:SS » de Lynis (heure locale de la machine analysée), '' si illisible.
     */
    private static function date(string $value): string
    {
        $value = trim($value);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
        if ($date === false || $date->format('Y-m-d H:i:s') !== $value) {
            return '';
        }
        $year = (int) $date->format('Y');

        return $year < 2000 || $year > 2100 ? '' : $value;
    }
}
