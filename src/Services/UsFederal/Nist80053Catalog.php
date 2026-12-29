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

namespace GlpiPlugin\Grcmanager\Services\UsFederal;

use GlpiPlugin\Grcmanager\Services\Oscal\OscalProfileImport;

/**
 * Issue #1885 : NIST SP 800-53 rév. 5 (édition 5.2.0), PHP pur.
 *
 * Le catalogue (plus de mille mesures et compléments) n'est pas livré : l'administrateur importe le
 * fichier OSCAL officiel du NIST comme référentiel personnalisé (issues #1369 et #1873), et une nouvelle
 * édition se met à jour de la même façon, sans attendre une version du plugin. Ce fichier ne contient
 * que des numéros : ceux des lignes de base LOW, MODERATE et HIGH (NIST SP 800-53B), pour que la ligne
 * de base se choisisse dans une liste sans importer un second fichier.
 *
 * Sources lues :
 * - https://github.com/usnistgov/oscal-content/tree/v1.6.0/nist.gov/SP800-53/rev5/json : catalogue 5.2.0
 *   (1 196 entrées dont 182 retirées) et profils NIST_SP-800-53_rev5_{LOW,MODERATE,HIGH}-baseline_profile
 *   (149, 287 et 370 mesures ; chaque ligne de base contient la précédente) ;
 * - LICENSE.md du même dépôt : domaine public aux États-Unis, et CC0 1.0 ailleurs.
 *
 * Les correspondances (Annexe A d'ISO/IEC 27001:2022, catégories de NIST CSF 2.0) sont rédigées par le
 * projet, à titre indicatif, famille par famille : elles ne prouvent pas l'équivalence de deux mesures.
 */
final class Nist80053Catalog
{
    public const EDITION = 'NIST SP 800-53 Rev. 5';

    /** Dossier officiel des fichiers à télécharger. */
    public const FILES_URL = 'https://github.com/usnistgov/oscal-content/tree/main/nist.gov/SP800-53/rev5/json';
    public const CATALOG_FILE = 'NIST_SP-800-53_rev5_catalog.json';
    public const PUBLICATION_URL = 'https://csrc.nist.gov/pubs/sp/800/53/r5/upd1/final';

    public const LOW = 'low';
    public const MODERATE = 'moderate';
    public const HIGH = 'high';
    /** Mesures retenues par le profil OSCAL appliqué au référentiel importé (issue #1382). */
    public const PROFILE = 'profile';

    /** Mesures reconnues au moins pour accepter un référentiel importé (la ligne LOW en a 149). */
    private const MIN_CONTROLS = 100;

    /** Familles, dans l'ordre du catalogue, avec leurs correspondances indicatives. */
    public const FAMILIES = [
        'ac' => ['annex_a' => ['A.5.3', 'A.5.15', 'A.5.18', 'A.8.2', 'A.8.3'], 'csf' => ['PR.AA', 'PR.IR']],
        'at' => ['annex_a' => ['A.6.3'], 'csf' => ['PR.AT']],
        'au' => ['annex_a' => ['A.8.15', 'A.8.17'], 'csf' => ['PR.PS', 'DE.CM', 'DE.AE']],
        'ca' => ['annex_a' => ['A.5.35', 'A.5.36'], 'csf' => ['ID.IM', 'DE.CM']],
        'cm' => ['annex_a' => ['A.5.9', 'A.8.9', 'A.8.19', 'A.8.32'], 'csf' => ['ID.AM', 'PR.PS']],
        'cp' => ['annex_a' => ['A.5.29', 'A.5.30', 'A.8.13', 'A.8.14'], 'csf' => ['RC.RP', 'PR.DS', 'PR.IR']],
        'ia' => ['annex_a' => ['A.5.16', 'A.5.17', 'A.8.5'], 'csf' => ['PR.AA']],
        'ir' => ['annex_a' => ['A.5.24', 'A.5.25', 'A.5.26', 'A.5.27', 'A.6.8'], 'csf' => ['RS.MA', 'RS.AN', 'RS.CO']],
        'ma' => ['annex_a' => ['A.7.13'], 'csf' => ['PR.PS']],
        'mp' => ['annex_a' => ['A.5.13', 'A.7.10', 'A.7.14'], 'csf' => ['PR.DS']],
        'pe' => ['annex_a' => ['A.7.1', 'A.7.2', 'A.7.4', 'A.7.5', 'A.7.11'], 'csf' => ['PR.AA', 'PR.IR']],
        'pl' => ['annex_a' => ['A.5.1', 'A.5.10'], 'csf' => ['GV.PO', 'GV.RR']],
        'pm' => ['annex_a' => ['A.5.1', 'A.5.2', 'A.5.4'], 'csf' => ['GV.RM', 'GV.RR', 'GV.OV']],
        'ps' => ['annex_a' => ['A.6.1', 'A.6.2', 'A.6.5', 'A.6.6'], 'csf' => ['GV.RR', 'PR.AA']],
        'pt' => ['annex_a' => ['A.5.34'], 'csf' => ['GV.OC']],
        'ra' => ['annex_a' => ['A.5.7', 'A.8.8'], 'csf' => ['ID.RA']],
        'sa' => ['annex_a' => ['A.5.8', 'A.8.25', 'A.8.26', 'A.8.27', 'A.8.29', 'A.8.30'], 'csf' => ['PR.PS', 'GV.SC']],
        'sc' => ['annex_a' => ['A.8.12', 'A.8.20', 'A.8.21', 'A.8.22', 'A.8.24'], 'csf' => ['PR.IR', 'PR.DS']],
        'si' => ['annex_a' => ['A.8.7', 'A.8.8', 'A.8.16'], 'csf' => ['DE.CM', 'PR.PS', 'ID.RA']],
        'sr' => ['annex_a' => ['A.5.19', 'A.5.20', 'A.5.21', 'A.5.22'], 'csf' => ['GV.SC']],
    ];

