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
 * Issue #850 : lecture des réponses des API de CrowdStrike Falcon. Fonctions pures, sans base ni
 * réseau : chaque objet est ramené à un tableau de chaînes bornées ; un objet sans identifiant est
 * ignoré (null). Aucune valeur n'est interprétée comme du HTML.
 *
 * Seuls les champs décrits par la documentation officielle publique sont lus :
 * - jeton : https://developer.crowdstrike.com/api-reference/operations/oauth2AccessToken.md
 *   (access_token, token_type, expires_in) ;
 * - enveloppe des réponses : https://developer.crowdstrike.com/sdks/python/responses.md
 *   (meta.pagination offset, limit, total ; errors ; resources) ;
 * - postes : https://developer.crowdstrike.com/api-reference/operations/GetDeviceDetailsV2.md
 *   (device_id, hostname, serial_number, os_product_name, platform_name, os_version,
 *   agent_version, last_seen, status) ;
 * - alertes : https://developer.crowdstrike.com/api-reference/operations/PostEntitiesAlertsV2.md
 *   (composite_id, created_timestamp, display_name, name, description, severity, severity_name,
 *   status, tactic, technique, technique_id, agent_id, user_name, cmdline, sha256, md5, filename,
 *   filepath, falcon_host_link).
 * Les valeurs possibles de « status » (poste et alerte) et de « severity_name » ne sont pas
 * énumérées par la documentation : elles sont gardées telles quelles, jamais interprétées.
 * Produit payant : rien n'a été vérifié contre un vrai compte CrowdStrike.
 */
final class CrowdStrikeFalconParser
{
    /** Longueur maximale gardée pour un champ texte. */
    public const MAX_LENGTH = 1000;

    /**
     * Jeton d'accès de la réponse du service OAuth2, ou null si absent.
     */
    public static function token(string $body): ?string
    {
        $json = json_decode($body, true);
        $token = is_array($json) ? ($json['access_token'] ?? null) : null;

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * Page d'identifiants : resources (liste de chaînes) et meta.pagination.total, ou null si la
     * réponse n'a pas la forme documentée.
     *
     * @return array{ids: list<string>, total: int|null}|null
     */
    public static function ids(string $body): ?array
    {
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return null;
        }
        $resources = $json['resources'] ?? [];
        if (!is_array($resources)) {
            return null;
        }
        $ids = [];
        foreach ($resources as $id) {
            if (is_string($id) && trim($id) !== '') {
                $ids[] = trim($id);
            }
        }
        $meta = is_array($json['meta'] ?? null) ? $json['meta'] : [];
        $pagination = is_array($meta['pagination'] ?? null) ? $meta['pagination'] : [];
        $total = $pagination['total'] ?? null;

        return [
            'ids'   => $ids,
            'total' => is_int($total) || (is_string($total) && ctype_digit($total)) ? (int) $total : null,
        ];
    }

    /**
     * Objets de « resources » (détail des postes ou des alertes), ou null si la réponse n'a pas la
     * forme documentée.
     *
     * @return list<array<string, mixed>>|null
     */
    public static function resources(string $body): ?array
    {
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return null;
        }
        $resources = $json['resources'] ?? [];
        if (!is_array($resources)) {
            return null;
        }

        return array_values(array_filter($resources, 'is_array'));
    }

    /**
     * Poste (GetDeviceDetailsV2) : identifiant de l'agent, nom, numéro de série, système, version
     * du capteur, dernière vue par la console et état.
     *
     * @param array<string, mixed> $item
     * @return array{device_id: string, computer_name: string, serial: string, os: string,
     *     agent_version: string, last_seen: string, status: string}|null
     */
    public static function device(array $item): ?array
    {
        $id = self::str($item, 'device_id');
        if ($id === '') {
            return null;
        }
        $os = self::str($item, 'os_product_name');
        if ($os === '') {
            $os = trim(self::str($item, 'platform_name') . ' ' . self::str($item, 'os_version'));
        }

        return [
            'device_id'     => mb_substr($id, 0, 64),
            'computer_name' => mb_substr(self::str($item, 'hostname'), 0, 255),
            'serial'        => mb_substr(self::str($item, 'serial_number'), 0, 255),
            'os'            => mb_substr($os, 0, 255),
            'agent_version' => mb_substr(self::str($item, 'agent_version'), 0, 64),
            'last_seen'     => self::str($item, 'last_seen'),
            'status'        => mb_substr(self::str($item, 'status'), 0, 32),
        ];
    }

    /**
     * Alerte (PostEntitiesAlertsV2) ramenée aux champs de l'import EDR, ou null sans identifiant.
     * Le nom du poste n'est pas décrit dans l'alerte (« device » est un objet sans champ documenté) :
     * il vient de la liste des postes, par agent_id.
     *
     * @param array<string, mixed> $item
     * @return array<string, string>|null
     */
    public static function alert(array $item): ?array
    {
        $id = self::str($item, 'composite_id');
        if ($id === '') {
            return null;
        }
        $severity = self::str($item, 'severity_name');
        if ($severity === '') {
            $severity = self::str($item, 'severity');
        }
        $title = self::str($item, 'display_name');
        if ($title === '') {
            $title = self::str($item, 'name');
        }
        $technique = self::str($item, 'technique_id');
        $techniqueName = self::str($item, 'technique');
        $file = self::str($item, 'filepath');

        return self::bounded([
            'kind'           => 'alert',
            'alert_id'       => $id,
            'detected_at'    => self::str($item, 'created_timestamp'),
            'title'          => $title !== '' ? $title : $id,
            'classification' => self::str($item, 'description'),
            'hostname'       => '',
            'agent_id'       => self::str($item, 'agent_id'),
            'username'       => self::str($item, 'user_name'),
            'severity'       => $severity,
            'tactic'         => self::str($item, 'tactic'),
            'technique'      => $technique !== '' ? trim($technique . ' ' . $techniqueName) : $techniqueName,
            'command_line'   => self::str($item, 'cmdline'),
            'sha256'         => self::str($item, 'sha256'),
            'md5'            => self::str($item, 'md5'),
            'file_name'      => $file !== '' ? $file : self::str($item, 'filename'),
            'ip'             => '',
            'domain'         => '',
            'url'            => '',
            'console_url'    => self::consoleUrl(self::str($item, 'falcon_host_link')),
            'status'         => self::str($item, 'status'),
        ]);
    }

    /**
     * Lien vers la console Falcon : gardé seulement s'il est en https vers un domaine
     * crowdstrike.com (affiché comme lien dans la revue).
     */
    public static function consoleUrl(string $url): string
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        if (
            !is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || ($host !== 'crowdstrike.com' && !str_ends_with($host, '.crowdstrike.com'))
        ) {
            return '';
        }

        return $url;
    }

    /**
     * Date UTC au format attendu par les filtres FQL (« UTC format »), par exemple
     * 2026-01-15T10:00:00Z.
     */
    public static function apiDate(string $date): string
    {
        try {
            $value = new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            $value = new \DateTimeImmutable('@0');
        }

        return $value->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * @param array<string, string> $values
     * @return array<string, string>
     */
    private static function bounded(array $values): array
    {
        return array_map(static fn (string $value): string => mb_substr($value, 0, self::MAX_LENGTH), $values);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function str(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && !is_bool($value) ? trim((string) $value) : '';
    }
}
