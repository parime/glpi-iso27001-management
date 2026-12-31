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
 * Issue #543 : formats de rapports de scanners reconnus à l'import et règles communes (gravité,
 * clé d'un constat, normalisation des hôtes). Fonctions pures, sans base ni session.
 *
 * Issue #841 : formats du commerce lus d'après la documentation officielle de l'éditeur, citée en
 * tête de chaque lecteur (Nessus .nessus, Qualys XML, Rapid7 InsightVM CSV). Le CSV de Qualys n'est
 * pas lu : ses en-têtes de colonnes ne sont pas publiés par Qualys.
 */
final class ScannerReports
{
    public const ERROR_NONE = '';
    public const ERROR_UNREADABLE = 'unreadable';
    public const ERROR_TOO_LARGE = 'too_large';
    public const ERROR_DOCTYPE = 'doctype';
    public const ERROR_INVALID = 'invalid';
    public const ERROR_UNKNOWN_FORMAT = 'unknown_format';

    /** Taille maximale d'un rapport lu. */
    public const MAX_BYTES = 64 * 1024 * 1024;

    /** Constats lus au plus dans un rapport. */
    public const MAX_FINDINGS = 20000;

    /** Octets lus pour reconnaître le format et refuser une DTD. */
    public const HEAD_BYTES = 65536;

    public const SEVERITY_CRITICAL = 'critical';
    public const SEVERITY_HIGH = 'high';
    public const SEVERITY_MEDIUM = 'medium';
    public const SEVERITY_LOW = 'low';

    /** Origine du score d'un constat (issue #841). '' : score CVSS donné par l'outil (OpenVAS). */
    public const SCORE_CVSS3 = 'cvss3';
    public const SCORE_CVSS2 = 'cvss2';
    /** Niveau de l'outil sans score CVSS cohérent : plus petit score du niveau. */
    public const SCORE_TOOL = 'tool';
    /** Aucun score : convention du plugin, gravité inconnue traitée comme moyenne (RemediationRules). */
    public const SCORE_UNKNOWN = 'unknown';
    /**
     * Issue #1439 : port ouvert relevé par Nmap, sans gravité donnée par l'outil : niveau faible par
     * convention du plugin, à revoir (service attendu ou non).
     */
    public const SCORE_EXPOSURE = 'exposure';

    /**
     * Issue #1439 : outils de tests d'intrusion et d'analyses applicatives (mesure A.8.29), à côté des
     * scanners de vulnérabilités d'infrastructure ; « manual » : constat saisi à la main.
     */
    public const APPLICATION_SCANNERS = [
        ZapReport::SCANNER, NucleiReport::SCANNER, NmapReport::SCANNER, BurpReport::SCANNER,
        GenericCsvReport::SCANNER, self::MANUAL,
    ];

    /** Issue #1439 : constat saisi à la main (test d'intrusion, audit de code...). */
    public const MANUAL = 'manual';

    /**
     * Issue #1480 : outils lus par un connecteur (API) et non par un fichier importé : identifiant
     * enregistré => nom affiché.
     */
    public const CONNECTORS = [
        'tenablesc' => 'Tenable Security Center',
    ];

    /**
     * Plus petit score CVSS de chaque niveau, seuils de la spécification CVSS v3.1
     * (https://www.first.org/cvss/v3.1/specification-document, section 5).
     */
    public const LEVEL_FLOOR = [
        self::SEVERITY_CRITICAL => 9.0,
        self::SEVERITY_HIGH     => 7.0,
        self::SEVERITY_MEDIUM   => 4.0,
        self::SEVERITY_LOW      => 0.1,
    ];

    /**
     * Seule déclaration de type de document admise : la DTD externe du rapport Qualys, que Qualys
     * place en tête de ses exports XML (« <!DOCTYPE ASSET_DATA_REPORT SYSTEM
     * "<qualys_base_url>/asset_data_report.dtd"> »,
     * https://docs.qualys.com/en/vm/qweb-all-api/mergedProjects/qapi-rep/reports/download_saved_report.htm).
     * Sans sous-ensemble interne ni entité ; la DTD n'est jamais chargée (LOADDTD désactivé, LIBXML_NONET).
     */
    private const ALLOWED_DOCTYPE = '~<!DOCTYPE\s+ASSET_DATA_REPORT\s+SYSTEM\s+'
        . '"https://[a-z0-9.-]+/asset_data_report\.dtd"\s*>~i';