    /** Numéros de la ligne de base LOW, par famille (« 2.1 » : complément 1 de la mesure 2). */
    private const LOW_CONTROLS = [
        'ac' => '1 2 3 7 8 14 17 18 19 20 22',
        'at' => '1 2 2.2 3 4',
        'au' => '1 2 3 4 5 6 8 9 11 12',
        'ca' => '1 2 3 5 6 7 7.4 9',
        'cm' => '1 2 4 5 6 7 8 10 11',
        'cp' => '1 2 3 4 9 10',
        'ia' => '1 2 2.1 2.2 2.8 2.12 4 5 5.1 6 7 8 8.1 8.2 8.4 11',
        'ir' => '1 2 4 5 6 7 8',
        'ma' => '1 2 4 5',
        'mp' => '1 2 6 7',
        'pe' => '1 2 3 6 8 12 13 14 15 16',
        'pl' => '1 2 4 4.1 10 11',
        'ps' => '1 2 3 4 5 6 7 8 9',
        'ra' => '1 2 3 3.1 5 5.2 5.11 7',
        'sa' => '1 2 3 4 4.10 5 8 9 22',
        'sc' => '1 5 7 12 13 15 20 21 22 39',
        'si' => '1 2 3 4 5 12',
        'sr' => '1 2 2.1 3 5 8 10 11 11.1 11.2 12',
    ];

    /** Numéros ajoutés par la ligne de base MODERATE. */
    private const MODERATE_ADDED = [
        'ac' => '2.1 2.2 2.3 2.4 2.5 2.13 4 5 6 6.1 6.2 6.5 6.7 6.9 6.10 11 11.1 12 17.1 17.2 17.3 17.4 18.1 18.3 '
            . '19.5 20.1 20.2 21',
        'at' => '2.3',
        'au' => '3.1 6.1 6.3 7 7.1 9.4',
        'ca' => '2.1 7.1',
        'cm' => '2.2 2.3 2.7 3 3.2 3.4 4.2 7.1 7.2 7.5 8.1 8.3 9 12 12.1',
        'cp' => '2.1 2.3 2.8 4.1 6 6.1 6.3 7 7.1 7.2 7.3 8 8.1 8.2 9.1 9.8 10.2',
        'ia' => '3 4.4 5.2 5.6 12 12.2 12.3 12.5',
        'ir' => '3 3.2 4.1 6.1 6.3 7.1',
        'ma' => '3 3.1 3.2 3.3 6',
        'mp' => '3 4 5',
        'pe' => '4 5 6.1 9 10 11 13.1 17',
        'pl' => '8',
        'ra' => '5.5 9',
        'sa' => '4.1 4.2 4.9 9.2 10 11 15 15.3',
        'sc' => '2 4 7.3 7.4 7.5 7.7 7.8 8 8.1 10 17 18 23 28 28.1',
        'si' => '2.2 4.2 4.4 4.5 7 7.1 7.7 8 8.2 10 11 16',
        'sr' => '6',
    ];

