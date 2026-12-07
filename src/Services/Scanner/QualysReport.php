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
 * Issue #841 : rapport de scan Qualys VM au format XML (« VM Scan Report Output », rapport fondé sur
 * les hôtes, élément racine ASSET_DATA_REPORT), téléchargé depuis Qualys (Reports > Download, format
 * XML) ou par l'appel /api/2.0/fo/report/?action=fetch.
 *
 * Sources officielles suivies :
 * - « Qualys API (VM, PC) XML/DTD Reference », chapitre 6 « VM Scan Report Output » : DTD
 *   asset_data_report.dtd et chemins XPath (HEADER/GENERATION_DATETIME, HEADER/TEMPLATE,
 *   HOST_LIST/HOST/IP, DNS, NETBIOS, VULN_INFO_LIST/VULN_INFO/QID, TYPE, PORT, PROTOCOL, FQDN,
 *   LAST_FOUND, VULN_STATUS, CVSS_FINAL, CVSS3_FINAL, GLOSSARY/VULN_DETAILS_LIST/VULN_DETAILS/QID,
 *   TITLE, CATEGORY, SOLUTION, CVSS_SCORE/CVSS_BASE, CVSS3_SCORE/CVSS3_BASE, CVE_ID_LIST/CVE_ID/ID) :
 *   https://cdn2.qualys.com/docs/qualys-api-vmpc-dtd-reference.pdf
 * - exemple de rapport publié par Qualys (déclaration DOCTYPE, IP, QID, VULN_STATUS) :
 *   https://docs.qualys.com/en/vm/qweb-all-api/mergedProjects/qapi-rep/reports/download_saved_report.htm
 *
 * Gardés : les détections de type « Vuln » (confirmée) et « Practice » (potentielle) ; écartées :
 * « Ig » (information) et celles dont VULN_STATUS vaut « Fixed ». Le niveau de gravité Qualys (1 à 5)
 * n'est pas converti : sa correspondance avec les niveaux CVSS n'est pas publiée. Le score retenu est
 * le CVSS v3 (final pour l'hôte, sinon de base), sinon le CVSS v2, sinon la convention du plugin pour
 * une gravité inconnue. Le détail des vulnérabilités (GLOSSARY) suit la liste des hôtes : il est
 * relié à la fin de la lecture ; sans lui, le titre est le QID. Date de l'analyse : dernière
 * détection (LAST_FOUND) la plus récente, sinon date de génération du rapport.
 */
final class QualysReport implements ScannerReportParser
{
    public const SCANNER = 'qualys';

    private const MAX_SOLUTION = 2000;

    private const KEPT_TYPES = ['vuln', 'practice'];

    public static function scanner(): string
    {
        return self::SCANNER;
    }

    public static function label(): string
    {
        return 'Qualys VM';
    }

    public static function extensions(): array
    {
        return ['xml'];
    }

    public static function accepts(string $head): bool
    {
        return preg_match('/<ASSET_DATA_REPORT[\s>]/', $head) === 1;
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
        $generated = '';
        /** @var list<array<string, mixed>> $detections */
        $detections = [];
        /** @var array<string, array<string, mixed>> $details par QID */
        $details = [];
        $ok = @$reader->read();
        while ($ok) {
            if ($reader->nodeType === XMLReader::END_ELEMENT) {
                array_pop($stack);
                $ok = @$reader->read();
                continue;
            }
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                $ok = @$reader->read();
                continue;
            }
            $name = $reader->localName;
            $depth = count($stack);
            $parent = $depth === 0 ? '' : $stack[$depth - 1];
            if ($depth === 0) {
                if ($name !== 'ASSET_DATA_REPORT') {
                    return ScannerReports::failure(ScannerReports::ERROR_INVALID);
                }
                $seenRoot = true;
            }
            $expanded = true;
            if ($name === 'ERROR' && $parent === 'ASSET_DATA_REPORT') {
                // Rapport en erreur côté Qualys : rien à importer.
                return ScannerReports::failure(ScannerReports::ERROR_INVALID);
            } elseif ($name === 'HEADER' && $parent === 'ASSET_DATA_REPORT') {
                $node = XmlReport::expand($reader);
                if ($node !== null) {
                    $generated = ScannerReports::date(XmlReport::childText($node, 'GENERATION_DATETIME'));
                    $out['report']['task'] = ScannerReports::text(XmlReport::childText($node, 'TEMPLATE'));
                }
            } elseif ($name === 'HOST' && $parent === 'HOST_LIST') {
                $node = XmlReport::expand($reader);
                if ($node !== null) {
                    self::host($node, $out, $detections);
                }
            } elseif (
                $name === 'VULN_DETAILS' && $parent === 'VULN_DETAILS_LIST'
                && ($stack[$depth - 2] ?? '') === 'GLOSSARY'
            ) {
                $node = XmlReport::expand($reader);
                $qid = $node === null ? '' : trim(XmlReport::childText($node, 'QID'));
                if ($node !== null && $qid !== '' && isset($details[$qid]) === false) {
                    $details[$qid] = self::details($node);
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
        if (libxml_get_last_error() !== false && $detections === [] && $out['hosts'] === []) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        $lastFound = '';
        foreach ($detections as $detection) {
            $out['findings'][] = self::finding($detection, $details[$detection['qid']] ?? null);
            $lastFound = max($lastFound, (string) $detection['last_found']);
        }
        $out['report']['scan_start'] = $lastFound !== '' ? $lastFound : $generated;
        $out['report']['scan_end'] = $generated;

        return $out;
    }

    /**
     * Hôte du rapport et ses détections gardées.
     *
     * @param array<string, mixed>             $out
     * @param list<array<string, mixed>>       $detections
     */
    private static function host(DOMElement $node, array &$out, array &$detections): void
    {
        $ip = ScannerReports::normalizeHost(ScannerReports::text(XmlReport::childText($node, 'IP')));
        $dns = ScannerReports::normalizeHost(ScannerReports::text(XmlReport::childText($node, 'DNS')));
        $netbios = ScannerReports::normalizeHost(ScannerReports::text(XmlReport::childText($node, 'NETBIOS')));
        $hostname = $dns !== '' ? $dns : $netbios;
        $host = $ip !== '' ? $ip : $hostname;
        if ($host === '') {
            return;
        }
        if (($out['hosts'][$host] ?? '') === '') {
            $out['hosts'][$host] = $hostname;
        }
        $list = XmlReport::child($node, 'VULN_INFO_LIST');
        if ($list === null) {
            return;
        }
        foreach (XmlReport::children($list, 'VULN_INFO') as $info) {
            $type = mb_strtolower(trim(XmlReport::childText($info, 'TYPE')));
            $status = mb_strtolower(trim(XmlReport::childText($info, 'VULN_STATUS')));
            $qid = trim(XmlReport::childText($info, 'QID'));
            if (!in_array($type, self::KEPT_TYPES, true) || $status === 'fixed' || $qid === '') {
                $out['skipped']++;
                continue;
            }
            if (count($detections) >= ScannerReports::MAX_FINDINGS) {
                $out['truncated'] = true;

                return;
            }
            $fqdn = ScannerReports::normalizeHost(ScannerReports::text(XmlReport::childText($info, 'FQDN')));
            $detections[] = [
                'host'       => $host,
                'hostname'   => $hostname !== '' ? $hostname : $fqdn,
                'qid'        => ScannerReports::text($qid, 128),
                'port'       => ScannerReports::port(
                    XmlReport::childText($info, 'PORT'),
                    XmlReport::childText($info, 'PROTOCOL')
                ),
                'cvss3'      => ScannerReports::score(XmlReport::childText($info, 'CVSS3_FINAL')),
                'cvss2'      => ScannerReports::score(XmlReport::childText($info, 'CVSS_FINAL')),
                'last_found' => ScannerReports::date(XmlReport::childText($info, 'LAST_FOUND')),
            ];
        }
    }

    /**
     * Détail d'une vulnérabilité du glossaire.
     *
     * @return array<string, mixed>
     */
    private static function details(DOMElement $node): array
    {
        $cves = [];
        $list = XmlReport::child($node, 'CVE_ID_LIST');
        if ($list !== null) {
            foreach (XmlReport::children($list, 'CVE_ID') as $cve) {
                $cves[] = XmlReport::childText($cve, 'ID');
            }
        }

        return [
            'title'    => ScannerReports::text(XmlReport::childText($node, 'TITLE')),
            'category' => ScannerReports::text(XmlReport::childText($node, 'CATEGORY'), 128),
            // Texte de Qualys : le balisage éventuel est retiré, l'affichage reste échappé par Twig.
            'solution' => ScannerReports::text(
                strip_tags(XmlReport::childText($node, 'SOLUTION')),
                self::MAX_SOLUTION,
                true
            ),
            'cvss3'    => ScannerReports::score(XmlReport::pathText($node, 'CVSS3_SCORE/CVSS3_BASE')),
            'cvss2'    => ScannerReports::score(XmlReport::pathText($node, 'CVSS_SCORE/CVSS_BASE')),
            'cves'     => ScannerReports::cves($cves),
        ];
    }

    /**
     * @param array<string, mixed>      $detection
     * @param array<string, mixed>|null $details
     * @return array<string, mixed>
     */
    private static function finding(array $detection, ?array $details): array
    {
        $score = ScannerReports::resolveScore([
            ScannerReports::SCORE_CVSS3 => $detection['cvss3'] ?? $details['cvss3'] ?? null,
            ScannerReports::SCORE_CVSS2 => $detection['cvss2'] ?? $details['cvss2'] ?? null,
        ]);

        return [
            'host'          => $detection['host'],
            'hostname'      => $detection['hostname'],
            'port'          => $detection['port'],
            'test_id'       => $detection['qid'],
            'name'          => ($details['title'] ?? '') !== '' ? $details['title'] : 'QID ' . $detection['qid'],
            'family'        => $details['category'] ?? '',
            'severity'      => $score['score'],
            'score_source'  => $score['source'],
            'qod'           => null,
            'cves'          => $details['cves'] ?? [],
            'solution_type' => '',
            'solution'      => $details['solution'] ?? '',
        ];
    }
}
