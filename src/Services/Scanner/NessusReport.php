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
 * Issue #841 : rapport Tenable Nessus au format .nessus (version 2, XML), exporté depuis Nessus
 * (Scans > Report > Nessus).
 *
 * Sources officielles suivies :
 * - « Nessus v2 File Format », Tenable : structure NessusClientData_v2 / Report / ReportHost /
 *   HostProperties / ReportItem, attributs de ReportItem (port, svc_name, protocol, severity 0 à 4,
 *   pluginID, pluginName, pluginFamily), éléments cve, cvss_base_score, solution, tags HOST_START,
 *   HOST_END, netbios-name, et éléments « cm: » des contrôles de conformité :
 *   https://static.tenable.com/documentation/nessus_v2_file_format.pdf
 * - « Export File Formats », Tenable Developer Portal : tags host-ip, host-fqdn, hostname, élément
 *   cvss3_base_score, attribut name de ReportHost (cible de l'analyse, adresse IP ou nom) :
 *   https://developer.tenable.com/docs/export-file-formats
 * - niveaux de gravité Nessus et versions de CVSS qui les fondent :
 *   https://docs.tenable.com/nessus/Content/RiskMetrics.htm
 *
 * Gravité : le niveau propre à Nessus (attribut severity) prime ; le score affiché est le CVSS v3,
 * sinon v2, s'il est de ce niveau, sinon le plus petit score du niveau (ScannerReports::resolveScore).
 * Les constats d'information (severity 0) et les contrôles de conformité (éléments « cm: ») ne sont
 * pas des vulnérabilités : ils sont comptés comme écartés. Le rapport n'a pas d'identifiant : un
 * fichier rejoué est reconnu à son empreinte.
 */
final class NessusReport implements ScannerReportParser
{
    public const SCANNER = 'nessus';

    private const MAX_SOLUTION = 2000;

    /** Niveaux de l'attribut severity (0 : information). */
    private const LEVELS = [
        1 => ScannerReports::SEVERITY_LOW,
        2 => ScannerReports::SEVERITY_MEDIUM,
        3 => ScannerReports::SEVERITY_HIGH,
        4 => ScannerReports::SEVERITY_CRITICAL,
    ];

    public static function scanner(): string
    {
        return self::SCANNER;
    }

    public static function label(): string
    {
        return 'Tenable Nessus';
    }

    public static function extensions(): array
    {
        return ['nessus', 'xml'];
    }

    public static function accepts(string $head): bool
    {
        return preg_match('/<NessusClientData_v2[\s>]/', $head) === 1;
    }

    public static function parseFile(string $path): array
    {
        return XmlReport::parseFile($path, [self::class, 'read']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function parseString(string $xml): array
    {
        return XmlReport::parseString($xml, [self::class, 'read']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function read(XMLReader $reader): array
    {
        $out = ScannerReports::failure(ScannerReports::ERROR_NONE);
        $seenRoot = false;
        /** @var list<string> $stack */
        $stack = [];
        /** @var array{host: string, hostname: string}|null $host hôte en cours */
        $host = null;
        $starts = [];
        $ends = [];
        $ok = @$reader->read();
        while ($ok) {
            if ($reader->nodeType === XMLReader::END_ELEMENT) {
                if (array_pop($stack) === 'ReportHost' && $host !== null) {
                    self::register($out['hosts'], $host);
                    $host = null;
                }
                $ok = @$reader->read();
                continue;
            }
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                $ok = @$reader->read();
                continue;
            }
            $name = $reader->localName;
            $parent = $stack === [] ? '' : $stack[count($stack) - 1];
            if ($stack === []) {
                if ($name !== 'NessusClientData_v2') {
                    return ScannerReports::failure(ScannerReports::ERROR_INVALID);
                }
                $seenRoot = true;
            }
            $expanded = true;
            if ($name === 'Report' && $parent === 'NessusClientData_v2') {
                $out['report']['task'] = ScannerReports::text((string) $reader->getAttribute('name'));
                $expanded = false;
            } elseif ($name === 'ReportHost' && $parent === 'Report') {
                $target = ScannerReports::normalizeHost(ScannerReports::text((string) $reader->getAttribute('name')));
                $host = [
                    'host'     => $target,
                    'hostname' => filter_var($target, FILTER_VALIDATE_IP) !== false ? '' : $target,
                ];
                if ($reader->isEmptyElement) {
                    self::register($out['hosts'], $host);
                    $host = null;
                }
                $expanded = false;
            } elseif ($name === 'HostProperties' && $parent === 'ReportHost' && $host !== null) {
                $node = XmlReport::expand($reader);
                if ($node !== null) {
                    $tags = self::tags($node);
                    $host = self::hostFromTags($host, $tags);
                    $starts[] = ScannerReports::date($tags['HOST_START'] ?? '');
                    $ends[] = ScannerReports::date($tags['HOST_END'] ?? '');
                }
            } elseif ($name === 'ReportItem' && $parent === 'ReportHost' && $host !== null) {
                if (count($out['findings']) >= ScannerReports::MAX_FINDINGS) {
                    $out['truncated'] = true;
                } else {
                    $node = XmlReport::expand($reader);
                    $finding = $node === null ? null : self::finding($node, $host);
                    if ($finding === null) {
                        $out['skipped']++;
                    } else {
                        $out['findings'][] = $finding;
                    }
                }
            } else {
                $expanded = false;
            }
            if ($expanded) {
                $ok = @$reader->next();
                continue;
            }
            if (!$reader->isEmptyElement) {
                $stack[] = $name;
            }
            $ok = @$reader->read();
        }
        if (!$seenRoot) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        if (libxml_get_last_error() !== false && $out['findings'] === [] && $out['hosts'] === []) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        $starts = array_filter($starts);
        $ends = array_filter($ends);
        $out['report']['scan_start'] = $starts === [] ? '' : min($starts);
        $out['report']['scan_end'] = $ends === [] ? '' : max($ends);

        return $out;
    }

    /**
     * @param array<string, string>                 $hosts
     * @param array{host: string, hostname: string} $host
     */
    private static function register(array &$hosts, array $host): void
    {
        if ($host['host'] === '') {
            return;
        }
        if (($hosts[$host['host']] ?? '') === '') {
            $hosts[$host['host']] = $host['hostname'];
        }
    }

    /**
     * @return array<string, string> nom du tag => valeur
     */
    private static function tags(DOMElement $properties): array
    {
        $tags = [];
        foreach (XmlReport::children($properties, 'tag') as $tag) {
            $tags[$tag->getAttribute('name')] ??= trim((string) $tag->textContent);
        }

        return $tags;
    }

    /**
     * Adresse (tag host-ip) et nom (host-fqdn, hostname, puis netbios-name) d'un hôte.
     *
     * @param array{host: string, hostname: string} $host
     * @param array<string, string>                 $tags
     * @return array{host: string, hostname: string}
     */
    private static function hostFromTags(array $host, array $tags): array
    {
        $ip = ScannerReports::normalizeHost(ScannerReports::text($tags['host-ip'] ?? ''));
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            $host['host'] = $ip;
        }
        foreach (['host-fqdn', 'hostname', 'netbios-name'] as $tag) {
            $name = ScannerReports::normalizeHost(ScannerReports::text($tags[$tag] ?? ''));
            if ($name !== '') {
                $host['hostname'] = $name;
                break;
            }
        }

        return $host;
    }

    /**
     * Constat d'un élément ReportItem, null pour une information ou un contrôle de conformité.
     *
     * @param array{host: string, hostname: string} $host
     * @return array<string, mixed>|null
     */
    private static function finding(DOMElement $item, array $host): ?array
    {
        $severity = trim($item->getAttribute('severity'));
        $level = ctype_digit($severity) ? (self::LEVELS[(int) $severity] ?? null) : null;
        if ($level === null || $host['host'] === '') {
            return null;
        }
        foreach ($item->childNodes as $child) {
            if (
                $child instanceof DOMElement
                && ($child->prefix === 'cm' || str_starts_with((string) $child->localName, 'compliance-'))
            ) {
                return null;
            }
        }
        $score = ScannerReports::resolveScore([
            ScannerReports::SCORE_CVSS3 => ScannerReports::score(XmlReport::childText($item, 'cvss3_base_score')),
            ScannerReports::SCORE_CVSS2 => ScannerReports::score(XmlReport::childText($item, 'cvss_base_score')),
        ], $level);
        $cves = [];
        foreach (XmlReport::children($item, 'cve') as $cve) {
            $cves[] = (string) $cve->textContent;
        }

        return [
            'host'          => $host['host'],
            'hostname'      => $host['hostname'],
            'port'          => ScannerReports::port($item->getAttribute('port'), $item->getAttribute('protocol')),
            'test_id'       => ScannerReports::text($item->getAttribute('pluginID'), 128),
            'name'          => ScannerReports::text($item->getAttribute('pluginName')),
            'family'        => ScannerReports::text($item->getAttribute('pluginFamily'), 128),
            'severity'      => $score['score'],
            'score_source'  => $score['source'],
            'qod'           => null,
            'cves'          => ScannerReports::cves($cves),
            'solution_type' => '',
            'solution'      => ScannerReports::text(XmlReport::childText($item, 'solution'), self::MAX_SOLUTION, true),
        ];
    }
}
