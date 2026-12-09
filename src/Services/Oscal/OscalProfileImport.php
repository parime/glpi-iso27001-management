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

    /** Issue #1432 : profils imbriqués (profil qui importe un profil) sur 8 niveaux au plus. */
    public const MAX_PROFILE_DEPTH = 8;

    /** Fichiers envoyés ensemble au plus (le profil et ceux qu'il importe). */
    public const MAX_FILES = 10;

    public const ERROR_PROFILE_LOOP = 'oscal_profile_loop';
    public const ERROR_PROFILE_TOO_DEEP = 'oscal_profile_too_deep';
    public const ERROR_SEVERAL_ROOTS = 'oscal_profile_several_roots';

    /** Ce que désigne un import : un profil envoyé, un catalogue envoyé, ou le référentiel choisi. */
    public const SOURCE_PROFILE = 'profile';
    public const SOURCE_CATALOG = 'catalog';
    public const SOURCE_FRAMEWORK = 'framework';

    /**
     * Lecture d'un seul profil (JSON, XML ou YAML depuis l'issue #1432). Ses imports ne sont pas
     * résolus : voir resolve() pour un profil qui importe d'autres profils.
     *
     * @return array{title: string, version: string, imports: list<array{href: string, all: bool,
     *     include: list<array{ids: list<string>, patterns: list<string>, children: bool}>,
     *     exclude: list<array{ids: list<string>, patterns: list<string>, children: bool}>}>,
     *     parameters: array<string, array{label: string, value: string}>, alters: int,
     *     resources: array<string, list<string>>,
     *     errors: list<array{line: int, code: string, reason: string, detail: string}>}
     */
    public static function parse(string $content, string $filename = ''): array
    {
        return self::fromRead(OscalDocumentReader::read($content, $filename));
    }

    /**
     * @param array{format: string, error: string, model: string, document: ?\stdClass, schema: list<string>} $read
     * @return array{title: string, version: string, imports: list<array{href: string, all: bool,
     *     include: list<array{ids: list<string>, patterns: list<string>, children: bool}>,
     *     exclude: list<array{ids: list<string>, patterns: list<string>, children: bool}>}>,
     *     parameters: array<string, array{label: string, value: string}>, alters: int,
     *     resources: array<string, list<string>>,
     *     errors: list<array{line: int, code: string, reason: string, detail: string}>}
     */
    private static function fromRead(array $read): array
    {
        $result = [
            'title' => '', 'version' => '', 'imports' => [], 'parameters' => [], 'alters' => 0, 'resources' => [],
            'errors' => [],
        ];
        if ($read['error'] !== '') {
            $result['errors'][] = self::error($read['error']);

            return $result;
        }
        if ($read['model'] !== OscalBuilder::MODEL_PROFILE) {
            $result['errors'][] = self::error(self::ERROR_NOT_PROFILE);

            return $result;
        }
        // Validation complète avant toute lecture : rien n'est retenu d'un document invalide.
        if ($read['schema'] !== []) {
            foreach ($read['schema'] as $message) {
                $result['errors'][] = self::error(self::ERROR_SCHEMA, mb_substr($message, 0, 500));
            }

            return $result;
        }
        $document = $read['document'];
        if ($document === null) {
            $result['errors'][] = self::error(self::ERROR_NOT_PROFILE);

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
        // Issue #1432 : ressources de l'annexe, pour un import « #uuid » (référence interne).
        foreach ((array) ($profile->{'back-matter'}->resources ?? []) as $resource) {
            if (!$resource instanceof \stdClass || (string) ($resource->uuid ?? '') === '') {
                continue;
            }
            $hrefs = [];
            foreach ((array) ($resource->rlinks ?? []) as $rlink) {
                if ($rlink instanceof \stdClass && (string) ($rlink->href ?? '') !== '') {
                    $hrefs[] = mb_substr((string) $rlink->href, 0, 1000);
                }
            }
            $result['resources'][(string) $resource->uuid] = $hrefs;
        }

        return $result;
    }

    /**
     * Issue #1432 : lecture d'un profil et des profils qu'il importe, envoyés ensemble (JSON, XML ou
     * YAML, mélangés au besoin), résolus jusqu'au catalogue.
     *
     * D'après la spécification de résolution d'un profil (NIST,
     * https://pages.nist.gov/OSCAL/learn/concepts/processing/profile-resolution/) :
     * - un profil importé est résolu d'abord, puis l'import ne choisit que parmi ses mesures retenues ;
     * - un import « #uuid » renvoie à une ressource de l'annexe (back-matter) et à ses liens (rlinks) ;
     * - un import circulaire (un profil qui s'importe, directement ou non) arrête la résolution ;
     * - set-parameters : le profil qui importe remplace les réglages du profil importé.
     * Aucune adresse n'est ouverte : un import désigne un fichier envoyé par son nom (dernier segment
     * du chemin ou de l'URL, sans tenir compte de la casse), ou la même ressource publiée dans un autre
     * des trois formats (même nom, extension .json, .xml, .yaml ou .yml), comme le NIST le fait dans
     * usnistgov/oscal-content. Un import qui ne désigne aucun fichier envoyé (ni aucune ressource
     * de l'annexe) est le catalogue : il s'applique au référentiel choisi, déjà importé. Écart assumé
     * avec la spécification, qui demande d'arrêter : le plugin n'ouvre jamais le catalogue cité.
     *
     * Le profil appliqué est le seul que n'importe aucun autre fichier envoyé.
     *
     * @param list<array{name: string, content: string}> $files
     * @return array<string, mixed> résultat de parse() pour le profil appliqué, imports résolus
     *     (clé « profile » d'un import), réglages des paramètres réunis, et « sources » : ce que
     *     désigne chaque import (href, fichier, nature, niveau)
     */
    public static function resolve(array $files): array
    {
        $files = array_slice($files, 0, self::MAX_FILES);
        $docs = [];
        $errors = [];
        foreach ($files as $index => $file) {
            $read = OscalDocumentReader::read($file['content'], $file['name']);
            if ($read['error'] === '' && $read['model'] === OscalBuilder::MODEL_CATALOG) {
                $docs[$index] = ['name' => $file['name'], 'catalog' => true, 'profile' => null];
                continue;
            }
            $parsed = self::fromRead($read);
            foreach ($parsed['errors'] as $error) {
                $errors[] = ['code' => mb_substr($file['name'], 0, 255)] + $error;
            }
            $docs[$index] = ['name' => $file['name'], 'catalog' => false, 'profile' => $parsed];
        }
        $empty = self::fromRead(['format' => '', 'error' => '', 'model' => '', 'document' => null, 'schema' => []]);
        $empty['errors'] = [];
        $empty['sources'] = [];
        if ($errors !== [] || $docs === []) {
            $empty['errors'] = $errors !== [] ? $errors : [self::error(self::ERROR_NOT_PROFILE)];

            return $empty;
        }

        // Fichier désigné par chaque import de chaque profil.
        $byName = [];
        $byStem = [];
        foreach ($docs as $index => $doc) {
            $name = mb_strtolower(basename(str_replace('\\', '/', $doc['name'])));
            $byName[$name] ??= $index;
            $byStem[self::stem($name)] ??= $index;
        }
        $targets = [];
        $imported = [];
        foreach ($docs as $index => $doc) {
            if ($doc['profile'] === null) {
                continue;
            }
            foreach ($doc['profile']['imports'] as $position => $import) {
                $target = self::locate($import['href'], $doc['profile']['resources'], $byName, $byStem);
                $targets[$index][$position] = $target;
                if ($target !== null && $target !== $index) {
                    $imported[$target] = true;
                }
            }
        }
        $roots = array_values(array_filter(
            array_keys($docs),
            static fn (int $index): bool => $docs[$index]['profile'] !== null && !isset($imported[$index])
        ));
        if (count($roots) !== 1) {
            // Aucun profil de départ : tous s'importent en boucle ; plusieurs : lequel appliquer ?
            $empty['errors'][] = self::error(
                $roots === [] ? self::ERROR_PROFILE_LOOP : self::ERROR_SEVERAL_ROOTS,
                implode(', ', array_map(static fn (int $index): string => $docs[$index]['name'], $roots))
            );

            return $empty;
        }

        $sources = [];
        $resolved = self::build($roots[0], [$roots[0]], $docs, $targets, $sources, $empty['errors']);
        if ($resolved === null) {
            return $empty;
        }
        $resolved['sources'] = $sources;

        return $resolved;
    }

    /**
     * Profil $index avec ses imports résolus (clé « profile »), paramètres et modifications réunis ;
     * null après une erreur (boucle, profondeur).
     *
     * @param list<int> $chain profils en cours de résolution, du profil appliqué à celui-ci
     * @param array<int, array{name: string, catalog: bool, profile: ?array<string, mixed>}> $docs
     * @param array<int, array<int, int|null>> $targets
     * @param list<array{href: string, file: string, kind: string, level: int}> $sources
     * @param list<array<string, mixed>> $errors
     * @return array<string, mixed>|null
     */
    private static function build(
        int $index,
        array $chain,
        array $docs,
        array $targets,
        array &$sources,
        array &$errors
    ): ?array {
        if (count($chain) > self::MAX_PROFILE_DEPTH) {
            $errors[] = self::error(self::ERROR_PROFILE_TOO_DEEP, (string) self::MAX_PROFILE_DEPTH);

            return null;
        }
        $profile = (array) $docs[$index]['profile'];
        $parameters = [];
        $alters = 0;
        foreach ($profile['imports'] as $position => $import) {
            $target = $targets[$index][$position] ?? null;
            $kind = self::SOURCE_FRAMEWORK;
            if ($target !== null && $docs[$target]['profile'] !== null) {
                if (in_array($target, $chain, true)) {
                    $names = array_map(static fn (int $i): string => $docs[$i]['name'], [...$chain, $target]);
                    $errors[] = self::error(self::ERROR_PROFILE_LOOP, implode(' > ', $names));

                    return null;
                }
                $kind = self::SOURCE_PROFILE;
            } elseif ($target !== null) {
                $kind = self::SOURCE_CATALOG;
            }
            $sources[] = [
                'href'  => (string) $import['href'],
                'file'  => $target !== null ? $docs[$target]['name'] : '',
                'kind'  => $kind,
                'level' => count($chain) - 1,
            ];
            if ($kind === self::SOURCE_PROFILE) {
                $nested = self::build($target, [...$chain, $target], $docs, $targets, $sources, $errors);
                if ($nested === null) {
                    return null;
                }
                $profile['imports'][$position]['profile'] = $nested;
                // Réglages du profil importé d'abord : ceux du profil qui importe les remplacent.
                foreach ($nested['parameters'] as $paramId => $setting) {
                    $parameters[$paramId] = $setting;
                }
                $alters += $nested['alters'];
            }
        }
        foreach ($profile['parameters'] as $paramId => $setting) {
            $current = $parameters[$paramId] ?? ['label' => '', 'value' => ''];
            $parameters[$paramId] = [
                'label' => $setting['label'] !== '' ? $setting['label'] : $current['label'],
                'value' => $setting['value'] !== '' ? $setting['value'] : $current['value'],
            ];
        }
        $profile['parameters'] = $parameters;
        $profile['alters'] += $alters;

        return $profile;
    }

    /**
     * Fichier envoyé que désigne un import : son index, null si aucun (le catalogue déjà importé).
     *
     * @param array<string, list<string>> $resources
     * @param array<string, int> $byName
     * @param array<string, int> $byStem
     */
    private static function locate(string $href, array $resources, array $byName, array $byStem): ?int
    {
        $candidates = str_starts_with($href, '#') ? $resources[substr($href, 1)] ?? [] : [$href];
        $names = [];
        foreach ($candidates as $candidate) {
            $path = (string) (parse_url($candidate, PHP_URL_PATH) ?? '');
            $name = mb_strtolower(rawurldecode(basename(str_replace('\\', '/', $path))));
            if ($name !== '') {
                $names[] = $name;
            }
        }
        foreach ($names as $name) {
            if (isset($byName[$name])) {
                return $byName[$name];
            }
        }
        foreach ($names as $name) {
            if (isset($byStem[self::stem($name)])) {
                return $byStem[self::stem($name)];
            }
        }

        return null;
    }

    /** Nom sans l'extension d'un format OSCAL (.json, .xml, .yaml, .yml). */
    private static function stem(string $name): string
    {
        return (string) preg_replace('/\.(json|xml|ya?ml)$/i', '', $name);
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
     *     unknown_ids: list<string>, unavailable_ids: list<string>, unknown_params: list<string>,
     *     summary: array<string, int>}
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

        $all = array_fill_keys(array_keys($requirements), true);
        $cited = ['unknown' => [], 'unavailable' => []];
        $selected = self::selection($profile, $requirements, $keys, $byKey, $children, $all, $cited, 0);
        $unknown = $cited['unknown'];
        $unavailable = $cited['unavailable'];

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
            // Issue #1432 : dans le référentiel, mais pas retenues par le profil importé.
            'unavailable_ids' => array_values(array_diff(array_unique($unavailable), $unknown)),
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
     * Mesures retenues par un profil, import par import puis réunies (résolution d'un profil, NIST).
     * Issue #1432 : un import qui désigne un profil résolu (clé « profile », voir resolve()) ne
     * propose que les mesures retenues par ce profil ; sinon, tout le référentiel (le catalogue).
     *
     * @param array<string, mixed>  $profile
     * @param list<array<string, mixed>> $requirements
     * @param array<int, string>    $keys
     * @param array<string, int>    $byKey
     * @param array<int, list<int>> $children
     * @param array<int, true>      $catalog toutes les exigences du référentiel
     * @param array{unknown: list<string>, unavailable: list<string>} $found identifiants cités absents
     *     du référentiel, ou présents mais non retenus par le profil importé
     * @return array<int, true>
     */
    private static function selection(
        array $profile,
        array $requirements,
        array $keys,
        array $byKey,
        array $children,
        array $catalog,
        array &$found,
        int $depth
    ): array {
        $selected = [];
        foreach ((array) ($profile['imports'] ?? []) as $import) {
            $nested = $import['profile'] ?? null;
            $available = is_array($nested) && $depth < self::MAX_PROFILE_DEPTH
                ? self::selection($nested, $requirements, $keys, $byKey, $children, $catalog, $found, $depth + 1)
                : $catalog;
            $included = $import['all'] ? $available : [];
            foreach ($import['include'] as $selector) {
                $included += self::match($selector, $keys, $byKey, $children, $available, $found);
            }
            // Une mesure retenue fait retenir ses parentes (résolution d'un profil, NIST).
            foreach (array_keys($included) as $index) {
                $seen = [];
                for ($parent = $requirements[$index]['oscal_parent']; $parent !== '' && isset($byKey[$parent]);) {
                    $parentIndex = $byKey[$parent];
                    if (isset($seen[$parentIndex]) || !isset($available[$parentIndex])) {
                        break;
                    }
                    $seen[$parentIndex] = true;
                    $included[$parentIndex] = true;
                    $parent = $requirements[$parentIndex]['oscal_parent'];
                }
            }
            $excluded = [];
            foreach ($import['exclude'] as $selector) {
                $excluded += self::match($selector, $keys, $byKey, $children, $available, $found);
            }
            $selected += array_diff_key($included, $excluded);
        }

        return $selected;
    }

    /**
     * Exigences désignées par un sélecteur (index => true), avec leurs descendantes si demandé, parmi
     * les mesures disponibles ($available : le référentiel, ou ce qu'a retenu un profil importé).
     *
     * @param array{ids: list<string>, patterns: list<string>, children: bool} $selector
     * @param array<int, string>     $keys
     * @param array<string, int>     $byKey
     * @param array<int, list<int>>  $children
     * @param array<int, true>       $available
     * @param array{unknown: list<string>, unavailable: list<string>} $cited identifiants cités absents
     * @return array<int, true>
     */
    private static function match(
        array $selector,
        array $keys,
        array $byKey,
        array $children,
        array $available,
        array &$cited
    ): array {
        $found = [];
        foreach ($selector['ids'] as $id) {
            $index = $byKey[$id] ?? $byKey[mb_strtolower($id)] ?? null;
            if ($index === null) {
                $cited['unknown'][] = $id;
                continue;
            }
            if (!isset($available[$index])) {
                $cited['unavailable'][] = $id;
                continue;
            }
            $found[$index] = true;
        }
        foreach ($selector['patterns'] as $pattern) {
            $regex = '/^' . strtr(preg_quote($pattern, '/'), ['\*' => '.*', '\?' => '.']) . '$/u';
            foreach ($keys as $index => $key) {
                if (isset($available[$index]) && preg_match($regex, $key) === 1) {
                    $found[$index] = true;
                }
            }
        }
        if ($selector['children']) {
            $queue = array_keys($found);
            while ($queue !== []) {
                $index = array_pop($queue);
                foreach ($children[$index] ?? [] as $child) {
                    if (!isset($found[$child]) && isset($available[$child])) {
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
