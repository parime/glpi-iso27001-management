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

namespace GlpiPlugin\Grcmanager\Services\Control;

use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkMappingCsv;
use GlpiPlugin\Grcmanager\Services\Mapping\MappingRelationship;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Issue #1811 : lecture d'un fichier de bibliothèque CISO Assistant (YAML, format v2), fourni par
 * l'utilisateur, pour en faire un référentiel personnalisé ou une table de correspondance. Logique
 * pure, sans GLPI (testée unitairement). Le plugin ne télécharge ni n'embarque aucune bibliothèque.
 *
 * Sources publiques du format (intuitem, CISO Assistant Community), d'où viennent les noms de champs :
 *   https://github.com/intuitem/ciso-assistant-community/blob/main/tools/README.md
 *   (rubriques « library_meta », « Frameworks », « Requirement mapping sets ») ;
 *   https://github.com/intuitem/ciso-assistant-community/blob/main/backend/library/utils.py
 *   (LibraryImporter : clés « framework » / « frameworks » et « requirement_mapping_set » /
 *   « requirement_mapping_sets » de « objects », RequirementNodeImporter, RequirementMappingImporter) ;
 *   https://github.com/intuitem/ciso-assistant-community/blob/main/backend/core/models.py
 *   (RequirementMapping.Relationship : subset, intersect, equal, superset, not_related) ;
 *   bibliothèques publiées : https://github.com/intuitem/ciso-assistant-community/tree/main/backend/library/libraries
 *
 * Structure lue : en-tête de la bibliothèque (urn, name, description, version, copyright, provider,
 * packager, translations), puis objects > framework(s) > requirement_nodes[] : urn, parent_urn,
 * assessable, depth, ref_id, name, description, annotation, translations. Chaque nœud évaluable
 * devient une exigence (code = ref_id, sinon la fin de son urn ; thème = nœud non évaluable le plus
 * proche) ; son urn est gardée comme identifiant de la source (colonne oscal_id) pour relire ensuite
 * une table de correspondance. Ce qui n'a pas d'équivalent dans le plugin (matrices de risque,
 * menaces, mesures de référence, groupes de mise en œuvre, questions, échelles de score) est compté
 * dans le rapport, jamais importé.
 *
 * Sécurité : lecture par symfony/yaml sans objets PHP, sans balises personnalisées ni constantes
 * (une balise « !php/object » ou inconnue est refusée), taille du fichier, profondeur et nombre de
 * nœuds bornés, aucune adresse du fichier n'est ouverte. Les textes ne sont jamais interprétés :
 * ils sont échappés à l'affichage (Twig).
 */
final class CisoAssistantLibrary
{
    /** Taille maximale du fichier : la plus grosse bibliothèque publiée fait un peu plus de 4 Mo. */
    public const MAX_SIZE = 5 * 1024 * 1024;

    /** Profondeur maximale du document YAML. */
    public const MAX_DEPTH = 32;

    /** Nombre maximal de valeurs (nœuds YAML) lues dans le document. */
    public const MAX_NODES = 400000;

    /** Nombre maximal de nœuds d'un référentiel (évaluables ou non). */
    public const MAX_REQUIREMENT_NODES = 10000;

    /** Remontée maximale vers les parents d'un nœud (thème). */
    public const MAX_NESTING = 16;

    /** Longueur maximale de la description d'une exigence. */
    public const MAX_DESCRIPTION_LENGTH = 20000;

    /** Longueur maximale du copyright gardé. */
    public const MAX_COPYRIGHT_LENGTH = 2000;

    // Raisons de rejet propres à CISO Assistant (traduites par l'écran d'import).
    public const ERROR_TOO_LARGE = 'ciso_too_large';
    public const ERROR_INVALID_YAML = 'ciso_invalid_yaml';
    public const ERROR_TOO_DEEP = 'ciso_too_deep';
    public const ERROR_NOT_LIBRARY = 'ciso_not_library';
    public const ERROR_NO_FRAMEWORK = 'ciso_no_framework';
    public const ERROR_IS_MAPPING = 'ciso_is_mapping';
    public const ERROR_NO_MAPPING = 'ciso_no_mapping';
    public const ERROR_INVALID_NODE = 'ciso_invalid_node';
    public const ERROR_TOO_MANY_NODES = 'ciso_too_many_nodes';
    public const ERROR_MAPPING_OTHER_FRAMEWORK = 'ciso_mapping_other_framework';
    public const ERROR_NOT_RELATED = 'ciso_not_related';
    public const ERROR_UNKNOWN_RELATIONSHIP = 'ciso_unknown_relationship';