    /**
     * Issue #1439 : déclaration nue que Nmap écrit en tête de sa sortie XML, sans DTD externe ni
     * sous-ensemble interne (« <!DOCTYPE nmaprun> », https://nmap.org/book/output-formats-xml-output.html).
     */
    private const NMAP_DOCTYPE = '~<!DOCTYPE\s+nmaprun\s*>~';

    /**
     * Issue #1439 : DTD interne de l'export XML des problèmes de Burp Suite (« The XML file includes an
     * internal Document Type Definition (DTD) »,
     * https://portswigger.net/burp/documentation/desktop/running-scans/reporting/report-settings ; DTD
     * publiée avec la version 1.2.17, faite seulement de déclarations ELEMENT et ATTLIST :
     * https://portswigger.net/burp/releases/professional-1-2-17). Admise seulement si son sous-ensemble
     * interne, entier dans le début du fichier, ne contient que des déclarations ELEMENT ou ATTLIST et des
     * commentaires : ni entité (générale ou paramètre), ni notation, ni référence externe.
     */
    private const BURP_DOCTYPE = '~<!DOCTYPE\s+issues\s*\[(.*?)\]\s*>~s';

    /** Niveaux, du plus grave au moins grave. */
    public const SEVERITIES = [
        self::SEVERITY_CRITICAL, self::SEVERITY_HIGH, self::SEVERITY_MEDIUM, self::SEVERITY_LOW,
    ];

    /**
     * @return list<class-string<ScannerReportParser>>
     */
    public static function parsers(): array
    {
        return [
            OpenVasReport::class, NessusReport::class, QualysReport::class, InsightVmReport::class,
            // Issue #1439 : tests d'intrusion et analyses applicatives ; le CSV générique en dernier.
            ZapReport::class, NucleiReport::class, NmapReport::class, BurpReport::class, GenericCsvReport::class,
        ];
    }

    /**
     * Nom de l'outil d'un identifiant enregistré, l'identifiant lui-même s'il n'est plus connu.
     */
    public static function label(string $scanner): string
    {
        if (isset(self::CONNECTORS[$scanner])) {
            return self::CONNECTORS[$scanner];
        }
        foreach (self::parsers() as $parser) {
            if ($parser::scanner() === $scanner) {
                return $parser::label();
            }
        }

        return $scanner;
    }

    /**
     * Reconnaît le format puis lit le fichier.
     *
     * @return array{error: string, scanner: string, report: array<string, string>,
     *     hosts: array<string, string>, findings: list<array<string, mixed>>, skipped: int, truncated: bool}
     */
    public static function parseFile(string $path): array
    {
        $empty = [
            'error' => self::ERROR_UNREADABLE, 'scanner' => '', 'report' => [], 'hosts' => [], 'findings' => [],
            'skipped' => 0, 'truncated' => false,
        ];
        $size = is_file($path) ? filesize($path) : false;
        if ($size === false || $size === 0) {
            return $empty;
        }
        if ($size > self::MAX_BYTES) {
            return ['error' => self::ERROR_TOO_LARGE] + $empty;
        }
        $handle = fopen($path, 'rb');
        $head = $handle === false ? '' : (string) fread($handle, self::HEAD_BYTES);
        if ($handle !== false) {
            fclose($handle);
        }
        if (self::refusedDoctype($head)) {
            return ['error' => self::ERROR_DOCTYPE] + $empty;
        }
        if (self::hiddenProlog($head)) {
            return ['error' => self::ERROR_INVALID] + $empty;
        }
        foreach (self::parsers() as $parser) {
            if ($parser::accepts($head)) {
                return ['scanner' => $parser::scanner()] + $parser::parseFile($path);
            }
        }

        return ['error' => self::ERROR_UNKNOWN_FORMAT] + $empty;
    }

    public static function hasDoctype(string $head): bool
    {
        return stripos($head, '<!DOCTYPE') !== false || stripos($head, '<!ENTITY') !== false;
    }

    /**
     * Vrai si le début du fichier déclare une DTD ou des entités, hors la seule DTD externe du
     * rapport Qualys (ALLOWED_DOCTYPE), admise une fois.
     */
    public static function refusedDoctype(string $head): bool
    {
        if (stripos($head, '<!ENTITY') !== false) {
            return true;
        }
        $rest = (string) preg_replace(self::ALLOWED_DOCTYPE, '', $head, 1);
        $rest = (string) preg_replace(self::NMAP_DOCTYPE, '', $rest, 1);
        if (preg_match(self::BURP_DOCTYPE, $rest, $match) === 1 && self::declarationsOnly($match[1])) {
            $rest = str_replace($match[0], '', $rest);
        }

        return stripos($rest, '<!DOCTYPE') !== false;
    }

