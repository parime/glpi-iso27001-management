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

namespace GlpiPlugin\Grcmanager\Services\C5;

use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;

/**
 * Issue #1872 : BSI C5:2026 (Cloud Computing Compliance Criteria Catalogue), version 1.0.2 du BSI,
 * l'office fédéral allemand de la sécurité informatique. 168 critères en 17 domaines ; chacun a des
 * sous-critères de base (« 01B »), et certains des sous-critères complémentaires, qui durcissent la
 * base (« 01AS ») ou s'y ajoutent (« 01AC »), et des mesures attendues du client.
 *
 * Droits : © Bundesamt für Sicherheit in der Informationstechnik, licence CC BY-ND 4.0, qui
 * n'autorise pas de version modifiée. Seuls les numéros officiels sont repris ; les libellés sont
 * écrits par ce projet et ne sont ni des traductions ni des extraits. Numéros vérifiés sur le PDF et
 * les fichiers YAML du BSI (SOURCE_URL).
 *
 * Les fiches du registre portent le numéro du critère (« AM-01 », sous-critères de base), suivi d'un
 * repère de ce projet : « -ADD » pour ses sous-critères complémentaires, « -CUST » pour la part du
 * client. `annex_a`, `iso27017` et `iso27018` : correspondances indicatives, établies par ce projet.
 *
 * Données dans resources/bsi-c5-2026.json. Logique pure, sans GLPI.
 */
final class C5CatalogDefaults
{
    public const VERSION = '1.0.2';
    public const SOURCE_URL = 'https://www.bsi.bund.de/EN/Themen/Unternehmen-und-Organisationen/'
        . 'Informationen-und-Empfehlungen/Empfehlungen-nach-Angriffszielen/Cloud-Computing/'
        . 'Kriterienkatalog-C5/C5_2025/C5_2025_node.html';
    public const LICENSE_URL = 'https://creativecommons.org/licenses/by-nd/4.0/';
    public const LICENSE = 'CC BY-ND 4.0';

    /** Rôle de l'entité : prestataire (base), prestataire (base et complémentaires), client. */
    public const ROLE_PROVIDER = 'provider';
    public const ROLE_PROVIDER_PLUS = 'provider_plus';
    public const ROLE_CUSTOMER = 'customer';
    public const ROLES = [self::ROLE_PROVIDER, self::ROLE_PROVIDER_PLUS, self::ROLE_CUSTOMER];

    /** Part d'un critère suivie par une fiche. */
    public const PART_BASIC = 'basic';
    public const PART_ADDITIONAL = 'additional';
    public const PART_CUSTOMER = 'customer';

    /** @var array<string, string> repère ajouté au numéro du critère => part */
    private const SUFFIXES = ['-ADD' => self::PART_ADDITIONAL, '-CUST' => self::PART_CUSTOMER];

    /** @var array<string, list<string>> rôle => parts suivies */
    private const PARTS_OF_ROLE = [
        self::ROLE_PROVIDER      => [self::PART_BASIC],
        self::ROLE_PROVIDER_PLUS => [self::PART_BASIC, self::PART_ADDITIONAL],
        self::ROLE_CUSTOMER      => [self::PART_CUSTOMER],
    ];

