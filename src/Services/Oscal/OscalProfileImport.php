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

namespace GlpiPlugin\Grcmanager\Services\Oscal;

/**
 * Issue #1382 : lecture d'un profil OSCAL 1.2.3 (JSON) et plan de son application à un référentiel
 * personnalisé déjà importé (catalogue OSCAL, issue #1369, ou CSV), sans dépendance à GLPI.
 *
 * Sources officielles (NIST) :
 * - modèle profil : https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/profile/json-reference/
 * - résolution d'un profil : https://pages.nist.gov/OSCAL/learn/concepts/processing/profile-resolution/
 * - schéma : resources/oscal/v1.2.3/oscal_profile_schema.json ; exemples : usnistgov/oscal-content
 *   (profils de démonstration et lignes de base SP 800-53 LOW, MODERATE, HIGH).
 *
 * Sélection, d'après la spécification de résolution, import par import puis réunies :
 * - include-all : toutes les mesures ; include-controls : identifiants (with-ids) et motifs glob
 *   (matching/pattern, « * » et « ? ») ; with-child-controls absent vaut « no » ;
 * - une mesure retenue fait retenir ses parentes ; exclude-controls l'emporte toujours.
 * Les mesures sont reconnues par l'identifiant OSCAL gardé à l'import du catalogue, ou à défaut par
 * leur code mis au format d'un identifiant OSCAL (« GRP-01 » => « grp-01 »). Le href de l'import
 * n'est jamais ouvert (aucun appel réseau) : le profil s'applique au référentiel choisi.
 *
 * Paramètres (modify/set-parameters) : valeurs (values), sinon choix proposés (select), et libellé
 * redéfini (label), rattachés à la mesure qui déclare le paramètre dans le catalogue. Les
 * modifications de texte (alters) ne sont pas reprises : elles sont seulement comptées.
 *
 * Règles d'application (aucune justification n'est jamais écrite ni écrasée) :
 * - mesure exclue non évaluée : proposée « non applicable », justification à écrire ;
 * - mesure exclue déjà évaluée : son statut reste ;
 * - mesure retenue que le profil précédent avait exclue, encore « non applicable » sans
 *   justification : de nouveau « non évaluée » ; tout autre statut reste.
 */
final class OscalProfileImport
{
    public const SELECTED = 'selected';
    public const EXCLUDED = 'excluded';

    public const ERROR_NOT_PROFILE = 'oscal_not_profile';
    public const ERROR_SCHEMA = 'oscal_profile_schema';

    /** Statuts d'une exigence (CustomRequirement), repris ici pour rester sans GLPI. */
    public const STATUS_NONE = '';
    public const STATUS_NOT_APPLICABLE = 'not_applicable';

    /** Longueur maximale d'une valeur de paramètre gardée. */
    public const MAX_VALUE_LENGTH = 1000;