    /**
     * Issue #2017 : vrai si l'élément principal d'un XML n'est pas visible dans le début du fichier : une
     * DTD pourrait alors suivre sans avoir été contrôlée (long commentaire, autre codage). Passe les
     * instructions, les commentaires et la DTD déjà admise par refusedDoctype(). Faux pour un autre format.
     */
    public static function hiddenProlog(string $head): bool
    {
        $rest = ltrim(str_starts_with($head, "\xEF\xBB\xBF") ? substr($head, 3) : $head);
        if (!str_starts_with($rest, '<')) {
            return false;
        }
        foreach ([self::ALLOWED_DOCTYPE, self::NMAP_DOCTYPE, self::BURP_DOCTYPE] as $doctype) {
            $rest = (string) preg_replace($doctype, '', $rest, 1);
        }
        $rest = ltrim($rest);
        while (str_starts_with($rest, '<?') || str_starts_with($rest, '<!--')) {
            $close = str_starts_with($rest, '<?') ? '?>' : '-->';
            $end = strpos($rest, $close, 2);
            if ($end === false) {
                return true;
            }
            $rest = ltrim(substr($rest, $end + strlen($close)));
        }

        return preg_match('/^<[A-Za-z_]/', $rest) !== 1;
    }

    /**
     * Issue #1439 : vrai si un sous-ensemble interne de DTD ne contient que des déclarations ELEMENT
     * ou ATTLIST et des commentaires, sans entité paramètre (%), notation ni référence externe.
     */
    public static function declarationsOnly(string $subset): bool
    {
        if (preg_match('/%|<!ENTITY|<!NOTATION|\bSYSTEM\b|\bPUBLIC\b|<\?/i', $subset) === 1) {
            return false;
        }
        $rest = (string) preg_replace('/<!--.*?-->/s', '', $subset);
        $rest = (string) preg_replace('/<!(ELEMENT|ATTLIST)\s[^<>]*>/', '', $rest);

        return trim($rest) === '';
    }

    /**
     * Issue #1439 : vrai pour un outil de tests d'intrusion ou d'analyses applicatives.
     */
    public static function isApplication(string $scanner): bool
    {
        return in_array($scanner, self::APPLICATION_SCANNERS, true);
    }

    /**
     * Ensemble vide d'un lecteur, avec son code d'erreur.
     *
     * @return array<string, mixed>
     */
    public static function failure(string $error): array
    {
        return [
            'error'     => $error,
            'report'    => ['uuid' => '', 'task' => '', 'scan_start' => '', 'scan_end' => ''],
            'hosts'     => [],
            'findings'  => [],
            'skipped'   => 0,
            'truncated' => false,
        ];
    }

    /**
     * Score CVSS lu dans un rapport (« 7.5 », « 7,5 », « 7.5 (AV:N/...) »), null s'il n'y en a pas
     * ou s'il sort de 0 à 10.
     */
    public static function score(string $value): ?float
    {
        if (preg_match('/^\s*(\d{1,2}(?:[.,]\d+)?)/', $value, $match) !== 1) {
            return null;
        }
        $score = (float) str_replace(',', '.', $match[1]);

        return $score >= 0.0 && $score <= 10.0 ? round($score, 1) : null;
    }

    /**
     * Score retenu pour un constat d'un outil du commerce (issue #841).
     *
     * - Avec le niveau propre à l'outil (Nessus) : le premier score CVSS de ce niveau, sinon le plus
     *   petit score du niveau (l'outil peut classer d'après une autre version de CVSS que le score
     *   exporté ; son niveau prime).
     * - Sans niveau de l'outil : le premier score CVSS lu (v3 puis v2), sinon la convention du plugin
     *   pour une gravité inconnue (moyenne, Services\Cve\RemediationRules::level).
     *
     * @param array<string, float|null> $candidates origine (SCORE_CVSS3, SCORE_CVSS2) => score, par
     *     ordre de préférence
     * @return array{score: float, source: string}
     */
    public static function resolveScore(array $candidates, ?string $toolLevel = null): array
    {
        foreach ($candidates as $source => $score) {
            if ($score === null || $score <= 0.0) {
                continue;
            }
            if ($toolLevel === null || self::severityLevel($score) === $toolLevel) {
                return ['score' => $score, 'source' => (string) $source];
            }
        }
        if ($toolLevel !== null && isset(self::LEVEL_FLOOR[$toolLevel])) {
            return ['score' => self::LEVEL_FLOOR[$toolLevel], 'source' => self::SCORE_TOOL];
        }

        return ['score' => self::LEVEL_FLOOR[self::SEVERITY_MEDIUM], 'source' => self::SCORE_UNKNOWN];
    }