    // Éléments sans équivalent, comptés dans le rapport.
    public const SKIPPED_RISK_MATRICES = 'risk_matrices';
    public const SKIPPED_THREATS = 'threats';
    public const SKIPPED_REFERENCE_CONTROLS = 'reference_controls';
    public const SKIPPED_IMPLEMENTATION_GROUPS = 'implementation_groups';
    public const SKIPPED_QUESTIONS = 'questions';
    public const SKIPPED_SCORES = 'scores';
    public const SKIPPED_FRAMEWORKS = 'frameworks';
    public const SKIPPED_OTHER = 'other';

    /** Relations de CISO Assistant (de la source vers la cible) => relations du plugin. */
    private const RELATIONSHIPS = [
        'equal'     => MappingRelationship::EQUIVALENT,
        'subset'    => MappingRelationship::SOURCE_IN_TARGET,
        'superset'  => MappingRelationship::TARGET_IN_SOURCE,
        'intersect' => MappingRelationship::PARTIAL,
    ];

    /** Dernier segment de l'urn du référentiel ISO/IEC 27001:2022 dans les bibliothèques publiées. */
    private const ISO27001_2022 = 'iso27001-2022';

    /** Clés de « objects » qui portent un référentiel ou une table (le reste est compté comme ignoré). */
    private const FRAMEWORK_KEYS = ['frameworks', 'framework'];
    private const MAPPING_KEYS = ['requirement_mapping_sets', 'requirement_mapping_set'];

    /**
     * Le contenu ressemble-t-il à une bibliothèque CISO Assistant ? Clés « urn » (valeur « urn:… »)
     * et « objects » au premier niveau ; reconnu au contenu, sans lire le YAML.
     */
    public static function looksLikeLibrary(string $content): bool
    {
        $head = substr($content, 0, 65536);

        return preg_match('/^urn:[ \t]*[\'"]?urn:/mi', $head) === 1
            && preg_match('/^objects:[ \t]*(?:#[^\n]*)?\r?$/m', $content) === 1;
    }