    /** @var array<string, array{fr: string, en: string}> Sigle officiel du domaine => thème (nos mots) */
    public const DOMAINS = [
        'OIS' => ['fr' => 'Pilotage de la sécurité', 'en' => 'Steering security'],
        'SP'  => ['fr' => 'Règles écrites', 'en' => 'Written rules'],
        'HR'  => ['fr' => 'Collaborateurs', 'en' => 'Staff'],
        'AM'  => ['fr' => 'Biens du service', 'en' => 'Assets of the service'],
        'PS'  => ['fr' => 'Bâtiments et locaux', 'en' => 'Buildings and premises'],
        'OPS' => ['fr' => 'Exploitation du service', 'en' => 'Running the service'],
        'IAM' => ['fr' => 'Comptes et droits d\'accès', 'en' => 'Accounts and access rights'],
        'CRY' => ['fr' => 'Chiffrement et clés', 'en' => 'Encryption and keys'],
        'COS' => ['fr' => 'Réseaux et échanges', 'en' => 'Networks and exchanges'],
        'PI'  => ['fr' => 'Interfaces et restitution des données', 'en' => 'Interfaces and data return'],
        'DEV' => ['fr' => 'Développement, achats et changements', 'en' => 'Development, purchasing and changes'],
        'SSO' => ['fr' => 'Sous-traitants et fournisseurs', 'en' => 'Subcontractors and suppliers'],
        'SIM' => ['fr' => 'Incidents de sécurité', 'en' => 'Security incidents'],
        'BCM' => ['fr' => 'Continuité d\'activité', 'en' => 'Business continuity'],
        'COM' => ['fr' => 'Obligations et audits', 'en' => 'Obligations and audits'],
        'INQ' => ['fr' => 'Demandes de données des autorités', 'en' => 'Data requests from authorities'],
        'PSS' => ['fr' => 'Sécurité offerte au client', 'en' => 'Security offered to customers'],
    ];

    private const DATA_FILE = '/resources/bsi-c5-2026.json';

    /**
     * Critères lus dans DATA_FILE (null tant qu'ils ne sont pas lus).
     *
     * @var array<string, array{fr: string, en: string, annex_a: list<string>, iso27017: list<string>,
     *     iso27018: list<string>, basic: int, additional: list<string>,
     *     additional_text: array<string, string>, customer_text: array<string, string>}>|null
     */
    private static ?array $criteria = null;

    /** @var array<string, array{fr: string, en: string}>|null éléments du catalogue, par code de fiche */
    private static ?array $items = null;

    /**
     * Critères, par numéro officiel, dans l'ordre du catalogue.
     *
     * @return array<string, array{fr: string, en: string, annex_a: list<string>, iso27017: list<string>,
     *     iso27018: list<string>, basic: int, additional: list<string>,
     *     additional_text: array<string, string>, customer_text: array<string, string>}>
     */
    public static function criteria(): array
    {
        return self::$criteria ??= self::load();
    }

