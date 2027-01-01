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

use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCsv;
use GlpiPlugin\Grcmanager\Services\Grundschutz\GrundschutzProperties;

/**
 * Issue #1369 : lecture d'un catalogue OSCAL 1.2.3 (JSON, et XML ou YAML depuis l'issue #1432,
 * OscalDocumentReader) pour en faire un référentiel personnalisé,
 * sans dépendance à GLPI (testée unitairement). Le document est validé contre le schéma officiel du
 * NIST avant d'être lu ; un document invalide ne donne aucune ligne.
 *
 * Correspondance (modèle catalogue, https://pages.nist.gov/OSCAL-Reference/models/v1.2.3/catalog/) :
 * - code : propriété « label » de la mesure si elle existe (libellé affiché), sinon son « id » ;
 * - thème : intitulé du groupe le plus proche ; intitulé : « title » de la mesure ;
 * - description : texte (« prose ») des parties « statement » de la mesure ;
 * - Annexe A : liens « #<id> » vers une mesure de l'Annexe A, au format des identifiants de l'export
" *   (OscalBuilder::controlId, issue #884). Un export du plugin se réimporte donc à l'identique.
 * - issue #1382 : identifiant OSCAL de la mesure, de sa mesure parente et de ses paramètres (« params »,
 *   identifiant et libellé), gardés pour appliquer ensuite un profil OSCAL (OscalProfileImport).
 * - issue #1873 : les paramètres cités dans les textes y sont remplacés par leur valeur ou leur
 *   libellé (OscalParameterText). Les propriétés d'un éditeur (niveau, catégorie d'objets...) n'ont pas de
 *   nom commun dans OSCAL : seules celles du BSI sont reprises, reconnues à leur espace de noms
 *   (GrundschutzProperties), avec le groupe de premier niveau comme module.
 * Les mesures imbriquées (améliorations) deviennent des exigences à part entière, avec le thème de
 * leur groupe. Le contenu n'est jamais interprété : du texte, échappé à l'affichage.
 */
final class OscalCatalogImport
{
    /** Profondeur maximale du JSON (json_decode) : bien au-delà d'un catalogue réel. */
    public const MAX_JSON_DEPTH = 64;

    /**
     * Espace de noms des propriétés OSCAL du NIST. Issue #1498 : identifiant comparé tel quel,
     * imposé par la norme, jamais appelé (aucune requête réseau).
     */
    private const NIST_PROP_NAMESPACE = 'http://csrc.nist.gov/ns/oscal'; // NOSONAR : espace de noms

    /** Imbrication maximale des groupes et mesures. */
    public const MAX_NESTING = 16;

    /** Longueur maximale de la description d'une exigence. */
    public const MAX_DESCRIPTION_LENGTH = 20000;

    // Raisons de rejet propres à OSCAL (traduites par l'écran d'import).
    public const ERROR_INVALID_JSON = 'oscal_invalid_json';
    public const ERROR_NOT_CATALOG = 'oscal_not_catalog';
    public const ERROR_SCHEMA = 'oscal_schema';
    public const ERROR_TOO_DEEP = 'oscal_too_deep';
    /** Issue #1382 : un profil envoyé à la place d'un catalogue. */
    public const ERROR_IS_PROFILE = 'oscal_is_profile';

    /** Le contenu ressemble-t-il à un document JSON (et non à un CSV) ? */
    public static function looksLikeJson(string $content): bool
    {
        return OscalDocumentReader::detect($content) === OscalDocumentReader::FORMAT_JSON;
    }

    /**
     * Issue #1432 : le fichier est-il un document OSCAL (JSON, XML ou YAML) plutôt qu'un CSV ?
     * Reconnu au contenu, puis à l'extension.
     */
    public static function looksLikeOscal(string $content, string $filename = ''): bool
    {
        return OscalDocumentReader::detect($content, $filename) !== '';
    }

