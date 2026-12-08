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

namespace GlpiPlugin\Grcmanager\Services\Incident;

/**
 * Issue #707 : lecture des réponses de la Management API v2.1 de SentinelOne (menaces, alertes,
 * agents, vulnérabilités applicatives). Fonctions pures, sans base ni réseau : chaque objet est
 * ramené à un tableau de chaînes bornées ; un objet sans identifiant est ignoré (null). Aucune
 * valeur n'est interprétée comme du HTML : l'échappement reste celui de Twig à l'affichage.
 *
 * Issue #1084 : seuls les champs décrits par la spécification publique de l'API sont lus. Source :
 * « S1 MGMT API », Swagger 2.0, version 2.1, publiée par SentinelOne dans son dépôt GitHub
 * (organisation Sentinel-One, dépôt ai-siem, fichier figé au commit 52a8f04) :
 * https://github.com/Sentinel-One/ai-siem/blob/52a8f049408efd085e9a50eb616bb6c3b63b22d0/plugins/s1-secops-skills/skills/mgmt-console-api/spec/swagger_2_1.json
 * avec sa lecture par ressource dans le même dossier (references/tags/alerts.md, Threats.md,
 * Agents.md, Application_Management.md). Réponses 200 utilisées :
 * - GET /threats : threats.schemas_ThreatSchema_many_200 ;
 * - GET /cloud-detection/alerts : v2_1.alerts.schemas_AlertInformationSchema_many_200 ;
 * - GET /agents : agents.schemas_AgentViewSchema_many_200 ;
 * - GET /application-management/risks : BaseRisksCveSchema_many_200 (non dépréciée ; la
 *   ressource dépréciée est GET /installed-applications, que le connecteur ne lit pas).
 * La référence complète de chaque console (https://<console>/api-doc/) est réservée aux clients :
 * rien n'a été vérifié contre une vraie console (produit payant).
 */
final class SentinelOneParser
{
    /** Longueur maximale gardée pour un champ texte (titre, ligne de commande...). */
    public const MAX_LENGTH = 1000;

