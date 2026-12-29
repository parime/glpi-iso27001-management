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

namespace GlpiPlugin\Grcmanager\Config;

/**
 * Issue #1288 : adresse d'un serveur saisie en champs séparés, sans adresse complète dans la requête.
 *
 * Un pare-feu applicatif (FortiGate, signature 20000008) bloque un formulaire dont un champ contient
 * « https://… ». Le formulaire envoie donc l'hôte (avec un chemin éventuel), le port et la case
 * « Utiliser HTTP » sous les noms `<champ>_host`, `<champ>_port` et `<champ>_http` ; l'adresse est
 * reconstruite ici, puis contrôlée par les règles propres à chaque connecteur, qui ne changent pas.
 * Le champ complet `<champ>` reste accepté pour les appels directs (scripts, matrice d'accès).
 *
 * Fonctions pures : aucune base, aucun réseau.
 */
final class ConnectorAddress
{
    /**
     * Valeur rendue pour des champs invalides : refusée par toutes les règles des connecteurs
     * (schéma ni https ni http). Une chaîne vide effacerait l'adresse enregistrée.
     */
    public const INVALID = 'invalid:address';

    private const LABEL = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
    private const HOST_NAME = '/^(?=.{1,253}$)' . self::LABEL . '(?:\.' . self::LABEL . ')*$/i';
    private const PATH = '#^(?:/[A-Za-z0-9._~\-]*)*/?$#';

    /**
     * Adresse envoyée par le formulaire pour le champ $field : reconstruite depuis les champs
     * séparés s'ils sont présents, sinon le champ complet (ancien envoi), sinon une chaîne vide.
     *
     * @param array<string, mixed> $post
     */
    public static function fromPost(array $post, string $field): string
    {
        if (array_key_exists($field . '_host', $post)) {
            return self::fromParts(
                self::scalar($post[$field . '_host']),
                self::scalar($post[$field . '_port'] ?? ''),
                !empty($post[$field . '_http'])
            );
        }

        return trim(self::scalar($post[$field] ?? ''));
    }

    /**
     * Adresse à partir de l'hôte (nom, IPv4 ou IPv6, suivi d'un chemin éventuel), du port et du
     * choix de HTTP. Chaîne vide si l'hôte est vide ; INVALID si un élément est refusé. Un protocole
     * collé dans l'hôte est retiré (et « http » y vaut la case cochée) ; un port écrit après l'hôte
     * est accepté si le champ du port est vide.
     */
    public static function fromParts(string $host, string $port, bool $http): string
    {
        $host = trim($host);
        $port = trim($port);
        if ($host === '') {
            return $port === '' ? '' : self::INVALID;
        }
        if (preg_match('#^(https?)://#i', $host, $m) === 1) {
            $http = $http || strtolower($m[1]) === 'http';
            $host = substr($host, strlen($m[0]));
        }
        if (str_contains($host, '://')) {
            // Autre protocole (ftp://, file://…) : refusé.
            return self::INVALID;
        }
        $path = '';
        $slash = strpos($host, '/');
        if ($slash !== false) {
            $path = substr($host, $slash);
            $host = substr($host, 0, $slash);
        }
        if (preg_match('/^\[([0-9a-f:.]+)\](?::(\d+))?$/i', $host, $m) === 1) {
            $host = $m[1];
            $port = self::mergePort($port, $m[2] ?? '');
        } elseif (substr_count($host, ':') === 1) {
            [$host, $inline] = explode(':', $host, 2);
            $port = self::mergePort($port, $inline);
        }
        if ($port === null) {
            return self::INVALID;
        }
        $hostPart = self::hostPart($host);
        if ($hostPart === null) {
            return self::INVALID;
        }
        if ($port !== '' && (preg_match('/^\d{1,5}$/', $port) !== 1 || (int) $port < 1 || (int) $port > 65535)) {
            return self::INVALID;
        }
        if (
            $path !== ''
            && (preg_match(self::PATH, $path) !== 1 || str_contains($path, '..') || str_contains($path, '//'))
        ) {
            return self::INVALID;
        }

        return ($http ? 'http' : 'https') . '://' . $hostPart
            . ($port !== '' ? ':' . (int) $port : '') . rtrim($path, '/');
    }

    /**
     * Champs du formulaire tels que saisis, pour les remettre dans un formulaire refusé.
     *
     * @param array<string, mixed> $post
     * @return array{host: string, port: string, http: bool}
     */
    public static function partsFromPost(array $post, string $field): array
    {
        return self::parts(self::fromPost($post, $field));
    }

    /**
     * Champs du formulaire pour une adresse enregistrée : hôte et chemin, port, HTTP. Aucune
     * adresse complète n'est renvoyée au navigateur, donc aucune ne revient dans la requête.
     *
     * @return array{host: string, port: string, http: bool}
     */
    public static function parts(string $url): array
    {
        $empty = ['host' => '', 'port' => '', 'http' => false];
        $url = trim($url);
        if ($url === '') {
            return $empty;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) !== 1) {
            $url = 'https://' . $url;
        }
        $p = parse_url($url);
        if (!is_array($p) || (string) ($p['host'] ?? '') === '') {
            return $empty;
        }

        return [
            'host' => (string) $p['host'] . rtrim((string) ($p['path'] ?? ''), '/'),
            'port' => isset($p['port']) ? (string) $p['port'] : '',
            'http' => strtolower((string) ($p['scheme'] ?? '')) === 'http',
        ];
    }

    /** Hôte prêt pour l'adresse (IPv6 entre crochets), ou null s'il est refusé. */
    private static function hostPart(string $host): ?string
    {
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            return '[' . strtolower($host) . ']';
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return $host;
        }
        if (preg_match(self::HOST_NAME, $host) === 1 && preg_match('/^[\d.]+$/', $host) !== 1) {
            return strtolower($host);
        }

        return null;
    }

    /** Port du champ, ou celui écrit après l'hôte ; null s'ils diffèrent. */
    private static function mergePort(string $field, string $inline): ?string
    {
        if ($inline === '' || $field === '' || $field === $inline) {
            return $field !== '' ? $field : $inline;
        }

        return null;
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
