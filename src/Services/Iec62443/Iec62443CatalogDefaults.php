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

namespace GlpiPlugin\Grcmanager\Services\Iec62443;

use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;

/**
 * Issue #1871 : IEC 62443, sécurité des systèmes industriels, en deux volets :
 * - programme de l'exploitant, IEC 62443-2-1:2024 (identique à ANSI/ISA-62443-2-1-2024) : 87 exigences
 *   en huit éléments de programme (SPE 1 à SPE 8) ;
 * - exigences système, IEC 62443-3-3:2013 : 51 exigences (SR) et 49 renforcements (RE), en sept
 *   exigences fondamentales (FR 1 à FR 7), chacun demandé à partir d'un niveau de sécurité (SL 1 à 4).
 *
 * Droits : norme payante, © IEC et ISA. Seuls les numéros officiels sont repris ; les libellés sont
 * écrits par ce projet et ne sont ni des traductions ni des extraits. Numéros vérifiés sur les
 * sommaires publics de l'ISA (SOURCE_PROGRAM, SOURCE_SYSTEM). Les renforcements et leur niveau (`sl`)
 * viennent de deux tableaux publics concordants (Fortinet, « ICS Cybersecurity Compliance to IEC
 * 62443 », et Automation Engineering Body of Knowledge, annexe B), sauf SR 3.4 : l'un dit SL 1, l'autre
 * SL 2. Son niveau est donc inconnu ici (`sl` vaut null) et il est suivi dès SL 1, par précaution.
 *
 * `annex_a` : correspondances indicatives, établies par ce projet. Données dans
 * resources/iec-62443.json. Logique pure, sans GLPI.
 */
final class Iec62443CatalogDefaults
{
    public const SOURCE_PROGRAM = 'https://www.isa.org/standard/isa-62443-2-1';
    public const SOURCE_SYSTEM = 'https://webstore.iec.ch/publication/7033';

    /** Volets : programme de l'exploitant (2-1) et exigences système (3-3). */
    public const PART_PROGRAM = 'program';
    public const PART_SYSTEM = 'system';

    /** Niveau de sécurité le plus élevé. */
    public const MAX_LEVEL = 4;

    /** @var array<string, string> préfixe officiel d'une exigence de la 2-1 => élément de programme */
    private const ELEMENTS = [
        'ORG' => 'SPE 1', 'CM' => 'SPE 2', 'NET' => 'SPE 3', 'COMP' => 'SPE 4',
        'DATA' => 'SPE 5', 'USER' => 'SPE 6', 'EVENT' => 'SPE 7', 'AVAIL' => 'SPE 8',
    ];

    /** @var array<string, array{fr: string, en: string}> numéro officiel => thème (nos mots) */
    public const GROUPS = [
        'SPE 1' => ['fr' => 'Organisation et règles', 'en' => 'Organisation and rules'],
        'SPE 2' => ['fr' => 'Inventaire et modifications', 'en' => 'Inventory and changes'],
        'SPE 3' => ['fr' => 'Réseaux et liaisons', 'en' => 'Networks and links'],
        'SPE 4' => ['fr' => 'Équipements et correctifs', 'en' => 'Devices and patches'],
        'SPE 5' => ['fr' => 'Données', 'en' => 'Data'],
        'SPE 6' => ['fr' => 'Comptes et droits', 'en' => 'Accounts and rights'],
        'SPE 7' => ['fr' => 'Surveillance et incidents', 'en' => 'Monitoring and incidents'],
        'SPE 8' => ['fr' => 'Continuité et sauvegardes', 'en' => 'Continuity and backups'],
        'FR 1'  => ['fr' => 'Savoir qui se connecte', 'en' => 'Knowing who connects'],
        'FR 2'  => ['fr' => 'Limiter ce que chacun peut faire', 'en' => 'Limiting what each one can do'],
        'FR 3'  => ['fr' => 'Empêcher les modifications non voulues', 'en' => 'Preventing unwanted changes'],
        'FR 4'  => ['fr' => 'Garder les informations secrètes', 'en' => 'Keeping information secret'],
        'FR 5'  => ['fr' => 'Cloisonner les réseaux', 'en' => 'Partitioning the networks'],
        'FR 6'  => ['fr' => 'Réagir à temps', 'en' => 'Reacting in time'],
        'FR 7'  => ['fr' => 'Rester disponible', 'en' => 'Staying available'],
    ];

    private const DATA_FILE = '/resources/iec-62443.json';

    /** @var array<string, array{fr: string, en: string, annex_a: list<string>, sl: int|null}>|null */
    private static ?array $requirements = null;

    /**
     * Exigences des deux volets, par numéro officiel (« NET 1.1 », « SR 1.1 RE 2 »), dans l'ordre de la
     * norme ; catalogue vide si le fichier de données est absent ou illisible.
     *
     * @return array<string, array{fr: string, en: string, annex_a: list<string>, sl: int|null}>
     */
    public static function requirements(): array
    {
        if (self::$requirements === null) {
            self::$requirements = [];
            $file = dirname(__DIR__, 3) . self::DATA_FILE;
            $entries = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
            foreach (is_array($entries) ? $entries : [] as $code => $entry) {
                self::$requirements[(string) $code] = [
                    'fr'      => (string) ($entry['fr'] ?? ''),
                    'en'      => (string) ($entry['en'] ?? ''),
                    'annex_a' => array_values(array_map('strval', (array) ($entry['annex_a'] ?? []))),
                    'sl'      => isset($entry['sl']) ? (int) $entry['sl'] : null,
                ];
            }
        }

        return self::$requirements;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::requirements());
    }

    public static function partOf(string $code): string
    {
        return str_starts_with($code, 'SR ') ? self::PART_SYSTEM : self::PART_PROGRAM;
    }

    /** Élément de programme ou exigence fondamentale : « SPE 3 » pour NET 1.1, « FR 1 » pour SR 1.1. */
    public static function groupOf(string $code): string
    {
        [$prefix, $number] = explode(' ', $code, 2) + ['', ''];

        return $prefix === 'SR' ? 'FR ' . (int) $number : (self::ELEMENTS[$prefix] ?? '');
    }

    public static function groupTitle(string $group): string
    {
        return isset(self::GROUPS[$group]) ? CatalogLanguage::pick(self::GROUPS[$group]) : '';
    }

    public static function title(string $code): string
    {
        return isset(self::requirements()[$code]) ? CatalogLanguage::pick(self::requirements()[$code]) : '';
    }

    /** Niveau de sécurité à partir duquel l'exigence système est suivie ; 0 pour le programme (2-1). */
    public static function levelOf(string $code): int
    {
        return self::partOf($code) === self::PART_PROGRAM ? 0 : (self::requirements()[$code]['sl'] ?? 1);
    }

    /** Exigence système dont le niveau diffère d'une source publique à l'autre, à lire dans la norme. */
    public static function isLevelToConfirm(string $code): bool
    {
        return self::partOf($code) === self::PART_SYSTEM && !isset(self::requirements()[$code]['sl']);
    }

    /** @return list<string> */
    public static function annexAFor(string $code): array
    {
        return self::requirements()[$code]['annex_a'] ?? [];
    }
}