    /**
     * Adresse de la console ramenée à « https://hôte[:port] » (sans chemin, ni identifiants, ni
     * paramètres), ou null si elle n'est pas utilisable. HTTPS obligatoire ; HTTP seulement si
     * $allowHttp (adresses internes autorisées par l'administrateur : laboratoire, faux serveur).
     */
    public static function normalizeConsoleUrl(string $url, bool $allowHttp = false): ?string
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || !($scheme === 'https' || ($scheme === 'http' && $allowHttp))) {
            return null;
        }
        if (preg_match('/^[a-z0-9.\-]+$|^\[[0-9a-f:.]+\]$/', $host) !== 1) {
            return null;
        }

        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
    }

    /**
     * Page d'une liste paginée : éléments, curseur suivant (null en fin de liste), total annoncé.
     *
     * @return array{items: list<array<string, mixed>>, next_cursor: string|null, total: int|null}|null
     */
    public static function page(string $body): ?array
    {
        $json = json_decode($body, true);
        if (!is_array($json) || !array_key_exists('data', $json) || !is_array($json['data'])) {
            return null;
        }
        $items = array_values(array_filter($json['data'], 'is_array'));
        $pagination = is_array($json['pagination'] ?? null) ? $json['pagination'] : [];
        $cursor = $pagination['nextCursor'] ?? null;
        $total = $pagination['totalItems'] ?? null;

        return [
            'items'       => $items,
            'next_cursor' => is_string($cursor) && $cursor !== '' ? $cursor : null,
            'total'       => is_numeric($total) ? (int) $total : null,
        ];
    }

    /**
     * Menace (GET /web/api/v2.1/threats) ramenée aux champs de l'import EDR.
     *
     * Issue #1084 : champs du schéma threats.schemas_ThreatSchema (voir l'en-tête de la classe) :
     * id, threatInfo (threatId, threatName, classification, confidenceLevel : malicious,
     * suspicious, n/a ; createdAt, identifiedAt, sha256, md5, filePath, originatorProcess,
     * maliciousProcessArguments, incidentStatus), agentRealtimeInfo (agentId, agentUuid,
     * agentComputerName), agentDetectionInfo (agentUuid, agentIpV4, agentLastLoggedInUserName) et
     * indicators[].tactics[] (name, techniques[].name) pour MITRE ATT&CK. Le format de ces noms
     * n'est pas décrit (« Name ») : ils sont repris tels quels.
     *
     * @param array<string, mixed> $item
     * @return array<string, string>|null
     */
    public static function threat(array $item, string $consoleUrl = ''): ?array
    {
        $info = self::arr($item, 'threatInfo');
        $realtime = self::arr($item, 'agentRealtimeInfo');
        $detection = self::arr($item, 'agentDetectionInfo');
        $id = self::str($item, 'id') ?: self::str($info, 'threatId');
        if ($id === '') {
            return null;
        }
        $confidence = strtolower(self::str($info, 'confidenceLevel'));
        [$tactics, $techniques] = self::mitre(self::list($item, 'indicators'));
        $process = self::str($info, 'originatorProcess');
        $arguments = self::str($info, 'maliciousProcessArguments');

        return self::bounded([
            'kind'         => 'threat',
            'alert_id'     => $id,
            'detected_at'  => self::str($info, 'createdAt') ?: self::str($info, 'identifiedAt'),
            'title'        => self::str($info, 'threatName') ?: self::str($info, 'classification'),
            'classification' => self::str($info, 'classification'),
            'hostname'     => self::str($realtime, 'agentComputerName'),
            'agent_id'     => self::str($realtime, 'agentId'),
            'agent_uuid'   => self::str($realtime, 'agentUuid') ?: self::str($detection, 'agentUuid'),
            'username'     => self::str($detection, 'agentLastLoggedInUserName'),
            // Confiance de SentinelOne : « malicious » (menace confirmée) est critique, « suspicious » majeure.
            'severity'     => match ($confidence) {
                'malicious'  => 'Critical',
                'suspicious' => 'High',
                default      => 'Low',
            },
            'tactic'       => implode(', ', $tactics),
            'technique'    => implode(', ', $techniques),
            'command_line' => trim($process . ' ' . $arguments),
            'sha256'       => self::hash(self::str($info, 'sha256'), 64),
            'md5'          => self::hash(self::str($info, 'md5'), 32),
            'file_name'    => self::str($info, 'filePath'),
            'ip'           => self::str($detection, 'agentIpV4'),
            'domain'       => '',
            'url'          => '',
            // #1084 : l'adresse d'une page de la console n'est pas décrite par l'API : lien vers
            // la console elle-même, l'identifiant de la menace se recherche dans sa liste.
            'console_url'  => $consoleUrl,
            'status'       => self::str($info, 'incidentStatus'),
        ]);
    }

    /**
     * Alerte (GET /web/api/v2.1/cloud-detection/alerts, règles STAR et détections personnalisées)
     * ramenée aux champs de l'import EDR.
     *
     * Issue #1084 : champs du schéma v2_1.alerts.schemas_AlertInformationSchema (voir l'en-tête de
     * la classe). Ce schéma ne contient :
     * - aucune tactique ni technique MITRE ATT&CK (ni « mitreTactics » ni « mitreTechniques ») : les
     *   deux restent vides, à compléter sur l'incident ;
     * - aucune criticité dans alertInfo : seule celle de la règle, ruleInfo.severity (Low, Medium,
     *   High, Critical, Info) ;
     * - aucun « eventTime » : alertInfo.createdAt (« Timestamp alert sent for detection »), sinon
     *   alertInfo.reportedAt (« Timestamp of alert creation in STAR ») ;
     * - aucun identifiant d'agent (agentDetectionInfo n'a que uuid, name, siteId, accountId...) :
     *   l'ordinateur se retrouve par l'UUID de l'agent, sinon par son nom ;
     * - pas de « filePath » dans targetProcessInfo, dont les champs sont préfixés « tgt » : le
     *   fichier visé est targetProcessInfo.tgtFilePath ;
     * - pas d'identifiant à la racine de l'objet : alertInfo.alertId.
     *
     * @param array<string, mixed> $item
     * @return array<string, string>|null
     */
    public static function alert(array $item, string $consoleUrl = ''): ?array
    {
        $alert = self::arr($item, 'alertInfo');
        $rule = self::arr($item, 'ruleInfo');
        $agent = self::arr($item, 'agentDetectionInfo');
        $process = self::arr($item, 'sourceProcessInfo');
        $target = self::arr($item, 'targetProcessInfo');
        $id = self::str($alert, 'alertId');
        if ($id === '') {
            return null;
        }

        return self::bounded([
            'kind'         => 'alert',
            'alert_id'     => $id,
            'detected_at'  => self::str($alert, 'createdAt') ?: self::str($alert, 'reportedAt'),
            'title'        => self::str($rule, 'name'),
            'classification' => '',
            'hostname'     => self::str($agent, 'name'),
            'agent_id'     => '',
            'agent_uuid'   => self::str($agent, 'uuid'),
            'username'     => self::str($process, 'user'),
            'severity'     => self::str($rule, 'severity'),
            'tactic'       => '',
            'technique'    => '',
            'command_line' => self::str($process, 'commandline'),
            'sha256'       => self::hash(self::str($process, 'fileHashSha256'), 64),
            'md5'          => self::hash(self::str($process, 'fileHashMd5'), 32),
            'file_name'    => self::str($process, 'filePath') ?: self::str($target, 'tgtFilePath'),
            'ip'           => self::str($alert, 'srcIp') ?: self::str($alert, 'dstIp'),
            'domain'       => self::str($alert, 'dnsRequest'),
            'url'          => '',
            // Adresse d'une page de la console non décrite par l'API : lien vers la console.
            'console_url'  => $consoleUrl,
            'status'       => self::str($alert, 'incidentStatus'),
        ]);
    }

    /**
     * Agent (GET /web/api/v2.1/agents).
     *
     * @param array<string, mixed> $item
     * @return array{agent_id: string, uuid: string, computer_name: string, serial: string,
     *     is_active: bool, last_active: string, os: string}|null
     */
    public static function agent(array $item): ?array
    {
        $id = self::str($item, 'id');
        if ($id === '') {
            return null;
        }
        $active = $item['isActive'] ?? false;

        return [
            'agent_id'      => mb_substr($id, 0, 64),
            'uuid'          => mb_substr(self::str($item, 'uuid'), 0, 64),
            'computer_name' => mb_substr(self::str($item, 'computerName'), 0, 255),
            'serial'        => mb_substr(self::str($item, 'serialNumber'), 0, 255),
            'is_active'     => $active === true || $active === 1 || $active === 'true',
            'last_active'   => self::str($item, 'lastActiveDate'),
            'os'            => mb_substr(self::str($item, 'osName'), 0, 255),
        ];
    }

    /**
     * Vulnérabilité applicative (GET /web/api/v2.1/application-management/risks) : une CVE, une
     * application et un poste. Une CVE mal formée est ignorée, de même qu'une ligne au statut
     * « Removed » (vulnérabilité disparue du poste).
     *
     * Issue #1084 : champs du schéma BaseRisksCveSchema (voir l'en-tête de la classe) : cveId,
     * endpointId, endpointName, applicationName, application (« Composed application name »),
     * applicationVersion, severity, status (Detected, Removed) ; score : baseScore (« Not available
     * with Singularity Vulnerability Management SKU »), sinon nvdBaseScore (« Available for
     * Singularity Vulnerability Management SKU »). Les deux scores sont des chaînes. Les anciens
     * noms de repli (cve, agentId, computerName, version, cvssScore) ne figurent pas dans le schéma
     * et ne sont plus lus.
     *
     * @param array<string, mixed> $item
     * @return array{cve: string, endpoint_id: string, endpoint_name: string, application: string,
     *     version: string, score: float|null, severity: string}|null
     */
    public static function vulnerability(array $item): ?array
    {
        $cve = strtoupper(self::str($item, 'cveId'));
        if (preg_match('/^CVE-\d{4}-\d{4,}$/', $cve) !== 1 || strcasecmp(self::str($item, 'status'), 'Removed') === 0) {
            return null;
        }
        $score = self::str($item, 'baseScore');
        $score = $score !== '' ? $score : self::str($item, 'nvdBaseScore');
        $score = is_numeric($score) && (float) $score >= 0 && (float) $score <= 10 ? (float) $score : null;

        return [
            'cve'           => $cve,
            'endpoint_id'   => mb_substr(self::str($item, 'endpointId'), 0, 64),
            'endpoint_name' => mb_substr(self::str($item, 'endpointName'), 0, 255),
            'application'   => mb_substr(
                self::str($item, 'applicationName') ?: self::str($item, 'application'),
                0,
                255
            ),
            'version'       => mb_substr(self::str($item, 'applicationVersion'), 0, 100),
            'score'         => $score,
            'severity'      => mb_substr(strtolower(self::str($item, 'severity')), 0, 20),
        ];
    }

    /**
     * Issue #1160 : niveaux de criticité des vulnérabilités applicatives, du plus faible au plus
     * grave. Champ « severity » des objets de GET /web/api/v2.1/application-management/risks :
     * chaîne sans liste de valeurs dans le schéma ; le filtre « severities » de la même requête a
     * pour exemple « CRITICAL,HIGH » (spécification citée en tête de la classe). La casse est donc
     * ignorée. Sans criticité reconnue, le niveau se déduit du score CVSS (« baseScore », sinon
     * « nvdBaseScore ») selon l'échelle qualitative du FIRST :
     * https://www.first.org/cvss/v3.1/specification-document#qualitative-severity-rating-scale
     */
    public const SEVERITY_LEVELS = ['low', 'medium', 'high', 'critical'];

    /**
     * Rang de criticité d'une vulnérabilité (index de SEVERITY_LEVELS), -1 pour « aucune »
     * (NONE ou score 0), null si ni la criticité ni le score ne sont connus.
     *
     * @param array{severity: string, score: float|null} $finding
     */
    public static function severityRank(array $finding): ?int
    {
        $severity = strtolower(trim($finding['severity']));
        $rank = array_search($severity, self::SEVERITY_LEVELS, true);
        if (is_int($rank)) {
            return $rank;
        }
        if ($severity === 'none') {
            return -1;
        }
        $score = $finding['score'];
        if ($score === null) {
            return null;
        }

        return match (true) {
            $score >= 9.0 => 3,
            $score >= 7.0 => 2,
            $score >= 4.0 => 1,
            $score > 0.0  => 0,
            default       => -1,
        };
    }

    /**
     * Seuil de criticité minimale (réglage du connecteur) : '' garde tout. Une vulnérabilité dont
     * la criticité est inconnue est gardée : on n'écarte que ce que l'on sait sous le seuil.
     *
     * @param array{severity: string, score: float|null} $finding
     */
    public static function meetsMinSeverity(array $finding, string $minSeverity): bool
    {
        $min = array_search($minSeverity, self::SEVERITY_LEVELS, true);
        if (!is_int($min)) {
            return true;
        }
        $rank = self::severityRank($finding);

        return $rank === null || $rank >= $min;
    }

    /**
     * Ligne et en-têtes au format de l'import CSV (SecurityIncidentEdrImport::import()) : les
     * champs de EdrCsvImport::FIELDS, dans cet ordre, la correspondance étant l'identité.
     *
     * @param array<string, string> $proposal
     * @return array{headers: list<string>, row: list<string>, mapping: array<string, int>}
     */
    public static function toImportRow(array $proposal): array
    {
        $headers = array_keys(EdrCsvImport::FIELDS);
        $row = [];
        foreach ($headers as $field) {
            $row[] = (string) ($proposal[$field] ?? '');
        }

        return ['headers' => $headers, 'row' => $row, 'mapping' => array_flip($headers)];
    }

    /**
     * Date ISO 8601 de l'API pour le filtre « createdAt__gt » (UTC, millisecondes).
     */
    public static function apiDate(string $date): string
    {
        try {
            $value = new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            $value = new \DateTimeImmutable('@0');
        }

        return $value->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * Tactiques et techniques MITRE ATT&CK des indicateurs d'une menace.
     *
     * @param list<mixed> $indicators
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function mitre(array $indicators): array
    {
        $tactics = [];
        $techniques = [];
        foreach ($indicators as $indicator) {
            if (!is_array($indicator)) {
                continue;
            }
            foreach (self::list($indicator, 'tactics') as $tactic) {
                if (!is_array($tactic)) {
                    continue;
                }
                $tactics[] = self::str($tactic, 'name');
                foreach (self::list($tactic, 'techniques') as $technique) {
                    if (is_array($technique)) {
                        $techniques[] = self::str($technique, 'name');
                    }
                }
            }
        }
        $clean = static fn (array $values): array => array_values(array_unique(array_filter($values)));

        return [$clean($tactics), $clean($techniques)];
    }

    /**
     * @param array<string, string> $values
     * @return array<string, string>
     */
    private static function bounded(array $values): array
    {
        return array_map(static fn (string $value): string => mb_substr($value, 0, self::MAX_LENGTH), $values);
    }

    private static function hash(string $value, int $length): string
    {
        $value = strtolower($value);

        return preg_match('/^[a-f0-9]{' . $length . '}$/', $value) === 1 ? $value : '';
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function arr(array $data, string $key): array
    {
        return is_array($data[$key] ?? null) ? $data[$key] : [];
    }

    /**
     * @param array<string, mixed> $data
     * @return list<mixed>
     */
    private static function list(array $data, string $key): array
    {
        return is_array($data[$key] ?? null) ? array_values($data[$key]) : [];
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function str(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
