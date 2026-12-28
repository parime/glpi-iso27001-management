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

namespace GlpiPlugin\Grcmanager\Services\Ccm;

use GlpiPlugin\Grcmanager\Services\Acn\NationalRegisterRules;
use GlpiPlugin\Grcmanager\Services\Maturity\MaturityScore;
use GlpiPlugin\Grcmanager\Services\Risk\WeightedQuestionnaire;

/**
 * Issue #1875 : règles du registre des réponses CCM / CAIQ (Cloud Security Alliance). PHP pur.
 *
 * Licence : la version gratuite de la CCM est réservée à la référence interne ; l'utiliser, elle ou sa
 * structure, dans un produit demande une licence, et elle ne peut être ni modifiée ni redistribuée
 * (https://cloudsecurityalliance.org/artifacts/ccm-aicm-licensing-faq, FAQ du 13/03/2026). Aucun
 * identifiant, intitulé ni question n'est donc écrit ici ni ailleurs dans le plugin : tout vient du
 * catalogue OSCAL que la personne importe elle-même en référentiel personnalisé (OscalCatalogImport).
 *
 * Structure lue dans ce catalogue (paquet officiel « machine readable bundle », fichier OSCAL 1.2.3) :
 * groupe = domaine, mesure = contrôle, mesures imbriquées = questions du contrôle.
 */
final class CcmRules implements NationalRegisterRules
{
    /** Cadre du réglage dans l'onglet Référentiels de la configuration. */
    public const CONFIG_ANCHOR = 'grcmanager-ccm';

    /** Pages officielles. */
    public const LICENCE_URL = 'https://cloudsecurityalliance.org/artifacts/ccm-aicm-licensing-faq';
    public const BUNDLE_URL = 'https://cloudsecurityalliance.org/artifacts/ccm-machine-readable-bundle-json-yaml-oscal';
    public const MATRIX_URL = 'https://cloudsecurityalliance.org/artifacts/cloud-controls-matrix-v4-1';

    /** Modèle de service évalué par l'entité (catégorie du registre). */
    public const MODELS = ['iaas' => 'IaaS', 'paas' => 'PaaS', 'saas' => 'SaaS'];

    public const ANSWER_NONE = '';
    public const ANSWER_YES = 'yes';
    public const ANSWER_NO = 'no';
    public const ANSWER_NA = 'na';
    public const ANSWERS = [self::ANSWER_NONE, self::ANSWER_YES, self::ANSWER_NO, self::ANSWER_NA];

    /** Qui met en œuvre la mesure. */
    public const OWNERSHIPS = [
        '', 'provider', 'customer', 'subcontractor', 'shared_customer', 'shared_subcontractor', 'undetermined',
    ];

    /** Textes saisis sur une fiche. */
    public const TEXTS = ['implementation', 'customer_duties', 'comment'];

    public static function normalizeCategory(mixed $value): string
    {
        return is_string($value) && isset(self::MODELS[$value]) ? $value : '';
    }

    /** Le catalogue vient de la base : le tri par question est fait par CcmRegister. */
    public static function inCatalog(array $rows, string $category): array
    {
        return self::normalizeCategory($category) === '' ? [] : $rows;
    }

    public static function registerEntity(array $chain, array $categories): ?int
    {
        $withRegister = array_filter(
            $chain,
            static fn (int $entityId): bool => self::normalizeCategory($categories[$entityId] ?? '') !== ''
        );

        return $withRegister === [] ? null : reset($withRegister);
    }

    // ------------------------------------------------------------------
    // Catalogue importé
    // ------------------------------------------------------------------

    /**
     * Questions du catalogue importé, dans son ordre. Un contrôle sans question est lui-même la question.
     *
     * @param list<array<string, mixed>> $requirements exigences du référentiel personnalisé : code, theme,
     *     title, description, oscal_id, oscal_parent, is_removed
     * @return array<string, array{code: string, control: string, title: string, domain: string,
     *     domain_title: string, specification: string, question: string}>
     */
    public static function items(array $requirements): array
    {
        $controls = [];
        $questions = [];
        foreach ($requirements as $row) {
            if ((int) ($row['is_removed'] ?? 0) === 1) {
                continue;
            }
            $parent = (string) ($row['oscal_parent'] ?? '');
            if ($parent === '') {
                $controls[] = $row;
            } else {
                $questions[$parent][] = $row;
            }
        }
        $items = [];
        foreach ($controls as $control) {
            $code = (string) $control['code'];
            $common = [
                'control'       => $code,
                'title'         => (string) $control['title'],
                'domain'        => self::domainOf($code),
                'domain_title'  => (string) $control['theme'],
                'specification' => (string) ($control['description'] ?? ''),
            ];
            $children = $questions[(string) ($control['oscal_id'] ?? '')] ?? [];
            foreach ($children === [] ? [['code' => $code]] : $children as $question) {
                $items[(string) $question['code']] = [
                    'code'     => (string) $question['code'],
                    'question' => (string) ($question['description'] ?? ''),
                ] + $common;
            }
        }

        return $items;
    }

    /** Domaine d'un contrôle : ce qui précède son numéro. '' si le code n'a pas cette forme. */
    public static function domainOf(string $control): string
    {
        return preg_match('/^(\S+)-\d+$/', $control, $match) === 1 ? $match[1] : '';
    }

