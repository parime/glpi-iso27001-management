<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

namespace GlpiPlugin\Grcmanager\Services\Mcp;

/**
 * Issue #876 : règles pures du serveur MCP (sans GLPI) : en-tête Origin, jeton porteur, valeurs
 * d'en-têtes, réglages bornés, curseur de pagination.
 */
final class McpRules
{
    /** Domaines de données qu'un administrateur peut exposer, dans l'ordre d'affichage. */
    public const SCOPE_RISKS = 'risks';
    public const SCOPE_SOA = 'soa';
    public const SCOPE_EVIDENCE = 'evidence';
    public const SCOPE_INCIDENTS = 'incidents';
    /** Issue #1433 : audits et constats, fournisseurs, continuité (BIA, plans, tests de reprise). */
    public const SCOPE_AUDITS = 'audits';
    public const SCOPE_SUPPLIERS = 'suppliers';
    public const SCOPE_CONTINUITY = 'continuity';
    public const SCOPES = [
        self::SCOPE_RISKS, self::SCOPE_SOA, self::SCOPE_EVIDENCE, self::SCOPE_INCIDENTS,
        self::SCOPE_AUDITS, self::SCOPE_SUPPLIERS, self::SCOPE_CONTINUITY,
    ];
    /**
     * Les incidents de sécurité, plus sensibles, ne sont exposés que sur choix explicite. Un réglage
     * déjà enregistré garde sa liste : les domaines de l'issue #1433 s'y cochent à la main.
     */
    public const DEFAULT_SCOPES = [
        self::SCOPE_RISKS, self::SCOPE_SOA, self::SCOPE_EVIDENCE,
        self::SCOPE_AUDITS, self::SCOPE_SUPPLIERS, self::SCOPE_CONTINUITY,
    ];

    public const DEFAULT_RATE_LIMIT = 60;
    public const MAX_RATE_LIMIT = 600;
    public const DEFAULT_TOKEN_DAYS = 90;
    public const MAX_TOKEN_DAYS = 365;
    /** Échecs d'authentification tolérés par adresse IP et par fenêtre (5 minutes). */
    public const AUTH_FAILURES_LIMIT = 20;
    public const AUTH_FAILURES_WINDOW = 300;
    /** Fenêtre de la limitation de débit d'un jeton (appels par minute). */
    public const RATE_WINDOW = 60;
    /** Nom d'un incident non transmis, dans le texte d'une non-conformité qui le cite. */
    public const HIDDEN_INCIDENT = '[incident name hidden]';
    /** Taille maximale d'un message reçu (octets). */
    public const MAX_BODY_BYTES = 65536;
    /** Taille maximale des données d'une réponse, en JSON (octets), en plus des pages bornées. */
    public const MAX_RESULT_BYTES = 2097152;

    /** Jeton : préfixe reconnaissable (outils de détection de secrets), numéro de ligne, secret. */
    public const TOKEN_PREFIX = 'glpigrc_';
    public const SECRET_BYTES = 32;

    /**
     * Origine (schéma://hôte[:port]) d'une adresse, en minuscules, port par défaut omis ; null si
     * l'adresse n'est pas http(s).
     */
    public static function origin(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) {
            $port = null;
        }

