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

namespace GlpiPlugin\Grcmanager\Services\Sbom;

/**
 * Issue #1446 : lecture d'une expression de licence SPDX, selon l'annexe D « SPDX license
 * expressions » de la spécification SPDX 2.3
 * (https://spdx.github.io/spdx-spec/v2.3/SPDX-license-expressions/) :
 *
 * - D.1 : grammaire ABNF (idstring, license-ref « [DocumentRef-x:]LicenseRef-y », « + » collé à
 *   l'identifiant, « WITH » dont l'opérande gauche est une expression simple et l'opérande droit un
 *   identifiant d'exception, « AND », « OR », parenthèses) ;
 * - D.2 : opérateurs AND, OR et WITH en majuscules (casse respectée), identifiants comparés sans
 *   tenir compte de la casse ;
 * - D.4.5 : priorité « + », puis WITH, puis AND, puis OR ; les parenthèses changent l'ordre.
 *
 * Résultat : un arbre de nœuds
 * - ['type' => 'license', 'id' => forme canonique ou texte lu, 'known' => bool, 'ref' => bool,
 *   'plus' => bool, 'exception' => forme canonique ou texte lu ou '', 'exception_known' => bool] ;
 * - ['type' => 'and'|'or', 'args' => list<nœud>].
 * Une expression qui ne respecte pas la grammaire donne null (aucune supposition).
 */
final class SpdxExpression
{
    /** Garde-fous : une expression de SBOM ne dépasse jamais ces tailles en pratique. */
    public const MAX_LENGTH = 2000;
    public const MAX_TOKENS = 400;
    public const MAX_DEPTH = 32;

    /** idstring = 1*(ALPHA / DIGIT / "-" / "." ) (annexe D.1). */
    private const IDSTRING = '[A-Za-z0-9.\-]+';

    /** @var list<string> */
    private array $tokens = [];

    private int $position = 0;

    /**
     * @return array<string, mixed>|null
     */
    public static function parse(string $expression): ?array
    {
        $expression = trim($expression);
        if ($expression === '' || strlen($expression) > self::MAX_LENGTH) {
            return null;
        }
        $parser = new self();
        $tokens = self::tokenize($expression);
        if ($tokens === null || count($tokens) > self::MAX_TOKENS) {
            return null;
        }
        $parser->tokens = $tokens;
        $tree = $parser->orExpression(0);
        if ($tree === null || $parser->position !== count($tokens)) {
            return null;
        }

        return $tree;
    }

    /**
     * Découpe en jetons : parenthèses, et mots séparés par des blancs ou des parenthèses (D.1 : blanc
     * obligatoire autour de WITH, blanc ou parenthèse autour de AND et OR).
     *
     * @return list<string>|null
     */
    private static function tokenize(string $expression): ?array
    {
        if (preg_match_all('/\(|\)|[^\s()]+/', $expression, $matches) === false) {
            return null;
        }

        return array_values($matches[0]);
    }

    private function peek(): ?string
    {
        return $this->tokens[$this->position] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function orExpression(int $depth): ?array
    {
        return $this->binary('OR', 'or', fn (): ?array => $this->andExpression($depth));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function andExpression(int $depth): ?array
    {
        return $this->binary('AND', 'and', fn (): ?array => $this->withExpression($depth));
    }

    /**
     * @param callable(): (array<string, mixed>|null) $operand
     * @return array<string, mixed>|null
     */
    private function binary(string $operator, string $type, callable $operand): ?array
    {
        $first = $operand();
        if ($first === null) {
            return null;
        }
        $args = [$first];
        while ($this->peek() === $operator) {
            $this->position++;
            $next = $operand();
            if ($next === null) {
                return null;
            }
            $args[] = $next;
        }

        return count($args) === 1 ? $first : ['type' => $type, 'args' => $args];
    }

    /**
     * simple-expression [ "WITH" license-exception-id ] ou "(" compound-expression ")".
     *
     * @return array<string, mixed>|null
     */
    private function withExpression(int $depth): ?array
    {
        $token = $this->peek();
        if ($token === null) {
            return null;
        }
        if ($token === '(') {
            if ($depth >= self::MAX_DEPTH) {
                return null;
            }
            $this->position++;
            $inner = $this->orExpression($depth + 1);
            if ($inner === null || $this->peek() !== ')') {
                return null;
            }
            $this->position++;

            // D.4.4 : l'opérande gauche de WITH est une expression simple, jamais un groupe.
            return $this->peek() === 'WITH' ? null : $inner;
        }
        $leaf = self::simple($token);
        if ($leaf === null) {
            return null;
        }
        $this->position++;
        if ($this->peek() === 'WITH') {
            $this->position++;
            $exception = $this->peek();
            // Une référence LicenseRef ne prend pas d'exception (D.4.4 : utiliser une seule référence).
            if ($exception === null || $leaf['ref'] || !self::isIdstring($exception)) {
                return null;
            }
            $this->position++;
            $canonical = SpdxLicenseList::canonicalException($exception);
            $leaf['exception'] = $canonical ?? $exception;
            $leaf['exception_known'] = $canonical !== null;
        }

        return $leaf;
    }

    /**
     * license-id, license-id "+" ou license-ref (D.1, D.3).
     *
     * @return array<string, mixed>|null
     */
    private static function simple(string $token): ?array
    {
        if (in_array($token, ['AND', 'OR', 'WITH', ')'], true)) {
            return null;
        }
        $leaf = ['type' => 'license', 'id' => $token, 'known' => false, 'ref' => false, 'plus' => false,
            'exception' => '', 'exception_known' => false];
        if (preg_match('/^(DocumentRef-' . self::IDSTRING . ':)?LicenseRef-' . self::IDSTRING . '$/', $token) === 1) {
            $leaf['ref'] = true;

            return $leaf;
        }
        $plus = str_ends_with($token, '+');
        $id = $plus ? substr($token, 0, -1) : $token;
        if (!self::isIdstring($id)) {
            return null;
        }
        $canonical = SpdxLicenseList::canonicalLicense($id);
        $leaf['id'] = $canonical ?? $id;
        $leaf['known'] = $canonical !== null;
        $leaf['plus'] = $plus;

        return $leaf;
    }

    private static function isIdstring(string $value): bool
    {
        return preg_match('/^' . self::IDSTRING . '$/', $value) === 1;
    }

    /**
     * Texte d'une feuille, forme canonique (« GPL-2.0-or-later WITH Bison-exception-2.2 »).
     *
     * @param array<string, mixed> $leaf
     */
    public static function leafText(array $leaf): string
    {
        $text = (string) $leaf['id'] . (!empty($leaf['plus']) ? '+' : '');

        return (string) ($leaf['exception'] ?? '') !== '' ? $text . ' WITH ' . $leaf['exception'] : $text;
    }
}