    /**
     * Lecture sûre du document : taille, YAML sans objets ni balises, profondeur et nombre de nœuds.
     *
     * @return array{error: string, data: array<mixed>}
     */
    public static function read(string $content): array
    {
        if (strlen($content) > self::MAX_SIZE) {
            return ['error' => self::ERROR_TOO_LARGE, 'data' => []];
        }
        try {
            // Aucun drapeau PARSE_OBJECT, PARSE_CUSTOM_TAGS ni PARSE_CONSTANT : une balise PHP ou
            // inconnue lève une exception au lieu d'être interprétée. Les dates restent du texte ou
            // un horodatage, jamais un objet.
            $data = Yaml::parse($content, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException) {
            return ['error' => self::ERROR_INVALID_YAML, 'data' => []];
        }
        $nodes = 0;
        if (!self::bounded($data, 0, $nodes)) {
            return ['error' => self::ERROR_TOO_DEEP, 'data' => []];
        }
        if (
            !is_array($data) || !is_string($data['urn'] ?? null)
            || !str_starts_with(strtolower($data['urn']), 'urn:') || !is_array($data['objects'] ?? null)
        ) {
            return ['error' => self::ERROR_NOT_LIBRARY, 'data' => []];
        }

        return ['error' => '', 'data' => $data];
    }

    /**
     * Référentiel d'une bibliothèque, en lignes au format de l'import CSV.
     *
     * @param list<string> $annexACodes codes connus de l'Annexe A (« A.5.1 »)
     * @param string $language langue de l'utilisateur (« fr ») : textes traduits par la bibliothèque
     * @param array<string, list<string>> $annexALinks urn d'un nœud => mesures de l'Annexe A (table de
     *     correspondance fournie avec le fichier, annexALinks())
     * @return array{title: string, version: string, urn: string, framework_urn: string,
     *     library: array{name: string, description: string, copyright: string, provider: string,
     *     packager: string, publication_date: string, locale: string},
     *     rows: list<array{line: int, code: string, theme: string, title: string, description: string,
     *     annex_a: list<string>, oscal_id: string, oscal_parent: string, oscal_params: string}>,
     *     errors: list<array{line: int, code: string, reason: string, detail: string}>,
     *     sections: int, skipped: array<string, int>}
     */
    public static function parseFramework(
        string $content,
        array $annexACodes,
        string $language = '',
        array $annexALinks = []
    ): array {
        $result = [
            'title' => '', 'version' => '', 'urn' => '', 'framework_urn' => '',
            'library' => self::meta([], $language), 'rows' => [], 'errors' => [], 'sections' => 0, 'skipped' => [],
        ];
        $read = self::read($content);
        if ($read['error'] !== '') {
            $result['errors'][] = self::error(0, '', $read['error']);

            return $result;
        }
        $data = $read['data'];
        $result['library'] = self::meta($data, $language);
        $result['urn'] = self::text($data['urn'], 255);
        // Version affichée : date de publication de la bibliothèque (« version » n'est que son
        // numéro de révision chez CISO Assistant, sans lien avec l'édition du référentiel).
        $result['version'] = self::date($data['publication_date'] ?? '');
        if ($result['version'] === '') {
            $result['version'] = self::scalar($data['version'] ?? '', 255);
        }
        $objects = $data['objects'];
        $frameworks = self::listOf($objects, self::FRAMEWORK_KEYS);
        if ($frameworks === []) {
            $isMapping = self::listOf($objects, self::MAPPING_KEYS) !== [];
            $result['errors'][] = self::error(0, '', $isMapping ? self::ERROR_IS_MAPPING : self::ERROR_NO_FRAMEWORK);

            return $result;
        }
        $result['skipped'] = self::skippedObjects($objects);
        if (count($frameworks) > 1) {
            // Un seul référentiel par import : le premier, les suivants sont signalés.
            $result['skipped'][self::SKIPPED_FRAMEWORKS] = count($frameworks) - 1;
        }
        $framework = $frameworks[0];
        $result['framework_urn'] = strtolower(self::text($framework['urn'] ?? '', 255));
        $result['title'] = self::text(
            self::translated($framework, 'name', $language) ?: $result['library']['name'],
            255
        );
        $definitions = [
            'implementation_groups_definition' => self::SKIPPED_IMPLEMENTATION_GROUPS,
            'scores_definition'                => self::SKIPPED_SCORES,
        ];
        foreach ($definitions as $key => $kind) {
            if (is_array($framework[$key] ?? null) && $framework[$key] !== []) {
                $result['skipped'][$kind] = ($result['skipped'][$kind] ?? 0) + count($framework[$key]);
            }
        }
        $nodes = is_array($framework['requirement_nodes'] ?? null) ? array_values($framework['requirement_nodes']) : [];
        if (count($nodes) > self::MAX_REQUIREMENT_NODES) {
            $result['errors'][] = self::error(
                0,
                '',
                self::ERROR_TOO_MANY_NODES,
                (string) self::MAX_REQUIREMENT_NODES
            );

            return $result;
        }
        self::requirements($nodes, $annexACodes, $language, $annexALinks, $result);

        return $result;
    }

    /**
     * Liens vers l'Annexe A d'ISO/IEC 27001:2022 lus dans une table de correspondance CISO Assistant
     * entre le référentiel importé ($frameworkUrn) et ISO/IEC 27001:2022, dans un sens ou dans
     * l'autre. Les clauses (4 à 10) et les liens « not_related » ne donnent rien.
     *
     * @param list<string> $annexACodes
     * @return array{error: string, links: array<string, list<string>>, pairs: int, title: string,
     *     copyright: string}
     */
    public static function annexALinks(string $content, string $frameworkUrn, array $annexACodes): array
    {
        $result = ['error' => '', 'links' => [], 'pairs' => 0, 'title' => '', 'copyright' => ''];
        $read = self::read($content);
        if ($read['error'] !== '') {
            return ['error' => $read['error']] + $result;
        }
        $sets = self::listOf($read['data']['objects'], self::MAPPING_KEYS);
        if ($sets === []) {
            return ['error' => self::ERROR_NO_MAPPING] + $result;
        }
        $result['title'] = self::text($read['data']['name'] ?? '', 255);
        $result['copyright'] = self::text($read['data']['copyright'] ?? '', self::MAX_COPYRIGHT_LENGTH);
        $known = [];
        foreach ($annexACodes as $code) {
            $known[mb_strtolower($code)] = $code;
        }
        $frameworkUrn = strtolower($frameworkUrn);
        $found = false;
        foreach ($sets as $set) {
            $source = strtolower(self::text($set['source_framework_urn'] ?? '', 255));
            $target = strtolower(self::text($set['target_framework_urn'] ?? '', 255));
            if ($source === $frameworkUrn && self::suffix($target) === self::ISO27001_2022) {
                [$ours, $iso] = ['source_requirement_urn', 'target_requirement_urn'];
            } elseif ($target === $frameworkUrn && self::suffix($source) === self::ISO27001_2022) {
                [$ours, $iso] = ['target_requirement_urn', 'source_requirement_urn'];
            } else {
                continue;
            }
            $found = true;
            foreach (is_array($set['requirement_mappings'] ?? null) ? $set['requirement_mappings'] : [] as $mapping) {
                if (!is_array($mapping) || self::text($mapping['relationship'] ?? '', 32) === 'not_related') {
                    continue;
                }
                $node = strtolower(self::text($mapping[$ours] ?? '', 255));
                $code = $known[self::suffix(strtolower(self::text($mapping[$iso] ?? '', 255)))] ?? null;
                if ($node === '' || $code === null) {
                    continue;
                }
                if (!in_array($code, $result['links'][$node] ?? [], true)) {
                    $result['links'][$node][] = $code;
                    $result['pairs']++;
                }
            }
        }
        if (!$found) {
            $result['error'] = self::ERROR_MAPPING_OTHER_FRAMEWORK;
        }

        return $result;
    }

    /**
     * Table de correspondance CISO Assistant entre deux référentiels du plugin, au format de l'import
     * CSV (FrameworkMappingCsv::validate()). L'utilisateur choisit les deux référentiels ; parmi les
     * tables du fichier (souvent l'aller et le retour), celle dont le plus de couples se retrouvent
     * dans ces référentiels est retenue, au besoin lue dans l'autre sens.
     *
     * Une exigence est reconnue par son urn quand le référentiel a été importé d'une bibliothèque
     * CISO Assistant ($sourceAliases, $targetAliases : urn => code), sinon par la fin de son urn,
     * comparée aux codes sans tenir compte de la casse (« iso27001-2022:a.5.1 » donne « A.5.1 »).
     *
     * @param list<string>|null $sourceCodes exigences connues du référentiel source (null : non vérifiées)
     * @param list<string>|null $targetCodes
     * @param array<string, string> $sourceAliases
     * @param array<string, string> $targetAliases
     * @return array{title: string, copyright: string, set: string, reversed: bool,
     *     rows: list<array{line: int, source_code: string, target_code: string, relationship: string,
     *     comment: string}>, errors: list<array{line: int, code: string, reason: string, detail: string}>}
     */
    public static function parseMapping(
        string $content,
        ?array $sourceCodes,
        ?array $targetCodes,
        array $sourceAliases = [],
        array $targetAliases = []
    ): array {
        $result = ['title' => '', 'copyright' => '', 'set' => '', 'reversed' => false, 'rows' => [], 'errors' => []];
        $read = self::read($content);
        if ($read['error'] !== '') {
            $result['errors'][] = FrameworkMappingCsv::error(0, '', $read['error']);

            return $result;
        }
        $data = $read['data'];
        $result['title'] = self::text($data['name'] ?? '', 255);
        $result['copyright'] = self::text($data['copyright'] ?? '', self::MAX_COPYRIGHT_LENGTH);
        $sets = self::listOf($data['objects'], self::MAPPING_KEYS);
        if ($sets === []) {
            $isFramework = self::listOf($data['objects'], self::FRAMEWORK_KEYS) !== [];
            $result['errors'][] = FrameworkMappingCsv::error(
                0,
                '',
                $isFramework ? self::ERROR_NO_MAPPING : self::ERROR_NOT_LIBRARY
            );

            return $result;
        }
        $best = null;
        foreach ($sets as $set) {
            foreach ([false, true] as $reversed) {
                $candidate = self::mappingSet(
                    $set,
                    $reversed,
                    $sourceCodes,
                    $targetCodes,
                    $sourceAliases,
                    $targetAliases
                );
                // À égalité, une table lue dans son sens d'origine l'emporte (l'aller ou le retour publié).
                $better = $best === null || count($candidate['rows']) > count($best['rows'])
                    || (count($candidate['rows']) === count($best['rows']) && $best['reversed'] && !$reversed);
                if ($better) {
                    $best = $candidate + ['set' => self::text($set['name'] ?? '', 255), 'reversed' => $reversed];
                }
            }
        }
        $result['set'] = $best['set'];
        $result['reversed'] = $best['reversed'];
        $result['rows'] = $best['rows'];
        $result['errors'] = $best['errors'];

        return $result;
    }

    /**
     * Couples d'une table, lus dans un sens, puis validés comme une table CSV.
     *
     * @param array<mixed> $set
     * @param list<string>|null $sourceCodes
     * @param list<string>|null $targetCodes
     * @param array<string, string> $sourceAliases
     * @param array<string, string> $targetAliases
     * @return array{rows: list<array<string, mixed>>, errors: list<array{line: int, code: string,
     *     reason: string, detail: string}>}
     */
    private static function mappingSet(
        array $set,
        bool $reversed,
        ?array $sourceCodes,
        ?array $targetCodes,
        array $sourceAliases,
        array $targetAliases
    ): array {
        [$from, $to] = $reversed
            ? ['target_requirement_urn', 'source_requirement_urn']
            : ['source_requirement_urn', 'target_requirement_urn'];
        $entries = [];
        $errors = [];
        $position = 0;
        $sourceIndex = self::index($sourceCodes);
        $targetIndex = self::index($targetCodes);
        foreach (is_array($set['requirement_mappings'] ?? null) ? $set['requirement_mappings'] : [] as $mapping) {
            $position++;
            if (!is_array($mapping)) {
                continue;
            }
            if (count($entries) > FrameworkMappingCsv::MAX_ROWS) {
                // La validation signale le dépassement ; inutile de lire la suite.
                break;
            }
            $source = self::code(self::text($mapping[$from] ?? '', 255), $sourceAliases, $sourceIndex);
            $target = self::code(self::text($mapping[$to] ?? '', 255), $targetAliases, $targetIndex);
            // Code absent du référentiel : refusé ici, sans le rapprochement « 5.2 » => « A.5.2 » du
            // CSV (dans une urn, « 5.2 » est la clause 5.2, pas la mesure A.5.2).
            if ($source['known'] === false || $target['known'] === false) {
                $errors[] = FrameworkMappingCsv::error(
                    $position,
                    $source['code'],
                    $source['known'] === false
                        ? FrameworkMappingCsv::ERROR_UNKNOWN_SOURCE : FrameworkMappingCsv::ERROR_UNKNOWN_TARGET,
                    $source['known'] === false ? $source['code'] : $target['code']
                );
                continue;
            }
            $source = $source['code'];
            $value = strtolower(self::text($mapping['relationship'] ?? '', 32));
            if ($value === 'not_related') {
                $errors[] = FrameworkMappingCsv::error($position, $source, self::ERROR_NOT_RELATED);
                continue;
            }
            $relationship = self::RELATIONSHIPS[$value] ?? '';
            if ($relationship === '') {
                $errors[] = FrameworkMappingCsv::error($position, $source, self::ERROR_UNKNOWN_RELATIONSHIP, $value);
                continue;
            }
            $entries[] = [$position, [
                'source_code'  => $source,
                'target_code'  => $target['code'],
                'relationship' => $reversed ? MappingRelationship::inverse($relationship) : $relationship,
                'comment'      => self::text($mapping['rationale'] ?? $mapping['annotation'] ?? '', 1000),
            ]];
        }
        $checked = FrameworkMappingCsv::validate($entries, $sourceCodes, $targetCodes);
        $errors = array_merge($errors, $checked['errors']);
        usort($errors, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);

        return ['rows' => $checked['rows'], 'errors' => $errors];
    }

    /**
     * Exigences des nœuds évaluables, dans l'ordre du fichier.
     *
     * @param list<mixed> $nodes
     * @param list<string> $annexACodes
     * @param array<string, list<string>> $annexALinks
     * @param array<string, mixed> $result
     */
    private static function requirements(
        array $nodes,
        array $annexACodes,
        string $language,
        array $annexALinks,
        array &$result
    ): void {
        $byUrn = [];
        foreach ($nodes as $node) {
            if (is_array($node) && is_string($node['urn'] ?? null)) {
                $byUrn[strtolower($node['urn'])] = $node;
            }
        }
        $known = array_fill_keys($annexACodes, true);
        $seen = [];
        $questions = 0;
        foreach ($nodes as $index => $node) {
            $position = $index + 1;
            if (!is_array($node) || !is_string($node['urn'] ?? null) || trim($node['urn']) === '') {
                $result['errors'][] = self::error($position, '', self::ERROR_INVALID_NODE);
                continue;
            }
            if (is_array($node['questions'] ?? null)) {
                $questions += count($node['questions']);
            }
            if (!self::isAssessable($node['assessable'] ?? false)) {
                $result['sections']++;
                continue;
            }
            if (count($result['rows']) >= CustomFrameworkCsv::MAX_ROWS) {
                $result['errors'][] = self::error(
                    $position,
                    '',
                    CustomFrameworkCsv::ERROR_TOO_MANY_ROWS,
                    (string) CustomFrameworkCsv::MAX_ROWS
                );
                break;
            }
            $urn = strtolower(self::text($node['urn'], 255));
            $code = self::text($node['ref_id'] ?? '', 255);
            $code = $code !== '' ? $code : self::suffix($urn);
            if (mb_strlen($code) > CustomFrameworkCsv::MAX_CODE_LENGTH) {
                $result['errors'][] = self::error(
                    $position,
                    mb_substr($code, 0, CustomFrameworkCsv::MAX_CODE_LENGTH),
                    CustomFrameworkCsv::ERROR_CODE_TOO_LONG
                );
                continue;
            }
            $key = mb_strtolower($code);
            if (isset($seen[$key])) {
                $result['errors'][] = self::error(
                    $position,
                    $code,
                    CustomFrameworkCsv::ERROR_DUPLICATE_CODE,
                    (string) $seen[$key]
                );
                continue;
            }
            $seen[$key] = $position;
            $description = self::translated($node, 'description', $language, false);
            $annotation = self::translated($node, 'annotation', $language, false);
            $title = self::text(self::translated($node, 'name', $language), 255);
            if ($title !== '' && self::text($description, 255) === $title) {
                // Description identique à l'intitulé (fréquent) : pas de répétition.
                $description = '';
            }
            $result['rows'][] = [
                'line'         => $position,
                'code'         => $code,
                'theme'        => self::theme($node, $byUrn, $language),
                'title'        => $title !== '' ? $title : self::text($description, 255, $code),
                'description'  => mb_substr(
                    trim(implode("\n\n", array_filter([$description, $annotation], static fn ($t) => $t !== ''))),
                    0,
                    self::MAX_DESCRIPTION_LENGTH
                ),
                'annex_a'      => array_values(array_filter(
                    $annexALinks[$urn] ?? [],
                    static fn (string $annexCode): bool => isset($known[$annexCode])
                )),
                'oscal_id'     => $urn,
                'oscal_parent' => '',
                'oscal_params' => '',
            ];
        }
        if ($questions > 0) {
            $result['skipped'][self::SKIPPED_QUESTIONS] = $questions;
        }
    }

    /**
     * Thème d'une exigence : nœud non évaluable le plus proche parmi ses parents (« GV GOVERN »).
     *
     * @param array<mixed> $node
     * @param array<string, array<mixed>> $byUrn
     */
    private static function theme(array $node, array $byUrn, string $language): string
    {
        $visited = [];
        for ($depth = 0; $depth < self::MAX_NESTING; $depth++) {
            $parentUrn = strtolower(self::text($node['parent_urn'] ?? '', 255));
            if ($parentUrn === '' || isset($visited[$parentUrn]) || !isset($byUrn[$parentUrn])) {
                return '';
            }
            $visited[$parentUrn] = true;
            $node = $byUrn[$parentUrn];
            if (!self::isAssessable($node['assessable'] ?? false)) {
                $label = trim(self::text($node['ref_id'] ?? '', 255) . ' '
                    . self::text(self::translated($node, 'name', $language), 255));

                return mb_substr($label !== '' ? $label : self::text(
                    self::translated($node, 'description', $language),
                    255
                ), 0, 255);
            }
        }

        return '';
    }

    /**
     * En-tête de la bibliothèque affiché dans l'aperçu et gardé sur le référentiel.
     *
     * @param array<mixed> $data
     * @return array{name: string, description: string, copyright: string, provider: string,
     *     packager: string, publication_date: string, locale: string}
     */
    private static function meta(array $data, string $language): array
    {
        return [
            'name'             => self::text(self::translated($data, 'name', $language), 255),
            'description'      => self::text(self::translated($data, 'description', $language), 2000),
            // Copyright d'origine, celui qui fait foi (la traduction n'est qu'indicative).
            'copyright'        => self::text($data['copyright'] ?? '', self::MAX_COPYRIGHT_LENGTH),
            'provider'         => self::text($data['provider'] ?? '', 255),
            'packager'         => self::text($data['packager'] ?? '', 255),
            'publication_date' => self::date($data['publication_date'] ?? ''),
            'locale'           => self::text($data['locale'] ?? '', 16),
        ];
    }

    /**
     * Éléments de la bibliothèque sans équivalent dans le plugin, par nature.
     *
     * @param array<mixed> $objects
     * @return array<string, int>
     */
    private static function skippedObjects(array $objects): array
    {
        $kinds = [
            'risk_matrix'        => self::SKIPPED_RISK_MATRICES,
            'risk_matrices'      => self::SKIPPED_RISK_MATRICES,
            'threats'            => self::SKIPPED_THREATS,
            'reference_controls' => self::SKIPPED_REFERENCE_CONTROLS,
        ];
        $skipped = [];
        foreach ($objects as $key => $value) {
            if (in_array($key, self::FRAMEWORK_KEYS, true)) {
                continue;
            }
            $kind = $kinds[$key] ?? self::SKIPPED_OTHER;
            $count = is_array($value) ? (array_is_list($value) ? count($value) : 1) : 1;
            $skipped[$kind] = ($skipped[$kind] ?? 0) + $count;
        }

        return $skipped;
    }

    /**
     * Objets d'une des clés (forme dépréciée au singulier : un seul objet) ; liste vide sinon.
     *
     * @param array<mixed> $objects
     * @param list<string> $keys
     * @return list<array<mixed>>
     */
    private static function listOf(array $objects, array $keys): array
    {
        foreach ($keys as $key) {
            $value = $objects[$key] ?? null;
            if (!is_array($value)) {
                continue;
            }
            $list = array_is_list($value) ? $value : [$value];

            return array_values(array_filter($list, 'is_array'));
        }

        return [];
    }

    /** Valeur « assessable » : booléen YAML, ou « x » / « true » d'un fichier écrit à la main. */
    private static function isAssessable(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return is_scalar($value) && in_array(strtolower(trim((string) $value)), ['x', 'true', 'yes', '1'], true);
    }

    /**
     * Texte d'un champ, dans la langue demandée si la bibliothèque la traduit (« translations »).
     *
     * @param array<mixed> $item
     */
    private static function translated(array $item, string $field, string $language, bool $oneLine = true): string
    {
        $value = '';
        if ($language !== '' && is_array($item['translations'][$language] ?? null)) {
            $value = $item['translations'][$language][$field] ?? '';
        }
        if (!is_scalar($value) || trim((string) $value) === '') {
            $value = $item[$field] ?? '';
        }
        if (!is_scalar($value) || is_bool($value)) {
            return '';
        }

        return $oneLine ? self::text($value, self::MAX_DESCRIPTION_LENGTH) : trim(self::clean((string) $value));
    }

    /**
     * Code du plugin d'une exigence citée par son urn : par l'urn gardée à l'import, sinon par la fin
     * de l'urn comparée aux codes sans tenir compte de la casse. known : null si les codes du
     * référentiel ne sont pas connus (code gardé tel qu'écrit).
     *
     * @param array<string, string> $aliases urn en minuscules => code
     * @param array<string, string>|null $index code en minuscules => code
     * @return array{code: string, known: bool|null}
     */
    private static function code(string $urn, array $aliases, ?array $index): array
    {
        $lower = strtolower($urn);
        if (isset($aliases[$lower])) {
            return ['code' => $aliases[$lower], 'known' => true];
        }
        $suffix = self::suffix($lower);
        if ($index === null) {
            return ['code' => $suffix, 'known' => null];
        }

        return isset($index[mb_strtolower($suffix)])
            ? ['code' => $index[mb_strtolower($suffix)], 'known' => true]
            : ['code' => $suffix, 'known' => false];
    }

    /**
     * @param list<string>|null $codes
     * @return array<string, string>|null code en minuscules => code
     */
    private static function index(?array $codes): ?array
    {
        if ($codes === null) {
            return null;
        }
        $index = [];
        foreach ($codes as $code) {
            $index[mb_strtolower($code)] = $code;
        }

        return $index;
    }

    /** Dernier segment d'une urn (« urn:…:iso27001-2022:a.5.1 » donne « a.5.1 »). */
    private static function suffix(string $urn): string
    {
        $position = strrpos($urn, ':');

        return $position === false ? $urn : substr($urn, $position + 1);
    }

    /** Valeur scalaire en texte d'une ligne, bornée. */
    private static function scalar(mixed $value, int $length): string
    {
        return is_scalar($value) && !is_bool($value) ? self::text($value, $length) : '';
    }

    /** Texte d'une ligne (espaces regroupés), borné ; '' pour une valeur non textuelle. */
    private static function text(mixed $value, int $length, string $fallback = ''): string
    {
        if (!is_scalar($value) || is_bool($value)) {
            return $fallback;
        }
        $line = trim((string) preg_replace('/\s+/u', ' ', self::clean((string) $value)));

        return $line === '' ? $fallback : mb_substr($line, 0, $length);
    }

    /** Caractères de contrôle retirés (sauf retours à la ligne et tabulations), UTF-8 garanti. */
    private static function clean(string $value): string
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }

        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
    }

    /** Date de publication : texte « AAAA-MM-JJ », ou horodatage d'une date YAML non citée. */
    private static function date(mixed $value): string
    {
        if (is_int($value)) {
            return gmdate('Y-m-d', $value);
        }

        return self::text($value, 32);
    }

    /**
     * Profondeur et nombre de nœuds du document bornés (protection contre un fichier piégé, par
     * exemple des alias YAML imbriqués qui démultiplient les nœuds).
     */
    private static function bounded(mixed $value, int $depth, int &$nodes): bool
    {
        if (++$nodes > self::MAX_NODES || $depth > self::MAX_DEPTH) {
            return false;
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                if (!self::bounded($item, $depth + 1, $nodes)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return array{line: int, code: string, reason: string, detail: string}
     */
    private static function error(int $line, string $code, string $reason, string $detail = ''): array
    {
        return ['line' => $line, 'code' => $code, 'reason' => $reason, 'detail' => $detail];
    }
}
