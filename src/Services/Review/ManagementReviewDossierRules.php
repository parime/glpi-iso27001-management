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

namespace GlpiPlugin\Grcmanager\Services\Review;

use DateTimeImmutable;

/**
 * Issue #542 : règles pures du dossier préparatoire de la revue de direction (ISO 27001, 9.3.2) :
 * période couverte, sections, décisions à transformer en actions, avancement des actions des
 * revues précédentes et tendance d'un indicateur. Aucune dépendance à GLPI (testé unitairement).
 */
final class ManagementReviewDossierRules
{
    /**
     * Sections du dossier, dans l'ordre des entrées de la clause 9.3.2 : clé => [repère de clause,
     * icône Tabler]. Les libellés et résumés sont traduits par ManagementReviewDossier.
     */
    public const SECTIONS = [
        'previous_actions' => ['9.3.2 a', 'ti-list-check'],
        // Issue #1864 : modifications du système de management planifiées, réalisées et revues (6.3),
        // communes à toutes les normes de la revue.
        'isms_changes'     => ['9.3.2 b', 'ti-arrows-exchange'],
        'context'          => ['9.3.2 b, c, e', 'ti-world'],
        // Issue #1869 : veille réglementaire (évolutions à qualifier, applicables, actions).
        'regulatory_watch' => ['9.3.2 c', 'ti-news'],
        'nonconformities'  => ['9.3.2 d 1', 'ti-alert-hexagon'],
        'measurement'      => ['9.3.2 d 2', 'ti-activity-heartbeat'],
        'audits'           => ['9.3.2 d 3', 'ti-clipboard-check'],
        'objectives'       => ['9.3.2 d 4', 'ti-target-arrow'],
        'risks'            => ['9.3.2 f', 'ti-shield-exclamation'],
        'soa'              => ['9.3.2 f', 'ti-file-certificate'],
        // Issue #1415 : matrice des responsabilités (version approuvée, revue, alertes, prise de connaissance).
        'responsibilities' => ['9.3.2 f', 'ti-users-group'],
        // Issue #1865 : ressources du SMSI (exigence 7.1), à côté de l'avancement du traitement des risques.
        'resources'        => ['9.3.2 f, 7.1', 'ti-coins'],
        'improvement'      => ['9.3.2 g', 'ti-trending-up'],
    ];

    /**
     * Issue #1505 (lot 3) : sections propres au SMSI (indicateurs de risque et incidents de sécurité,
     * risques, SoA, maturité et cohérence du SMSI), absentes d'une revue dont les normes ne
     * comprennent pas ISO 27001.
     */
    public const ISMS_SECTIONS = ['measurement', 'risks', 'soa', 'resources', 'improvement'];

    /** Période par défaut sans revue précédente : douze mois avant la fin. */
    public const DEFAULT_MONTHS = 12;

    /** Longueur maximale d'une action créée à partir d'une ligne de décision. */
    public const MAX_ACTION_LENGTH = 1000;

    /**
     * Issue #1505 (lot 3) : sections du dossier (clé => [repère, icône]), sans celles du SMSI quand
     * $isms est faux.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function sectionsFor(bool $isms): array
    {
        return $isms ? self::SECTIONS : array_diff_key(self::SECTIONS, array_flip(self::ISMS_SECTIONS));
    }

    /**
     * Période proposée : de la revue précédente (exclue la veille, incluse le jour même) jusqu'à la
     * date de la revue, ou aujourd'hui pour une revue sans date. Sans revue précédente : les douze
     * mois qui précèdent.
     *
     * @return array{start: string, end: string}
     */
    public static function defaultPeriod(?string $previousReviewDate, ?string $reviewDate, string $today): array
    {
        $end = self::validDate($reviewDate) ?? self::validDate($today) ?? date('Y-m-d');
        $previous = self::validDate($previousReviewDate);
        if ($previous !== null && $previous < $end) {
            return ['start' => $previous, 'end' => $end];
        }

        return [
            'start' => (new DateTimeImmutable($end))->modify('-' . self::DEFAULT_MONTHS . ' months')->format('Y-m-d'),
            'end'   => $end,
        ];
    }

    /**
     * Période saisie, contrôlée : deux dates valides, début avant (ou égal à) la fin, pas plus de dix
     * ans. Null si la saisie ne convient pas.
     *
     * @return array{start: string, end: string}|null
     */
    public static function normalizePeriod(mixed $start, mixed $end): ?array
    {
        $start = self::validDate(is_string($start) ? $start : null);
        $end = self::validDate(is_string($end) ? $end : null);
        if ($start === null || $end === null || $start > $end) {
            return null;
        }
        $limit = (new DateTimeImmutable($end))->modify('-10 years')->format('Y-m-d');
        if ($start < $limit) {
            return null;
        }

        return ['start' => $start, 'end' => $end];
    }

