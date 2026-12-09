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

namespace GlpiPlugin\Grcmanager\Services\Policy;

/**
 * Issue #882 : blocs conditionnels dans le texte d'une politique. Règles pures, sans GLPI ni base de
 * données (testées seules : tests/Unit/Services/Policy/PolicyConditionalTextTest.php).
 *
 * Syntaxe volontairement fermée, jamais évaluée comme du code : un repère seul sur sa ligne ouvre le
 * bloc, un autre le ferme. Le bloc s'affiche si la condition est vraie (ou fausse, avec « not ») :
 *
 *     [[if framework:nis2]]
 *     Paragraphe affiché seulement si le référentiel NIS2 est activé.
 *     [[endif]]
 *
 *     [[if not connector:veeam]]
 *     Paragraphe affiché tant que le connecteur Veeam n'est pas configuré.
 *     [[endif]]
 *
 * Une condition est un type (framework, connector) et une clé, cherchés dans l'état fourni
 * (« framework:nis2 » => vrai ou faux). Une condition absente de l'état est inconnue : son bloc est
 * masqué et signalé à l'auteur. Les blocs peuvent s'imbriquer ; un repère orphelin est signalé et
 * n'est jamais affiché. Les repères disparaissent toujours du texte rendu.
 */
final class PolicyConditionalText
{
    public const TYPE_FRAMEWORK = 'framework';
    public const TYPE_CONNECTOR = 'connector';
    public const TYPES = [self::TYPE_FRAMEWORK, self::TYPE_CONNECTOR];

    /** Motif d'une clé de condition : celui des clés de référentiels et de connecteurs. */
    private const KEY = '[a-z0-9_]{1,64}';

    public const REASON_SHOWN = 'shown';
    public const REASON_HIDDEN = 'hidden';
    public const REASON_UNKNOWN = 'unknown';
    public const REASON_PARENT_HIDDEN = 'parent_hidden';

    public const ERROR_UNCLOSED = 'unclosed';
    public const ERROR_ORPHAN_END = 'orphan_end';

    /** Longueur de l'extrait d'un bloc montré à l'auteur. */
    private const EXCERPT_LENGTH = 120;

    /** Repère d'ouverture, tel que l'éditeur l'insère. */
    public static function openMarker(string $type, string $key, bool $negated = false): string
    {
        return '[[if ' . ($negated ? 'not ' : '') . $type . ':' . $key . ']]';
    }

    public static function closeMarker(): string
    {
        return '[[endif]]';
    }

    /** Identifiant d'une condition dans l'état : « framework:nis2 ». */
    public static function conditionId(string $type, string $key): string
    {
        return $type . ':' . $key;
    }

    /** Le texte contient-il au moins un repère ? */
    public static function hasMarkers(string $text): bool
    {
        return preg_match('/^[ \t]*\[\[[ \t]*(if|endif)\b/mi', $text) === 1;
    }

    /**
     * Lit une ligne : repère d'ouverture, de fermeture, ou texte.
     *
     * @return array{kind: 'open', type: string, key: string, negated: bool}|array{kind: 'close'}|array{kind: 'text'}
     */
    public static function parseLine(string $line): array
    {
        $line = trim($line);
        if (preg_match('/^\[\[\s*endif\s*\]\]$/i', $line) === 1) {
            return ['kind' => 'close'];
        }
        $pattern = '/^\[\[\s*if\s+(not\s+)?(' . implode('|', self::TYPES) . '):(' . self::KEY . ')\s*\]\]$/i';
        if (preg_match($pattern, $line, $match) === 1) {
            return [
                'kind'    => 'open',
                'type'    => strtolower($match[2]),
                'key'     => strtolower($match[3]),
                'negated' => trim($match[1]) !== '',
            ];
        }

        return ['kind' => 'text'];
    }