    /** Numéros ajoutés par la ligne de base HIGH. */
    private const HIGH_ADDED = [
        'ac' => '2.11 2.12 4.4 6.3 10 18.4 18.5',
        'au' => '5.1 5.2 6.5 6.6 9.2 9.3 10 12.1 12.3',
        'ca' => '2.2 3.6 8 8.1',
        'cm' => '3.1 3.6 4.1 5.1 6.1 6.2 8.2 8.4',
        'cp' => '2.2 2.5 3.1 4.2 6.2 7.4 8.3 8.4 9.2 9.3 9.5 10.4',
        'ia' => '2.5 12.4',
        'ir' => '2.1 2.2 4.4 4.11 5.1',
        'ma' => '2.2 4.3 5.1',
        'mp' => '6.1 6.2 6.3',
        'pe' => '3.1 6.4 8.1 11.1 13.2 15.1 18',
        'ps' => '4.2',
        'ra' => '5.4',
        'sa' => '4.5 16 17 21',
        'sc' => '3 7.18 7.21 12.1 24',
        'si' => '4.10 4.12 4.14 4.20 4.22 5.1 6 7.2 7.5 7.15',
        'sr' => '9 9.1',
    ];

    /** Choix enregistré ; une valeur inconnue vaut MODERATE. */
    public static function normalizeBaseline(mixed $value): string
    {
        return in_array($value, [self::LOW, self::MODERATE, self::HIGH, self::PROFILE], true)
            ? (string) $value : self::MODERATE;
    }

    /**
     * Identifiants OSCAL de la ligne de base (« ac-2.1 ») ; vide pour PROFILE, lue dans l'import.
     *
     * @return list<string>
     */
    public static function baseline(string $baseline): array
    {
        $tables = match ($baseline) {
            self::LOW      => [self::LOW_CONTROLS],
            self::MODERATE => [self::LOW_CONTROLS, self::MODERATE_ADDED],
            self::HIGH     => [self::LOW_CONTROLS, self::MODERATE_ADDED, self::HIGH_ADDED],
            default        => [],
        };
        $ids = [];
        foreach ($tables as $table) {
            foreach ($table as $family => $numbers) {
                foreach (explode(' ', $numbers) as $number) {
                    $ids[] = $family . '-' . $number;
                }
            }
        }

        return $ids;
    }

    /** Numéro officiel d'un identifiant OSCAL : « ac-2.1 » donne « AC-2(1) ». */
    public static function number(string $id): string
    {
        return (string) preg_replace('/\.(\d+)$/', '($1)', strtoupper($id));
    }

    /**
     * Identifiant OSCAL d'une exigence importée : celui du catalogue, sinon déduit de son code (import
     * CSV : « AC-2(1) », « AC-02(01) »). Vide si ce n'est pas une mesure du SP 800-53.
     *
     * @param array<string, mixed> $row
     */
    public static function idOf(array $row): string
    {
        foreach (['oscal_id', 'code'] as $field) {
            $value = strtolower(trim((string) ($row[$field] ?? '')));
            if (
                preg_match('/^([a-z]{2})-0*(\d{1,2})(?:\.0*(\d{1,2})|\(0*(\d{1,2})\))?$/', $value, $match) === 1
                && isset(self::FAMILIES[$match[1]])
            ) {
                $enhancement = ($match[3] ?? '') . ($match[4] ?? '');

                return $match[1] . '-' . $match[2] . ($enhancement === '' ? '' : '.' . $enhancement);
            }
        }

        return '';
    }

    /**
     * Le référentiel importé est-il le SP 800-53 rév. 5 (catalogue entier, ou ligne de base résolue) ?
     * La famille SR n'existe que depuis la révision 5.
     *
     * @param list<array<string, mixed>> $rows exigences (CustomFramework::getRequirements())
     */
    public static function isCatalog(array $rows): bool
    {
        $ids = array_filter(array_map(self::idOf(...), $rows));

        return count($ids) >= self::MIN_CONTROLS && in_array('sr-1', $ids, true);
    }

    /**
     * Mesures retenues par la ligne de base, dans l'ordre du fichier importé, et celles que le fichier
     * n'a pas. Une exigence retirée du référentiel est ignorée.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{items: array<string, array{family: string, title: string, text: string,
     *     annex_a: list<string>, csf: list<string>}>, missing: list<string>} items par numéro officiel
     */
    public static function select(array $rows, string $baseline): array
    {
        $wanted = array_fill_keys(self::baseline($baseline), true);
        $items = [];
        foreach ($rows as $row) {
            $id = self::idOf($row);
            $selected = $baseline === self::PROFILE
                ? ($row['profile_selection'] ?? '') === OscalProfileImport::SELECTED : isset($wanted[$id]);
            if ($id === '' || !$selected || (int) ($row['is_removed'] ?? 0) === 1) {
                continue;
            }
            unset($wanted[$id]);
            $family = substr($id, 0, 2);
            $items[self::number($id)] = [
                'family' => $family,
                'title'  => (string) ($row['title'] ?? ''),
                'text'   => (string) ($row['description'] ?? ''),
            ] + self::FAMILIES[$family];
        }

        return ['items' => $items, 'missing' => array_map(self::number(...), array_keys($wanted))];
    }
}
