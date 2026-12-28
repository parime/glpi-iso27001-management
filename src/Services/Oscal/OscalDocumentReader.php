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

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Issue #1432 : lecture d'un document OSCAL 1.2.3 (catalogue ou profil) dans l'un des trois formats
 * officiels, JSON, XML ou YAML, et validation contre le schéma officiel du NIST. Logique pure, sans GLPI.
 *
 * Le format est reconnu au contenu (« { » pour JSON, « < » pour XML, sinon YAML), l'extension du
 * fichier ne servant qu'en dernier recours. Le résultat a toujours la forme du JSON OSCAL (objets
 * stdClass, json_decode(..., false)), lue ensuite par OscalCatalogImport et OscalProfileImport.
 *
 * Sources officielles (NIST) :
 * - formats et correspondance des noms : https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/catalog/xml-reference/
 *   et https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/profile/xml-reference/ (XML),
 *   https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/profile/json-reference/ (JSON et YAML) ;
 * - texte balisé (markup-line, markup-multiline) et son équivalent Markdown en JSON et YAML :
 *   https://pages.nist.gov/metaschema/specification/datatypes/ ;
 * - schémas : resources/oscal/v1.2.3 (JSON Schema pour JSON et YAML, XSD pour XML), publiés avec
 *   https://github.com/usnistgov/OSCAL/releases/tag/v1.2.3 ;
 * - exemples dans les trois formats : https://github.com/usnistgov/oscal-content (examples/).
 *
 * JSON et YAML ont la même structure : le YAML est lu par symfony/yaml (sans objets PHP ni balises
 * personnalisées), puis validé contre le même schéma JSON. Le XML est validé contre le schéma XSD
 * officiel, puis ses éléments sont repris sous leurs noms JSON (« control » répété => « controls »,
 * attributs => propriétés, texte balisé => Markdown, comme le prévoit la spécification Metaschema).
 *
 * Sécurité du XML : une déclaration DOCTYPE ou ENTITY est refusée avant toute lecture (entités
 * externes, XXE, et expansion d'entités) ; libxml ne charge rien du réseau (LIBXML_NONET) ni aucun
 * fichier externe (chargeur d'entités externes neutralisé pendant la lecture et la validation).
 */
final class OscalDocumentReader
{
    public const FORMAT_JSON = 'json';
    public const FORMAT_XML = 'xml';
    public const FORMAT_YAML = 'yaml';

    /**
     * Espace de noms XML d'OSCAL (catalogue, profil). Issue #1498 : URI imposée par la norme,
     * comparée telle quelle, jamais appelée (aucune requête réseau).
     */
    public const XML_NAMESPACE = 'http://csrc.nist.gov/ns/oscal/1.0'; // NOSONAR : espace de noms, aucune requête

    /**
     * Nombre de nœuds au plus : alias YAML démultipliés, et, issue #1873, objets, listes et
     * séparateurs (lignes en YAML, balises en XML) comptés avant la lecture, qui bornent la mémoire.
     * Le plus gros catalogue du NIST (SP 800-53) en compte environ 210 000 en JSON.
     */
    public const MAX_NODES = 500000;

    /**
     * Issue #1873 : taille maximale d'un document. Le catalogue SP 800-53 rév. 5 du NIST pèse 10,0 Mo en
     * JSON, 5,5 Mo en XML et 7,0 Mo en YAML ; le YAML, trois fois plus gourmand en temps et en
     * mémoire, a une limite plus basse.
     */
    public const MAX_SIZE = 16 * 1024 * 1024;
    public const MAX_YAML_SIZE = 8 * 1024 * 1024;

    /** Document trop gros ou qui contient trop d'éléments. */
    public const ERROR_TOO_LARGE = 'oscal_too_large';

    public const ERROR_INVALID_XML = 'oscal_invalid_xml';
    public const ERROR_INVALID_YAML = 'oscal_invalid_yaml';
    public const ERROR_XML_DOCTYPE = 'oscal_xml_doctype';

    private const XSD = [
        OscalBuilder::MODEL_CATALOG => 'oscal_catalog_schema.xsd',
        OscalBuilder::MODEL_PROFILE => 'oscal_profile_schema.xsd',
        // Issue #1448 : table de correspondance (Control Mapping Model).
        OscalBuilder::MODEL_MAPPING => 'oscal_mapping_schema.xsd',
    ];

    /**
     * Éléments XML répétables et nom de leur liste en JSON (« group-as » du Metaschema OSCAL), pour les
     * modèles catalogue et profil et leurs métadonnées.
     */
    private const GROUP_AS = [
        'action'            => 'actions',
        'add'               => 'adds',
        'addr-line'         => 'addr-lines',
        'address'           => 'addresses',
        'alter'             => 'alters',
        'choice'            => 'choice',
        'constraint'        => 'constraints',
        'control'           => 'controls',
        'document-id'       => 'document-ids',
        'email-address'     => 'email-addresses',
        'exclude-controls'  => 'exclude-controls',
        'external-id'       => 'external-ids',
        'group'             => 'groups',
        'guideline'         => 'guidelines',
        'hash'              => 'hashes',
        'import'            => 'imports',
        'include-controls'  => 'include-controls',
        'insert-controls'   => 'insert-controls',
        'link'              => 'links',
        // Issue #1448 : modèle de correspondance (oscal_mapping-common_metaschema.xml).
        'map'               => 'maps',
        'mapping'           => 'mappings',
        'qualifier'         => 'qualifiers',
        'source'            => 'sources',
        'target'            => 'targets',
        'location'          => 'locations',
        'location-uuid'     => 'location-uuids',
        'matching'          => 'matching',
        'member-of-org'     => 'member-of-organizations',
        'param'             => 'params',
        'part'              => 'parts',
        'party'             => 'parties',
        'party-uuid'        => 'party-uuids',
        'prop'              => 'props',
        'remove'            => 'removes',
        'resource'          => 'resources',
        'responsible-party' => 'responsible-parties',
        'responsible-role'  => 'responsible-roles',
        'revision'          => 'revisions',
        'rlink'             => 'rlinks',
        'role'              => 'roles',
        'set-parameter'     => 'set-parameters',
        'telephone-number'  => 'telephone-numbers',
        'test'              => 'tests',
        'url'               => 'urls',
        'value'             => 'values',
        'with-id'           => 'with-ids',
    ];

    /** Éléments vides qui sont des objets en JSON (« include-all: {} », « flat: {} »). */
    private const EMPTY_OBJECTS = ['include-all', 'flat', 'as-is', 'custom'];

    /** Blocs du texte balisé multiligne (markup-multiline) : la « prose » d'une partie. */
    private const BLOCKS = ['p', 'ol', 'ul', 'table', 'pre', 'blockquote', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

    /** Éléments en ligne du texte balisé (markup-line). */
    private const INLINE = [
        'a', 'b', 'br', 'code', 'em', 'i', 'img', 'insert', 'q', 'strong', 'sub', 'sup', 'li', 'tr', 'td', 'th',
    ];

    /**
     * Format reconnu au contenu, sinon à l'extension ; '' si rien n'indique un document OSCAL.
     * Le YAML n'est reconnu au contenu que par sa première clé (« catalog: », « profile: »…), pour ne
     * pas prendre un CSV pour un YAML.
     */
    public static function detect(string $content, string $filename = ''): string
    {
        $content = ltrim(self::withoutBom($content));
        if (str_starts_with($content, '{') || str_starts_with($content, '[')) {
            return self::FORMAT_JSON;
        }
        if (str_starts_with($content, '<')) {
            return self::FORMAT_XML;
        }
        // En-tête YAML (directive, début de document, commentaires, lignes vides), puis une clé seule.
        $yaml = '/\A(?:(?:%YAML[^\n]*|---[^\n]*|#[^\n]*|[ \t]*)\r?\n)*[a-z][a-z-]*:[ \t]*(?:#[^\n]*)?\r?\n/';
        if (preg_match($yaml, $content) === 1) {
            return self::FORMAT_YAML;
        }

        return match (mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
            'json'        => self::FORMAT_JSON,
            'xml'         => self::FORMAT_XML,
            'yaml', 'yml' => self::FORMAT_YAML,
            default       => '',
        };
    }

    /**
     * Lecture et validation d'un document OSCAL.
     *
     * - error : raison d'un refus de lecture (fichier illisible), '' sinon ;
     * - model : clé racine (« catalog », « profile »…), '' si le document n'est pas un objet ;
     * - document : le document au format JSON OSCAL, null s'il est illisible ;
     * - schema : erreurs de validation contre le schéma officiel du modèle (catalogue ou profil).
     *
     * @return array{format: string, error: string, model: string, document: ?\stdClass, schema: list<string>}
     */
    public static function read(string $content, string $filename = ''): array
    {
        $content = self::withoutBom($content);
        $format = self::detect($content, $filename);
        if ($format === '') {
            // Ni JSON ni XML : un YAML dont la première clé n'a pas été reconnue reste lisible.
            $format = self::FORMAT_YAML;
        }
        $result = ['format' => $format, 'error' => '', 'model' => '', 'document' => null, 'schema' => []];
        if (self::isTooLarge($content, $format)) {
            $result['error'] = self::ERROR_TOO_LARGE;

            return $result;
        }

        return match ($format) {
            self::FORMAT_JSON => self::readJson($content, $result),
            self::FORMAT_XML  => self::readXml($content, $result),
            default           => self::readYaml($content, $result),
        };
    }

    /** Taille réelle du contenu et nombre d'éléments, contrôlés avant toute lecture. */
    private static function isTooLarge(string $content, string $format): bool
    {
        if (strlen($content) > ($format === self::FORMAT_YAML ? self::MAX_YAML_SIZE : self::MAX_SIZE)) {
            return true;
        }
        $marks = match ($format) {
            self::FORMAT_JSON => ['{', '[', ','],
            self::FORMAT_XML  => ['<'],
            default           => ['{', '[', ',', "\n"],
        };
        $nodes = 0;
        foreach ($marks as $mark) {
            $nodes += substr_count($content, $mark);
        }

        return $nodes > self::MAX_NODES;
    }

    /**
     * @param array{format: string, error: string, model: string, document: ?\stdClass, schema: list<string>} $result
     * @return array{format: string, error: string, model: string, document: ?\stdClass, schema: list<string>}
     */
    private static function readJson(string $content, array $result): array
    {
        try {
            $document = json_decode($content, false, OscalCatalogImport::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $result['error'] = $exception->getCode() === JSON_ERROR_DEPTH
                ? OscalCatalogImport::ERROR_TOO_DEEP : OscalCatalogImport::ERROR_INVALID_JSON;

            return $result;
        }

        return self::withJsonSchema($document, $result);
    }

    /**
     * @param array{format: string, error: string, model: string, document: ?\stdClass, schema: list<string>} $result
     * @return array{format: string, error: string, model: string, document: ?\stdClass, schema: list<string>}
     */
    private static function readYaml(string $content, array $result): array
    {
        try {
            // Ni objets PHP ni balises personnalisées : une balise inconnue (« !php/object ») est refusée.
            $document = Yaml::parse(
                $content,
                Yaml::PARSE_OBJECT_FOR_MAP | Yaml::PARSE_DATETIME | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE
            );
        } catch (ParseException) {
            $result['error'] = self::ERROR_INVALID_YAML;

            return $result;
        }
        $nodes = 0;
        try {
            $document = self::normalizeYaml($document, 0, $nodes);
        } catch (\LengthException) {
            $result['error'] = OscalCatalogImport::ERROR_TOO_DEEP;

            return $result;
        }

        return self::withJsonSchema($document, $result);
    }

    /**
     * Valeurs YAML ramenées à celles du JSON : une date non entre guillemets redevient le texte d'une
     * date OSCAL (date-time-with-timezone). Profondeur et nombre de nœuds bornés.
     */
    private static function normalizeYaml(mixed $value, int $depth, int &$nodes): mixed
    {
        if (++$nodes > self::MAX_NODES || $depth > OscalCatalogImport::MAX_JSON_DEPTH) {
            throw new \LengthException();
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d\TH:i:sP');
        }
        if ($value instanceof \stdClass) {
            $object = new \stdClass();
            foreach (get_object_vars($value) as $key => $item) {
                $object->{$key} = self::normalizeYaml($item, $depth + 1, $nodes);
            }

            return $object;
        }
        if (is_array($value)) {
            $list = [];
            foreach ($value as $key => $item) {
                $list[$key] = self::normalizeYaml($item, $depth + 1, $nodes);
            }

            return $list;
        }

        return $value;
    }

    /**
     * @param array{format: string, error: string, model: string, document: ?\stdClass, schema: list<string>} $result
     * @return array{format: string, error: string, model: string, document: ?\stdClass, schema: list<string>}
     */
    private static function withJsonSchema(mixed $document, array $result): array
    {
        if (!$document instanceof \stdClass) {
            return $result;
        }
        $result['document'] = $document;
        $result['model'] = self::rootModel($document);
        if (isset(self::XSD[$result['model']])) {
            // Validation complète avant toute lecture : rien n'est retenu d'un document invalide.
            $result['schema'] = OscalSchemaValidator::errors($result['model'], $document);
        }

        return $result;
    }

    /** Clé racine d'un document JSON OSCAL : le modèle (« catalog », « profile »…). */
    private static function rootModel(\stdClass $document): string
    {
        foreach ([OscalBuilder::MODEL_CATALOG, OscalBuilder::MODEL_PROFILE, OscalBuilder::MODEL_MAPPING] as $model) {
            if (($document->{$model} ?? null) instanceof \stdClass) {
                return $model;
            }
        }
        $keys = array_keys(get_object_vars($document));

        return count($keys) === 1 ? (string) $keys[0] : '';
    }

    /**
     * @param array{format: string, error: string, model: string, document: ?\stdClass, schema: list<string>} $result
     * @return array{format: string, error: string, model: string, document: ?\stdClass, schema: list<string>}
     */
    private static function readXml(string $content, array $result): array
    {
        // Aucune déclaration de type de document ni d'entité : un document OSCAL n'en a jamais besoin.
        if (preg_match('/<!(DOCTYPE|ENTITY)/i', $content) === 1) {
            $result['error'] = self::ERROR_XML_DOCTYPE;

            return $result;
        }
        $previousErrors = libxml_use_internal_errors(true);
        // Aucun fichier ni aucune adresse externe n'est ouvert pendant la lecture et la validation.
        libxml_set_external_entity_loader(static fn (): mixed => null);
        try {
            $dom = new \DOMDocument();
            $loaded = $content !== '' && $dom->loadXML($content, LIBXML_NONET);
            if (!$loaded || $dom->documentElement === null) {
                $result['error'] = self::ERROR_INVALID_XML;

                return $result;
            }
            if ($dom->doctype !== null) {
                $result['error'] = self::ERROR_XML_DOCTYPE;

                return $result;
            }
            $root = $dom->documentElement;
            if ($root->namespaceURI !== self::XML_NAMESPACE) {
                // Un XML qui n'est pas OSCAL : ni catalogue ni profil.
                $result['document'] = new \stdClass();

                return $result;
            }
            $model = (string) $root->localName;
            $result['model'] = $model;
            if (isset(self::XSD[$model])) {
                $schema = (string) file_get_contents(self::xsdFile($model));
                libxml_clear_errors();
                if (!$dom->schemaValidateSource($schema)) {
                    foreach (array_slice(libxml_get_errors(), 0, OscalSchemaValidator::MAX_ERRORS) as $error) {
                        $result['schema'][] = sprintf('line %d : %s', $error->line, trim($error->message));
                    }
                    if ($result['schema'] === []) {
                        $result['schema'][] = 'XSD';
                    }

                    return $result;
                }
            }
            $document = new \stdClass();
            $document->{$model} = self::element($root, 0);
            $result['document'] = $document;
        } catch (\LengthException) {
            $result['error'] = OscalCatalogImport::ERROR_TOO_DEEP;
        } finally {
            libxml_clear_errors();
            libxml_set_external_entity_loader(null);
            libxml_use_internal_errors($previousErrors);
        }

        return $result;
    }

    public static function xsdFile(string $model): string
    {
        return dirname(__DIR__, 3) . '/resources/oscal/v' . OscalBuilder::OSCAL_VERSION . '/' . self::XSD[$model];
    }

    /**
     * Un élément XML sous sa forme JSON : objet (attributs, enfants, « prose ») ou texte.
     */
    private static function element(\DOMElement $element, int $depth): mixed
    {
        if ($depth > OscalCatalogImport::MAX_JSON_DEPTH) {
            throw new \LengthException();
        }
        $children = [];
        $markupOnly = true;
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $children[] = $child;
                $markupOnly = $markupOnly && self::isMarkup($child);
            }
        }
        $attributes = $element->attributes->length;
        $name = (string) $element->localName;
        if ($attributes === 0 && $markupOnly && !in_array($name, self::EMPTY_OBJECTS, true)) {
            // Texte simple ou balisé (titre, libellé, valeur, remarques) : chaîne, Markdown en JSON.
            return self::markdown($element);
        }

        $object = new \stdClass();
        foreach ($element->attributes as $attribute) {
            $object->{$attribute->localName} = $attribute->value;
        }
        $prose = [];
        foreach ($children as $child) {
            $childName = (string) $child->localName;
            if (in_array($childName, self::BLOCKS, true)) {
                $prose[] = $child;
                continue;
            }
            $value = self::element($child, $depth + 1);
            if (isset(self::GROUP_AS[$childName])) {
                $list = self::GROUP_AS[$childName];
                $object->{$list} ??= [];
                $object->{$list}[] = $value;
            } else {
                $object->{$childName} = $value;
            }
        }
        if ($prose !== []) {
            $object->prose = self::blocks($prose);
        } elseif ($children === [] && trim((string) $element->textContent) !== '') {
            // Élément avec attributs et texte (empreinte, identifiant de document) : sa valeur.
            $object->value = trim((string) $element->textContent);
        }

        return $object;
    }

    private static function isMarkup(\DOMElement $element): bool
    {
        $name = (string) $element->localName;

        return in_array($name, self::BLOCKS, true) || in_array($name, self::INLINE, true);
    }

    /** Texte balisé d'un élément en Markdown (blocs séparés par une ligne vide). */
    private static function markdown(\DOMElement $element): string
    {
        $text = self::inline($element);
        $text = (string) preg_replace('/[ \t]*\n[ \t]*/', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    /**
     * @param list<\DOMElement> $blocks
     */
    private static function blocks(array $blocks): string
    {
        $texts = [];
        foreach ($blocks as $block) {
            $text = self::markdown($block);
            if ($text !== '') {
                $texts[] = $text;
            }
        }

        return implode("\n\n", $texts);
    }

    /**
     * Correspondance du texte balisé OSCAL (XML) vers Markdown, d'après la spécification des types
     * markup-line et markup-multiline du Metaschema.
     */
    private static function inline(\DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $out .= (string) preg_replace('/\s+/u', ' ', $child->data);
                continue;
            }
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $inner = self::inline($child);
            $out .= match ((string) $child->localName) {
                'insert'     => sprintf(
                    '{{ insert: %s, %s }}',
                    $child->getAttribute('type'),
                    $child->getAttribute('id-ref')
                ),
                'em', 'i'    => '*' . trim($inner) . '*',
                'strong', 'b' => '**' . trim($inner) . '**',
                'code'       => '`' . $inner . '`',
                'q'          => '"' . $inner . '"',
                'a'          => '[' . trim($inner) . '](' . $child->getAttribute('href') . ')',
                'br'         => "\n",
                'li'         => "\n- " . trim($inner),
                'ol', 'ul'   => "\n" . $inner . "\n",
                'td', 'th'   => '| ' . trim($inner) . ' ',
                'tr'         => "\n" . $inner . '|',
                'h1'         => "\n\n# " . trim($inner) . "\n\n",
                'h2'         => "\n\n## " . trim($inner) . "\n\n",
                'h3', 'h4', 'h5', 'h6' => "\n\n### " . trim($inner) . "\n\n",
                'p', 'pre', 'blockquote', 'table', 'hr' => "\n\n" . trim($inner) . "\n\n",
                default      => $inner,
            };
        }

        return $out;
    }

    private static function withoutBom(string $content): string
    {
        return preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
    }
}
