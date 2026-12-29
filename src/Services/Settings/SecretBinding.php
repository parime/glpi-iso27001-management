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

namespace GlpiPlugin\Grcmanager\Services\Settings;

use GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig;
use GlpiPlugin\Grcmanager\Services\Access\GoogleMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\OktaMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\PrivilegedVaultConfig;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig;
use GlpiPlugin\Grcmanager\Services\Breach\BreachMonitorConfig;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityConfig;
use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackConfig;
use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconConfig;
use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralConfig;
use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneConfig;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\UptimeKumaConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig;
use GlpiPlugin\Grcmanager\Services\TenableSc\TenableScConfig;
use GlpiPlugin\Grcmanager\Services\Training\MantraConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConfig;

/**
 * Un secret enregistré n'est envoyé qu'à la destination pour laquelle il a été saisi. Contrôle
 * commun à tous les connecteurs, fait avant chaque enregistrement :
 *
 * - même origine (protocole, hôte et port, quelle que soit leur écriture) : le secret est gardé ;
 * - autre origine, ou vérification du certificat coupée : le secret doit être saisi de nouveau, sinon
 *   rien n'est enregistré ;
 * - adresse vidée : le secret est effacé avec elle.
 *
 * Un secret déjà en base sans adresse n'est lié à aucune destination : il doit aussi être saisi de
 * nouveau. Fonctions pures : aucune base, aucun réseau.
 *
 * Un connecteur dont les réglages sont dans la configuration du plugin implémente
 * HasSecretDestinations, est cité dans CONNECTORS et passe par guard() ; un connecteur qui a sa
 * propre table appelle decide().
 *
 * @phpstan-import-type Destination from HasSecretDestinations
 */
final class SecretBinding
{
    /** Code de refus d'un enregistrement : secret à saisir de nouveau. */
    public const ERROR_SECRET_REQUIRED = 'secret_required';

    public const KEPT = 'kept';
    public const ERASED = 'erased';
    public const REFUSED = 'refused';

    /** @var list<class-string<HasSecretDestinations>> */
    public const CONNECTORS = [
        BreachMonitorConfig::class,
        CodeSecurityConfig::class,
        CrowdStrikeFalconConfig::class,
        DependencyTrackConfig::class,
        EntraGraphConfig::class,
        EsetProtectConfig::class,
        GoogleMfaConfig::class,
        LogApiConfig::class,
        MantraConfig::class,
        OktaMfaConfig::class,
        PrivilegedVaultConfig::class,
        SentinelOneConfig::class,
        SophosCentralConfig::class,
        TenableScConfig::class,
        TrendVisionOneConfig::class,
        UptimeKumaConfig::class,
        VeeamConfig::class,
        VirtualizationConfig::class,
        ZabbixConfig::class,
    ];

    /**
     * Origine d'une adresse : « protocole://hôte:port » en minuscules, port par défaut compris.
     * '' si l'adresse n'est pas http(s), contient des identifiants ou un hôte douteux.
     */
    public static function origin(string $url): string
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (
            !in_array($scheme, ['http', 'https'], true)
            || preg_match('/^(?:[a-z0-9._\-]+|\[[0-9a-f:.]+\])$/D', $host) !== 1
        ) {
            return '';
        }

        return $scheme . '://' . $host . ':' . (int) ($parts['port'] ?? ($scheme === 'http' ? 80 : 443));
    }

    /** Deux adresses illisibles ne sont jamais considérées comme la même origine. */
    public static function sameOrigin(string $a, string $b): bool
    {
        $origin = self::origin($a);

        return $origin !== '' && $origin === self::origin($b);
    }

    /**
     * Sort du secret enregistré quand la destination passe de $from à $to.
     *
     * @param bool $stored un secret est enregistré
     * @param bool $replaced un nouveau secret est saisi, ou l'effacement est demandé
     * @param bool $weakened autre changement qui exige le secret (certificat plus vérifié, compte...)
     * @return self::KEPT|self::ERASED|self::REFUSED
     */
    public static function decide(
        string $from,
        string $to,
        bool $stored,
        bool $replaced,
        bool $weakened = false
    ): string {
        if (!$stored || $replaced) {
            return self::KEPT;
        }
        if (trim($to) === '') {
            return self::ERASED;
        }

        return $weakened || !self::sameOrigin($from, $to) ? self::REFUSED : self::KEPT;
    }

    /**
     * Contrôle des réglages sur le point d'être écrits. Les secrets d'une adresse vidée sont ajoutés à
     * $values pour être effacés ; les secrets sont écrits avant les adresses.
     *
     * @param array<string, mixed> $current réglages enregistrés (au moins ceux du connecteur)
     * @param array<string, mixed> $values réglages à écrire
     * @return list<string>|null clés des secrets effacés, null si un secret doit être saisi de nouveau
     *     (rien ne doit alors être écrit)
     */
    public static function guard(array $current, #[\SensitiveParameter] array &$values): ?array
    {
        $secrets = [];
        $erased = [];
        foreach (self::destinations() as $secretKey => $destination) {
            if (array_key_exists($secretKey, $values)) {
                $secrets[$secretKey] = $values[$secretKey];
                continue;
            }
            $tlsKey = $destination['tls'] ?? '';
            $keys = $tlsKey === '' ? $destination['keys'] : [...$destination['keys'], $tlsKey];
            if (array_intersect($keys, array_keys($values)) === []) {
                continue;
            }
            $before = self::texts($current, $keys);
            $after = self::texts($values + $current, $keys);
            $decision = self::decide(
                $destination['address']($before),
                $destination['address']($after),
                (string) ($current[$secretKey] ?? '') !== '',
                false,
                $tlsKey !== '' && $before[$tlsKey] !== '0' && $after[$tlsKey] === '0'
            );
            if ($decision === self::REFUSED) {
                return null;
            }
            if ($decision === self::ERASED) {
                $secrets[$secretKey] = '';
                $erased[] = $secretKey;
            }
        }
        $values = $secrets + $values;

        return $erased;
    }

    /**
     * Destination de chaque secret des réglages du plugin.
     *
     * @return array<string, Destination>
     */
    public static function destinations(): array
    {
        $destinations = [];
        foreach (self::CONNECTORS as $connector) {
            $destinations += $connector::secretDestinations();
        }

        return $destinations;
    }

    /**
     * Secret envoyé à un service en ligne dont l'adresse est fixe.
     *
     * @return Destination
     */
    public static function fixed(string $address): array
    {
        return ['keys' => [], 'address' => static fn (array $values): string => $address];
    }

    /**
     * Secret envoyé à l'adresse d'un seul réglage. Une adresse illisible est comparée telle quelle :
     * elle n'est pas confondue avec une adresse vidée.
     *
     * @param \Closure(string): ?string $normalize adresse appelée d'après la valeur enregistrée
     * @return Destination
     */
    public static function setting(string $key, \Closure $normalize): array
    {
        return [
            'keys'    => [$key],
            'address' => static function (array $values) use ($key, $normalize): string {
                $value = (string) ($values[$key] ?? '');

                return $normalize($value) ?? $value;
            },
        ];
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string> $keys
     * @return array<string, string>
     */
    private static function texts(array $values, array $keys): array
    {
        $texts = [];
        foreach ($keys as $key) {
            $value = $values[$key] ?? '';
            $texts[$key] = is_scalar($value) ? (string) $value : '';
        }

        return $texts;
    }
}
