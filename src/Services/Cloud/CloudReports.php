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

namespace GlpiPlugin\Grcmanager\Services\Cloud;

/**
 * Issue #857 : lecture sûre des rapports d'analyse de la configuration des comptes cloud (Prowler au
 * format JSON-OCSF, ScoutSuite) et règles communes. Fonctions pures, sans base ni session.
 *
 * - Taille plafonnée (MAX_BYTES), lue en une fois depuis le fichier temporaire de PHP ; aucun chemin
 *   issu du fichier n'est jamais utilisé.
 * - JSON décodé de façon stricte (json_decode, JSON_THROW_ON_ERROR, profondeur bornée) : ni
 *   commentaire, ni virgule finale, ni valeur non JSON.
 * - ScoutSuite : le fichier est du JavaScript (« scoutsuite_results = {...} ») ; le JSON en est
 *   extrait par analyse du texte (ScoutSuiteReport::extractJson), jamais exécuté.
 * - Textes des rapports nettoyés des caractères de contrôle et bornés (text()), affichés ensuite
 *   par Twig seulement (échappement automatique).
 *
 * Résultat commun des lecteurs : outil, comptes (fournisseur, identifiant, nom, date d'analyse,
 * compteurs, services couverts) et, par compte, les constats en échec (contrôle, service, région,
 * ressource, gravité, référentiels CIS et ISO 27001, détail, correction).
 */
final class CloudReports
{
    public const ERROR_NONE = '';
    public const ERROR_UNREADABLE = 'unreadable';
    public const ERROR_TOO_LARGE = 'too_large';
    public const ERROR_INVALID = 'invalid';
    public const ERROR_UNKNOWN_FORMAT = 'unknown_format';
    public const ERROR_EMPTY = 'empty';

    public const TOOL_PROWLER = 'prowler';
    public const TOOL_SCOUTSUITE = 'scoutsuite';

    public const TOOLS = [self::TOOL_PROWLER, self::TOOL_SCOUTSUITE];

    /** Taille maximale d'un rapport lu (le JSON est décodé en mémoire). */
    public const MAX_BYTES = 32 * 1024 * 1024;

    /** Profondeur maximale du JSON (la configuration complète de ScoutSuite est profonde). */
    public const MAX_DEPTH = 512;

    /** Constats en échec gardés au plus par fichier. */
    public const MAX_FINDINGS = 20000;

    /** Comptes lus au plus par fichier. */
    public const MAX_ACCOUNTS = 200;

    /** Ressources citées au plus par constat de ScoutSuite (exemples affichés). */
    public const MAX_SAMPLE = 20;

    public const SEVERITY_CRITICAL = 'critical';
    public const SEVERITY_HIGH = 'high';
    public const SEVERITY_MEDIUM = 'medium';
    public const SEVERITY_LOW = 'low';
    public const SEVERITY_INFO = 'info';

    /** Niveaux, du plus grave au moins grave. */
    public const SEVERITIES = [
        self::SEVERITY_CRITICAL, self::SEVERITY_HIGH, self::SEVERITY_MEDIUM, self::SEVERITY_LOW, self::SEVERITY_INFO,
    ];

    /** Fournisseurs reconnus (code des outils) ; un autre code est gardé tel quel. */
    public const PROVIDERS = ['aws', 'azure', 'gcp', 'm365', 'kubernetes'];

    /**
     * Lit un fichier reçu et reconnaît son format.
     *
     * @return array{error: string, tool: string, accounts: list<array<string, mixed>>, truncated: bool,
     *     skipped: int}
     */
    public static function parseFile(string $path): array
    {
        $size = is_file($path) ? filesize($path) : false;
        if ($size === false) {
            return self::failure(self::ERROR_UNREADABLE);
        }
        if ($size > self::MAX_BYTES) {
            return self::failure(self::ERROR_TOO_LARGE);
        }
        $content = file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if ($content === false) {
            return self::failure(self::ERROR_UNREADABLE);
        }

        return self::parse($content);
    }

