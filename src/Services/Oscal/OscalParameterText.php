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
 * Issue #1873 : paramètres d'un catalogue OSCAL insérés dans ses textes, sans dépendance à GLPI.
 *
 * Un texte OSCAL cite un paramètre par « {{ insert: param, <id> }} » (écriture Markdown, seule
 * présente ici : OscalDocumentReader y ramène le XML). Sources officielles (NIST) :
 * - insertion : https://pages.nist.gov/metaschema/specification/datatypes/#parameter-insertion ;
 * - paramètre (« values », « select », « label ») :
 *   https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/catalog/json-reference/ : « label » est
 *   le texte à afficher à la place d'une valeur quand aucune n'est fixée.
 *
 * Texte obtenu :
 * - valeurs fixées par le catalogue : la valeur, plusieurs valeurs séparées par « , » ;
 * - aucune valeur : entre crochets, car il reste à la fixer, le libellé et les choix proposés
 *   (« | » : un seul choix, « ; » : plusieurs, comme OscalProfileImport), sinon l'identifiant ;
 * - paramètre inconnu, autre objet inséré ou paramètre qui se cite lui-même : [identifiant].
 *
 * La spécification ne fixe ni les crochets ni les séparateurs : c'est la présentation du plugin.
 * Le résultat reste du texte brut, échappé à l'affichage.
 */
final class OscalParameterText
{
    /** Longueur maximale du texte d'un paramètre, imbrications comprises. */
    public const MAX_LENGTH = 1000;

    /** Nombre maximal de paramètres imbriqués les uns dans les autres. */
    public const MAX_DEPTH = 16;

    private const INSERT = '/\{\{\s*insert:\s*([^\s{},]+)\s*,\s*([^\s{},]+)\s*\}\}/u';

    /** @var array<string, \stdClass> identifiant => paramètre du catalogue */
    private array $params = [];

    /** @var array<string, string> textes déjà calculés : chaque paramètre n'est lu qu'une fois */
    private array $texts = [];

    /** @var array<string, true> paramètres en cours de lecture (références circulaires) */
    private array $open = [];

    /** Paramètres du catalogue, de ses groupes et de ses mesures (un texte peut citer ceux d'une autre). */
    public function __construct(\stdClass $catalog)
    {
        $this->collect($catalog);
    }

    /** Texte dont chaque insertion est remplacée ; un texte sans insertion est rendu tel quel. */
    public function render(string $text): string
    {
        if (!str_contains($text, '{{')) {
            return $text;
        }

        return (string) preg_replace_callback(
            self::INSERT,
            fn (array $match): string => $match[1] === 'param'
                ? $this->parameter($match[2]) : '[' . $match[2] . ']',
            $text
        );
    }

    /**
     * Texte limité à $length caractères avant et après remplacement : une insertion coupée par la
     * limite est retirée, jamais laissée à moitié.
     */
    public function renderLimited(string $text, int $length): string
    {
        if (mb_strlen($text) > $length) {
            $text = (string) preg_replace('/\{\{[^{}]*\}?\z/u', '', mb_substr($text, 0, $length));
        }

        return mb_substr($this->render($text), 0, $length);
    }

    private function collect(\stdClass $node): void
    {
        foreach ((array) ($node->params ?? []) as $param) {
            if ($param instanceof \stdClass && is_string($param->id ?? null)) {
                $this->params[$param->id] ??= $param;
            }
        }
        foreach (['groups', 'controls'] as $children) {
            foreach ((array) ($node->{$children} ?? []) as $child) {
                if ($child instanceof \stdClass) {
                    $this->collect($child);
                }
            }
        }
    }

    private function parameter(string $id): string
    {
        if (isset($this->texts[$id])) {
            return $this->texts[$id];
        }
        $param = $this->params[$id] ?? null;
        if ($param === null || isset($this->open[$id]) || count($this->open) >= self::MAX_DEPTH) {
            return '[' . $id . ']';
        }
        $this->open[$id] = true;
        $values = $this->lines($param->values ?? []);
        if ($values !== []) {
            $text = mb_substr(implode(', ', $values), 0, self::MAX_LENGTH);
        } else {
            $select = ($param->select ?? null) instanceof \stdClass ? $param->select : new \stdClass();
            $separator = ($select->{'how-many'} ?? '') === 'one-or-more' ? ' ; ' : ' | ';
            $label = implode('', $this->lines([$param->label ?? '']));
            $choices = implode($separator, $this->lines($select->choice ?? []));
            $text = implode(' : ', array_filter([$label, $choices], static fn (string $part): bool => $part !== ''));
            $text = '[' . mb_substr($text !== '' ? $text : $id, 0, self::MAX_LENGTH) . ']';
        }
        unset($this->open[$id]);

        return $this->texts[$id] = $text;
    }

    /**
     * Textes non vides, sur une ligne, insertions remplacées.
     *
     * @return list<string>
     */
    private function lines(mixed $texts): array
    {
        $lines = [];
        foreach ((array) $texts as $text) {
            $line = is_string($text)
                ? $this->renderLimited(OscalBuilder::line($text, ''), self::MAX_LENGTH) : '';
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }
}
