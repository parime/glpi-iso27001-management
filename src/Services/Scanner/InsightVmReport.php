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
 * Issue #841 : export CSV de Rapid7 InsightVM (format « CSV Export » d'un modèle de rapport
 * personnalisé de type données), une ligne par test de vulnérabilité d'un actif.
 *
 * Sources officielles suivies :
 * - attributs du modèle d'export (Asset IP Address, Asset Names, Vulnerability ID, Vulnerability
 *   Title, Vulnerability CVE IDs, Vulnerability CVSS Score (CVSS 2.0), Vulnerability CVSSv3 Score,
 *   Vulnerability Test Date au format mm/dd/YYYY, Vulnerability Test Result Code, Service Port,
 *   Service Protocol, Vulnerability Solution, Scan ID) :
 *   https://docs.rapid7.com/insightvm/report-templates-and-sections/
 * - format CSV Export et codes de résultat (ve, vv, vp positifs ; nv, ov, er, ds, sd, sv, nt, uk,
 *   ee, ep, ev non retenus) : https://docs.rapid7.com/insightvm/working-with-report-formats/
 *
 * Limite signalée : Rapid7 documente les attributs choisis dans le modèle, sans écrire noir sur
 * blanc que l'en-tête de chaque colonne porte exactement ce nom. Le lecteur cherche ces noms (sans
 * tenir compte de la casse) et refuse un fichier dont les colonnes indispensables manquent : Asset
 * IP Address ou Asset Names, Vulnerability ID et Vulnerability Test Result Code.
 *
 * Lecture stricte : séparateur virgule, guillemets doubles (RFC 4180, sans caractère
 * d'échappement), même nombre de colonnes sur chaque ligne, aucun octet nul ; un fichier qui
 * s'écarte de ces règles est refusé en entier. Les lignes négatives (nv...) servent seulement à
 * savoir quels hôtes ont été analysés : un constat absent d'un hôte analysé passe « corrigé ».
 * Le niveau InsightVM (1 à 10) n'est pas converti : score CVSSv3, sinon CVSS 2.0, sinon la
 * convention du plugin pour une gravité inconnue.
 */
final class InsightVmReport implements ScannerReportParser
{
    public const SCANNER = 'insightvm';

    private const MAX_SOLUTION = 2000;

    /** Codes de résultat d'un test positif. */
    public const POSITIVE_CODES = ['ve', 'vv', 'vp'];

    public const COL_IP = 'asset ip address';
    public const COL_NAMES = 'asset names';
    public const COL_ID = 'vulnerability id';
    public const COL_RESULT = 'vulnerability test result code';
    private const COL_TITLE = 'vulnerability title';
    private const COL_CVES = 'vulnerability cve ids';
    private const COL_CVSS2 = 'vulnerability cvss score';
    private const COL_CVSS3 = 'vulnerability cvssv3 score';
    private const COL_DATE = 'vulnerability test date';
    private const COL_PORT = 'service port';
    private const COL_PROTOCOL = 'service protocol';
    private const COL_SOLUTION = 'vulnerability solution';
    private const COL_SCAN = 'scan id';

    public static function scanner(): string
    {
        return self::SCANNER;
    }

    public static function label(): string
    {
        return 'Rapid7 InsightVM';
    }

    public static function extensions(): array
    {
        return ['csv'];
    }

    public static function accepts(string $head): bool
    {
        $line = strtok(self::withoutBom($head), "\r\n");
        if ($line === false) {
            return false;
        }

        return self::missingColumns(self::header(str_getcsv($line, ',', '"', ''))) === [];
    }

    /**
     * Colonnes indispensables absentes d'un en-tête (noms officiels).
     *
     * @param array<string, int> $columns
     * @return list<string>
     */
    public static function missingColumns(array $columns): array
    {
        $missing = [];
        if (!isset($columns[self::COL_IP]) && !isset($columns[self::COL_NAMES])) {
            $missing[] = 'Asset IP Address';
        }
        if (!isset($columns[self::COL_ID])) {
            $missing[] = 'Vulnerability ID';
        }
        if (!isset($columns[self::COL_RESULT])) {
            $missing[] = 'Vulnerability Test Result Code';
        }

        return $missing;
    }

    public static function parseFile(string $path): array
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return ScannerReports::failure(ScannerReports::ERROR_UNREADABLE);
        }
        try {
            return self::read($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Lit un contenu CSV en mémoire (tests).
     *
     * @return array<string, mixed>
     */
    public static function parseString(string $csv): array
    {
        $handle = fopen('php://memory', 'w+b');
        if ($handle === false || $csv === '') {
            return ScannerReports::failure(ScannerReports::ERROR_UNREADABLE);
        }
        fwrite($handle, $csv);
        rewind($handle);
        try {
            return self::read($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource $handle
     * @return array<string, mixed>
     */
    private static function read($handle): array
    {
        $first = fgetcsv($handle, null, ',', '"', '');
        if (!is_array($first) || $first === [null]) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        $first[0] = self::withoutBom((string) $first[0]);
        $columns = self::header($first);
        if (self::missingColumns($columns) !== []) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        $width = count($first);
        $out = ScannerReports::failure(ScannerReports::ERROR_NONE);
        $dates = [];
        $scans = [];
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if ($row === [null]) {
                // Ligne vide.
                continue;
            }
            if (count($row) !== $width) {
                return ScannerReports::failure(ScannerReports::ERROR_INVALID);
            }
            foreach ($row as $value) {
                if (str_contains((string) $value, "\0")) {
                    return ScannerReports::failure(ScannerReports::ERROR_INVALID);
                }
            }
            $get = static fn (string $column): string => isset($columns[$column])
                ? mb_scrub((string) $row[$columns[$column]], 'UTF-8')
                : '';
            $ip = ScannerReports::normalizeHost(ScannerReports::text($get(self::COL_IP)));
            // Plusieurs noms possibles ; le premier sert au rapprochement.
            $names = array_values(array_filter(array_map(
                static fn (string $name): string => ScannerReports::normalizeHost(ScannerReports::text($name)),
                explode(',', $get(self::COL_NAMES))
            )));
            $hostname = $names[0] ?? '';
            $host = $ip !== '' ? $ip : $hostname;
            if ($host === '') {
                $out['skipped']++;
                continue;
            }
            if (($out['hosts'][$host] ?? '') === '') {
                $out['hosts'][$host] = $hostname;
            }
            $date = self::testDate($get(self::COL_DATE));
            if ($date !== '') {
                $dates[] = $date;
            }
            $scan = ScannerReports::text($get(self::COL_SCAN), 32);
            if ($scan !== '') {
                $scans[$scan] = true;
            }
            $code = mb_strtolower(trim($get(self::COL_RESULT)));
            $testId = ScannerReports::text($get(self::COL_ID), 128);
            if (!in_array($code, self::POSITIVE_CODES, true) || $testId === '') {
                $out['skipped']++;
                continue;
            }
            if (count($out['findings']) >= ScannerReports::MAX_FINDINGS) {
                $out['truncated'] = true;
                continue;
            }
            $score = ScannerReports::resolveScore([
                ScannerReports::SCORE_CVSS3 => ScannerReports::score($get(self::COL_CVSS3)),
                ScannerReports::SCORE_CVSS2 => ScannerReports::score($get(self::COL_CVSS2)),
            ]);
            $title = ScannerReports::text($get(self::COL_TITLE));
            $out['findings'][] = [
                'host'          => $host,
                'hostname'      => $hostname,
                'port'          => ScannerReports::port($get(self::COL_PORT), $get(self::COL_PROTOCOL)),
                'test_id'       => $testId,
                'name'          => $title !== '' ? $title : $testId,
                'family'        => '',
                'severity'      => $score['score'],
                'score_source'  => $score['source'],
                'qod'           => null,
                'cves'          => ScannerReports::cves([$get(self::COL_CVES)]),
                'solution_type' => '',
                'solution'      => ScannerReports::text($get(self::COL_SOLUTION), self::MAX_SOLUTION, true),
            ];
        }
        if ($out['hosts'] === []) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        $out['report']['scan_start'] = $dates === [] ? '' : max($dates);
        $out['report']['scan_end'] = $out['report']['scan_start'];
        // Une seule analyse : son identifiant reconnaît le rapport rejoué ; sinon l'empreinte du fichier.
        $out['report']['uuid'] = count($scans) === 1 ? 'scan-' . array_key_first($scans) : '';

        return $out;
    }

    /**
     * Colonnes d'un en-tête : nom en minuscules => position (la première si répétée).
     *
     * @param array<int, string|null> $header
     * @return array<string, int>
     */
    private static function header(array $header): array
    {
        $columns = [];
        foreach ($header as $index => $name) {
            $key = mb_strtolower(trim((string) $name));
            if ($key !== '' && !isset($columns[$key])) {
                $columns[$key] = (int) $index;
            }
        }

        return $columns;
    }

    private static function withoutBom(string $value): string
    {
        return str_starts_with($value, "\xEF\xBB\xBF") ? substr($value, 3) : $value;
    }

    /**
     * Date de test au format documenté mm/dd/YYYY (minuit, fuseau du serveur), '' sinon.
     */
    private static function testDate(string $value): string
    {
        $date = \DateTimeImmutable::createFromFormat('!m/d/Y', trim($value));
        if ($date === false || $date->format('m/d/Y') !== trim($value)) {
            return '';
        }
        $year = (int) $date->format('Y');

        return $year < 2000 || $year > 2100 ? '' : $date->format('Y-m-d H:i:s');
    }
}