    /**
     * Date AAAA-MM-JJ réelle (pas de 2026-02-31), sinon null.
     */
    public static function validDate(?string $value): ?string
    {
        $value = trim((string) $value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m) !== 1) {
            return null;
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 1970) {
            return null;
        }

        return sprintf('%s-%s-%s', $m[1], $m[2], $m[3]);
    }

    /**
     * Le jour donné (AAAA-MM-JJ ou date et heure) tombe-t-il dans la période, bornes comprises ?
     */
    public static function inPeriod(?string $value, string $start, string $end): bool
    {
        $day = self::validDate($value);

        return $day !== null && $day >= $start && $day <= $end;
    }

    /**
     * Les décisions de la revue (texte libre), une par ligne : puces et numéros retirés, lignes
     * vides et doublons écartés.
     *
     * @return list<string>
     */
    public static function decisionLines(string $decisions): array
    {
        // Fins de ligne HTML (retour à la ligne, fin de paragraphe ou d'élément de liste) : une ligne.
        $text = (string) preg_replace('~<\s*(?:br\s*/?|/\s*(?:p|li))\s*>~i', "\n", $decisions);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = [];
        $seen = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim((string) preg_replace('/^\s*(?:[-*\x{2022}\x{2013}>]+|\d+[.)]|[a-z][.)])\s*/u', '', $line));
            $line = trim((string) preg_replace('/\s+/u', ' ', $line));
            if ($line === '') {
                continue;
            }
            $line = mb_substr($line, 0, self::MAX_ACTION_LENGTH);
            $key = mb_strtolower($line);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * Lignes de décision qui ne sont pas encore une action de la revue (comparaison sans tenir
     * compte de la casse ni des espaces), pour ne jamais créer deux fois la même action.
     *
     * @param list<string> $lines
     * @param list<string> $existing descriptions des actions déjà créées
     * @return list<string>
     */
    public static function newDecisionLines(array $lines, array $existing): array
    {
        $known = [];
        foreach ($existing as $description) {
            $known[mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $description)))] = true;
        }

        return array_values(array_filter(
            $lines,
            static fn (string $line): bool => !isset($known[mb_strtolower($line)])
        ));
    }

    /**
     * Avancement d'un ensemble d'actions : total, terminées, en cours (non terminées), en retard
     * et pourcentage réalisé (null sans action).
     *
     * @param list<array{status: string, due_date: ?string}> $actions
     * @return array{total: int, done: int, open: int, overdue: int, percent: ?int}
     */
    public static function actionSummary(array $actions, string $today): array
    {
        $summary = ['total' => 0, 'done' => 0, 'open' => 0, 'overdue' => 0, 'percent' => null];
        foreach ($actions as $action) {
            $summary['total']++;
            if ($action['status'] === 'done') {
                $summary['done']++;
                continue;
            }
            $summary['open']++;
            if (self::isOverdue($action['due_date'], $action['status'], $today)) {
                $summary['overdue']++;
            }
        }
        if ($summary['total'] > 0) {
            $summary['percent'] = (int) round(100 * $summary['done'] / $summary['total']);
        }

        return $summary;
    }

    /**
     * Action non terminée dont l'échéance est passée (même définition que le plan de traitement
     * des risques, TreatmentPlanRules::isOverdue()).
     */
    public static function isOverdue(?string $dueDate, string $status, string $today): bool
    {
        $due = self::validDate($dueDate);

        return $status !== 'done' && $due !== null && $due < $today;
    }

    /**
     * Tendance d'un indicateur entre deux relevés : 'up', 'down', 'stable', ou null s'il manque un
     * relevé.
     *
     * @return array{direction: string, delta: int}|null
     */
    public static function trend(?int $first, ?int $last): ?array
    {
        if ($first === null || $last === null) {
            return null;
        }
        $delta = $last - $first;

        return ['direction' => $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'stable'), 'delta' => $delta];
    }

    /**
     * Relevés mensuels (AAAA-MM => valeur) compris dans la période, du plus ancien au plus récent.
     *
     * @param array<string, int> $byMonth
     * @return array<string, int>
     */
    public static function monthsInPeriod(array $byMonth, string $start, string $end): array
    {
        $from = substr($start, 0, 7);
        $to = substr($end, 0, 7);
        $kept = array_filter(
            $byMonth,
            static fn (string $month): bool => $month >= $from && $month <= $to,
            ARRAY_FILTER_USE_KEY
        );
        ksort($kept);

        return $kept;
    }

    /**
     * Nom du fichier PDF archivé (préfixe reconnu par le registre des documents restreints).
     */
    public static function fileName(int $reviewId, string $timestamp): string
    {
        return sprintf('dossier-revue-direction-%d-%s.pdf', $reviewId, preg_replace('/\D/', '', $timestamp));
    }

    /**
     * Issue #1554 : parties d'un dossier archivé dont la lecture exige un droit, au-delà de la
     * lecture de la revue. Une section porte le nom de sa clé ; les indicateurs de risque, les
     * incidents, la tendance mensuelle et les écarts de cohérence sont des parties à part, chacune
     * sous son propre droit.
     */
    public const ARCHIVE_PARTS = [
        'context', 'nonconformities', 'measurement.kri', 'measurement.incidents', 'audits', 'objectives',
        'risks', 'soa', 'responsibilities', 'improvement', 'improvement.consistency', 'trend',
        'resources', self::PART_RESOURCES_AMOUNTS, 'isms_changes', 'regulatory_watch',
    ];

    /** Issue #1865 : montants de la section « Ressources », lisibles avec le droit « Budget du SMSI ». */
    public const PART_RESOURCES_AMOUNTS = 'resources.amounts';

    /**
     * Issues #1863, #1864 et #1865 : parties ajoutées depuis que chaque dossier enregistre les siennes : un dossier
     * archivé sans cette information ne peut pas les contenir.
     */
    private const RECORDED_PARTS = [
        'resources', self::PART_RESOURCES_AMOUNTS, 'isms_changes', 'regulatory_watch',
    ];

    /**
     * Issue #1554 : parties effectivement présentes dans un dossier (sections de collect()), pour
     * n'exiger à la lecture du PDF archivé que les droits de ce qu'il contient.
     *
     * @param list<array{key: string, included: bool, data: array<string, mixed>}> $sections
     * @return list<string>
     */
    public static function includedParts(array $sections): array
    {
        $parts = [];
        foreach ($sections as $section) {
            if (!$section['included']) {
                continue;
            }
            $key = $section['key'];
            $data = $section['data'];
            if ($key === 'measurement') {
                foreach (['kri', 'incidents'] as $sub) {
                    if (($data[$sub] ?? null) !== null) {
                        $parts[] = 'measurement.' . $sub;
                    }
                }
                continue;
            }
            $parts[] = $key;
            if ($key === 'resources' && ($data['amounts'] ?? null) !== null) {
                $parts[] = self::PART_RESOURCES_AMOUNTS;
            }
            if ($key === 'improvement' && ($data['consistency'] ?? null) !== null) {
                $parts[] = 'improvement.consistency';
            }
            if (($data['trend'] ?? null) !== null && $key !== 'improvement') {
                $parts[] = 'trend';
            }
        }
        $parts = array_values(array_unique(array_intersect($parts, self::ARCHIVE_PARTS)));
        sort($parts);

        return $parts;
    }

    /**
     * Issue #1554 : parties à vérifier à la lecture d'un dossier archivé. Les dossiers archivés
     * avant l'enregistrement de leurs parties (valeur nulle ou illisible) exigent toutes les parties
     * qu'une génération aurait pu inclure.
     *
     * @return list<string>
     */
    public static function storedParts(?string $json): array
    {
        $parts = $json === null ? null : json_decode($json, true);
        if (!is_array($parts)) {
            return array_values(array_diff(self::ARCHIVE_PARTS, self::RECORDED_PARTS));
        }

        return array_values(array_intersect(
            self::ARCHIVE_PARTS,
            array_filter($parts, 'is_string')
        ));
    }

    /**
     * Issue #1554 : entités de calcul du dossier, celles de la session limitées au périmètre de la
     * revue (son entité, et ses sous-entités si elle est récursive). Jamais vide : une entité
     * inexistante (-1) ne laisse passer aucune ligne quand rien n'est commun.
     *
     * @param list<int> $active entités de la session
     * @param list<int> $perimeter entités du périmètre de la revue
     * @return list<int>
     */
    public static function perimeterScope(array $active, array $perimeter): array
    {
        $scope = array_values(array_unique(array_intersect(
            array_map('intval', $active),
            array_map('intval', $perimeter)
        )));
        sort($scope);

        return $scope === [] ? [-1] : $scope;
    }
}
