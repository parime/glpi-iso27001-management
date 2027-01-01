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

namespace GlpiPlugin\Grcmanager\Services\Settings;

use GlpiPlugin\Grcmanager\Services\Risk\RiskScale;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Issue #1450 : réglages du plugin en fichier YAML (« configuration as code »), sans dépendance à
 * GLPI pour rester testable unitairement. SettingsFileStore lit et écrit les réglages réels.
 *
 * Le fichier contient deux sections :
 * - « settings » : les valeurs du contexte de configuration du plugin (plugin:grcmanager), sauf
 *   l'état technique tenu par le plugin lui-même (dates de dernière lecture, curseurs, marqueurs de
 *   migration...), triées par clé ;
 * - « risk_matrix » : taille, grille et libellés de la matrice des risques.
 *
 * Aucun secret n'est écrit : une valeur chiffrée par GLPI (SECURED_CONFIGS) ou dont le nom désigne
 * un secret est remplacée par SECRET_PLACEHOLDER ; à l'import, ce repère garde la valeur en place.
 * L'adresse d'un connecteur dont le secret est en place n'est donc pas changée par le fichier.
 *
 * À l'import, seules les clés déjà connues de l'instance sont acceptées (jamais une clé nouvelle,
 * jamais un autre contexte que celui du plugin) ; une valeur doit garder la nature de la valeur en
 * place (liste ou table, nombre, indicateur 0/1, texte). Le YAML est lu sans objets PHP, sans
 * constantes ni balises personnalisées, avec une taille, une profondeur, un nombre de nœuds et
 * d'alias bornés.
 */
final class SettingsFile
{
    public const FORMAT = 'grcmanager-settings';
    public const FORMAT_VERSION = 1;

    /** Repère qui remplace un secret dans le fichier ; à l'import, la valeur en place est gardée. */
    public const SECRET_PLACEHOLDER = '<secret not exported>';

    /** Taille maximale du fichier importé (octets). */
    public const MAX_BYTES = 262144;

    public const MAX_DEPTH = 12;
    public const MAX_NODES = 20000;

    /** Longueur maximale d'un texte importé. */
    public const MAX_TEXT = 65535;

    public const SECTION_SETTINGS = 'settings';
    public const SECTION_RISK = 'risk_matrix';

    public const STATUS_CHANGE = 'change';
    public const STATUS_REFUSED = 'refused';

    /** Raisons d'un refus (libellés : SettingsFileStore::reasonLabels()). */
    public const REASON_UNKNOWN = 'unknown';
    public const REASON_STATE = 'state';
    public const REASON_INVALID = 'invalid';
    public const REASON_SECRET = 'secret';
    public const REASON_SCALE_SIZE = 'scale_size';
    public const REASON_MISSING_ITEM = 'missing_item';
    public const REASON_SECRET_BOUND = 'secret_bound';

    /** Erreurs du fichier entier (libellés : SettingsFileStore::errorLabels()). */
    public const ERROR_SIZE = 'size';
    public const ERROR_EMPTY = 'empty';
    public const ERROR_YAML = 'yaml';
    public const ERROR_TOO_DEEP = 'too_deep';
    public const ERROR_FORMAT = 'format';

    /**
     * État technique tenu par le plugin (pas un réglage) : jamais exporté, refusé à l'import.
     */
    private const STATE_PATTERNS = [
        '/_(last_run|last_read|last|since|cursor|success|status|at)$/',
        '/^dashboard_seeded_/',
        '/^park_cna_search_/',
        '/^frameworks_(known|families)$/',
        '/^channel_notification_ids$/',
        // Colonnes du dernier import CSV de chaque type (ImportColumns).
        '/^import_columns_/',
    ];

    /** Nom d'un secret, en plus des clés déclarées à GLPI (SECURED_CONFIGS). */
    private const SECRET_PATTERN = '/(secret|password|passwd|credential|api_?key|_token$|_key$)/';

    /** Clé désignant un objet de GLPI (vérifié à l'import : 0 ou un objet existant). */
    private const ITEM_PATTERNS = [
        'Group'  => '/groups_id$/',
        'Entity' => '/(entities_id|_entity)$/',
    ];