    /**
     * @return array{error: string, tool: string, accounts: list<array<string, mixed>>, truncated: bool,
     *     skipped: int}
     */
    public static function parse(string $content): array
    {
        if (strlen($content) > self::MAX_BYTES) {
            return self::failure(self::ERROR_TOO_LARGE);
        }
        // Marque d'ordre des octets UTF-8 éventuelle.
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (trim($content) === '') {
            return self::failure(self::ERROR_EMPTY);
        }
        if (!mb_check_encoding($content, 'UTF-8')) {
            return self::failure(self::ERROR_INVALID);
        }
        $json = ScoutSuiteReport::extractJson($content);
        $isScout = $json !== null;
        $data = self::decode($isScout ? $json : $content);
        if ($data === null) {
            return self::failure(self::ERROR_INVALID);
        }
        if (ScoutSuiteReport::matches($data)) {
            return ScoutSuiteReport::parse($data);
        }
        if (!$isScout && ProwlerOcsfReport::matches($data)) {
            return ProwlerOcsfReport::parse($data);
        }

        return self::failure(self::ERROR_UNKNOWN_FORMAT);
    }

    /**
     * JSON strict et borné ; null s'il est invalide ou trop profond.
     *
     * @return array<mixed>|null
     */
    public static function decode(string $json): ?array
    {
        try {
            $data = json_decode($json, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }

    /**
     * @return array{error: string, tool: string, accounts: list<array<string, mixed>>, truncated: bool,
     *     skipped: int}
     */
    public static function failure(string $error): array
    {
        return ['error' => $error, 'tool' => '', 'accounts' => [], 'truncated' => false, 'skipped' => 0];
    }

    /**
     * Compte vide d'un rapport.
     *
     * @return array<string, mixed>
     */
    public static function newAccount(string $provider, string $uid, string $name): array
    {
        return [
            'provider'  => self::provider($provider),
            'uid'       => self::text($uid, 255),
            'name'      => self::text($name, 255),
            'scan_date' => '',
            'pass'      => 0,
            'fail'      => 0,
            'manual'    => 0,
            'muted'     => 0,
            'services'  => [],
            'findings'  => [],
        ];
    }

    /**
     * Code de fournisseur normalisé (minuscules, lettres, chiffres, tirets et soulignés seulement).
     */
    public static function provider(string $provider): string
    {
        $provider = strtolower(trim($provider));

        return mb_substr((string) preg_replace('/[^a-z0-9_-]/', '', $provider), 0, 32);
    }

    /**
     * Texte d'un rapport sans caractère de contrôle ni balise, au plus $max caractères ; sur une
     * ligne, ou en gardant les sauts de ligne ($multiline).
     */
    public static function text(mixed $value, int $max = 255, bool $multiline = false): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return '';
        }
        $value = (string) $value;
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
     * Date d'un rapport (texte ISO 8601 ou « AAAA-MM-JJ HH:MM:SS+zzzz », ou horodatage Unix en
     * secondes ou en millisecondes), ramenée au fuseau du serveur et au format de la base ; '' si
     * illisible ou hors de 2000-2100.
     */
    public static function date(mixed $value): string
    {
        if (is_int($value) || (is_string($value) && preg_match('/^\d{9,13}$/', $value) === 1)) {
            $seconds = (int) $value;
            // OCSF définit « time » en millisecondes ; les exemples officiels de Prowler l'écrivent
            // en secondes. Les deux sont acceptés d'après leur ordre de grandeur.
            if ($seconds > 100000000000) {
                $seconds = intdiv($seconds, 1000);
            }
            $date = (new \DateTimeImmutable('@' . $seconds));
        } elseif (is_string($value) && trim($value) !== '') {
            try {
                $date = new \DateTimeImmutable(trim($value));
            } catch (\Exception) {
                return '';
            }
        } else {
            return '';
        }
        $year = (int) $date->format('Y');
        if ($year < 2000 || $year > 2100) {
            return '';
        }

        return $date->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    /**
     * Clé stable d'un constat : même outil, fournisseur, compte, contrôle, région et ressource d'un
     * import à l'autre. Sert à suivre le constat (nouveau, toujours présent, corrigé) sans doublon.
     */
    public static function findingKey(
        string $tool,
        string $provider,
        string $account,
        string $checkId,
        string $region,
        string $resource
    ): string {
        return hash('sha256', implode("\x1F", [$tool, $provider, $account, $checkId, $region, $resource]));
    }

    /**
     * Garde des référentiels d'un constat ceux de CIS et d'ISO/IEC 27001, triés.
     *
     * @param array<string, list<string>> $frameworks référentiel => exigences
     * @return array<string, list<string>>
     */
    public static function keepFrameworks(array $frameworks): array
    {
        $kept = [];
        foreach ($frameworks as $name => $requirements) {
            $name = self::text($name, 120);
            if (!self::isKeptFramework($name)) {
                continue;
            }
            $list = [];
            foreach ($requirements as $requirement) {
                $requirement = self::text($requirement, 40);
                if ($requirement !== '' && !in_array($requirement, $list, true) && count($list) < 30) {
                    $list[] = $requirement;
                }
            }
            if ($list !== []) {
                $kept[$name] = $list;
            }
        }
        ksort($kept, SORT_NATURAL);

        return array_slice($kept, 0, 12, true);
    }

    public static function isKeptFramework(string $name): bool
    {
        return preg_match('/^CIS\b|\bCIS\b|^ISO.?27001/i', $name) === 1;
    }

    /**
     * Mesures de l'Annexe A d'ISO/IEC 27001 citées par les référentiels ISO d'un constat
     * (exigences « A.5.23 »...), triées.
     *
     * @param array<string, list<string>> $frameworks
     * @return list<string>
     */
    public static function isoControls(array $frameworks): array
    {
        $controls = [];
        foreach ($frameworks as $name => $requirements) {
            if (preg_match('/^ISO.?27001/i', (string) $name) !== 1) {
                continue;
            }
            foreach ($requirements as $requirement) {
                if (preg_match('/^A\.\d{1,2}\.\d{1,2}$/', (string) $requirement) === 1) {
                    $controls[(string) $requirement] = true;
                }
            }
        }
        $list = array_keys($controls);
        usort($list, static fn (string $a, string $b): int => strnatcmp($a, $b));

        return $list;
    }

    /**
     * Référentiels sérialisés pour la base : « CIS-3.0: 1.20, 1.21 | ISO27001-2022: A.8.9 ».
     *
     * @param array<string, list<string>> $frameworks
     */
    public static function frameworksText(array $frameworks): string
    {
        $parts = [];
        foreach ($frameworks as $name => $requirements) {
            $parts[] = $name . ': ' . implode(', ', $requirements);
        }

        return mb_substr(implode(' | ', $parts), 0, 2000);
    }

    /**
     * Inverse de frameworksText(), pour l'affichage.
     *
     * @return list<array{name: string, requirements: list<string>, iso: bool}>
     */
    public static function parseFrameworksText(string $text): array
    {
        $list = [];
        foreach (explode(' | ', $text) as $part) {
            $pair = explode(': ', $part, 2);
            if (count($pair) !== 2 || trim($pair[0]) === '') {
                continue;
            }
            $list[] = [
                'name'         => trim($pair[0]),
                'requirements' => array_values(array_filter(array_map('trim', explode(',', $pair[1])))),
                'iso'          => preg_match('/^ISO.?27001/i', trim($pair[0])) === 1,
            ];
        }

        return $list;
    }

    /**
     * Nombre de constats par gravité.
     *
     * @param iterable<array<string, mixed>> $findings
     * @return array<string, int> gravité => nombre, plus « total »
     */
    public static function countBySeverity(iterable $findings): array
    {
        $counts = array_fill_keys(self::SEVERITIES, 0) + ['total' => 0];
        foreach ($findings as $finding) {
            $severity = (string) ($finding['severity'] ?? '');
            if (isset($counts[$severity])) {
                $counts[$severity]++;
                $counts['total']++;
            }
        }

        return $counts;
    }

    /**
     * Statut de suivi d'un constat : « fixed » (absent d'une analyse plus récente du même compte),
     * « new » (apparu, ou réapparu, à la dernière analyse qui l'a vu), sinon « still ».
     *
     * @param array<string, mixed> $finding is_resolved, opened_at, last_seen
     */
    public static function trackingStatus(array $finding): string
    {
        if ((int) ($finding['is_resolved'] ?? 0) === 1) {
            return 'fixed';
        }

        return (string) ($finding['opened_at'] ?? '') === (string) ($finding['last_seen'] ?? '') ? 'new' : 'still';
    }
}
