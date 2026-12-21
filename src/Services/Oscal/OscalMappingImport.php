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

use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkMappingCsv;
use GlpiPlugin\Grcmanager\Services\Mapping\MappingRelationship;

/**
 * Issue #1448 (lot 3) : lecture d'une table de correspondance publiée au format OSCAL (Control
 * Mapping Model, racine « mapping-collection »), en JSON, XML ou YAML, pour l'importer comme une
 * table CSV (FrameworkMappingCsv::validate()). Logique pure, sans GLPI.
 *
 * Sources officielles (NIST), d'où viennent les noms de champs et les valeurs reconnues :
 *   https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/mapping/json-outline/ ;
 *   https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/mapping/json-reference/ ;
 *   https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/mapping/xml-reference/ ;
 *   https://github.com/usnistgov/OSCAL/blob/v1.2.3/src/metaschema/oscal_mapping-common_metaschema.xml
 *   (valeurs de « relationship » et du « type » des sources et cibles) ;
 *   schémas oscal_mapping_schema.json et .xsd de la publication v1.2.3, copiés dans resources/oscal.
 *
 * Structure lue : mapping-collection > mappings[] > maps[], chaque entrée « map » portant une
 * relation (« relationship ») et des listes « sources » et « targets » d'éléments { type, id-ref }.
 * Une entrée à plusieurs sources ou cibles donne un couple par combinaison. Le document entier est
 * validé contre le schéma officiel avant toute lecture : rien n'est retenu d'un fichier invalide.
 *
 * Sécurité : la lecture passe par OscalDocumentReader (DOCTYPE et entités XML refusés, aucun accès
 * réseau ni fichier externe, profondeur et nombre de nœuds bornés). Les adresses des catalogues
 * (« source-resource », « target-resource ») ne sont jamais ouvertes : l'utilisateur choisit les deux
 * référentiels du plugin.
 *
 * Relations OSCAL => relations du plugin (lues de la source vers la cible) :
 *   equal-to, equivalent-to => équivalentes ; subset-of => source incluse dans la cible ;
 *   superset-of => source englobant la cible ; intersects-with => recoupement partiel ;
 *   no-relationship => couple refusé (le document dit qu'il n'y a pas de lien).
 */
final class OscalMappingImport
{
    /** Espace de noms par défaut des relations et des types (« ns » absent). */
    public const OSCAL_NAMESPACE = 'http://csrc.nist.gov/ns/oscal'; // NOSONAR : espace de noms, aucune requête

    public const ERROR_NOT_MAPPING = 'oscal_not_mapping';
    public const ERROR_SCHEMA = 'oscal_mapping_schema';
    public const ERROR_NO_RELATIONSHIP = 'oscal_no_relationship';
    public const ERROR_UNKNOWN_RELATIONSHIP = 'oscal_unknown_relationship';
    public const ERROR_NOT_CONTROL = 'oscal_not_control';

    private const RELATIONSHIPS = [
        'equal-to'        => MappingRelationship::EQUIVALENT,
        'equivalent-to'   => MappingRelationship::EQUIVALENT,
        'subset-of'       => MappingRelationship::SOURCE_IN_TARGET,
        'superset-of'     => MappingRelationship::TARGET_IN_SOURCE,
        'intersects-with' => MappingRelationship::PARTIAL,
    ];

    /** Longueur gardée d'un identifiant cité dans un message de rejet. */
    private const DETAIL_LENGTH = 80;

    /**
     * @param list<string>|null $sourceCodes exigences connues du référentiel source (null : non vérifiées)
     * @param list<string>|null $targetCodes exigences connues du référentiel cible
     * @param array<string, string> $sourceAliases identifiant OSCAL en minuscules => code du plugin
     * @param array<string, string> $targetAliases idem pour le référentiel cible
     * @return array{title: string, rows: list<array{line: int, source_code: string, target_code: string,
     *     relationship: string, comment: string}>,
     *     errors: list<array{line: int, code: string, reason: string, detail: string}>}
     */
    public static function parse(
        string $content,
        string $filename,
        ?array $sourceCodes,
        ?array $targetCodes,
        array $sourceAliases = [],
        array $targetAliases = []
    ): array {
        $result = ['title' => '', 'rows' => [], 'errors' => []];
        $read = OscalDocumentReader::read($content, $filename);
        if ($read['error'] !== '') {
            $result['errors'][] = FrameworkMappingCsv::error(0, '', $read['error']);

            return $result;
        }
        if ($read['model'] !== OscalBuilder::MODEL_MAPPING) {
            $result['errors'][] = FrameworkMappingCsv::error(0, '', self::ERROR_NOT_MAPPING);

            return $result;
        }
        $collection = $read['document']?->{OscalBuilder::MODEL_MAPPING} ?? null;
        if ($read['schema'] !== [] || !$collection instanceof \stdClass) {
            $result['errors'][] = FrameworkMappingCsv::error(
                0,
                '',
                self::ERROR_SCHEMA,
                mb_substr(implode(' ; ', $read['schema']), 0, 500)
            );

            return $result;
        }
        $result['title'] = mb_substr(
            OscalBuilder::line((string) ($collection->metadata->title ?? ''), ''),
            0,
            255
        );
        [$entries, $errors] = self::entries($collection, $sourceAliases, $targetAliases);
        $checked = FrameworkMappingCsv::validate($entries, $sourceCodes, $targetCodes);
        $result['rows'] = $checked['rows'];
        $result['errors'] = array_merge($errors, $checked['errors']);
        usort($result['errors'], static fn (array $a, array $b): int => $a['line'] <=> $b['line']);

        return $result;
    }