    /**
     * @param list<string> $annexACodes codes connus de l'Annexe A (« A.5.1 »)
     * @return array{title: string, version: string,
     *     rows: list<array{line: int, code: string, theme: string, title: string,
     *     description: string, annex_a: list<string>, oscal_id: string, oscal_parent: string,
     *     oscal_params: string, module?: string, obligation?: string, security_level?: string,
     *     target_categories?: string}>,
     *     errors: list<array{line: int, code: string, reason: string, detail: string}>}
     */
    public static function parse(string $content, array $annexACodes, string $filename = ''): array
    {
        $result = ['title' => '', 'version' => '', 'rows' => [], 'errors' => []];
        // Issue #1432 : JSON, XML ou YAML, reconnu au contenu et validé contre le schéma officiel.
        $read = OscalDocumentReader::read($content, $filename);
        if ($read['error'] !== '') {
            $result['errors'][] = self::error(0, '', $read['error']);

            return $result;
        }
        if ($read['model'] !== OscalBuilder::MODEL_CATALOG) {
            $isProfile = $read['model'] === OscalBuilder::MODEL_PROFILE;
            $result['errors'][] = self::error(0, '', $isProfile ? self::ERROR_IS_PROFILE : self::ERROR_NOT_CATALOG);

            return $result;
        }
        // Validation complète avant toute lecture : rien n'est retenu d'un document invalide.
        if ($read['schema'] !== []) {
            foreach ($read['schema'] as $message) {
                $result['errors'][] = self::error(0, '', self::ERROR_SCHEMA, mb_substr($message, 0, 500));
            }

            return $result;
        }
        $document = $read['document'];
        if ($document === null) {
            $result['errors'][] = self::error(0, '', self::ERROR_NOT_CATALOG);

            return $result;
        }
        $catalog = $document->catalog;
        $result['title'] = mb_substr(OscalBuilder::line((string) ($catalog->metadata->title ?? ''), ''), 0, 255);
        $result['version'] = mb_substr(OscalBuilder::line((string) ($catalog->metadata->version ?? ''), ''), 0, 255);

        $annexA = [];
        foreach ($annexACodes as $annexCode) {
            $annexA[OscalBuilder::controlId(OscalBuilder::ANNEX_A, $annexCode)] = $annexCode;
        }
        $state = ['rows' => [], 'errors' => [], 'seen' => [], 'position' => 0, 'stop' => false, 'module' => ''];
        self::walk($catalog, '', '', 0, $annexA, new OscalParameterText($catalog), $state);
        $result['rows'] = $state['rows'];
        $result['errors'] = $state['errors'];

        return $result;
    }

    /**
     * Parcours d'un nœud (catalogue, groupe ou mesure) : ses mesures, puis ses groupes.
     *
     * @param array<string, string> $annexA identifiant OSCAL de l'Annexe A => code
     * @param array{rows: list<array<string, mixed>>, errors: list<array<string, mixed>>,
     *     seen: array<string, int>, position: int, stop: bool, module: string} $state
     */
    private static function walk(
        \stdClass $node,
        string $theme,
        string $parent,
        int $depth,
        array $annexA,
        OscalParameterText $texts,
        array &$state
    ): void {
        if ($state['stop']) {
            return;
        }
        if ($depth > self::MAX_NESTING) {
            $state['errors'][] = self::error($state['position'], '', self::ERROR_TOO_DEEP);
            $state['stop'] = true;

            return;
        }
        foreach ((array) ($node->controls ?? []) as $control) {
            if (!$control instanceof \stdClass || $state['stop']) {
                continue;
            }
            self::control($control, $theme, $parent, $annexA, $texts, $state);
            self::walk($control, $theme, (string) ($control->id ?? ''), $depth + 1, $annexA, $texts, $state);
        }
        foreach ((array) ($node->groups ?? []) as $group) {
            if ($group instanceof \stdClass) {
                $title = $texts->renderLimited(OscalBuilder::line((string) ($group->title ?? ''), ''), 255);
                if ($depth === 0) {
                    $label = OscalBuilder::line(self::label($group), '');
                    $state['module'] = $label === ($group->id ?? '') ? $title : trim($label . ' ' . $title);
                }
                self::walk($group, $title, '', $depth + 1, $annexA, $texts, $state);
            }
        }
    }

