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
 * Issue #1439 : export XML des problèmes de Burp Suite Professional (« Report issues », format XML).
 * Burp Suite Professional est payant : ce lecteur suit seulement la documentation officielle de
 * PortSwigger, sans fichier réel.
 *
 * Sources officielles suivies :
 * - éléments serialNumber, type, name, path, location, request et response, et DTD interne au fichier :
 *   https://portswigger.net/burp/documentation/desktop/running-scans/reporting/report-settings
 * - DTD de l'export (racine issues, éléments issue, serialNumber, type, name, host, path, location,
 *   severity, confidence, issueBackground, remediationBackground, issueDetail, remediationDetail,
 *   requestresponse), publiée avec la version 1.2.17 : https://portswigger.net/burp/releases/professional-1-2-17
 * - valeurs de gravité (« High », « Medium », « Low », « Information » ou « False positive ») et de
 *   confiance (« Certain », « Firm » ou « Tentative ») :
 *   https://portswigger.net/burp/extender/api/burp/IScanIssue.html
 *
 * Burp ne donne pas de score CVSS : le niveau de l'outil fixe la gravité (plus petit score du niveau).
 * Informations et faux positifs non gardés. Un constat par type de problème et par hôte (comme ZAP) ;
 * l'adresse affichée est le chemin de la première occurrence, avec le nombre des autres. La DTD interne
 * n'est admise que faite de déclarations ELEMENT et ATTLIST (ScannerReports::refusedDoctype) et
 * n'est jamais chargée ni appliquée. Requêtes et réponses HTTP ne sont pas lues.
 */
final class BurpReport implements ScannerReportParser
{
    public const SCANNER = 'burp';

    /** Gravité Burp (minuscules) => niveau du plugin. */
    private const LEVELS = [
        'high'   => ScannerReports::SEVERITY_HIGH,
        'medium' => ScannerReports::SEVERITY_MEDIUM,
        'low'    => ScannerReports::SEVERITY_LOW,
    ];

    private const CONFIDENCES = [
        'certain'   => PentestReports::CONFIDENCE_CERTAIN,
        'firm'      => PentestReports::CONFIDENCE_FIRM,
        'tentative' => PentestReports::CONFIDENCE_TENTATIVE,
    ];

    public static function scanner(): string
    {
        return self::SCANNER;
    }

    public static function label(): string
    {
        return 'Burp Suite';
    }

    public static function extensions(): array
    {
        return ['xml'];
    }

    public static function accepts(string $head): bool
    {
        return preg_match('/<issues[\s>]/', $head) === 1 && preg_match('/<issue[\s>]|burpVersion/', $head) === 1;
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
        $index = [];
        $seenRoot = false;
        $exported = '';
        $ok = @$reader->read();
        while ($ok) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                $ok = @$reader->read();
                continue;
            }
            if (!$seenRoot) {
                if ($reader->localName !== 'issues') {
                    return ScannerReports::failure(ScannerReports::ERROR_INVALID);
                }
                $seenRoot = true;
                $exported = ScannerReports::date((string) $reader->getAttribute('exportTime'));
                $ok = @$reader->read();
                continue;
            }
            if ($reader->localName === 'issue' && $reader->depth === 1) {
                $node = XmlReport::expand($reader);
                if ($node !== null) {
                    self::issue($node, $out, $index);
                }
                $ok = @$reader->next();
                continue;
            }
            $ok = @$reader->read();
        }
        if (!$seenRoot || $out['hosts'] === []) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        $out['report']['scan_start'] = $exported;
        $out['report']['scan_end'] = $exported;

        return PentestReports::finish($out);
    }

    /**
     * @param array<string, mixed> $out
     * @param array<string, int>   $index
     */
    private static function issue(DOMElement $issue, array &$out, array &$index): void
    {
        $hostText = ScannerReports::text(XmlReport::childText($issue, 'host'));
        $target = PentestReports::urlTarget($hostText);
        $host = $target['host'] !== '' ? $target['host'] : ScannerReports::normalizeHost($hostText);
        if ($host === '') {
            $out['skipped']++;

            return;
        }
        $hostname = filter_var($host, FILTER_VALIDATE_IP) !== false ? '' : $host;
        if (($out['hosts'][$host] ?? '') === '') {
            $out['hosts'][$host] = $hostname;
        }
        $level = self::LEVELS[mb_strtolower(trim(XmlReport::childText($issue, 'severity')))] ?? null;
        $type = ScannerReports::text(XmlReport::childText($issue, 'type'), 128);
        if ($level === null || $type === '') {
            // Information, faux positif ou problème sans type.
            $out['skipped']++;

            return;
        }
        $score = ScannerReports::resolveScore([], $level);
        $name = ScannerReports::text(XmlReport::childText($issue, 'name'));
        $solution = trim(
            XmlReport::childText($issue, 'remediationDetail') . "\n\n"
            . XmlReport::childText($issue, 'remediationBackground')
        );
        $path = XmlReport::childText($issue, 'path');
        PentestReports::add($out, $index, [
            'host'         => $host,
            'hostname'     => $hostname,
            'port'         => $target['port'],
            'test_id'      => $type,
            'name'         => $name !== '' ? $name : $type,
            'severity'     => $score['score'],
            'score_source' => $score['source'],
            'solution'     => PentestReports::htmlText($solution),
            'location'     => trim($path) !== '' ? $path : XmlReport::childText($issue, 'location'),
            'confidence'   => self::CONFIDENCES[mb_strtolower(trim(XmlReport::childText($issue, 'confidence')))] ?? '',
        ], self::SCANNER);
    }
}