    /**
     * Identifiants CVE valides d'une liste, en majuscules, sans doublon, au plus $max.
     *
     * @param iterable<string> $values
     * @return list<string>
     */
    public static function cves(iterable $values, int $max = 50): array
    {
        $cves = [];
        foreach ($values as $value) {
            foreach (preg_split('/[\s,;]+/', strtoupper((string) $value)) ?: [] as $cve) {
                if (preg_match('/^CVE-\d{4}-\d{4,}$/', $cve) === 1) {
                    $cves[$cve] = true;
                }
            }
        }

        return array_slice(array_keys($cves), 0, $max);
    }

    /**
     * Port d'un constat au format « port/protocole » d'OpenVAS (« 443/tcp »), '' sans port.
     */
    public static function port(string $port, string $protocol): string
    {
        $port = trim($port);
        $protocol = mb_strtolower(trim($protocol));
        if ($port === '') {
            return '';
        }

        return self::text($protocol === '' ? $port : $port . '/' . $protocol, 64);
    }

    /**
     * Niveau d'un score CVSS (0 à 10), seuils de la spécification CVSS v3.1
     * (https://www.first.org/cvss/v3.1/specification-document, section 5), qui sont aussi ceux des
     * niveaux Critical, High, Medium et Low de Greenbone ; null pour un score nul (information).
     */
    public static function severityLevel(float $score): ?string
    {
        return match (true) {
            $score >= 9.0 => self::SEVERITY_CRITICAL,
            $score >= 7.0 => self::SEVERITY_HIGH,
            $score >= 4.0 => self::SEVERITY_MEDIUM,
            $score > 0.0  => self::SEVERITY_LOW,
            default       => null,
        };
    }

    /**
     * Clé stable d'un constat : même outil, même hôte, même port, même test. Rejouer un rapport, ou
     * importer l'analyse suivante, met à jour le constat au lieu d'en créer un autre.
     */
    public static function findingKey(string $scanner, string $host, string $port, string $testId): string
    {
        return hash('sha256', implode("\n", [
            $scanner, self::normalizeHost($host), mb_strtolower(trim($port)), trim($testId),
        ]));
    }

    /**
     * Adresse ou nom d'hôte ramené à une forme comparable (minuscules, sans point final).
     */
    public static function normalizeHost(string $host): string
    {
        return rtrim(mb_strtolower(trim($host)), '.');
    }

    /**
     * Texte d'un rapport sans caractère de contrôle, au plus $max caractères ; sur une ligne, ou en
     * gardant les sauts de ligne ($multiline).
     */
    public static function text(string $value, int $max = 255, bool $multiline = false): string
    {
        if ($multiline) {
            $value = (string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', str_replace("\r", '', $value));
            $value = trim((string) preg_replace("/\n{3,}/u", "\n\n", $value));
        } else {
            $value = trim((string) preg_replace('/\s+/u', ' ', $value));
            $value = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $value);
        }

        return mb_substr($value, 0, $max);
    }

    /**
     * Date ISO 8601 d'un rapport, ramenée au fuseau du serveur et au format de la base, '' si illisible.
     */
    public static function date(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return '';
        }
        $year = (int) $date->format('Y');
        if ($year < 2000 || $year > 2100) {
            return '';
        }

        return $date->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    /**
     * Nombre de constats par niveau.
     *
     * @param iterable<array<string, mixed>> $findings
     * @return array<string, int> niveau => nombre, plus « total »
     */
    public static function countBySeverity(iterable $findings): array
    {
        $counts = array_fill_keys(self::SEVERITIES, 0) + ['total' => 0];
        foreach ($findings as $finding) {
            $level = self::severityLevel((float) ($finding['severity'] ?? 0));
            if ($level !== null) {
                $counts[$level]++;
                $counts['total']++;
            }
        }

        return $counts;
    }
}
