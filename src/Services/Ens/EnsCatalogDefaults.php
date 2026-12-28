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

namespace GlpiPlugin\Grcmanager\Services\Ens;

use GlpiPlugin\Grcmanager\Services\Acn\AcnCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Dl125\Dl125CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfCatalogDefaults;

/**
 * Issue #1874 : Esquema Nacional de Seguridad (Espagne), Real Decreto 311/2022 du 3 mai 2022. Les 73
 * mesures de l'Annexe II, avec pour chacune :
 * - `section` : son paragraphe dans l'Annexe II ;
 * - `dimensions` : initiales des dimensions de sécurité dont le niveau décide de la mesure (C, I, T,
 *   A, D), vide quand c'est la catégorie du système ;
 * - `levels` : par niveau BAJO / MEDIO / ALTO (ou catégorie BÁSICA / MEDIA / ALTA), null si la mesure
 *   n'est pas exigée, '' si elle l'est sans renfort, sinon les renforts exigés (« R2|R3|R4+R5 » : un
 *   au choix parmi R2, R3 et R4, plus R5) ;
 * - `reinforcements` : nombre de renforts décrits (certains ne sont exigés à aucun niveau).
 *
 * Table relevée sur le texte consolidé du BOE (SOURCE_URL, dernière mise à jour publiée le 6 novembre
 * 2024) : tableau général du paragraphe 2 de l'Annexe II, recoupé avec le tableau et la rubrique
 * « Aplicación de la medida » de chaque mesure. Seul ce texte espagnol fait foi. Les numéros sont
 * officiels ; les libellés sont écrits par ce projet, ce ne sont ni des extraits ni des traductions.
 *
 * `annex_a` et `nis2` : correspondances indicatives établies par ce projet (elles ne reprennent pas
 * celles des guides CCN-STIC).
 *
 * Données dans resources/ens-rd311-2022.json. Logique pure, sans GLPI.
 */
final class EnsCatalogDefaults
{
    public const LAW = 'Real Decreto 311/2022';
    public const SOURCE_URL = 'https://www.boe.es/buscar/act.php?id=BOE-A-2022-7191';
    /** Citation demandée par le BOE pour une table tirée de ses textes (condition de réutilisation 4). */
    public const ATTRIBUTION = 'Basado en datos de la Agencia Estatal Boletín Oficial del Estado.';
    /** Date de la version consolidée lue. */
    public const LAST_UPDATE = '06/11/2024';
    /** Annexe II dans le texte consolidé. */
    public const ANNEX_URL = self::SOURCE_URL . '#ai-2';

    /** @var array<string, array{fr: string, en: string, es: string}> groupe officiel => thème (nos mots) */
    public const GROUPS = [
        'org' => [
            'fr' => 'Organisation et règles', 'en' => 'Organisation and rules', 'es' => 'Organización y reglas',
        ],
        'op'  => [
            'fr' => 'Fonctionnement du système', 'en' => 'Running the system', 'es' => 'Funcionamiento del sistema',
        ],
        'mp'  => [
            'fr' => 'Protection des biens', 'en' => 'Protection of the assets', 'es' => 'Defensa de los activos',
        ],
    ];