    public static function isState(string $key): bool
    {
        foreach (self::STATE_PATTERNS as $pattern) {
            if (preg_match($pattern, $key) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $securedKeys clés chiffrées par GLPI (SECURED_CONFIGS)
     */
    public static function isSecret(string $key, array $securedKeys): bool
    {
        return in_array($key, $securedKeys, true) || preg_match(self::SECRET_PATTERN, $key) === 1;
    }

    /**
     * Document exporté : réglages triés, secrets remplacés par le repère.
     *
     * @param array<string, mixed> $settings clé => valeur enregistrée (texte)
     * @param list<string> $securedKeys
     * @param array{size: int, matrix: array<mixed>, labels: array<mixed>} $risk
     * @return array<string, mixed>
     */
    public static function document(array $settings, array $securedKeys, array $risk): array
    {
        $out = [];
        foreach ($settings as $key => $raw) {
            $key = (string) $key;
            if (self::isState($key)) {
                continue;
            }
            $raw = (string) ($raw ?? '');
            $out[$key] = self::isSecret($key, $securedKeys) && $raw !== ''
                ? self::SECRET_PLACEHOLDER
                : self::exportValue($raw);
        }
        ksort($out, SORT_STRING);

        return [
            'format'         => self::FORMAT,
            'format_version' => self::FORMAT_VERSION,
            self::SECTION_RISK => [
                'labels' => self::sorted(self::labelsShape($risk['labels'])),
                'matrix' => self::sorted($risk['matrix']),
                'size'   => (int) $risk['size'],
            ],
            self::SECTION_SETTINGS => $out,
        ];
    }

    /**
     * Texte YAML du document, précédé d'un en-tête en commentaire.
     *
     * @param array<string, mixed> $document
     */
    public static function dump(array $document, string $header = ''): string
    {
        $comment = '';
        foreach (preg_split('/\R/', trim($header)) ?: [] as $line) {
            if ($line !== '') {
                $comment .= '# ' . $line . "\n";
            }
        }

        return $comment . Yaml::dump(
            $document,
            20,
            2,
            Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE | Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK
        );
    }

    /**
     * Lecture du fichier reçu.
     *
     * @return array{error: string, document: array<string, mixed>}
     */
    public static function parse(string $content): array
    {
        $fail = static fn (string $error): array => ['error' => $error, 'document' => []];
        if (strlen($content) > self::MAX_BYTES) {
            return $fail(self::ERROR_SIZE);
        }
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (trim($content) === '') {
            return $fail(self::ERROR_EMPTY);
        }
        if (!mb_check_encoding($content, 'UTF-8')) {
            return $fail(self::ERROR_YAML);
        }
        try {
            // Aucun drapeau PARSE_OBJECT, PARSE_OBJECT_FOR_MAP, PARSE_CONSTANT ni PARSE_CUSTOM_TAGS : une
            // balise « !php/object » ou « !php/const » est refusée, aucune classe n'est instanciée. Les
            // alias en cascade (« billion laughs ») sont bornés par Symfony YAML (ParseException).
            $document = Yaml::parse($content, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException) {
            return $fail(self::ERROR_YAML);
        }
        $nodes = 0;
        if (!self::bounded($document, 0, $nodes)) {
            return $fail(self::ERROR_TOO_DEEP);
        }
        if (
            !is_array($document)
            || ($document['format'] ?? null) !== self::FORMAT
            || ($document['format_version'] ?? null) !== self::FORMAT_VERSION
        ) {
            return $fail(self::ERROR_FORMAT);
        }

        return ['error' => '', 'document' => $document];
    }

    /**
     * Différences entre le fichier et les réglages en place : une ligne par changement proposé ou
     * par clé refusée ; une valeur identique n'apparaît pas.
     *
     * @param array<string, mixed> $document document lu par parse()
     * @param array<string, mixed> $settings réglages en place, clé => valeur enregistrée (texte)
     * @param list<string> $securedKeys
     * @param array{size: int, matrix: array<mixed>, labels: array<mixed>} $risk
     * @param (callable(string, int): bool)|null $itemExists l'objet de GLPI existe-t-il ?
     * @param (callable(string, string): bool)|null $movesSecret ce réglage (clé, valeur) enverrait-il un
     *     secret en place à une autre destination ?
     * @return array{
     *     lines: list<array{key: string, section: string, name: string, status: string, reason: string,
     *         old: string, new: string, value: mixed}>,
     *     unchanged: int,
     *     secrets_kept: int
     * }
     */
    public static function compare(
        array $document,
        array $settings,
        array $securedKeys,
        array $risk,
        ?callable $itemExists = null,
        ?callable $movesSecret = null
    ): array {
        $result = ['lines' => [], 'unchanged' => 0, 'secrets_kept' => 0];
        foreach ($document as $section => $content) {
            $section = (string) $section;
            if ($section === 'format' || $section === 'format_version') {
                continue;
            }
            if ($section === self::SECTION_SETTINGS && is_array($content)) {
                foreach ($content as $key => $value) {
                    self::compareSetting(
                        $result,
                        (string) $key,
                        $value,
                        $settings,
                        $securedKeys,
                        $itemExists,
                        $movesSecret
                    );
                }
                continue;
            }
            if ($section === self::SECTION_RISK && is_array($content)) {
                self::compareRisk($result, $content, $risk);
                continue;
            }
            $result['lines'][] = self::refused($section, '', self::REASON_UNKNOWN, $content);
        }
        usort(
            $result['lines'],
            static fn (array $a, array $b): int => [$a['status'], $a['key']] <=> [$b['status'], $b['key']]
        );

        return $result;
    }

    /**
     * Valeur à enregistrer pour une valeur importée : texte pour un nombre, un indicateur ou un
     * texte, JSON pour une liste ou une table (comme les écrans du plugin).
     */
    public static function storeValue(mixed $value): string
    {
        if (is_array($value)) {
            return (string) json_encode($value);
        }

        return self::scalarText($value);
    }

    /** Valeur lisible d'une ligne de l'aperçu (tronquée). */
    public static function display(mixed $value): string
    {
        $text = is_array($value)
            ? (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : self::scalarText($value);

        return mb_strlen($text) > 300 ? mb_substr($text, 0, 300) . '...' : $text;
    }

    /**
     * @param array{lines: list<array<string, mixed>>, unchanged: int, secrets_kept: int} $result
     * @param array<string, mixed> $settings
     * @param list<string> $securedKeys
     * @param (callable(string, int): bool)|null $itemExists
     * @param (callable(string, string): bool)|null $movesSecret
     */
    private static function compareSetting(
        array &$result,
        string $key,
        mixed $value,
        array $settings,
        array $securedKeys,
        ?callable $itemExists,
        ?callable $movesSecret
    ): void {
        $name = self::SECTION_SETTINGS . '.' . $key;
        if (preg_match('/^[a-z0-9_]{1,100}$/', $key) !== 1) {
            $result['lines'][] = self::refused(
                self::SECTION_SETTINGS,
                mb_substr($key, 0, 100),
                self::REASON_UNKNOWN,
                $value
            );

            return;
        }
        if (self::isState($key)) {
            $result['lines'][] = self::refused(self::SECTION_SETTINGS, $key, self::REASON_STATE, $value);

            return;
        }
        if (!array_key_exists($key, $settings)) {
            $result['lines'][] = self::refused(self::SECTION_SETTINGS, $key, self::REASON_UNKNOWN, $value);

            return;
        }
        $current = (string) ($settings[$key] ?? '');
        if (self::isSecret($key, $securedKeys)) {
            if ($value === self::SECRET_PLACEHOLDER) {
                $result['secrets_kept']++;
            } elseif (($value === '' || $value === null) && $current === '') {
                $result['unchanged']++;
            } else {
                // Un secret ne se saisit que dans son écran, jamais depuis un fichier.
                $result['lines'][] = self::refused(self::SECTION_SETTINGS, $key, self::REASON_SECRET, null);
            }

            return;
        }
        if (!self::validFor($key, $current, $value)) {
            $result['lines'][] = self::refused(self::SECTION_SETTINGS, $key, self::REASON_INVALID, $value);

            return;
        }
        $before = self::exportValue($current);
        if (self::canonical($before) === self::canonical($value)) {
            // Valeur identique : rien à écrire, même si elle désigne un objet disparu depuis.
            $result['unchanged']++;

            return;
        }
        if ($movesSecret !== null && $movesSecret($key, self::storeValue($value))) {
            // L'adresse d'un connecteur dont le secret est en place se change dans son écran.
            $result['lines'][] = self::refused(self::SECTION_SETTINGS, $key, self::REASON_SECRET_BOUND, $value);

            return;
        }
        if ($itemExists !== null && !is_array($value)) {
            foreach (self::ITEM_PATTERNS as $itemtype => $pattern) {
                $id = (int) self::scalarText($value);
                if (preg_match($pattern, $key) === 1 && $id > 0 && !$itemExists($itemtype, $id)) {
                    $result['lines'][] = self::refused(self::SECTION_SETTINGS, $key, self::REASON_MISSING_ITEM, $value);

                    return;
                }
            }
        }
        $result['lines'][] = [
            'key'     => $name,
            'section' => self::SECTION_SETTINGS,
            'name'    => $key,
            'status'  => self::STATUS_CHANGE,
            'reason'  => '',
            'old'     => self::display($before),
            'new'     => self::display($value),
            'value'   => is_array($value) ? $value : self::scalarText($value),
        ];
    }

    /**
     * @param array{lines: list<array<string, mixed>>, unchanged: int, secrets_kept: int} $result
     * @param array<mixed> $content
     * @param array{size: int, matrix: array<mixed>, labels: array<mixed>} $risk
     */
    private static function compareRisk(array &$result, array $content, array $risk): void
    {
        $size = (int) $risk['size'];
        $sizeOk = true;
        foreach ($content as $key => $value) {
            $key = (string) $key;
            if ($key === 'size') {
                if ($value !== $size) {
                    // La taille change par l'écran dédié, qui réécrit les risques en place.
                    $sizeOk = false;
                    $result['lines'][] = self::refused(self::SECTION_RISK, 'size', self::REASON_SCALE_SIZE, $value);
                } else {
                    $result['unchanged']++;
                }
            } elseif (!in_array($key, ['matrix', 'labels'], true)) {
                $result['lines'][] = self::refused(
                    self::SECTION_RISK,
                    mb_substr($key, 0, 100),
                    self::REASON_UNKNOWN,
                    $value
                );
            }
        }
        if (array_key_exists('matrix', $content)) {
            $matrix = $content['matrix'];
            if (!$sizeOk) {
                $result['lines'][] = self::refused(self::SECTION_RISK, 'matrix', self::REASON_SCALE_SIZE, $matrix);
            } elseif (
                !is_array($matrix)
                || self::sorted(RiskScale::normalizeMatrix($matrix, $size)) !== self::sorted($matrix)
            ) {
                $result['lines'][] = self::refused(self::SECTION_RISK, 'matrix', self::REASON_INVALID, $matrix);
            } else {
                self::riskLine($result, 'matrix', $risk['matrix'], $matrix);
            }
        }
        if (array_key_exists('labels', $content)) {
            $labels = $content['labels'];
            if (!is_array($labels) || array_diff(array_keys($labels), ['probability', 'impact']) !== []) {
                $result['lines'][] = self::refused(self::SECTION_RISK, 'labels', self::REASON_INVALID, $labels);
            } else {
                $shaped = self::labelsShape($labels);
                if (self::sorted(RiskScale::sanitizeLabels($shaped)) !== self::sorted($shaped)) {
                    $result['lines'][] = self::refused(self::SECTION_RISK, 'labels', self::REASON_INVALID, $labels);
                } else {
                    self::riskLine($result, 'labels', self::labelsShape($risk['labels']), $shaped);
                }
            }
        }
    }

    /**
     * @param array{lines: list<array<string, mixed>>, unchanged: int, secrets_kept: int} $result
     * @param array<mixed> $before
     * @param array<mixed> $after
     */
    private static function riskLine(array &$result, string $name, array $before, array $after): void
    {
        if (self::sorted($before) === self::sorted($after)) {
            $result['unchanged']++;

            return;
        }
        $result['lines'][] = [
            'key'     => self::SECTION_RISK . '.' . $name,
            'section' => self::SECTION_RISK,
            'name'    => $name,
            'status'  => self::STATUS_CHANGE,
            'reason'  => '',
            'old'     => self::display(self::sorted($before)),
            'new'     => self::display(self::sorted($after)),
            'value'   => $after,
        ];
    }

    /**
     * @return array{key: string, section: string, name: string, status: string, reason: string, old: string,
     *     new: string, value: mixed}
     */
    private static function refused(string $section, string $name, string $reason, mixed $value): array
    {
        return [
            'key'     => $name === '' ? $section : $section . '.' . $name,
            'section' => $section,
            'name'    => $name,
            'status'  => self::STATUS_REFUSED,
            'reason'  => $reason,
            'old'     => '',
            'new'     => $value === null ? '' : self::display($value),
            'value'   => null,
        ];
    }

    /**
     * La valeur importée garde-t-elle la nature de la valeur en place ?
     */
    private static function validFor(string $key, string $current, mixed $value): bool
    {
        if ($value === self::SECRET_PLACEHOLDER) {
            return false;
        }
        $before = self::exportValue($current);
        if (is_array($before)) {
            return is_array($value);
        }
        if (is_array($value)) {
            // Une valeur vide en place n'a pas de nature connue : une liste ou une table est admise.
            return $current === '';
        }
        if (is_string($value) && (strlen($value) > self::MAX_TEXT || str_contains($value, "\0"))) {
            return false;
        }
        if (str_ends_with($key, '_enabled')) {
            return in_array($value, [0, 1, true, false, '0', '1'], true);
        }
        if (is_int($before) || is_float($before)) {
            return is_int($value) || is_float($value) || (is_string($value) && is_numeric($value));
        }

        return is_scalar($value) || $value === null;
    }

    /**
     * Valeur enregistrée (texte) rendue lisible dans le fichier : liste ou table pour du JSON,
     * nombre pour un nombre écrit sous sa forme canonique, texte sinon.
     */
    public static function exportValue(string $raw): mixed
    {
        $first = substr(ltrim($raw), 0, 1);
        if ($first === '[' || $first === '{') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return self::sorted($decoded);
            }
        }
        if (strlen($raw) <= 18 && preg_match('/^-?(0|[1-9]\d*)$/', $raw) === 1) {
            return (int) $raw;
        }
        if (preg_match('/^-?(0|[1-9]\d*)\.\d+$/', $raw) === 1 && (string) (float) $raw === $raw) {
            return (float) $raw;
        }

        return $raw;
    }

    /** Forme comparable d'une valeur : tables triées, scalaires en texte. */
    private static function canonical(mixed $value): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach (self::sorted($value) as $key => $item) {
                $out[$key] = is_array($item) ? self::canonical($item) : $item;
            }

            return $out;
        }

        return self::scalarText($value);
    }

    private static function scalarText(mixed $value): string
    {
        return match (true) {
            $value === null  => '',
            is_bool($value)  => $value ? '1' : '0',
            is_scalar($value) => (string) $value,
            default          => '',
        };
    }

    /**
     * Tables triées par clé, à tous les niveaux ; l'ordre d'une liste est gardé.
     *
     * @param array<mixed> $value
     * @return array<mixed>
     */
    public static function sorted(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sorted($item);
            }
        }
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }

    /**
     * @param array<mixed> $labels
     * @return array{probability: array<mixed>, impact: array<mixed>}
     */
    private static function labelsShape(array $labels): array
    {
        return [
            'impact'      => is_array($labels['impact'] ?? null) ? $labels['impact'] : [],
            'probability' => is_array($labels['probability'] ?? null) ? $labels['probability'] : [],
        ];
    }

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
}
