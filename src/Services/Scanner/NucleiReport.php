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

namespace GlpiPlugin\Grcmanager\Services\Scanner;

/**
 * Issue #1439 : résultats de Nuclei (ProjectDiscovery), en JSONL (option -jsonl ou -jsonl-export, un
 * résultat JSON par ligne) ou en JSON (option -json-export, tableau de résultats).
 *
 * Sources officielles suivies :
 * - options de sortie -jsonl, -jsonl-export et -json-export :
 *   https://docs.projectdiscovery.io/opensource/nuclei/running
 * - champs d'un résultat (template-id, matcher-name, info, type, host, port, url, matched-at, ip,
 *   timestamp), structure ResultEvent du code source officiel :
 *   https://github.com/projectdiscovery/nuclei/blob/dev/pkg/output/output.go
 * - champs info.name, info.severity (info, low, medium, high, critical, unknown), info.remediation et
 *   info.classification (cve-id, cwe-id, cvss-score) : https://docs.projectdiscovery.io/templates/structure
 *   et https://github.com/projectdiscovery/nuclei/blob/dev/pkg/model/model.go
 *
 * Gravité « info » non gardée ; « unknown » : convention du plugin (moyenne). Score CVSS du modèle
 * gardé s'il est du niveau donné par le modèle, sinon plus petit score du niveau.
 */
final class NucleiReport implements ScannerReportParser
{
    public const SCANNER = 'nuclei';

    public static function scanner(): string
    {
        return self::SCANNER;
    }

    public static function label(): string
    {
        return 'Nuclei';
    }

    public static function extensions(): array
    {
        return ['jsonl', 'json'];
    }

    public static function accepts(string $head): bool
    {
        $start = ltrim(str_starts_with($head, "\xEF\xBB\xBF") ? substr($head, 3) : $head);

        return (str_starts_with($start, '{') || str_starts_with($start, '['))
            && str_contains($head, '"template-id"') && !str_contains($head, '"@generated"');
    }

