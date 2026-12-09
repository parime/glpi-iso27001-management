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

use DOMElement;
use XMLReader;

/**
 * Issue #1439 : rapport « traditionnel » de ZAP (Zed Attack Proxy), en JSON ou en XML : une alerte par
 * type de problème et par site, avec ses occurrences (adresses).
 *
 * Sources officielles suivies :
 * - rapport JSON (clés « @generated », « site », « @host », « @port », « alerts », « pluginid »,
 *   « alertRef », « alert », « riskcode », « confidence », « solution », « cweid », « instances »,
 *   « uri », « count ») : https://www.zaproxy.org/docs/desktop/addons/report-generation/report-traditional-json/
 * - rapport XML (racine OWASPZAPReport, site, alerts, alertitem et les mêmes champs) :
 *   https://www.zaproxy.org/docs/desktop/addons/report-generation/report-traditional-xml/
 * - valeurs de risque (0 Informational, 1 Low, 2 Medium, 3 High) et de confiance (0 False Positive,
 *   1 Low, 2 Medium, 3 High, 4 Confirmed) : https://www.zaproxy.org/docs/constants/
 *
 * ZAP ne donne pas de score CVSS : le niveau de l'outil fixe la gravité (plus petit score du niveau).
 * Les informations (risque 0) et les faux positifs (confiance 0) ne sont pas gardés.
 */
final class ZapReport implements ScannerReportParser
{
    public const SCANNER = 'zap';

    /** Risque ZAP => niveau du plugin. */
    private const LEVELS = [
        1 => ScannerReports::SEVERITY_LOW,
        2 => ScannerReports::SEVERITY_MEDIUM,
        3 => ScannerReports::SEVERITY_HIGH,
    ];

    /** Confiance ZAP => confiance normalisée ; 0 (faux positif) n'est pas gardé. */
    private const CONFIDENCES = [
        1 => PentestReports::CONFIDENCE_LOW,
        2 => PentestReports::CONFIDENCE_MEDIUM,
        3 => PentestReports::CONFIDENCE_HIGH,
        4 => PentestReports::CONFIDENCE_CONFIRMED,
    ];

    public static function scanner(): string
    {
        return self::SCANNER;
    }

    public static function label(): string
    {
        return 'ZAP';
    }

    public static function extensions(): array
    {
        return ['json', 'xml'];
    }

    public static function accepts(string $head): bool
    {
        if (preg_match('/<OWASPZAPReport[\s>]/', $head) === 1) {
            return true;
        }
        $start = ltrim(str_starts_with($head, "\xEF\xBB\xBF") ? substr($head, 3) : $head);

        return str_starts_with($start, '{') && str_contains($head, '"@generated"') && str_contains($head, '"site"');
    }

    public static function parseFile(string $path): array
    {
        $handle = @fopen($path, 'rb');
        $head = $handle === false ? '' : (string) fread($handle, 64);
        if ($handle !== false) {
            fclose($handle);
        }
        if (str_starts_with(ltrim(str_starts_with($head, "\xEF\xBB\xBF") ? substr($head, 3) : $head), '{')) {
            $size = @filesize($path);
            if ($size === false || $size > PentestReports::MAX_JSON_BYTES) {
                return ScannerReports::failure(ScannerReports::ERROR_TOO_LARGE);
            }

            return self::parseJson((string) file_get_contents($path));
        }

        return XmlReport::parseFile($path, [self::class, 'readXml']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function parseString(string $content): array
    {
        $start = ltrim(str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content);

        return str_starts_with($start, '{')
            ? self::parseJson($content)
            : XmlReport::parseString($content, [self::class, 'readXml']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function parseJson(string $json): array
    {
        if (str_starts_with($json, "\xEF\xBB\xBF")) {
            $json = substr($json, 3);
        }
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\JsonException) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        if (!is_array($data) || !is_array($data['site'] ?? null)) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        $sites = [];
        foreach ($data['site'] as $site) {
            if (!is_array($site)) {
                continue;
            }
            $alerts = [];
            foreach (is_array($site['alerts'] ?? null) ? $site['alerts'] : [] as $alert) {
                if (!is_array($alert)) {
                    continue;
                }
                $instances = is_array($alert['instances'] ?? null) ? $alert['instances'] : [];
                $first = is_array($instances[0] ?? null) ? self::scalar($instances[0]['uri'] ?? '') : '';
                $alerts[] = [
                    'pluginid'   => self::scalar($alert['pluginid'] ?? ''),
                    'alertRef'   => self::scalar($alert['alertRef'] ?? ''),
                    'alert'      => self::scalar($alert['alert'] ?? ''),
                    'name'       => self::scalar($alert['name'] ?? ''),
                    'riskcode'   => self::scalar($alert['riskcode'] ?? ''),
                    'confidence' => self::scalar($alert['confidence'] ?? ''),
                    'solution'   => self::scalar($alert['solution'] ?? ''),
                    'cweid'      => self::scalar($alert['cweid'] ?? ''),
                    'count'      => self::scalar($alert['count'] ?? ''),
                    'instances'  => count($instances),
                    'uri'        => $first,
                ];
            }
            $sites[] = [
                'name'   => self::scalar($site['@name'] ?? ''),
                'host'   => self::scalar($site['@host'] ?? ''),
                'port'   => self::scalar($site['@port'] ?? ''),
                'alerts' => $alerts,
            ];
        }

        return self::build($sites, self::scalar($data['@generated'] ?? ''), self::scalar($data['created'] ?? ''));
    }

    /**
     * @return array<string, mixed>
     */
    public static function readXml(XMLReader $reader): array
    {
        $sites = [];
        $generated = '';
        $created = '';
        $seenRoot = false;
        $ok = @$reader->read();
        while ($ok) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                $ok = @$reader->read();
                continue;
            }
            if (!$seenRoot) {
                if ($reader->localName !== 'OWASPZAPReport') {
                    return ScannerReports::failure(ScannerReports::ERROR_INVALID);
                }
                $seenRoot = true;
                $generated = (string) $reader->getAttribute('generated');
                $created = (string) $reader->getAttribute('created');
                $ok = @$reader->read();
                continue;
            }
            if ($reader->localName === 'site' && $reader->depth === 1) {
                $node = XmlReport::expand($reader);
                if ($node !== null) {
                    $sites[] = self::siteFromXml($node);
                }
                $ok = @$reader->next();
                continue;
            }
            $ok = @$reader->read();
        }
        if (!$seenRoot) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }

        return self::build($sites, $generated, $created);
    }