    /**
     * Le référentiel a-t-il la structure du catalogue OSCAL de la CCM : des contrôles rangés par domaine,
     * numérotés, et des questions rattachées, numérotées d'après leur contrôle ?
     *
     * @param list<array<string, mixed>> $requirements voir items()
     */
    public static function isCcm(array $requirements): bool
    {
        $questions = 0;
        foreach (self::items($requirements) as $code => $item) {
            if ($item['domain'] === '' || $item['domain_title'] === '') {
                return false;
            }
            if ($code === $item['control']) {
                continue;
            }
            if (!str_starts_with($code, $item['control'] . '.')) {
                return false;
            }
            $questions++;
        }

        return $questions > 0;
    }

    // ------------------------------------------------------------------
    // Réponses
    // ------------------------------------------------------------------

    public static function normalizeAnswer(mixed $value): string
    {
        return is_string($value) && in_array($value, self::ANSWERS, true) ? $value : self::ANSWER_NONE;
    }

    public static function normalizeOwnership(mixed $value): string
    {
        return is_string($value) && in_array($value, self::OWNERSHIPS, true) ? $value : '';
    }

    /**
     * Saisie nettoyée, champs présents seulement. Une question sans objet n'a pas de responsable : le
     * questionnaire officiel demande alors de laisser cette colonne vide.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $current valeurs enregistrées
     * @return array<string, mixed>
     */
    public static function clean(array $input, array $current): array
    {
        if (array_key_exists('answer', $input)) {
            $input['answer'] = self::normalizeAnswer($input['answer']);
        }
        if (array_key_exists('ownership', $input)) {
            $input['ownership'] = self::normalizeOwnership($input['ownership']);
        }
        foreach (self::TEXTS as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = WeightedQuestionnaire::cleanText($input[$field]);
            }
        }
        if (self::normalizeAnswer($input['answer'] ?? $current['answer'] ?? '') === self::ANSWER_NA) {
            $input['ownership'] = '';
        }

        return $input;
    }

    /**
     * Une question déclarée sans objet doit dire pourquoi.
     *
     * @param array<string, mixed> $fields valeurs saisies, sinon enregistrées
     */
    public static function needsReason(array $fields): bool
    {
        return self::normalizeAnswer($fields['answer'] ?? '') === self::ANSWER_NA
            && trim((string) ($fields['implementation'] ?? '')) === '';
    }

    /**
     * Ce qu'une ligne du tableau change vraiment : une valeur telle qu'affichée n'écrase pas la saisie
     * faite entre-temps par une autre personne.
     *
     * @param array<mixed> $submitted answer, ownership
     * @param array<mixed> $shown les mêmes, telles que la page les affichait
     * @param array<string, mixed> $stored fiche enregistrée
     * @return array<string, string>
     */
    public static function changes(array $submitted, array $shown, array $stored): array
    {
        $changes = [];
        foreach (['answer' => self::ANSWERS, 'ownership' => self::OWNERSHIPS] as $field => $allowed) {
            $value = $submitted[$field] ?? null;
            if (
                in_array($value, $allowed, true)
                && $value !== ($shown[$field] ?? null)
                && $value !== ($stored[$field] ?? '')
            ) {
                $changes[$field] = $value;
            }
        }

        return $changes;
    }

    /** @param array<string, mixed> $row */
    public static function isOverdue(array $row, string $today): bool
    {
        $due = (string) ($row['due_date'] ?? '');

        return $due !== '' && $due < $today
            && in_array(self::normalizeAnswer($row['answer'] ?? ''), [self::ANSWER_NONE, self::ANSWER_NO], true);
    }

    /**
     * Synthèse : nombre de réponses par valeur, taux de réponse, réponses sans responsable de la mesure,
     * échéances dépassées.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{total: int, answered: int, yes: int, no: int, na: int, rate: float|null,
     *     without_ownership: int, overdue: int}
     */
    public static function summary(array $rows, string $today): array
    {
        $count = array_fill_keys(self::ANSWERS, 0);
        $withoutOwnership = 0;
        $overdue = 0;
        foreach ($rows as $row) {
            $answer = self::normalizeAnswer($row['answer'] ?? '');
            $count[$answer]++;
            $expected = in_array($answer, [self::ANSWER_YES, self::ANSWER_NO], true);
            $withoutOwnership += $expected && (string) ($row['ownership'] ?? '') === '' ? 1 : 0;
            $overdue += self::isOverdue($row, $today) ? 1 : 0;
        }
        $total = count($rows);
        $answered = $total - $count[self::ANSWER_NONE];

        return [
            'total'             => $total,
            'answered'          => $answered,
            'yes'               => $count[self::ANSWER_YES],
            'no'                => $count[self::ANSWER_NO],
            'na'                => $count[self::ANSWER_NA],
            'rate'              => MaturityScore::rate($answered, $total),
            'without_ownership' => $withoutOwnership,
            'overdue'           => $overdue,
        ];
    }

    /**
     * Codes des questions des domaines choisis, dans l'ordre du catalogue.
     *
     * @param array<string, array{domain: string}> $items voir items()
     * @param array<mixed> $domains
     * @return array<string, string> code => domaine
     */
    public static function questionsOf(array $items, array $domains): array
    {
        return array_filter(
            array_map(static fn (array $item): string => $item['domain'], $items),
            static fn (string $domain): bool => in_array($domain, $domains, true)
        );
    }
}
