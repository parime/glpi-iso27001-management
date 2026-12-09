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
 * Issue #850 : lecture des réponses d'ESET Connect (ESET PROTECT). Fonctions pures, sans base ni
 * réseau : chaque objet est ramené à un tableau de chaînes bornées ; un objet sans identifiant est
 * ignoré (null). Aucune valeur n'est interprétée comme du HTML.
 *
 * Seuls les champs décrits par la documentation officielle publique sont lus :
 * - jeton : https://help.eset.com/eset_connect/en-US/authentication_oauth_token_post.html
 *   (access_token, refresh_token, token_type, expires_in) ;
 * - pagination : https://help.eset.com/eset_connect/en-US/pagination.html (nextPageToken absent
 *   ou vide à la dernière page) ;
 * - postes : https://help.eset.com/eset_connect/en-US/device_management_v1_devices_get.html
 *   (devices[] : uuid, displayName, systemHostname, hardwareProfiles[].bios.serialNumber,
 *   operatingSystem.displayName, functionalityStatus, functionalityProblemCount, enrollmentStatus,
 *   isMuted, lastSyncTime, deployedComponents[].displayName et version.name ; nextPageToken) ;
 * - détections : https://help.eset.com/eset_connect/en-US/incident_management_v1_detections_get.html
 *   (detections[] : uuid, displayName, typeName, category, severityLevel, occurTime,
 *   context.deviceUuid, context.userName, context.process.path, objectName, objectUrl,
 *   objectHashSha256, networkCommunication.remoteIpAddress ; nextPageToken, totalSize).
 * Produit payant : rien n'a été vérifié contre un vrai compte ESET PROTECT.
 */
final class EsetProtectParser
{
    /** Longueur maximale gardée pour un champ texte. */
    public const MAX_LENGTH = 1000;

    /** Clé de la liste dans la réponse de chaque lecture. */
    public const LIST_KEYS = ['devices' => 'devices', 'detections' => 'detections'];

    /**
     * État de fonctionnement documenté (functionalityStatus) ramené à une valeur courte : ok,
     * recommended (« ATTENTION_RECOMMENDED »), required (« ATTENTION_REQUIRED »), unknown.
     */
    public const FUNCTIONALITY = [
        'DEVICE_FUNCTIONALITY_STATUS_OK'                    => 'ok',
        'DEVICE_FUNCTIONALITY_STATUS_ATTENTION_RECOMMENDED' => 'recommended',
        'DEVICE_FUNCTIONALITY_STATUS_ATTENTION_REQUIRED'    => 'required',
    ];

    /** État d'inscription documenté (enrollmentStatus), valeur courte. */
    public const ENROLLMENT = [
        'DEVICE_ENROLLMENT_STATUS_PENDING'  => 'pending',
        'DEVICE_ENROLLMENT_STATUS_FINISHED' => 'finished',
        'DEVICE_ENROLLMENT_STATUS_FAILED'   => 'failed',
    ];

    /** Niveaux de gravité documentés (severityLevel) ramenés à ceux de l'import EDR. */
    public const SEVERITIES = [
        'SEVERITY_LEVEL_HIGH'   => 'high',
        'SEVERITY_LEVEL_MEDIUM' => 'medium',
        'SEVERITY_LEVEL_LOW'    => 'low',
    ];

    /**
     * Détections NON proposées comme incidents (choix du plugin, la documentation ne les classe
     * pas) : gravité « diagnostic » ou « informational », et catégories « vulnérabilité » et
     * « correctif d'application », qui relèvent de la gestion des vulnérabilités et des correctifs.
     */
    public const IGNORED_SEVERITIES = ['SEVERITY_LEVEL_DIAGNOSTIC', 'SEVERITY_LEVEL_INFORMATIONAL'];
    public const IGNORED_CATEGORIES = ['DETECTION_CATEGORY_VULNERABILITY', 'DETECTION_CATEGORY_APPLICATION_PATCH'];

    /** Préfixe retiré des catégories documentées (DETECTION_CATEGORY_ANTIVIRUS -> antivirus). */
    private const CATEGORY_PREFIX = 'DETECTION_CATEGORY_';

