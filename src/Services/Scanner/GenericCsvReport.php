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
 * Issue #1439 : CSV générique des constats d'un test d'intrusion ou d'un outil sans lecteur dédié. Format
 * propre au plugin, décrit dans le tutoriel et dans le fichier d'exemple (resources/pentest-example.csv) :
 *
 * - première ligne : en-têtes, sans tenir compte de la casse ; séparateur virgule ou point-virgule ;
 * - colonnes obligatoires : host (adresse IP, nom ou adresse web), name (intitulé), severity
 *   (critical, high, medium, low, ou critique, élevée, moyenne, faible, ou un score CVSS de 0 à 10 ;
 *   info ou information : ligne ignorée) ;
 * - colonnes facultatives : port (« 443 » ou « 443/tcp »), test_id (identifiant stable du test, sinon
 *   tiré de l'intitulé), cve (une ou plusieurs, séparées par des espaces ou des virgules), solution,
 *   location (adresse ou chemin concerné), tool (outil ou prestataire), date (AAAA-MM-JJ, date du test).
 *
 * Lecture stricte : même nombre de colonnes sur chaque ligne, aucun octet nul ; un fichier qui s'en
 * écarte est refusé en entier.
 */
final class GenericCsvReport implements ScannerReportParser
{
    public const SCANNER = 'csv';

    /** Colonnes obligatoires. */
    public const REQUIRED = ['host', 'name', 'severity'];

    /** Mots de gravité admis (anglais et français) => niveau. */
    private const WORDS = [
        'critical' => ScannerReports::SEVERITY_CRITICAL,
        'critique' => ScannerReports::SEVERITY_CRITICAL,
        'high'     => ScannerReports::SEVERITY_HIGH,
        'élevée'   => ScannerReports::SEVERITY_HIGH,
        'elevee'   => ScannerReports::SEVERITY_HIGH,
        'haute'    => ScannerReports::SEVERITY_HIGH,
        'medium'   => ScannerReports::SEVERITY_MEDIUM,
        'moyenne'  => ScannerReports::SEVERITY_MEDIUM,
        'low'      => ScannerReports::SEVERITY_LOW,
        'faible'   => ScannerReports::SEVERITY_LOW,
        'basse'    => ScannerReports::SEVERITY_LOW,
    ];

    public static function scanner(): string
    {
        return self::SCANNER;
    }

    public static function label(): string
    {
        return 'CSV';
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

        return self::missing(self::header(str_getcsv($line, self::delimiter($line), '"', ''))) === [];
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
     * Niveau et score d'une valeur de la colonne severity, null pour une information ou une valeur
     * illisible.
     *
     * @return array{score: float, source: string}|null
     */
    public static function severity(string $value): ?array
    {
        $word = mb_strtolower(trim($value));
        if (isset(self::WORDS[$word])) {
            return ScannerReports::resolveScore([], self::WORDS[$word]);
        }
        if (preg_match('/^\d{1,2}([.,]\d)?$/', $word) === 1) {
            $score = ScannerReports::score($word);
            if ($score !== null && ScannerReports::severityLevel($score) !== null) {
                return ['score' => $score, 'source' => ScannerReports::SCORE_CVSS3];
            }
        }

        return null;
    }

    /**
     * @param resource $handle
     * @return array<string, mixed>
     */
    private static function read($handle): array
    {
        $line = fgets($handle);
        if ($line === false) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        $line = self::withoutBom($line);
        $delimiter = self::delimiter($line);
        $first = str_getcsv(rtrim($line, "\r\n"), $delimiter, '"', '');
        $columns = self::header($first);
        if (self::missing($columns) !== []) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        $width = count($first);
        $out = ScannerReports::failure(ScannerReports::ERROR_NONE);
        $index = [];
        $dates = [];
        while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            if ($row === [null]) {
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
                ? mb_scrub(trim((string) $row[$columns[$column]]), 'UTF-8')
                : '';
            $hostValue = $get('host');
            $target = PentestReports::urlTarget($hostValue);
            $host = $target['host'] !== ''
                ? $target['host']
                : ScannerReports::normalizeHost(ScannerReports::text($hostValue));
            if ($host === '') {
                $out['skipped']++;
                continue;
            }
            $hostname = filter_var($host, FILTER_VALIDATE_IP) !== false ? '' : $host;
            if (($out['hosts'][$host] ?? '') === '') {
                $out['hosts'][$host] = $hostname;
            }
            $date = self::date($get('date'));
            if ($date !== '') {
                $dates[] = $date;
            }
            $name = ScannerReports::text($get('name'));
            $score = self::severity($get('severity'));
            if ($score === null || $name === '') {
                $out['skipped']++;
                continue;
            }
            $port = $get('port');
            if (preg_match('~^(\d{1,5})(?:/(tcp|udp|sctp))?$~i', $port, $match) === 1) {
                $port = ScannerReports::port($match[1], $match[2] ?? 'tcp');
            } else {
                $port = $port === '' ? $target['port'] : ScannerReports::text($port, 64);
            }
            $testId = ScannerReports::text($get('test_id'), 128);
            PentestReports::add($out, $index, [
                'host'         => $host,
                'hostname'     => $hostname,
                'port'         => $port,
                'test_id'      => $testId !== ''
                    ? $testId
                    : 'name-' . substr(hash('sha256', mb_strtolower($name)), 0, 16),
                'name'         => $name,
                'family'       => ScannerReports::text($get('tool'), 128),
                'severity'     => $score['score'],
                'score_source' => $score['source'],
                'cves'         => ScannerReports::cves([$get('cve')]),
                'solution'     => ScannerReports::text($get('solution'), PentestReports::MAX_SOLUTION, true),
                'location'     => $get('location') !== ''
                    ? $get('location')
                    : ($target['host'] !== '' ? $hostValue : ''),
            ], self::SCANNER);
        }
        if ($out['hosts'] === []) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        $out['report']['scan_start'] = $dates === [] ? '' : min($dates);
        $out['report']['scan_end'] = $dates === [] ? '' : max($dates);

        return PentestReports::finish($out);
    }

    /**
     * Colonnes obligatoires absentes d'un en-tête.
     *
     * @param array<string, int> $columns
     * @return list<string>
     */
    public static function missing(array $columns): array
    {
        return array_values(array_filter(self::REQUIRED, static fn (string $name): bool => !isset($columns[$name])));
    }

    /**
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

    /**
     * Séparateur d'une ligne d'en-tête : point-virgule s'il y en a plus que de virgules.
     */
    private static function delimiter(string $line): string
    {
        return substr_count($line, ';') > substr_count($line, ',') ? ';' : ',';
    }

    private static function withoutBom(string $value): string
    {
        return str_starts_with($value, "\xEF\xBB\xBF") ? substr($value, 3) : $value;
    }

    /**
     * Date AAAA-MM-JJ (minuit, fuseau du serveur), '' sinon.
     */
    private static function date(string $value): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return '';
        }
        $year = (int) $date->format('Y');

        return $year < 2000 || $year > 2100 ? '' : $date->format('Y-m-d H:i:s');
    }
}
