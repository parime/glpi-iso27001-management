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

namespace GlpiPlugin\Grcmanager\Services\Grundschutz;

/**
 * Issue #1873 : propriétés que le BSI ajoute aux exigences de ses catalogues OSCAL (Grundschutz++ et autres
 * catalogues de la « Stand-der-Technik-Bibliothek »). PHP pur.
 *
 * Noms et valeurs lus dans les fichiers officiels, jamais devinés :
 * - champs : https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek/blob/main/documentation/datamodel/OSCAL-Felder-BSI.md
 *   (« sec_level » sur l'exigence ; « modal_verb » et « target_object_categories », séparées par des virgules,
 *   sur sa partie « statement ») ;
 * - valeurs : documentation/namespaces/security_level.csv et modal_verbs.csv du même dépôt.
 *
 * Seules les propriétés de l'espace de noms du BSI sont lues. Aucun texte du BSI n'est livré avec le plugin :
 * la personne importe le fichier officiel.
 */
final class GrundschutzProperties
{
    /** Début de l'espace de noms des propriétés du BSI ; comparé tel quel, jamais appelé. */
    public const PROP_NAMESPACE = 'https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek/';

    /** Source et licence (fichier LICENSE du dépôt), gardées sur le référentiel importé. */
    public const LIBRARY = 'Bundesamt für Sicherheit in der Informationstechnik (BSI), Stand-der-Technik-Bibliothek, '
        . 'CC BY-SA 4.0';
    public const LIBRARY_URL = 'https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek';
    public const LICENCE_URL = 'https://creativecommons.org/licenses/by-sa/4.0/';

    /** Champs de l'exigence, dans l'ordre des colonnes. */
    public const FIELDS = ['module', 'obligation', 'security_level', 'target_categories'];

    public const MUST = 'must';
    public const SHOULD = 'should';
    public const MAY = 'may';
    private const MODAL_VERBS = ['MUSS' => self::MUST, 'SOLLTE' => self::SHOULD, 'KANN' => self::MAY];

    public const NORMAL = 'normal';
    public const HIGH = 'high';
    private const SECURITY_LEVELS = ['normal-SdT' => self::NORMAL, 'erhöht' => self::HIGH];

    private const MAX_CATEGORIES = 60;

    /**
     * Champs d'une exigence, vide si elle ne porte aucune propriété du BSI.
     *
     * @param string $module groupe de premier niveau (« Praktik ») de l'exigence
     * @return array{}|array{module: string, obligation: string, security_level: string, target_categories: string}
     */
    public static function read(\stdClass $control, string $module): array
    {
        $values = self::values((array) ($control->props ?? []));
        foreach ((array) ($control->parts ?? []) as $part) {
            if ($part instanceof \stdClass && ($part->name ?? '') === 'statement') {
                $values += self::values((array) ($part->props ?? []));
            }
        }
        if ($values === []) {
            return [];
        }

        return [
            'module'            => mb_substr($module, 0, 255),
            'obligation'        => self::MODAL_VERBS[$values['modal_verb'] ?? ''] ?? '',
            'security_level'    => self::SECURITY_LEVELS[$values['sec_level'] ?? ''] ?? '',
            'target_categories' => self::encode(explode(',', $values['target_object_categories'] ?? '')),
        ];
    }

    /**
     * Les lignes lues viennent-elles d'un catalogue qui porte les propriétés du BSI ?
     *
     * @param list<array<string, mixed>> $rows
     */
    public static function areIn(array $rows): bool
    {
        foreach ($rows as $row) {
            if (($row['obligation'] ?? '') !== '' || ($row['security_level'] ?? '') !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Liste enregistrée en JSON ; vide sans élément.
     *
     * @param array<mixed> $names
     */
    public static function encode(array $names): string
    {
        $clean = [];
        foreach ($names as $name) {
            $name = is_scalar($name) ? mb_substr(trim((string) $name), 0, 255) : '';
            if ($name !== '') {
                $clean[$name] = $name;
            }
        }
        $clean = array_slice(array_values($clean), 0, self::MAX_CATEGORIES);

        return $clean === [] ? '' : (string) json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return list<string> */
    public static function decode(mixed $stored): array
    {
        $names = is_string($stored) && $stored !== '' ? json_decode($stored, true) : null;

        return is_array($names) ? array_values(array_filter($names, 'is_string')) : [];
    }

    /**
     * Valeurs des propriétés du BSI, par nom.
     *
     * @param array<mixed> $props
     * @return array<string, string>
     */
    private static function values(array $props): array
    {
        $values = [];
        foreach ($props as $prop) {
            if (
                $prop instanceof \stdClass
                && in_array($prop->name ?? '', ['sec_level', 'modal_verb', 'target_object_categories'], true)
                && str_starts_with((string) ($prop->ns ?? ''), self::PROP_NAMESPACE)
            ) {
                $values[(string) $prop->name] ??= trim((string) ($prop->value ?? ''));
            }
        }

        return $values;
    }
}