    /**
     * Rend le texte selon l'état des conditions.
     *
     * @param array<string, bool> $state condition (« framework:nis2 ») => vraie ou fausse
     * @return array{
     *     text: string,
     *     blocks: list<array{type: string, key: string, negated: bool, line: int, depth: int,
     *         shown: bool, reason: string, excerpt: string}>,
     *     errors: list<array{error: string, line: int}>
     * }
     */
    public static function render(string $text, array $state): array
    {
        $lines = explode("\n", str_replace("\r\n", "\n", $text));
        $out = [];
        $blocks = [];
        $errors = [];
        /** @var list<int> $stack index des blocs ouverts */
        $stack = [];
        foreach ($lines as $index => $line) {
            $parsed = self::parseLine($line);
            $visible = self::allShown($stack, $blocks);
            if ($parsed['kind'] === 'open') {
                $id = self::conditionId($parsed['type'], $parsed['key']);
                $known = array_key_exists($id, $state);
                $value = $known && $state[$id];
                $shown = $known && ($parsed['negated'] ? !$value : $value);
                $reason = !$visible
                    ? self::REASON_PARENT_HIDDEN
                    : (!$known ? self::REASON_UNKNOWN : ($shown ? self::REASON_SHOWN : self::REASON_HIDDEN));
                $blocks[] = [
                    'type'    => $parsed['type'],
                    'key'     => $parsed['key'],
                    'negated' => $parsed['negated'],
                    'line'    => $index + 1,
                    'depth'   => count($stack),
                    'shown'   => $visible && $shown,
                    'reason'  => $reason,
                    'excerpt' => '',
                    // Valeur brute, gardée pour la raison affichée (condition réalisée ou non).
                    'own'     => $shown,
                ];
                $stack[] = count($blocks) - 1;
                continue;
            }
            if ($parsed['kind'] === 'close') {
                if ($stack === []) {
                    $errors[] = ['error' => self::ERROR_ORPHAN_END, 'line' => $index + 1];
                } else {
                    array_pop($stack);
                }
                continue;
            }
            foreach ($stack as $open) {
                if ($blocks[$open]['excerpt'] === '' && trim($line) !== '') {
                    $blocks[$open]['excerpt'] = self::excerpt($line);
                }
            }
            if ($visible) {
                $out[] = $line;
            }
        }
        foreach ($stack as $open) {
            $errors[] = ['error' => self::ERROR_UNCLOSED, 'line' => $blocks[$open]['line']];
        }
        foreach ($blocks as &$block) {
            unset($block['own']);
        }
        unset($block);

        return [
            'text'   => self::tidy(implode("\n", $out)),
            'blocks' => $blocks,
            'errors' => $errors,
        ];
    }

    /**
     * Texte rendu seul.
     *
     * @param array<string, bool> $state
     */
    public static function renderText(string $text, array $state): string
    {
        return self::hasMarkers($text) ? self::render($text, $state)['text'] : $text;
    }

    /**
     * Conditions citées par le texte (identifiants « type:clé », sans doublon, dans l'ordre).
     *
     * @return list<string>
     */
    public static function conditions(string $text): array
    {
        $ids = [];
        foreach (explode("\n", str_replace("\r\n", "\n", $text)) as $line) {
            $parsed = self::parseLine($line);
            if ($parsed['kind'] === 'open') {
                $ids[] = self::conditionId($parsed['type'], $parsed['key']);
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param list<int> $stack
     * @param list<array<string, mixed>> $blocks
     */
    private static function allShown(array $stack, array $blocks): bool
    {
        foreach ($stack as $open) {
            if (empty($blocks[$open]['own'])) {
                return false;
            }
        }

        return true;
    }

    private static function excerpt(string $line): string
    {
        $line = trim($line);

        return mb_strlen($line) > self::EXCERPT_LENGTH ? mb_substr($line, 0, self::EXCERPT_LENGTH - 3) . '...' : $line;
    }

    /** Un bloc retiré ne laisse pas de trou : au plus une ligne vide entre deux paragraphes. */
    private static function tidy(string $text): string
    {
        return trim((string) preg_replace("/\n[ \t]*(\n[ \t]*)+\n/", "\n\n", $text));
    }
}