    /** @var array<string, array{fr: string, en: string, es: string}> famille officielle => thème (nos mots) */
    public const FAMILIES = [
        'org'     => ['fr' => 'Règles et responsabilités', 'en' => 'Rules and responsibilities',
            'es' => 'Reglas y responsabilidades'],
        'op.pl'   => ['fr' => 'Préparer le système', 'en' => 'Preparing the system',
            'es' => 'Preparar el sistema'],
        'op.acc'  => ['fr' => 'Comptes et droits', 'en' => 'Accounts and rights',
            'es' => 'Cuentas y permisos'],
        'op.exp'  => ['fr' => 'Exploitation au quotidien', 'en' => 'Day-to-day operation',
            'es' => 'Operación diaria'],
        'op.ext'  => ['fr' => 'Prestataires et liaisons', 'en' => 'Providers and links',
            'es' => 'Proveedores y enlaces'],
        'op.nub'  => ['fr' => 'Cloud', 'en' => 'Cloud', 'es' => 'Cloud'],
        'op.cont' => ['fr' => 'Continuité', 'en' => 'Continuity', 'es' => 'Continuidad'],
        'op.mon'  => ['fr' => 'Surveillance', 'en' => 'Watch', 'es' => 'Vigilancia permanente'],
        'mp.if'   => ['fr' => 'Bâtiments et locaux', 'en' => 'Buildings and premises',
            'es' => 'Edificios y locales'],
        'mp.per'  => ['fr' => 'Personnel', 'en' => 'Staff', 'es' => 'Personal'],
        'mp.eq'   => ['fr' => 'Postes et appareils', 'en' => 'Workstations and devices',
            'es' => 'Puestos y dispositivos'],
        'mp.com'  => ['fr' => 'Réseaux et échanges', 'en' => 'Networks and exchanges',
            'es' => 'Redes e intercambios'],
        'mp.si'   => ['fr' => 'Supports de données', 'en' => 'Data media', 'es' => 'Soportes de datos'],
        'mp.sw'   => ['fr' => 'Logiciels', 'en' => 'Software', 'es' => 'Programas'],
        'mp.info' => ['fr' => 'Données et documents', 'en' => 'Data and documents',
            'es' => 'Datos y documentos'],
        'mp.s'    => ['fr' => 'Services en ligne', 'en' => 'Online services', 'es' => 'Servicios en línea'],
    ];

    private const DATA_FILE = '/resources/ens-rd311-2022.json';

    /**
     * @var array<string, array{section: string, dimensions: string, levels: array<string, string|null>,
     *     reinforcements: int, fr: string, en: string, es: string, annex_a: list<string>,
     *     nis2: list<string>}>|null null tant que DATA_FILE n'est pas lu
     */
    private static ?array $measures = null;