    /**
     * Jeton d'accès de la réponse du service d'authentification, ou null si absent.
     */
    public static function token(string $body): ?string
    {
        $json = json_decode($body, true);
        $token = is_array($json) ? ($json['access_token'] ?? null) : null;

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * Page d'une liste : éléments, jeton de la page suivante (null à la dernière page), nombre
     * total (totalSize, entier 64 bits rendu en nombre ou en chaîne).
     *
     * @return array{items: list<array<string, mixed>>, next_token: string|null, total: int|null}|null
     */
    public static function page(string $body, string $list): ?array
    {
        $key = self::LIST_KEYS[$list] ?? '';
        $json = json_decode($body, true);
        if ($key === '' || !is_array($json)) {
            return null;
        }
        // Liste vide : le champ peut être omis (valeurs par défaut non écrites en JSON).
        $items = $json[$key] ?? [];
        if (!is_array($items)) {
            return null;
        }
        $next = $json['nextPageToken'] ?? null;
        $total = $json['totalSize'] ?? null;

        return [
            'items'      => array_values(array_filter($items, 'is_array')),
            'next_token' => is_string($next) && $next !== '' ? $next : null,
            'total'      => is_int($total) || (is_string($total) && ctype_digit($total)) ? (int) $total : null,
        ];
    }

    /**
     * Poste (GET /v1/devices) : identifiant, nom du système (systemHostname, sinon nom affiché),
     * numéro de série du BIOS, système, état de fonctionnement, inscription, dernière
     * synchronisation et composants ESET déployés.
     *
     * @param array<string, mixed> $item
     * @return array{device_uuid: string, computer_name: string, display_name: string, serial: string,
     *     os: string, functionality: string, problems: int, enrollment: string, muted: bool,
     *     components: string, last_sync: string}|null
     */
    public static function device(array $item): ?array
    {
        $uuid = self::str($item, 'uuid');
        if ($uuid === '') {
            return null;
        }
        $serial = '';
        foreach (self::list($item, 'hardwareProfiles') as $profile) {
            if (is_array($profile)) {
                $serial = self::str(self::arr($profile, 'bios'), 'serialNumber');
                if ($serial !== '') {
                    break;
                }
            }
        }
        $components = [];
        foreach (self::list($item, 'deployedComponents') as $component) {
            if (!is_array($component)) {
                continue;
            }
            $name = self::str($component, 'displayName') ?: self::str($component, 'name');
            if ($name !== '') {
                $components[] = trim($name . ' ' . self::str(self::arr($component, 'version'), 'name'));
            }
        }
        $displayName = self::str($item, 'displayName');
        $hostname = self::str($item, 'systemHostname');
        $problems = $item['functionalityProblemCount'] ?? 0;

        return [
            'device_uuid'   => mb_substr($uuid, 0, 64),
            'computer_name' => mb_substr($hostname !== '' ? $hostname : $displayName, 0, 255),
            'display_name'  => mb_substr($displayName, 0, 255),
            'serial'        => mb_substr($serial, 0, 255),
            'os'            => mb_substr(self::str(self::arr($item, 'operatingSystem'), 'displayName'), 0, 255),
            'functionality' => self::FUNCTIONALITY[self::str($item, 'functionalityStatus')] ?? 'unknown',
            'problems'      => is_int($problems) || (is_string($problems) && ctype_digit($problems))
                ? max(0, (int) $problems) : 0,
            'enrollment'    => self::ENROLLMENT[self::str($item, 'enrollmentStatus')] ?? 'unknown',
            'muted'         => ($item['isMuted'] ?? false) === true,
            'components'    => mb_substr(implode(', ', $components), 0, 255),
            'last_sync'     => self::str($item, 'lastSyncTime'),
        ];
    }

    /**
     * Détection (GET /v1/detections) ramenée aux champs de l'import EDR, ou null si elle n'a pas
     * d'identifiant ou n'est pas proposée comme incident (IGNORED_SEVERITIES, IGNORED_CATEGORIES).
     *
     * La documentation ne donne ni tactique ni technique MITRE ATT&CK, ni lien vers la console,
     * ni nom de poste (seulement context.deviceUuid) : ces champs restent vides, le nom du poste
     * vient de la liste des postes.
     *
     * @param array<string, mixed> $item
     * @return array<string, string>|null
     */
    public static function detection(array $item): ?array
    {
        $uuid = self::str($item, 'uuid');
        $category = self::str($item, 'category');
        $severity = self::str($item, 'severityLevel');
        if (
            $uuid === ''
            || in_array($severity, self::IGNORED_SEVERITIES, true)
            || in_array($category, self::IGNORED_CATEGORIES, true)
        ) {
            return null;
        }
        $context = self::arr($item, 'context');
        $network = self::arr($item, 'networkCommunication');
        $shortCategory = str_starts_with($category, self::CATEGORY_PREFIX)
            ? strtolower(substr($category, strlen(self::CATEGORY_PREFIX))) : '';
        $typeName = self::str($item, 'typeName');
        $displayName = self::str($item, 'displayName');
        $object = self::str($item, 'objectName');

        return self::bounded([
            'kind'           => 'alert',
            'alert_id'       => $uuid,
            'detected_at'    => self::str($item, 'occurTime'),
            'title'          => trim($displayName . ($object !== '' && $displayName !== '' ? ' : ' . $object : ''))
                ?: ($typeName !== '' ? $typeName : $uuid),
            'classification' => $shortCategory !== '' && $shortCategory !== 'unspecified'
                ? $shortCategory : $typeName,
            'hostname'       => '',
            'agent_id'       => self::str($context, 'deviceUuid'),
            'username'       => self::str($context, 'userName'),
            'severity'       => self::SEVERITIES[$severity] ?? '',
            'tactic'         => '',
            'technique'      => '',
            'command_line'   => '',
            'sha256'         => self::str($item, 'objectHashSha256'),
            'md5'            => '',
            'file_name'      => self::str(self::arr($context, 'process'), 'path') ?: $object,
            'ip'             => self::str($network, 'remoteIpAddress'),
            'domain'         => '',
            'url'            => self::str($item, 'objectUrl'),
            'console_url'    => '',
            'status'         => '',
        ]);
    }

    /**
     * Date RFC 3339 en UTC pour le paramètre startTime (« timestamp in UTC or offset format »).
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
     * @return array<string, mixed>
     */
    private static function arr(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * @param array<string, mixed> $data
     * @return list<mixed>
     */
    private static function list(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? array_values($value) : [];
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function str(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