    /**
     * Éléments suivis (critère de base, puis sa part complémentaire et celle du client), par code de
     * fiche, avec le libellé de ce projet.
     *
     * @return array<string, array{fr: string, en: string}>
     */
    public static function items(): array
    {
        if (self::$items === null) {
            self::$items = [];
            foreach (self::criteria() as $number => $criterion) {
                self::$items[$number] = ['fr' => $criterion['fr'], 'en' => $criterion['en']];
                foreach (['-ADD' => 'additional_text', '-CUST' => 'customer_text'] as $suffix => $field) {
                    if ($criterion[$field] !== []) {
                        self::$items[$number . $suffix] = [
                            'fr' => $criterion[$field]['fr'] ?? '',
                            'en' => $criterion[$field]['en'] ?? '',
                        ];
                    }
                }
            }
        }

        return self::$items;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::items());
    }

    /**
     * Codes suivis par un rôle, dans l'ordre du catalogue ; aucun pour un rôle inconnu.
     *
     * @return list<string>
     */
    public static function codesFor(string $role): array
    {
        return array_values(array_filter(
            self::codes(),
            static fn (string $code): bool => self::inScope($code, $role)
        ));
    }

    public static function inScope(string $code, string $role): bool
    {
        return isset(self::items()[$code]) && in_array(self::partOf($code), self::PARTS_OF_ROLE[$role] ?? [], true);
    }

    public static function partOf(string $code): string
    {
        foreach (self::SUFFIXES as $suffix => $part) {
            if (str_ends_with($code, $suffix)) {
                return $part;
            }
        }

        return self::PART_BASIC;
    }

    /** Numéro officiel du critère d'une fiche (« AM-01 » pour « AM-01-ADD »). */
    public static function numberOf(string $code): string
    {
        return str_replace(array_keys(self::SUFFIXES), '', $code);
    }

    /** Sigle du domaine (« AM » pour « AM-01 »). */
    public static function domainOf(string $code): string
    {
        return explode('-', $code, 2)[0];
    }

    public static function domainTitle(string $domain, ?string $language = null): string
    {
        return isset(self::DOMAINS[$domain]) ? CatalogLanguage::pick(self::DOMAINS[$domain], '', $language) : '';
    }

    public static function title(string $code, ?string $language = null): string
    {
        $item = self::items()[$code] ?? null;

        return $item === null ? '' : CatalogLanguage::pick($item, '', $language);
    }

    /**
     * Numéros des sous-critères à lire dans le texte officiel (« AM-01.01B ») ; aucun pour la part du
     * client, qui n'est pas numérotée.
     *
     * @return list<string>
     */
    public static function subcriteria(string $code): array
    {
        $number = self::numberOf($code);
        $criterion = self::criteria()[$number] ?? null;
        if ($criterion === null) {
            return [];
        }
        $ids = match (self::partOf($code)) {
            self::PART_BASIC      => array_map(
                static fn (int $rank): string => sprintf('%02dB', $rank),
                $criterion['basic'] > 0 ? range(1, $criterion['basic']) : []
            ),
            self::PART_ADDITIONAL => $criterion['additional'],
            default               => [],
        };

        return array_map(static fn (string $id): string => $number . '.' . $id, $ids);
    }

    /** @return list<string> */
    public static function annexAFor(string $code): array
    {
        return self::criteria()[self::numberOf($code)]['annex_a'] ?? [];
    }

    /**
     * Mesures ISO/IEC 27017 et 27018 proches (clés de leurs catalogues dans ce plugin).
     *
     * @return array{iso27017: list<string>, iso27018: list<string>}
     */
    public static function cloudStandardsFor(string $code): array
    {
        $criterion = self::criteria()[self::numberOf($code)] ?? [];

        return ['iso27017' => $criterion['iso27017'] ?? [], 'iso27018' => $criterion['iso27018'] ?? []];
    }

    /**
     * Critères reliés à une mesure de l'Annexe A ISO 27001.
     *
     * @return list<string>
     */
    public static function criteriaForControl(string $annexACode): array
    {
        return array_keys(array_filter(
            self::criteria(),
            static fn (array $criterion): bool => in_array($annexACode, $criterion['annex_a'], true)
        ));
    }

    /**
     * Lit le fichier de données ; un fichier absent ou illisible donne un catalogue vide.
     *
     * @return array<string, array{fr: string, en: string, annex_a: list<string>, iso27017: list<string>,
     *     iso27018: list<string>, basic: int, additional: list<string>,
     *     additional_text: array<string, string>, customer_text: array<string, string>}>
     */
    private static function load(): array
    {
        $file = dirname(__DIR__, 3) . self::DATA_FILE;
        $raw = is_readable($file) ? file_get_contents($file) : false;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $criteria = [];
        foreach (is_array($decoded) ? $decoded : [] as $number => $row) {
            if (!is_array($row)) {
                continue;
            }
            $criteria[(string) $number] = [
                'fr'              => (string) ($row['fr'] ?? ''),
                'en'              => (string) ($row['en'] ?? ''),
                'annex_a'         => array_values(self::strings($row['annex_a'] ?? [])),
                'iso27017'        => array_values(self::strings($row['iso27017'] ?? [])),
                'iso27018'        => array_values(self::strings($row['iso27018'] ?? [])),
                'basic'           => (int) ($row['basic'] ?? 0),
                'additional'      => array_values(self::strings($row['additional'] ?? [])),
                'additional_text' => self::strings($row['additional_text'] ?? []),
                'customer_text'   => self::strings($row['customer_text'] ?? []),
            ];
        }

        return $criteria;
    }

    /** @return array<string> */
    private static function strings(mixed $values): array
    {
        return array_map('strval', array_filter((array) $values, 'is_scalar'));
    }
}