    /**
     * @return array{title: string, version: string, imports: list<array{href: string, all: bool,
     *     include: list<array{ids: list<string>, patterns: list<string>, children: bool}>,
     *     exclude: list<array{ids: list<string>, patterns: list<string>, children: bool}>}>,
     *     parameters: array<string, array{label: string, value: string}>, alters: int,
     *     errors: list<array{line: int, code: string, reason: string, detail: string}>}
     */
    public static function parse(string $content): array
    {
        $result = ['title' => '', 'version' => '', 'imports' => [], 'parameters' => [], 'alters' => 0, 'errors' => []];
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        try {
            $document = json_decode($content, false, OscalCatalogImport::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $result['errors'][] = self::error(
                $exception->getCode() === JSON_ERROR_DEPTH
                    ? OscalCatalogImport::ERROR_TOO_DEEP : OscalCatalogImport::ERROR_INVALID_JSON
            );

            return $result;
        }
        if (!$document instanceof \stdClass || !($document->profile ?? null) instanceof \stdClass) {
            $result['errors'][] = self::error(self::ERROR_NOT_PROFILE);

            return $result;
        }
        // Validation complète avant toute lecture : rien n'est retenu d'un document invalide.
        $schemaErrors = OscalSchemaValidator::errors(OscalBuilder::MODEL_PROFILE, $document);
        if ($schemaErrors !== []) {
            foreach ($schemaErrors as $message) {
                $result['errors'][] = self::error(self::ERROR_SCHEMA, mb_substr($message, 0, 500));
            }

            return $result;
        }
        $profile = $document->profile;
        $result['title'] = mb_substr(OscalBuilder::line((string) ($profile->metadata->title ?? ''), ''), 0, 255);
        $result['version'] = mb_substr(OscalBuilder::line((string) ($profile->metadata->version ?? ''), ''), 0, 255);
        foreach ((array) ($profile->imports ?? []) as $import) {
            if (!$import instanceof \stdClass) {
                continue;
            }
            $result['imports'][] = [
                'href'    => mb_substr((string) ($import->href ?? ''), 0, 255),
                'all'     => isset($import->{'include-all'}),
                'include' => self::selectors((array) ($import->{'include-controls'} ?? [])),
                'exclude' => self::selectors((array) ($import->{'exclude-controls'} ?? [])),
            ];
        }
        $modify = $profile->modify ?? null;
        if ($modify instanceof \stdClass) {
            // Plusieurs réglages du même paramètre : appliqués dans l'ordre du profil.
            foreach ((array) ($modify->{'set-parameters'} ?? []) as $setting) {
                if (!$setting instanceof \stdClass || trim((string) ($setting->{'param-id'} ?? '')) === '') {
                    continue;
                }
                $id = (string) $setting->{'param-id'};
                $current = $result['parameters'][$id] ?? ['label' => '', 'value' => ''];
                $label = OscalBuilder::line((string) ($setting->label ?? ''), '');
                $value = self::value($setting);
                $result['parameters'][$id] = [
                    'label' => $label !== '' ? mb_substr($label, 0, 255) : $current['label'],
                    'value' => $value !== '' ? $value : $current['value'],
                ];
            }
            $result['alters'] = count((array) ($modify->alters ?? []));
        }

        return $result;
    }

    /**
     * Plan d'application du profil aux exigences actives du référentiel.
     *
     * @param list<array{id: int, code: string, title: string, oscal_id: string, oscal_parent: string,
     *     oscal_params: string, status: string, comment: string, profile_selection: string,
     *     profile_values: string}> $requirements exigences actives (non retirées)
     * @param array{imports: list<array{href: string, all: bool,
     *     include: list<array{ids: list<string>, patterns: list<string>, children: bool}>,
     *     exclude: list<array{ids: list<string>, patterns: list<string>, children: bool}>}>,
     *     parameters: array<string, array{label: string, value: string}>} $profile résultat de parse()
     * @return array{steps: list<array{id: int, code: string, title: string, selection: string,
     *     status_before: string, status: string, justify: bool, values: array<string, array{label: string,
     *     value: string}>, values_json: string, changed: bool}>,
     *     unknown_ids: list<string>, unknown_params: list<string>, summary: array<string, int>}
     */
    public static function plan(array $requirements, array $profile): array
    {
        // Clé OSCAL de chaque exigence : identifiant gardé, sinon code au format d'un identifiant.
        $keys = [];
        $byKey = [];
        $children = [];
        $paramOwner = [];
        foreach ($requirements as $index => $requirement) {
            $key = $requirement['oscal_id'] !== ''
                ? $requirement['oscal_id'] : OscalBuilder::token($requirement['code']);
            $keys[$index] = $key;
            $byKey[$key] ??= $index;
            $byKey[mb_strtolower($key)] ??= $index;
            foreach (self::decode($requirement['oscal_params']) as $paramId => $label) {
                $paramOwner[(string) $paramId] ??= $index;
            }
        }
        foreach ($requirements as $index => $requirement) {
            $parent = $requirement['oscal_parent'];
            if ($parent !== '' && isset($byKey[$parent])) {
                $children[$byKey[$parent]][] = $index;
            }
        }

        $selected = [];
        $unknown = [];
        foreach ($profile['imports'] as $import) {
            $included = $import['all'] ? array_fill_keys(array_keys($requirements), true) : [];
            foreach ($import['include'] as $selector) {
                $included += self::match($selector, $keys, $byKey, $children, $unknown);
            }
            // Une mesure retenue fait retenir ses parentes (résolution d'un profil, NIST).
            foreach (array_keys($included) as $index) {
                $seen = [];
                for ($parent = $requirements[$index]['oscal_parent']; $parent !== '' && isset($byKey[$parent]);) {
                    $parentIndex = $byKey[$parent];
                    if (isset($seen[$parentIndex])) {
                        break;
                    }
                    $seen[$parentIndex] = true;
                    $included[$parentIndex] = true;
                    $parent = $requirements[$parentIndex]['oscal_parent'];
                }
            }
            $excluded = [];
            foreach ($import['exclude'] as $selector) {
                $excluded += self::match($selector, $keys, $byKey, $children, $unknown);
            }
            $selected += array_diff_key($included, $excluded);
        }

        // Paramètres fixés : rattachés à la mesure qui les déclare.
        $values = [];
        $unknownParams = [];
        foreach ($profile['parameters'] as $paramId => $setting) {
            if (!isset($paramOwner[$paramId])) {
                $unknownParams[] = (string) $paramId;
                continue;
            }
            $label = $setting['label'] !== '' ? $setting['label']
                : (string) (self::decode($requirements[$paramOwner[$paramId]]['oscal_params'])[$paramId] ?? '');
            $values[$paramOwner[$paramId]][(string) $paramId] = ['label' => $label, 'value' => $setting['value']];
        }

        $summary = array_fill_keys([
            'selected', 'excluded', 'not_applicable', 'back_to_none', 'kept', 'justify', 'parameters', 'changed',
        ], 0);
        $steps = [];
        foreach ($requirements as $index => $requirement) {
            $selection = isset($selected[$index]) ? self::SELECTED : self::EXCLUDED;
            $before = $requirement['status'];
            $status = $before;
            $noJustification = trim($requirement['comment']) === '';
            if ($selection === self::EXCLUDED && $before === self::STATUS_NONE) {
                $status = self::STATUS_NOT_APPLICABLE;
                $summary['not_applicable']++;
            } elseif (
                $selection === self::SELECTED && $before === self::STATUS_NOT_APPLICABLE && $noJustification
                && $requirement['profile_selection'] === self::EXCLUDED
            ) {
                $status = self::STATUS_NONE;
                $summary['back_to_none']++;
            } elseif ($selection === self::EXCLUDED) {
                $summary['kept']++;
            }
            $stepValues = $values[$index] ?? [];
            ksort($stepValues);
            $json = $stepValues === [] ? ''
                : (string) json_encode($stepValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $justify = $status === self::STATUS_NOT_APPLICABLE && $noJustification;
            $changed = $status !== $before || $selection !== $requirement['profile_selection']
                || $json !== $requirement['profile_values'];
            $summary[$selection]++;
            $summary['justify'] += $justify ? 1 : 0;
            $summary['parameters'] += count($stepValues);
            $summary['changed'] += $changed ? 1 : 0;
            $steps[] = [
                'id'            => $requirement['id'],
                'code'          => $requirement['code'],
                'title'         => $requirement['title'],
                'selection'     => $selection,
                'status_before' => $before,
                'status'        => $status,
                'justify'       => $justify,
                'values'        => $stepValues,
                'values_json'   => $json,
                'changed'       => $changed,
            ];
        }

        return [
            'steps'          => $steps,
            'unknown_ids'    => array_values(array_unique($unknown)),
            'unknown_params' => $unknownParams,
            'summary'        => $summary,
        ];
    }

    /**
     * Valeurs gardées d'une exigence (JSON de profile_values ou oscal_params).
     *
     * @return array<string, mixed>
     */
    public static function decode(string $json): array
    {
        if ($json === '') {
            return [];
        }
        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<mixed> $selectors
     * @return list<array{ids: list<string>, patterns: list<string>, children: bool}>
     */
    private static function selectors(array $selectors): array
    {
        $out = [];
        foreach ($selectors as $selector) {
            if (!$selector instanceof \stdClass) {
                continue;
            }
            $patterns = [];
            foreach ((array) ($selector->matching ?? []) as $matching) {
                // Un « matching » sans motif ne retient rien (spécification de résolution).
                if ($matching instanceof \stdClass && (string) ($matching->pattern ?? '') !== '') {
                    $patterns[] = (string) $matching->pattern;
                }
            }
            $out[] = [
                'ids'      => array_values(array_map('strval', (array) ($selector->{'with-ids'} ?? []))),
                'patterns' => $patterns,
                'children' => ($selector->{'with-child-controls'} ?? 'no') === 'yes',
            ];
        }

        return $out;
    }

    /**
     * Exigences désignées par un sélecteur (index => true), avec leurs descendantes si demandé.
     *
     * @param array{ids: list<string>, patterns: list<string>, children: bool} $selector
     * @param array<int, string>     $keys
     * @param array<string, int>     $byKey
     * @param array<int, list<int>>  $children
     * @param list<string>           $unknown identifiants cités absents du référentiel
     * @return array<int, true>
     */
    private static function match(array $selector, array $keys, array $byKey, array $children, array &$unknown): array
    {
        $found = [];
        foreach ($selector['ids'] as $id) {
            $index = $byKey[$id] ?? $byKey[mb_strtolower($id)] ?? null;
            if ($index === null) {
                $unknown[] = $id;
                continue;
            }
            $found[$index] = true;
        }
        foreach ($selector['patterns'] as $pattern) {
            $regex = '/^' . strtr(preg_quote($pattern, '/'), ['\*' => '.*', '\?' => '.']) . '$/u';
            foreach ($keys as $index => $key) {
                if (preg_match($regex, $key) === 1) {
                    $found[$index] = true;
                }
            }
        }
        if ($selector['children']) {
            $queue = array_keys($found);
            while ($queue !== []) {
                $index = array_pop($queue);
                foreach ($children[$index] ?? [] as $child) {
                    if (!isset($found[$child])) {
                        $found[$child] = true;
                        $queue[] = $child;
                    }
                }
            }
        }

        return $found;
    }

    /** Valeur fixée d'un paramètre : ses valeurs, sinon les choix proposés. */
    private static function value(\stdClass $setting): string
    {
        $values = array_filter(
            array_map(
                static fn ($value): string => OscalBuilder::line((string) $value, ''),
                (array) ($setting->values ?? [])
            ),
            static fn (string $value): bool => $value !== ''
        );
        if ($values === [] && ($setting->select ?? null) instanceof \stdClass) {
            $values = array_filter(
                array_map(
                    static fn ($choice): string => OscalBuilder::line(is_string($choice) ? $choice : '', ''),
                    (array) ($setting->select->choice ?? [])
                ),
                static fn (string $value): bool => $value !== ''
            );
            $separator = ($setting->select->{'how-many'} ?? '') === 'one-or-more' ? ' ; ' : ' | ';

            return mb_substr(implode($separator, $values), 0, self::MAX_VALUE_LENGTH);
        }

        return mb_substr(implode(', ', $values), 0, self::MAX_VALUE_LENGTH);
    }

    /**
     * @return array{line: int, code: string, reason: string, detail: string}
     */
    private static function error(string $reason, string $detail = ''): array
    {
        return ['line' => 0, 'code' => '', 'reason' => $reason, 'detail' => $detail];
    }
}
