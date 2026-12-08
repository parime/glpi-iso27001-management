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
 * Issue #850 : lecture des réponses des API de Sophos Central (Sophos Fusion APIs). Fonctions
 * pures, sans base ni réseau : chaque objet est ramené à un tableau de chaînes bornées ; un objet
 * sans identifiant est ignoré (null). Aucune valeur n'est interprétée comme du HTML.
 *
 * Seuls les champs décrits par la documentation officielle publique sont lus :
 * - jeton : https://developer.sophos.com/concepts/access-tokens/ et
 *   https://developer.sophos.com/getting-started-tenant/ (access_token, expires_in, token_type) ;
 * - « Who am I? » : https://developer.sophos.com/reference/whoami-v1/whoami/whoami/ (id, idType :
 *   partner, organization, distributor, tenant ; apiHosts.global, apiHosts.dataRegion) et
 *   https://developer.sophos.com/concepts/regions/ (hôtes régionaux) ;
 * - pagination par clé : https://developer.sophos.com/concepts/pagination/ (pages.nextKey absent à
 *   la dernière page, pages.items avec pageTotal=true) ;
 * - postes : https://developer.sophos.com/reference/endpoint-v1/endpoints/list-endpoints-by-tenant-id/
 *   (GET /endpoint/v1/endpoints, vue « summary » par défaut) ;
 * - alertes : https://developer.sophos.com/reference/common-v1/alerts/get-alerts/
 *   (GET /common/v1/alerts).
 * Produit payant : rien n'a été vérifié contre un vrai compte Sophos Central.
 */
final class SophosCentralParser
{
    /** Longueur maximale gardée pour un champ texte. */
    public const MAX_LENGTH = 1000;

    /**
     * Catégories d'alertes proposées comme incidents de sécurité. La documentation donne la liste
     * des catégories (enum « category ») sans les décrire ; ce choix est celui du plugin : les
     * détections (logiciel malveillant, application indésirable, comportement suspect, alerte
     * d'attaque critique, service managé MDR, réputation, élément bloqué). Les autres catégories
     * (mises à jour, connectivité, politique, santé...) concernent l'état du poste, déjà suivi par
     * l'état de santé des postes.
     */
    public const INCIDENT_CATEGORIES = [
        'malware', 'pua', 'runtimeDetections', 'criticalAttackWarning', 'mtr',
        'downloadReputation', 'appReputation', 'blockListed',
    ];

    /** Valeurs de santé documentées (health.overall, threats.status, services.status). */
    public const HEALTH_VALUES = ['good', 'suspicious', 'bad', 'unknown'];

    /** Valeurs de criticité documentées pour une alerte. */
    public const SEVERITIES = ['high', 'medium', 'low'];

    /**
     * Adresse de la console Sophos Central donnée par le guide de démarrage (lien de l'écran de
     * vérification : la documentation de l'API ne décrit aucune page d'une alerte).
     */
    public const CONSOLE_URL = 'https://central.sophos.com/manage';

    /**
     * Jeton d'accès de la réponse de Sophos ID, ou null si absent.
     */
    public static function token(string $body): ?string
    {
        $json = json_decode($body, true);
        $token = is_array($json) ? ($json['access_token'] ?? null) : null;

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * Réponse de « Who am I? » : identifiant, type et hôte de la région des données.
     *
     * @return array{id: string, type: string, data_region: string}|null
     */
    public static function whoami(string $body): ?array
    {
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return null;
        }
        $id = self::str($json, 'id');
        if ($id === '') {
            return null;
        }

        return [
            'id'          => $id,
            'type'        => self::str($json, 'idType'),
            'data_region' => self::str(self::arr($json, 'apiHosts'), 'dataRegion'),
        ];
    }

    /**
     * Hôte régional ramené à « https://api-<région>.central.sophos.com », ou null s'il n'a pas la
     * forme des hôtes publiés (concepts/regions : api-us01, api-eu01, api-in01...). Évite d'envoyer
     * le jeton vers une adresse inattendue.
     */
    public static function normalizeDataRegion(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (
            !is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || isset($parts['query']) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || !in_array((string) ($parts['path'] ?? ''), ['', '/'], true)
        ) {
            return null;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));

