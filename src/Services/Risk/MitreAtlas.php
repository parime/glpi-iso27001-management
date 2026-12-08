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

namespace GlpiPlugin\Grcmanager\Services\Risk;

/**
 * Issue #880 : catalogue MITRE ATLAS (menaces sur les systèmes d'IA) embarqué, sans accès réseau.
 *
 * Données : resources/mitre-atlas.json, extrait par tools/atlas_compact.py du fichier officiel
 * dist/v6/ATLAS-<version>.yaml du dépôt https://github.com/mitre-atlas/atlas-data (version, date et
 * empreinte SHA-256 du fichier source dans le JSON). Tactiques, techniques, sous-techniques et
 * mesures d'atténuation, avec leurs liens « mitigates », tels que publiés par MITRE : rien n'est
 * ajouté ni deviné ici.
 *
 * Licence des données : MITRE ATLAS(TM), Copyright 2021-2026 MITRE, Apache License 2.0 (fichier
 * LICENSE du dépôt officiel), reproduite avec les modifications apportées dans
 * resources/mitre-atlas-LICENSE.txt ; la mention est affichée sous chaque écran qui montre ces
 * données (notice()). Même principe de chargement que Services\Incident\MitreAttack (issue #369).
 *
 * @phpstan-type Tactic array{id: string, name: string, description: string}
 * @phpstan-type Technique array{
 *     id: string,
 *     name: string,
 *     parent: string,
 *     tactics: list<string>,
 *     platforms: list<string>,
 *     maturity: string,
 *     description: string
 * }
 * @phpstan-type Mitigation array{
 *     id: string,
 *     name: string,
 *     categories: list<string>,
 *     phases: list<string>,
 *     description: string,
 *     techniques: list<array{id: string, how: string}>
 * }
 * @phpstan-type AtlasData array{
 *     source: string,
 *     version: string,
 *     date: string,
 *     url: string,
 *     file: string,
 *     license: string,
 *     notice: string,
 *     tactics: list<Tactic>,
 *     techniques: list<Technique>,
 *     mitigations: list<Mitigation>
 * }
 */
final class MitreAtlas
{
    public const SITE = 'https://atlas.mitre.org/';

    private const EMPTY = [
        'source' => '', 'version' => '', 'date' => '', 'url' => '', 'file' => '', 'license' => '',
        'notice' => '', 'tactics' => [], 'techniques' => [], 'mitigations' => [],
    ];

    /** @var AtlasData|null */
    private static ?array $data = null;

    /** @var array<string, Technique>|null */
    private static ?array $techniques = null;

    /** @var array<string, Mitigation>|null */
    private static ?array $mitigations = null;

    /** @var array<string, list<array{id: string, name: string, how: string}>>|null */
    private static ?array $byTechnique = null;

    private static ?string $path = null;

    /**
     * Pour les tests : lit un autre fichier.
     */
    public static function useFile(?string $path): void
    {
        self::$path = $path;
        self::$data = null;
        self::$techniques = null;
        self::$mitigations = null;
        self::$byTechnique = null;
    }

    /**
     * @return AtlasData
     */
    private static function data(): array
    {
        if (self::$data === null) {
            $file = self::$path ?? dirname(__DIR__, 3) . '/resources/mitre-atlas.json';
            $decoded = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
            /** @var AtlasData $data */
            $data = is_array($decoded) ? $decoded + self::EMPTY : self::EMPTY;
            self::$data = $data;
        }

        return self::$data;
    }

    /** « MITRE ATLAS 2026.11 ». */
    public static function source(): string
    {
        return self::data()['source'];
    }

    public static function version(): string
    {
        return self::data()['version'];
    }

    /** Date de publication de la version (AAAA-MM-JJ). */
    public static function date(): string
    {
        return self::data()['date'];
    }

    /** Dépôt officiel d'où viennent les données. */
    public static function sourceUrl(): string
    {
        return self::data()['url'];
    }

    /** Mention de copyright et de licence (Apache 2.0) à afficher avec les données. */
    public static function notice(): string
    {
        return self::data()['notice'];
    }

    /**
     * @return array<string, Tactic> Identifiant (AML.TA0002) => tactique, dans l'ordre de la matrice.
     */
    public static function tactics(): array
    {
        $byId = [];
        foreach (self::data()['tactics'] as $tactic) {
            $byId[$tactic['id']] = $tactic;
        }

        return $byId;
    }