    /**
     * @return array<string, mixed>
     */
    private static function siteFromXml(DOMElement $site): array
    {
        $alerts = [];
        $list = XmlReport::child($site, 'alerts');
        foreach ($list === null ? [] : XmlReport::children($list, 'alertitem') as $item) {
            $instances = XmlReport::child($item, 'instances');
            $all = $instances === null ? [] : XmlReport::children($instances, 'instance');
            $alerts[] = [
                'pluginid'   => XmlReport::childText($item, 'pluginid'),
                'alertRef'   => XmlReport::childText($item, 'alertRef'),
                'alert'      => XmlReport::childText($item, 'alert'),
                'name'       => XmlReport::childText($item, 'name'),
                'riskcode'   => XmlReport::childText($item, 'riskcode'),
                'confidence' => XmlReport::childText($item, 'confidence'),
                'solution'   => XmlReport::childText($item, 'solution'),
                'cweid'      => XmlReport::childText($item, 'cweid'),
                'count'      => XmlReport::childText($item, 'count'),
                'instances'  => count($all),
                'uri'        => $all === [] ? '' : XmlReport::childText($all[0], 'uri'),
            ];
        }

        return [
            'name'   => $site->getAttribute('name'),
            'host'   => $site->getAttribute('host'),
            'port'   => $site->getAttribute('port'),
            'alerts' => $alerts,
        ];
    }

    /**
     * @param list<array<string, mixed>> $sites
     * @return array<string, mixed>
     */
    private static function build(array $sites, string $generated, string $created): array
    {
        $out = ScannerReports::failure(ScannerReports::ERROR_NONE);
        $index = [];
        foreach ($sites as $site) {
            $target = PentestReports::urlTarget((string) $site['name']);
            $host = ScannerReports::normalizeHost(ScannerReports::text((string) $site['host']));
            $host = $host !== '' ? $host : $target['host'];
            if ($host === '') {
                continue;
            }
            $port = trim((string) $site['port']);
            $port = ctype_digit($port) ? ScannerReports::port($port, 'tcp') : $target['port'];
            $hostname = filter_var($host, FILTER_VALIDATE_IP) !== false ? '' : $host;
            if (($out['hosts'][$host] ?? '') === '') {
                $out['hosts'][$host] = $hostname;
            }
            foreach ($site['alerts'] as $alert) {
                $risk = trim((string) $alert['riskcode']);
                $confidence = trim((string) $alert['confidence']);
                $level = ctype_digit($risk) ? (self::LEVELS[(int) $risk] ?? null) : null;
                $testId = ScannerReports::text(
                    $alert['alertRef'] !== '' ? $alert['alertRef'] : $alert['pluginid'],
                    128
                );
                if ($level === null || $confidence === '0' || $testId === '') {
                    $out['skipped']++;
                    continue;
                }
                $score = ScannerReports::resolveScore([], $level);
                $name = ScannerReports::text($alert['alert'] !== '' ? $alert['alert'] : $alert['name']);
                $cwe = trim((string) $alert['cweid']);
                $count = trim((string) $alert['count']);
                PentestReports::add($out, $index, [
                    'host'         => $host,
                    'hostname'     => $hostname,
                    'port'         => $port,
                    'test_id'      => $testId,
                    'name'         => $name !== '' ? $name : $testId,
                    'family'       => ctype_digit($cwe) && (int) $cwe > 0 ? 'CWE-' . (int) $cwe : '',
                    'severity'     => $score['score'],
                    'score_source' => $score['source'],
                    'solution'     => PentestReports::htmlText((string) $alert['solution']),
                    'location'     => (string) $alert['uri'],
                    'confidence'   => ctype_digit($confidence) ? (self::CONFIDENCES[(int) $confidence] ?? '') : '',
                ], self::SCANNER, ctype_digit($count) && (int) $count > 0
                    ? (int) $count
                    : max(1, (int) $alert['instances']));
            }
        }
        if ($out['hosts'] === []) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        $date = ScannerReports::date($created) ?: ScannerReports::date($generated);
        $out['report']['scan_start'] = $date;
        $out['report']['scan_end'] = $date;

        return PentestReports::finish($out);
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? mb_scrub((string) $value, 'UTF-8') : '';
    }
}