    /**
     * Mesures, par code officiel, dans l'ordre de l'Annexe II.
     *
     * @return array<string, array{section: string, dimensions: string, levels: array<string, string|null>,
     *     reinforcements: int, fr: string, en: string, es: string, annex_a: list<string>,
     *     nis2: list<string>}>
     */
    public static function measures(): array
    {
        return self::$measures ??= self::load();
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::measures());
    }

    /** Groupe officiel de la mesure (« op » pour « op.acc.1 »). */
    public static function groupOf(string $code): string
    {
        return explode('.', $code, 2)[0];
    }

    /** Famille officielle de la mesure (« op.acc » pour « op.acc.1 »). */
    public static function familyOf(string $code): string
    {
        return substr($code, 0, (int) strrpos($code, '.'));
    }

    public static function groupTitle(string $group, ?string $language = null): string
    {
        return isset(self::GROUPS[$group]) ? CatalogLanguage::pick(self::GROUPS[$group], '', $language) : '';
    }

    public static function familyTitle(string $family, ?string $language = null): string
    {
        return isset(self::FAMILIES[$family]) ? CatalogLanguage::pick(self::FAMILIES[$family], '', $language) : '';
    }

    public static function title(string $code, ?string $language = null): string
    {
        $measure = self::measures()[$code] ?? null;

        return $measure === null ? '' : CatalogLanguage::pick($measure, '', $language);
    }

    /** Paragraphe de l'Annexe II (« 4.2.1 »). */
    public static function section(string $code): string
    {
        return self::measures()[$code]['section'] ?? '';
    }

    /**
     * Dimensions dont le niveau décide de la mesure ; vide quand c'est la catégorie du système.
     *
     * @return list<string>
     */
    public static function dimensionsOf(string $code): array
    {
        $dimensions = self::measures()[$code]['dimensions'] ?? '';

        return $dimensions === '' ? [] : str_split($dimensions);
    }

    /**
     * Renforts décrits par le texte pour la mesure, exigés ou non.
     *
     * @return list<string>
     */
    public static function reinforcementsOf(string $code): array
    {
        $count = self::measures()[$code]['reinforcements'] ?? 0;

        return $count === 0 ? [] : array_map(static fn (int $rank): string => 'R' . $rank, range(1, $count));
    }

    /** @return list<string> */
    public static function annexAFor(string $code): array
    {
        return self::measures()[$code]['annex_a'] ?? [];
    }

    /**
     * Mesures reliées à une mesure de l'Annexe A d'ISO 27001.
     *
     * @return list<string>
     */
    public static function measuresForControl(string $annexACode): array
    {
        return array_keys(array_filter(
            self::measures(),
            static fn (array $measure): bool => in_array($annexACode, $measure['annex_a'], true)
        ));
    }

    /**
     * Exigences de la directive NIS2 liées, avec leur texte dans la langue retenue.
     *
     * @return array<string, string>
     */
    public static function nis2For(string $code, ?string $language = null): array
    {
        $references = [];
        $keys = array_flip(self::measures()[$code]['nis2'] ?? []);
        foreach (array_intersect_key(Nis2CatalogDefaults::REQUIREMENTS, $keys) as $key => $requirement) {
            $references[(string) $key] = CatalogLanguage::pick($requirement, '', $language);
        }

        return $references;
    }

    /**
     * Exigences proches des déclinaisons nationales de NIS2, déduites : Portugal et Italie, celles qui
     * citent une même mesure de l'Annexe A ; France, les objectifs ReCyF qui citent une même exigence
     * NIS2 (leur catalogue ne cite pas l'Annexe A).
     *
     * @return array<string, list<string>> clé du référentiel => références
     */
    public static function nationalFor(string $code): array
    {
        $annexA = self::annexAFor($code);
        $shares = static fn (array $controls): bool => array_intersect($annexA, $controls) !== [];
        $related = [FrameworkSelection::DL125_PT => [], FrameworkSelection::ACN_IT => []];
        foreach (Dl125CatalogDefaults::codes() as $other) {
            if ($shares(Dl125CatalogDefaults::annexAFor($other))) {
                $related[FrameworkSelection::DL125_PT][] = $other;
            }
        }
        foreach (array_map('strval', array_keys(AcnCatalogDefaults::MEASURES)) as $other) {
            if ($shares(AcnCatalogDefaults::annexAFor($other))) {
                $related[FrameworkSelection::ACN_IT][] = $other;
            }
        }
        $nis2 = self::measures()[$code]['nis2'] ?? [];
        $related[FrameworkSelection::RECYF] = [];
        foreach (RecyfCatalogDefaults::OBJECTIVES as $number => $objective) {
            if (array_intersect($nis2, $objective['nis2']) !== []) {
                $related[FrameworkSelection::RECYF][] = (string) $number;
            }
        }

        return $related;
    }

    /**
     * Lit le fichier de données ; un fichier absent ou illisible donne un catalogue vide.
     *
     * @return array<string, array{section: string, dimensions: string, levels: array<string, string|null>,
     *     reinforcements: int, fr: string, en: string, es: string, annex_a: list<string>,
     *     nis2: list<string>}>
     */
    private static function load(): array
    {
        $file = dirname(__DIR__, 3) . self::DATA_FILE;
        $raw = is_readable($file) ? file_get_contents($file) : false;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $measures = [];
        foreach (is_array($decoded) ? $decoded : [] as $code => $row) {
            if (!is_array($row)) {
                continue;
            }
            $levels = [];
            foreach (EnsRules::LEVELS as $level) {
                $value = $row['levels'][$level] ?? null;
                $levels[$level] = is_string($value) ? $value : null;
            }
            $measures[(string) $code] = [
                'section'        => (string) ($row['section'] ?? ''),
                'dimensions'     => (string) ($row['dimensions'] ?? ''),
                'levels'         => $levels,
                'reinforcements' => (int) ($row['reinforcements'] ?? 0),
                'fr'             => (string) ($row['fr'] ?? ''),
                'en'             => (string) ($row['en'] ?? ''),
                'es'             => (string) ($row['es'] ?? ''),
                'annex_a'        => self::strings($row['annex_a'] ?? []),
                'nis2'           => self::strings($row['nis2'] ?? []),
            ];
        }

        return $measures;
    }

    /** @return list<string> */
    private static function strings(mixed $values): array
    {
        return array_values(array_map('strval', array_filter((array) $values, 'is_scalar')));
    }
}