    /**
     * @return array<string, Technique>
     */
    public static function techniques(): array
    {
        if (self::$techniques === null) {
            $byId = [];
            foreach (self::data()['techniques'] as $technique) {
                $byId[$technique['id']] = $technique;
            }
            self::$techniques = $byId;
        }

        return self::$techniques;
    }

    /**
     * @return Technique|null
     */
    public static function technique(string $id): ?array
    {
        return self::techniques()[$id] ?? null;
    }

    /**
     * @return array<string, Mitigation>
     */
    public static function mitigations(): array
    {
        if (self::$mitigations === null) {
            $byId = [];
            foreach (self::data()['mitigations'] as $mitigation) {
                $byId[$mitigation['id']] = $mitigation;
            }
            self::$mitigations = $byId;
        }

        return self::$mitigations;
    }

    /**
     * Mesures d'atténuation que MITRE relie à une technique (relation « mitigates »), avec la
     * précision donnée par MITRE pour cette technique.
     *
     * @return list<array{id: string, name: string, how: string}>
     */
    public static function mitigationsFor(string $techniqueId): array
    {
        if (self::$byTechnique === null) {
            $index = [];
            foreach (self::mitigations() as $mitigation) {
                foreach ($mitigation['techniques'] as $link) {
                    $index[$link['id']][$mitigation['id']] ??= [
                        'id'   => $mitigation['id'],
                        'name' => $mitigation['name'],
                        'how'  => $link['how'],
                    ];
                }
            }
            self::$byTechnique = array_map('array_values', $index);
        }

        return self::$byTechnique[$techniqueId] ?? [];
    }

    /**
     * Sous-techniques d'une technique, dans l'ordre des identifiants.
     *
     * @return list<string>
     */
    public static function children(string $techniqueId): array
    {
        $children = [];
        foreach (self::techniques() as $id => $technique) {
            if ($technique['parent'] === $techniqueId) {
                $children[] = $id;
            }
        }

        return $children;
    }

    /**
     * Nom complet : « AI Supply Chain Compromise: Model » pour une sous-technique.
     */
    public static function fullName(string $id): string
    {
        $technique = self::technique($id);
        if ($technique === null) {
            return $id;
        }
        $parent = $technique['parent'] !== '' ? self::technique($technique['parent']) : null;

        return $parent === null ? $technique['name'] : $parent['name'] . ': ' . $technique['name'];
    }

    /**
     * Page de l'objet sur le site officiel (tactique, technique ou mesure).
     */
    public static function url(string $id): string
    {
        $kind = match (true) {
            str_starts_with($id, 'AML.TA') => 'tactics',
            str_starts_with($id, 'AML.M')  => 'mitigations',
            default                        => 'techniques',
        };

        return self::SITE . $kind . '/' . rawurlencode($id);
    }

    /**
     * Ramène une saisie libre à une technique connue : « AML.T0051.000 », « aml.t0051 », « T0051 »
     * ou un nom exact (« LLM Prompt Injection », « LLM Prompt Injection: Direct »).
     */
    public static function normalize(string $input): ?string
    {
        $input = trim($input);
        if (preg_match('/^(?:AML\.)?(T\d{4}(?:\.\d{3})?)\b/i', $input, $m)) {
            $id = 'AML.' . strtoupper($m[1]);

            return self::technique($id) !== null ? $id : null;
        }
        $needle = mb_strtolower($input);
        if ($needle === '') {
            return null;
        }
        foreach (self::techniques() as $id => $technique) {
            if (in_array($needle, [mb_strtolower($technique['name']), mb_strtolower(self::fullName($id))], true)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Options d'une liste déroulante groupée par tactique (une technique sur plusieurs tactiques
     * apparaît dans chacune ; la valeur porte la tactique, « AML.T0051|AML.TA0005 », pour rester
     * unique, et normalize() n'en garde que la technique).
     *
     * @return array<string, array<string, string>>
     */
    public static function dropdownOptions(): array
    {
        $groups = [];
        $tactics = self::tactics();
        foreach ($tactics as $tacticId => $tactic) {
            $groups[$tacticId . ' - ' . $tactic['name']] = [];
        }
        foreach (self::techniques() as $id => $technique) {
            foreach ($technique['tactics'] as $tacticId) {
                if (isset($tactics[$tacticId])) {
                    $groups[$tacticId . ' - ' . $tactics[$tacticId]['name']][$id . '|' . $tacticId]
                        = $id . ' - ' . self::fullName($id);
                }
            }
        }

        return $groups;
    }
}