    /**
     * Une mesure : ligne retenue ou rejet motivé (même format que l'import CSV).
     *
     * @param array<string, string> $annexA
     * @param array{rows: list<array<string, mixed>>, errors: list<array<string, mixed>>,
     *     seen: array<string, int>, position: int, stop: bool, module: string} $state
     */
    private static function control(
        \stdClass $control,
        string $theme,
        string $parent,
        array $annexA,
        OscalParameterText $texts,
        array &$state
    ): void {
        $position = ++$state['position'];
        if (count($state['rows']) >= CustomFrameworkCsv::MAX_ROWS) {
            $state['errors'][] = self::error(
                $position,
                '',
                CustomFrameworkCsv::ERROR_TOO_MANY_ROWS,
                (string) CustomFrameworkCsv::MAX_ROWS
            );
            $state['stop'] = true;

            return;
        }
        $code = OscalBuilder::line(self::label($control), '');
        if (mb_strlen($code) > CustomFrameworkCsv::MAX_CODE_LENGTH) {
            $state['errors'][] = self::error(
                $position,
                mb_substr($code, 0, CustomFrameworkCsv::MAX_CODE_LENGTH),
                CustomFrameworkCsv::ERROR_CODE_TOO_LONG
            );

            return;
        }
        $key = mb_strtolower($code);
        if (isset($state['seen'][$key])) {
            $state['errors'][] = self::error(
                $position,
                $code,
                CustomFrameworkCsv::ERROR_DUPLICATE_CODE,
                (string) $state['seen'][$key]
            );

            return;
        }
        $mapped = [];
        foreach ((array) ($control->links ?? []) as $link) {
            $href = $link instanceof \stdClass ? (string) ($link->href ?? '') : '';
            if (str_starts_with($href, '#') && isset($annexA[substr($href, 1)])) {
                $mapped[$annexA[substr($href, 1)]] = true;
            }
        }
        $state['seen'][$key] = $position;
        $state['rows'][] = [
            'line'        => $position,
            'code'        => $code,
            'theme'       => $theme,
            'title'       => $texts->renderLimited(OscalBuilder::line((string) ($control->title ?? ''), $code), 255),
            'description' => $texts->renderLimited(
                trim(implode("\n\n", self::statements((array) ($control->parts ?? []), 0))),
                self::MAX_DESCRIPTION_LENGTH
            ),
            'annex_a'     => array_keys($mapped),
            'oscal_id'     => mb_substr((string) ($control->id ?? ''), 0, 255),
            'oscal_parent' => mb_substr($parent, 0, 255),
            'oscal_params' => self::params($control, $texts),
        ] + GrundschutzProperties::read($control, $state['module']);
    }

    /**
     * Paramètres de la mesure (identifiant => libellé), en JSON ; vide sans paramètre.
     */
    private static function params(\stdClass $control, OscalParameterText $texts): string
    {
        $params = [];
        foreach ((array) ($control->params ?? []) as $param) {
            if (!$param instanceof \stdClass || trim((string) ($param->id ?? '')) === '') {
                continue;
            }
            $params[(string) $param->id] = $texts->renderLimited(
                OscalBuilder::line((string) ($param->label ?? ''), ''),
                255
            );
        }

        return $params === [] ? '' : (string) json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Libellé affiché de la mesure (propriété « label »), sinon son identifiant. */
    private static function label(\stdClass $control): string
    {
        foreach ((array) ($control->props ?? []) as $prop) {
            if (
                $prop instanceof \stdClass && ($prop->name ?? '') === 'label'
                && (!isset($prop->ns) || $prop->ns === self::NIST_PROP_NAMESPACE)
                && trim((string) ($prop->value ?? '')) !== ''
            ) {
                return (string) $prop->value;
            }
        }

        return (string) ($control->id ?? '');
    }

    /**
     * Texte des parties « statement » (et de leurs sous-parties), dans l'ordre du document.
     *
     * @param array<mixed> $parts
     * @return list<string>
     */
    private static function statements(array $parts, int $depth, bool $inStatement = false): array
    {
        if ($depth > self::MAX_NESTING) {
            return [];
        }
        $texts = [];
        foreach ($parts as $part) {
            if (!$part instanceof \stdClass) {
                continue;
            }
            $statement = $inStatement || ($part->name ?? '') === 'statement';
            if ($statement && trim((string) ($part->prose ?? '')) !== '') {
                $texts[] = trim((string) $part->prose);
            }
            array_push($texts, ...self::statements((array) ($part->parts ?? []), $depth + 1, $statement));
        }

        return $texts;
    }

    /**
     * @return array{line: int, code: string, reason: string, detail: string}
     */
    private static function error(int $line, string $code, string $reason, string $detail = ''): array
    {
        return ['line' => $line, 'code' => $code, 'reason' => $reason, 'detail' => $detail];
    }
}