    /**
     * Couples lus dans les entrées « map », numérotées dans l'ordre du document.
     *
     * @param array<string, string> $sourceAliases
     * @param array<string, string> $targetAliases
     * @return array{0: list<array{0: int, 1: array<string, string>}>,
     *     1: list<array{line: int, code: string, reason: string, detail: string}>}
     */
    private static function entries(\stdClass $collection, array $sourceAliases, array $targetAliases): array
    {
        $entries = [];
        $errors = [];
        $position = 0;
        foreach ((array) ($collection->mappings ?? []) as $mapping) {
            if (!$mapping instanceof \stdClass) {
                continue;
            }
            foreach ((array) ($mapping->maps ?? []) as $map) {
                if (!$map instanceof \stdClass) {
                    continue;
                }
                $position++;
                if (count($entries) > FrameworkMappingCsv::MAX_ROWS) {
                    // La validation signale le dépassement ; inutile de lire la suite.
                    break 2;
                }
                $sources = self::items($map->sources ?? [], $sourceAliases);
                $targets = self::items($map->targets ?? [], $targetAliases);
                $first = $sources[0]['code'] ?? '';
                $rejected = self::rejectedItem($sources, $targets);
                if ($rejected !== '') {
                    $errors[] = FrameworkMappingCsv::error($position, $first, self::ERROR_NOT_CONTROL, $rejected);
                    continue;
                }
                $value = self::relationshipValue($map->relationship ?? '');
                $namespace = (string) ($map->ns ?? self::OSCAL_NAMESPACE);
                if ($value === 'no-relationship' && $namespace === self::OSCAL_NAMESPACE) {
                    $errors[] = FrameworkMappingCsv::error($position, $first, self::ERROR_NO_RELATIONSHIP);
                    continue;
                }
                $relationship = $namespace === self::OSCAL_NAMESPACE ? (self::RELATIONSHIPS[$value] ?? '') : '';
                if ($relationship === '') {
                    $errors[] = FrameworkMappingCsv::error(
                        $position,
                        $first,
                        self::ERROR_UNKNOWN_RELATIONSHIP,
                        mb_substr($value, 0, self::DETAIL_LENGTH)
                    );
                    continue;
                }
                $comment = self::comment($map);
                foreach ($sources as $source) {
                    foreach ($targets as $target) {
                        $entries[] = [$position, [
                            'source_code'  => $source['code'],
                            'target_code'  => $target['code'],
                            'relationship' => $relationship,
                            'comment'      => $comment,
                        ]];
                    }
                }
            }
        }

        return [$entries, $errors];
    }

    /**
     * Sources ou cibles d'une entrée : code du plugin quand l'identifiant OSCAL est connu (mesure
     * importée d'un catalogue OSCAL), sinon l'identifiant tel qu'écrit.
     *
     * @param array<string, string> $aliases
     * @return list<array{type: string, code: string}>
     */
    private static function items(mixed $items, array $aliases): array
    {
        $list = [];
        foreach ((array) $items as $item) {
            if (!$item instanceof \stdClass) {
                continue;
            }
            $id = trim((string) ($item->{'id-ref'} ?? ''));
            $list[] = [
                'type' => (string) ($item->type ?? ''),
                'code' => $aliases[mb_strtolower($id)] ?? $id,
            ];
        }

        return $list;
    }

    /**
     * Premier élément qui n'est pas une mesure (« control ») : le plugin relie des exigences, pas
     * des parties de leur texte (« statement ») ; '' si tous sont des mesures.
     *
     * @param list<array{type: string, code: string}> $sources
     * @param list<array{type: string, code: string}> $targets
     */
    private static function rejectedItem(array $sources, array $targets): string
    {
        foreach (array_merge($sources, $targets) as $item) {
            if ($item['type'] !== 'control') {
                return mb_substr($item['type'] . ' ' . $item['code'], 0, self::DETAIL_LENGTH);
            }
        }

        return '';
    }

    /**
     * Valeur de la relation : texte en JSON et en YAML ; en XML, texte, ou objet { ns, value } quand
     * l'élément porte un attribut.
     */
    private static function relationshipValue(mixed $relationship): string
    {
        if ($relationship instanceof \stdClass) {
            $relationship = $relationship->value ?? $relationship->type ?? '';
        }

        return trim(is_scalar($relationship) ? (string) $relationship : '');
    }

    /** Justification et remarques de l'entrée, gardées en commentaire du couple. */
    private static function comment(\stdClass $map): string
    {
        $parts = [];
        foreach (['matching-rationale', 'remarks'] as $field) {
            $text = is_scalar($map->{$field} ?? null) ? trim((string) $map->{$field}) : '';
            if ($text !== '') {
                $parts[] = $text;
            }
        }

        return mb_substr(implode(' : ', $parts), 0, 1000);
    }
}