        return $scheme . '://' . strtolower($parts['host']) . ($port !== null ? ':' . $port : '');
    }

    /**
     * En-tête Origin acceptable ? La spécification exige de le valider pour empêcher le
     * « DNS rebinding » et de répondre 403 s'il est présent et invalide
     * (https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http#security--endpoint).
     * Absent (client qui n'est pas un navigateur) : accepté. Présent : il doit être l'origine de
     * l'adresse de GLPI réglée par l'administrateur, jamais déduite de l'en-tête Host de la requête,
     * que l'attaquant choisit justement dans une attaque par « DNS rebinding ».
     *
     * @param list<string> $allowed origines autorisées (voir origin())
     */
    public static function originAllowed(?string $header, array $allowed): bool
    {
        if ($header === null) {
            return true;
        }
        $origin = self::origin($header);

        return $origin !== null && in_array($origin, $allowed, true);
    }

    /**
     * Jeton porteur de l'en-tête Authorization (RFC 6750, schéma « Bearer » insensible à la casse) ;
     * null s'il est absent ou mal formé. Le jeton n'est jamais lu dans l'adresse (la spécification
     * l'interdit : « Access tokens MUST NOT be included in the URI query string »).
     */
    public static function bearer(?string $authorization): ?string
    {
        if ($authorization === null || preg_match('/^Bearer +([A-Za-z0-9._~+\/=-]+) *$/iD', $authorization, $m) !== 1) {
            return null;
        }

        return $m[1];
    }

    /**
     * Découpe un jeton `glpigrc_<numéro>_<secret>` ; null si le format est faux.
     *
     * @return array{id: int, secret: string}|null
     */
    public static function parseToken(string $token): ?array
    {
        if (preg_match('/^' . self::TOKEN_PREFIX . '([1-9][0-9]{0,9})_([0-9a-f]{64})$/D', $token, $m) !== 1) {
            return null;
        }

        return ['id' => (int) $m[1], 'secret' => $m[2]];
    }

    public static function formatToken(int $id, string $secret): string
    {
        return self::TOKEN_PREFIX . $id . '_' . $secret;
    }

    public static function hashSecret(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /**
     * Valeur d'en-tête utilisable : caractères visibles ASCII, espace et tabulation (RFC 9110).
     */
    public static function validHeaderValue(string $value): bool
    {
        return preg_match('/^[\x20-\x7E\t]*$/D', $value) === 1;
    }

    /**
     * Valeur de Mcp-Name ou Mcp-Param-* décodée (forme Base64 « =?base64?...?= » de la
     * spécification, section « Value Encoding ») ; null si elle est invalide.
     */
    public static function decodeHeaderValue(string $value): ?string
    {
        if (!self::validHeaderValue($value)) {
            return null;
        }
        if (str_starts_with($value, '=?base64?') && str_ends_with($value, '?=') && strlen($value) >= 11) {
            $decoded = base64_decode(substr($value, 9, -2), true);

            return $decoded === false ? null : $decoded;
        }

        return $value;
    }

    /**
     * Domaines exposés lus du réglage enregistré (liste JSON) ; inconnus ignorés. Réglage absent :
     * domaines par défaut ; réglage illisible : rien n'est exposé, plutôt qu'un domaine décoché.
     *
     * @return list<string>
     */
    public static function decodeScopes(mixed $stored): array
    {
        if (!is_string($stored) || $stored === '') {
            return self::DEFAULT_SCOPES;
        }
        $decoded = json_decode($stored, true);

        return is_array($decoded) ? self::normalizeScopes($decoded) : [];
    }

    /**
     * @param array<mixed> $scopes
     * @return list<string>
     */
    public static function normalizeScopes(array $scopes): array
    {
        return array_values(array_filter(
            self::SCOPES,
            static fn (string $scope): bool => in_array($scope, $scopes, true)
        ));
    }

    /**
     * Entier borné : valeur par défaut si absente ou non numérique.
     */
    public static function bounded(mixed $value, int $default, int $min, int $max): int
    {
        if (!is_numeric($value)) {
            return $default;
        }

        return max($min, min($max, (int) $value));
    }

    /**
     * Curseur opaque de pagination d'une liste (identifiant de la dernière fiche renvoyée).
     */
    public static function encodeCursor(int $lastId): string
    {
        return rtrim(strtr(base64_encode('grc:' . $lastId), '+/', '-_'), '=');
    }

    /**
     * Identifiant porté par un curseur ; null s'il est invalide.
     */
    public static function decodeCursor(string $cursor): ?int
    {
        $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
        if (!is_string($decoded) || preg_match('/^grc:([1-9][0-9]{0,9})$/D', $decoded, $m) !== 1) {
            return null;
        }

        return (int) $m[1];
    }

    /**
     * Fenêtre fixe de limitation de débit : nouvelle fenêtre si la précédente est finie.
     *
     * @param array{hits?: int|string, window_start?: string}|null $row
     * @return array{hits: int, window_start: string, allowed: bool, retry_after: int}
     */
    public static function throttle(?array $row, string $now, int $limit, int $windowSeconds): array
    {
        $start = (string) ($row['window_start'] ?? '');
        $nowTs = (int) strtotime($now);
        if ($row === null || $start === '' || (int) strtotime($start) + $windowSeconds <= $nowTs) {
            return ['hits' => 1, 'window_start' => $now, 'allowed' => $limit >= 1, 'retry_after' => $windowSeconds];
        }
        $hits = (int) ($row['hits'] ?? 0) + 1;

        return [
            'hits'         => $hits,
            'window_start' => $start,
            'allowed'      => $hits <= $limit,
            'retry_after'  => max(1, (int) strtotime($start) + $windowSeconds - $nowTs),
        ];
    }

    /**
     * Textes d'une non-conformité (title, description, etc.) sans le nom de l'incident auquel elle
     * est rattachée. Celle créée depuis une CVE d'un incident cite ce nom dans son titre et dans le
     * premier paragraphe de sa description : si le nom actuel n'y est pas (incident renommé ou
     * supprimé, titre coupé), le titre devient la CVE et ce paragraphe est retiré.
     *
     * @param array<string, string> $texts
     * @return array<string, string>
     */
    public static function maskIncidentName(array $texts, string $incidentName, string $cveId): array
    {
        $name = trim($incidentName);
        $masked = $texts;
        if ($name !== '') {
            $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($name, '/') . '(?![\p{L}\p{N}])/iu';
            foreach ($texts as $field => $text) {
                // Un texte que l'expression ne sait pas lire (UTF-8 invalide) n'est pas transmis.
                $masked[$field] = preg_replace($pattern, self::HIDDEN_INCIDENT, $text) ?? '';
            }
        }
        if ($cveId === '') {
            return $masked;
        }
        if (isset($texts['title']) && $masked['title'] === $texts['title']) {
            $masked['title'] = $cveId;
        }
        if (isset($texts['description']) && $masked['description'] === $texts['description']) {
            $parts = preg_split('/\R\s*\R/u', $texts['description'], 2) ?: [];
            $masked['description'] = trim($parts[1] ?? '');
        }

        return $masked;
    }
}
