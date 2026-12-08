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

namespace GlpiPlugin\Grcmanager\Services\TrustCenter;

/**
 * Issue #874 : règles de la page de confiance, sans base de données (testées unitairement).
 * Jeton de 32 octets aléatoires dont seule l'empreinte est gardée ; clé aléatoire des adresses de
 * téléchargement (pas d'identifiant à énumérer) ; élément montré ou non ; accès d'un jeton.
 */
final class TrustCenterRules
{
    public const KIND_CERTIFICATE = 'certificate';
    public const KIND_SOA_SUMMARY = 'soa_summary';
    public const KIND_POLICY = 'policy';
    public const KIND_ANSWER = 'answer';
    public const KIND_DOCUMENT = 'document';
    public const KINDS = [
        self::KIND_CERTIFICATE, self::KIND_SOA_SUMMARY, self::KIND_POLICY, self::KIND_ANSWER, self::KIND_DOCUMENT,
    ];

    public const AUDIENCE_PUBLIC = 'public';
    public const AUDIENCE_NDA = 'nda';

    public const TOKEN_BYTES = 32;
    public const KEY_BYTES = 16;

    public const DEFAULT_DAYS = 30;
    public const MAX_DAYS = 365;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_REVOKED = 'revoked';

    public const MAX_NAME = 255;
    public const MAX_DESCRIPTION = 4000;

    public static function generateToken(): string
    {
        return bin2hex(random_bytes(self::TOKEN_BYTES));
    }

    public static function isWellFormed(mixed $token): bool
    {
        return is_string($token) && preg_match('/^[0-9a-f]{' . (self::TOKEN_BYTES * 2) . '}$/D', $token) === 1;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function generateKey(): string
    {
        return bin2hex(random_bytes(self::KEY_BYTES));
    }

    public static function isKey(mixed $key): bool
    {
        return is_string($key) && preg_match('/^[0-9a-f]{' . (self::KEY_BYTES * 2) . '}$/D', $key) === 1;
    }

    public static function normalizeKind(mixed $kind): ?string
    {
        return is_string($kind) && in_array($kind, self::KINDS, true) ? $kind : null;
    }

    /** Par défaut, un élément est réservé : rien n'est public sans un choix explicite. */
    public static function normalizeAudience(mixed $audience): string
    {
        return $audience === self::AUDIENCE_PUBLIC ? self::AUDIENCE_PUBLIC : self::AUDIENCE_NDA;
    }

    /**
     * Durée de validité d'un jeton en jours, entre 1 et MAX_DAYS ; valeur par défaut sinon.
     */
    public static function normalizeDays(mixed $days, int $default = self::DEFAULT_DAYS): int
    {
        $default = max(1, min(self::MAX_DAYS, $default));
        if (!is_numeric($days)) {
            return $default;
        }

        return max(1, min(self::MAX_DAYS, (int) $days));
    }

    /**
     * Texte saisi : sans balise ni caractère de contrôle, longueur bornée.
     */
    public static function cleanText(mixed $value, int $max): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $text = (string) preg_replace('/[^\P{C}\n\t]/u', '', strip_tags((string) $value));

        return mb_substr(trim($text), 0, $max);
    }

    /**
     * Adresse publique de GLPI (vue de l'extérieur) : http ou https, sans identifiants, requête ni
     * fragment, sans « / » final. Chaîne vide acceptée (adresse de GLPI utilisée) ; null si invalide.
     */
    public static function normalizePublicAddress(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return '';
        }
        $parts = parse_url($value);
        if (
            !is_array($parts) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || (string) ($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || mb_strlen($value) > 255
            || preg_match('/[\s"\'<>\\\\]/', $value) === 1
        ) {
            return null;
        }

        return rtrim($value, '/');
    }

    /**
     * État d'un jeton : révoqué, expiré, sinon actif.
     *
     * @param array<string, mixed> $token
     */
    public static function tokenStatus(array $token, string $now): string
    {
        $expiration = (string) ($token['date_expiration'] ?? '');

        return match (true) {
            !empty($token['is_revoked'])               => self::STATUS_REVOKED,
            $expiration === '' || $expiration <= $now  => self::STATUS_EXPIRED,
            default                                    => self::STATUS_ACTIVE,
        };
    }

    /**
     * Un élément est montré s'il est publié, si sa source est toujours valable (politique approuvée,
     * réponse validée) et, pour un certificat, s'il n'a pas expiré.
     *
     * @param array<string, mixed> $item
     */
    public static function isShown(array $item, bool $sourceValid, string $today): bool
    {
        if (empty($item['is_published']) || self::normalizeKind($item['kind'] ?? null) === null || !$sourceValid) {
            return false;
        }
        $expiration = (string) ($item['date_expiration'] ?? '');

        return ($item['kind'] ?? '') !== self::KIND_CERTIFICATE || $expiration === '' || $expiration >= $today;
    }

    /**
     * Le contenu d'un élément montré est-il ouvert ? Public : à tous. Réservé : seulement avec un
     * jeton actif dont les entités couvrent celle de l'élément.
     *
     * @param array<string, mixed> $item
     * @param list<int>|null       $tokenEntities entités du jeton actif, null sans jeton
     */
    public static function isOpen(array $item, ?array $tokenEntities): bool
    {
        if (self::normalizeAudience($item['audience'] ?? null) === self::AUDIENCE_PUBLIC) {
            return true;
        }

        return $tokenEntities !== null && in_array((int) ($item['entities_id'] ?? -1), $tokenEntities, true);
    }

    /**
     * Nom de fichier proposé au téléchargement : sans chemin ni caractère qui casserait l'en-tête.
     */
    public static function downloadName(mixed $name): string
    {
        $name = basename(str_replace('\\', '/', is_string($name) ? $name : ''));
        $name = (string) preg_replace('/[^\w.\- ]/u', '_', $name);
        $name = trim($name, '. ');

        return $name === '' ? 'document' : mb_substr($name, 0, 180);
    }
}