    public static function parseFile(string $path): array
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return ScannerReports::failure(ScannerReports::ERROR_UNREADABLE);
        }
        try {
            $head = ltrim((string) fread($handle, 64), "\xEF\xBB\xBF \t\r\n");
            if (str_starts_with($head, '[')) {
                $size = @filesize($path);
                if ($size === false || $size > PentestReports::MAX_JSON_BYTES) {
                    return ScannerReports::failure(ScannerReports::ERROR_TOO_LARGE);
                }

                return self::parseString((string) file_get_contents($path));
            }
            rewind($handle);

            return self::readLines($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Lit un contenu JSON ou JSONL en mémoire (tests, export -json-export).
     *
     * @return array<string, mixed>
     */
    public static function parseString(string $content): array
    {
        $start = ltrim(str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content);
        if (str_starts_with($start, '[')) {
            try {
                $data = json_decode($start, true, 64, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            } catch (\JsonException) {
                return ScannerReports::failure(ScannerReports::ERROR_INVALID);
            }

            return self::build(is_array($data) ? array_values($data) : [], 0);
        }
        $handle = fopen('php://memory', 'w+b');
        if ($handle === false) {
            return ScannerReports::failure(ScannerReports::ERROR_UNREADABLE);
        }
        fwrite($handle, $content);
        rewind($handle);
        try {
            return self::readLines($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource $handle
     * @return array<string, mixed>
     */
    private static function readLines($handle): array
    {
        $events = [];
        $invalid = 0;
        while (($line = stream_get_line($handle, PentestReports::MAX_LINE_BYTES, "\n")) !== false) {
            $line = trim(str_starts_with($line, "\xEF\xBB\xBF") ? substr($line, 3) : $line);
            if ($line === '') {
                continue;
            }
            try {
                $event = json_decode($line, true, 64, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            } catch (\JsonException) {
                $invalid++;
                continue;
            }
            $events[] = $event;
            if (count($events) > ScannerReports::MAX_FINDINGS) {
                break;
            }
        }

        return self::build($events, $invalid);
    }

    /**
     * @param list<mixed> $events
     * @return array<string, mixed>
     */
    private static function build(array $events, int $invalid): array
    {
        $out = ScannerReports::failure(ScannerReports::ERROR_NONE);
        $out['skipped'] = $invalid;
        $index = [];
        $dates = [];
        $read = 0;
        foreach ($events as $event) {
            if (!is_array($event) || self::text($event['template-id'] ?? '') === '') {
                $out['skipped']++;
                continue;
            }
            $read++;
            $info = is_array($event['info'] ?? null) ? $event['info'] : [];
            $target = self::target($event);
            if ($target['host'] === '') {
                $out['skipped']++;
                continue;
            }
            $hostname = filter_var($target['host'], FILTER_VALIDATE_IP) !== false ? '' : $target['host'];
            if (($out['hosts'][$target['host']] ?? '') === '') {
                $out['hosts'][$target['host']] = $hostname;
            }
            $date = ScannerReports::date(self::text($event['timestamp'] ?? ''));
            if ($date !== '') {
                $dates[] = $date;
            }
            $word = mb_strtolower(self::text($info['severity'] ?? ''));
            $level = PentestReports::levelFromWord($word);
            if ($level === null && $word !== 'unknown') {
                // Information (ou gravité absente) : pas un constat.
                $out['skipped']++;
                continue;
            }
            $classification = is_array($info['classification'] ?? null) ? $info['classification'] : [];
            $score = ScannerReports::resolveScore([
                ScannerReports::SCORE_CVSS3 => ScannerReports::score(self::text($classification['cvss-score'] ?? '')),
            ], $level);
            $templateId = self::text($event['template-id']);
            $matcher = self::text($event['matcher-name'] ?? '');
            $testId = ScannerReports::text($matcher !== '' ? $templateId . ':' . $matcher : $templateId, 128);
            $name = ScannerReports::text(self::text($info['name'] ?? ''));
            PentestReports::add($out, $index, [
                'host'         => $target['host'],
                'hostname'     => $hostname,
                'port'         => $target['port'],
                'test_id'      => $testId,
                'name'         => $name !== '' ? $name : $templateId,
                'family'       => ScannerReports::text(implode(', ', self::list($classification['cwe-id'] ?? [])), 128),
                'severity'     => $score['score'],
                'score_source' => $score['source'],
                'cves'         => ScannerReports::cves(self::list($classification['cve-id'] ?? [])),
                'solution'     => ScannerReports::text(
                    self::text($info['remediation'] ?? ''),
                    PentestReports::MAX_SOLUTION,
                    true
                ),
                'location'     => self::text($event['matched-at'] ?? ($event['url'] ?? '')),
            ], self::SCANNER);
        }
        if ($read === 0 || $out['hosts'] === []) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        if (count($events) > ScannerReports::MAX_FINDINGS) {
            $out['truncated'] = true;
        }
        $out['report']['scan_start'] = $dates === [] ? '' : min($dates);
        $out['report']['scan_end'] = $dates === [] ? '' : max($dates);

        return PentestReports::finish($out);
    }

    /**
     * Hôte et port d'un résultat : champs host et port, ou adresse (url, matched-at) ; selon la version
     * de Nuclei, host porte un nom ou une adresse web complète.
     *
     * @param array<string, mixed> $event
     * @return array{host: string, port: string}
     */
    private static function target(array $event): array
    {
        $host = self::text($event['host'] ?? '');
        $port = self::text($event['port'] ?? '');
        $fromUrl = ['host' => '', 'port' => ''];
        $candidates = [
            $host,
            self::text($event['matched-at'] ?? ''),
            self::text($event['url'] ?? ''),
            self::text($event['path'] ?? ''),
        ];
        foreach ($candidates as $candidate) {
            $fromUrl = str_contains($candidate, '://') ? PentestReports::urlTarget($candidate) : $fromUrl;
            if ($fromUrl['host'] !== '') {
                break;
            }
        }
        if (str_contains($host, '://') || $host === '') {
            $host = $fromUrl['host'];
        }
        if ($host === '') {
            // Modèle réseau : matched-at « nom:port », sinon l'adresse IP résolue.
            $matched = self::text($event['matched-at'] ?? '');
            $host = !str_contains($matched, '://') && $matched !== '' ? $matched : self::text($event['ip'] ?? '');
        }
        if (str_contains($host, ':') && filter_var($host, FILTER_VALIDATE_IP) === false) {
            // « nom:port » d'un modèle réseau.
            [$host, $maybePort] = explode(':', $host, 2) + [1 => ''];
            $port = $port !== '' ? $port : $maybePort;
        }
        $host = ScannerReports::normalizeHost(ScannerReports::text($host));
        $port = ctype_digit($port) ? ScannerReports::port($port, 'tcp') : $fromUrl['port'];

        return ['host' => $host, 'port' => $port];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? mb_scrub(trim((string) $value), 'UTF-8') : '';
    }

    /**
     * Valeur unique ou liste du modèle (cve-id, cwe-id), en liste de textes.
     *
     * @return list<string>
     */
    private static function list(mixed $value): array
    {
        $values = is_array($value) ? $value : [$value];

        return array_values(array_filter(array_map(
            static fn (mixed $item): string => mb_strtoupper(self::text($item)),
            $values
        )));
    }
}