        return preg_match('/^api-[a-z]{2}[0-9]{2}\.central\.sophos\.com$/', $host) === 1 ? 'https://' . $host : null;
    }

    /**
     * Page d'une liste paginée par clé : éléments, clé suivante (null à la dernière page), nombre
     * total d'éléments (seulement avec pageTotal=true).
     *
     * @return array{items: list<array<string, mixed>>, next_key: string|null, total: int|null}|null
     */
    public static function page(string $body): ?array
    {
        $json = json_decode($body, true);
        if (!is_array($json) || !isset($json['items']) || !is_array($json['items'])) {
            return null;
        }
        $pages = self::arr($json, 'pages');
        $next = $pages['nextKey'] ?? null;
        $total = $pages['items'] ?? null;

        return [
            'items'    => array_values(array_filter($json['items'], 'is_array')),
            'next_key' => is_string($next) && $next !== '' ? $next : null,
            'total'    => is_int($total) ? $total : null,
        ];
    }

    /**
     * Poste (GET /endpoint/v1/endpoints) : identifiant, nom, numéro de série (« Only Mac endpoints
     * report their serial number currently »), système, santé, protection contre la falsification,
     * produits installés et dernier contact avec Sophos Central.
     *
     * @param array<string, mixed> $item
     * @return array{endpoint_id: string, computer_name: string, serial: string, os: string,
     *     type: string, health: string, threats_health: string, services_health: string,
     *     tamper_protection: bool|null, agent_version: string, products: string,
     *     last_seen: string}|null
     */
    public static function endpoint(array $item): ?array
    {
        $id = self::str($item, 'id');
        if ($id === '') {
            return null;
        }
        $health = self::arr($item, 'health');
        $products = [];
        $agentVersion = '';
        foreach (self::list($item, 'assignedProducts') as $product) {
            if (!is_array($product)) {
                continue;
            }
            $code = self::str($product, 'code');
            $version = self::str($product, 'version');
            if ($code === '') {
                continue;
            }
            if ($code === 'coreAgent') {
                $agentVersion = $version;
            }
            $products[] = trim($code . ' ' . $version);
        }
        $tamper = $item['tamperProtectionEnabled'] ?? null;

        return [
            'endpoint_id'       => mb_substr($id, 0, 64),
            'computer_name'     => mb_substr(self::str($item, 'hostname'), 0, 255),
            'serial'            => mb_substr(self::str($item, 'serialNumber'), 0, 255),
            'os'                => mb_substr(self::str(self::arr($item, 'os'), 'name'), 0, 255),
            'type'              => mb_substr(self::str($item, 'type'), 0, 16),
            'health'            => self::health(self::str($health, 'overall')),
            'threats_health'    => self::health(self::str(self::arr($health, 'threats'), 'status')),
            'services_health'   => self::health(self::str(self::arr($health, 'services'), 'status')),
            'tamper_protection' => is_bool($tamper) ? $tamper : null,
            'agent_version'     => mb_substr($agentVersion, 0, 64),
            'products'          => mb_substr(implode(', ', $products), 0, 255),
            'last_seen'         => self::str($item, 'lastSeenAt'),
        ];
    }

    /**
     * Alerte (GET /common/v1/alerts) ramenée aux champs de l'import EDR, ou null si elle n'a pas
     * d'identifiant ou n'est pas d'une catégorie proposée comme incident (INCIDENT_CATEGORIES).
     *
     * Champs documentés : id, category, description, groupKey, managedAgent (id, type, name),
     * person (id, name), product, raisedAt, severity (high, medium, low), type. La documentation
     * ne donne ni tactique ni technique MITRE ATT&CK, ni empreinte, ni ligne de commande : ces
     * champs restent vides.
     *
     * @param array<string, mixed> $item
     * @return array<string, string>|null
     */
    public static function alert(array $item): ?array
    {
        $id = self::str($item, 'id');
        $category = self::str($item, 'category');
        if ($id === '' || !in_array($category, self::INCIDENT_CATEGORIES, true)) {
            return null;
        }
        $agent = self::arr($item, 'managedAgent');
        $person = self::arr($item, 'person');
        $severity = strtolower(self::str($item, 'severity'));

        return self::bounded([
            'kind'           => 'alert',
            'alert_id'       => $id,
            'detected_at'    => self::str($item, 'raisedAt'),
            'title'          => self::str($item, 'description') ?: self::str($item, 'type'),
            'classification' => $category,
            'hostname'       => self::str($agent, 'name'),
            'agent_id'       => self::str($agent, 'id'),
            'username'       => self::str($person, 'name'),
            'severity'       => in_array($severity, self::SEVERITIES, true) ? $severity : '',
            'tactic'         => '',
            'technique'      => '',
            'command_line'   => '',
            'sha256'         => '',
            'md5'            => '',
            'file_name'      => '',
            'ip'             => '',
            'domain'         => '',
            'url'            => '',
            'console_url'    => self::CONSOLE_URL,
            'status'         => '',
        ]);
    }

    /**
     * Date ISO 8601 en UTC pour le paramètre « from » des alertes (« raised on or after this
     * time »). Les exemples de raisedAt n'ont pas de fuseau : ils sont lus en UTC.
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

    /** Valeur de santé documentée, sinon « unknown ». */
    private static function health(string $value): string
    {
        return in_array($value, self::HEALTH_VALUES, true) ? $value : 'unknown';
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
