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

namespace GlpiPlugin\Grcmanager\Services\Training;

/**
 * Issue #1225 : règles pures du connecteur Mantra (LibraCyber), sans base ni réseau.
 *
 * Tout ce qui est lu vient de la spécification officielle de l'API publique de Mantra
 * (https://api.mantra.ms/docs/, fichier openapi2-production.yaml, « mantra-public-api » 1.0.0,
 * Swagger 2.0, basePath /v1) : voir MantraClient pour les points d'entrée et les champs.
 *
 * - Statut de progression d'une leçon (AwarenessLessonProgressDTO.status) vers le suivi des
 *   formations du plugin : « finished » (certifiée avec au moins meta.min_score_to_pass) = réalisée
 *   et réussie ; « viewed » (certifiée sous ce score) = réalisée et à repasser ; « ongoing »,
 *   « not_started » et « not_available_in_user_language » = en attente. « not_subscribed » n'est
 *   pas demandé (include_not_subscribed=false par défaut).
 * - Simulation (SimulationDTO) vers une ligne de résultat d'hameçonnage : envoyée, ouverte
 *   (open_date), lien cliqué (click_date), informations communiquées (user_was_compromised),
 *   signalée (reported_date).
 * - L'API ne donne pas d'identifiant de campagne : les simulations sont regroupées par mois d'envoi
 *   (sent_date), une campagne du plugin par mois (hypothèse signalée dans la PR).
 */
final class MantraRules
{
    /** Adresse de l'API : hôte qui sert la spécification (pas de « host » dans le fichier) + basePath. */
    public const DEFAULT_BASE_URL = 'https://api.mantra.ms/v1';

    /** Statuts d'une personne (AwarenessUserDTO.status), dans l'ordre d'affichage. */
    public const USER_STATUSES = ['on_track', 'not_started', 'drop_off', 'not_set_up'];

    /** Statuts de progression d'une leçon (AwarenessLessonProgressDTO.status). */
    public const PROGRESS_STATUSES = [
        'finished', 'viewed', 'ongoing', 'not_started', 'not_subscribed', 'not_available_in_user_language',
    ];

    /** Nom de l'outil inscrit sur les campagnes d'hameçonnage créées. */
    public const TOOL = 'Mantra';

    /** Préfixe du nom des campagnes mensuelles (suivi d'un mois AAAA-MM, pas une phrase). */
    public const CAMPAIGN_PREFIX = 'Mantra ';

    /** Fréquences proposées pour la synchronisation automatique (secondes). */
    public const FREQUENCIES = [3600, 21600, 43200, 86400, 604800];
    public const DEFAULT_FREQUENCY = 86400;

    /**
     * Adresse de l'API : https (http seulement si les adresses internes sont autorisées), sans
     * identifiants, requête ni fragment ; « / » final retiré. Null si refusée.
     */
    public static function normalizeBaseUrl(string $url, bool $allowHttp = false): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return self::DEFAULT_BASE_URL;
        }
        $parts = parse_url($url);
        if (
            !is_array($parts) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
        ) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || !($scheme === 'https' || ($scheme === 'http' && $allowHttp))) {
            return null;
        }
        if (preg_match('/^[a-z0-9.\-]+$|^\[[0-9a-f:.]+\]$/', $host) !== 1) {
            return null;
        }
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        if ($path !== '' && (preg_match('#^[A-Za-z0-9/_.\-~]*$#', $path) !== 1 || str_contains($path, '..'))) {
            return null;
        }

        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . (int) $parts['port'] : '') . $path;
    }

    /** Identifiant de société saisi : entier positif, ou 0 (choisi d'après le jeton). */
    public static function normalizeCompanyId(mixed $value): int
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        return (is_int($value) || (is_string($value) && preg_match('/^\d{1,10}$/', $value) === 1))
            ? max(0, (int) $value) : 0;
    }

    /**
     * Société lue : celle réglée si le jeton y a accès, sinon la seule du jeton ; 0 si aucune ou
     * plusieurs sans réglage (l'administrateur doit choisir).
     *
     * @param list<int> $tokenCompanies companies_id de la réponse du jeton
     */
    public static function chooseCompany(int $configured, array $tokenCompanies): int
    {
        if ($configured > 0) {
            return in_array($configured, $tokenCompanies, true) ? $configured : 0;
        }

        return count($tokenCompanies) === 1 ? $tokenCompanies[0] : 0;
    }

    public static function normalizeFrequency(mixed $value): int
    {
        $value = (int) (is_numeric($value) ? $value : 0);

        return in_array($value, self::FREQUENCIES, true) ? $value : self::DEFAULT_FREQUENCY;
    }

    /**
     * Date d'un champ de l'API (format non précisé par la spécification : on garde la partie
     * AAAA-MM-JJ d'une date ISO 8601) ; null si absente ou illisible.
     */
    public static function date(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^(\d{4}-\d{2}-\d{2})/', trim($value), $m) !== 1) {
            return null;
        }
        $parsed = \DateTime::createFromFormat('!Y-m-d', $m[1]);

        return $parsed !== false && $parsed->format('Y-m-d') === $m[1] ? $m[1] : null;
    }

    /** Langue des noms de leçon demandée à l'API (code à deux lettres, « en » par défaut). */
    public static function language(string $glpiLanguage): string
    {
        $code = strtolower(substr($glpiLanguage, 0, 2));

        return preg_match('/^[a-z]{2}$/', $code) === 1 ? $code : 'en';
    }

    /**
     * Ligne de participation à une formation pour une progression de leçon ; null pour un statut à
     * ignorer (non abonné, inconnu).
     *
     * @param array<string, mixed> $progress
     * @return array{completion_status: string, completion_date: ?string, assessment_result: string, score: ?float}|null
     */
    public static function participation(array $progress): ?array
    {
        $status = (string) ($progress['status'] ?? '');
        $score = isset($progress['score']) && is_numeric($progress['score'])
            ? round(max(0.0, min(100.0, (float) $progress['score'])), 2) : null;
        $date = self::date($progress['completion_date'] ?? null);

        return match ($status) {
            'finished' => [
                'completion_status' => 'completed', 'completion_date' => $date,
                'assessment_result' => 'passed', 'score' => $score,
            ],
            'viewed' => [
                'completion_status' => 'completed', 'completion_date' => $date,
                'assessment_result' => 'failed', 'score' => $score,
            ],
            'ongoing', 'not_started', 'not_available_in_user_language' => [
                'completion_status' => 'pending', 'completion_date' => null,
                'assessment_result' => 'not_applicable', 'score' => null,
            ],
            default => null,
        };
    }

    /**
     * Ligne de résultat d'hameçonnage d'une simulation, au format de l'import CSV du plugin
     * (colonnes de mappingFor()), ou null sans adresse ni date d'envoi lisible.
     *
     * @param array<string, mixed> $simulation
     * @return array{month: string, template: string, row: list<string>}|null
     */
    public static function simulationRow(array $simulation): ?array
    {
        $user = is_array($simulation['user'] ?? null) ? $simulation['user'] : [];
        $email = trim((string) ($user['email'] ?? ''));
        $sent = self::date($simulation['sent_date'] ?? null);
        if ($email === '' || $sent === null) {
            return null;
        }
        $template = is_array($simulation['template'] ?? null) ? $simulation['template'] : [];
        $flag = static fn (mixed $value): string => self::date($value) !== null ? '1' : '0';

        return [
            'month'    => substr($sent, 0, 7),
            'template' => mb_substr(trim((string) ($template['name'] ?? '')), 0, 120),
            'row'      => [
                $email,
                '1',
                $flag($simulation['open_date'] ?? null),
                $flag($simulation['click_date'] ?? null),
                ($simulation['user_was_compromised'] ?? false) === true ? '1' : '0',
                $flag($simulation['reported_date'] ?? null),
                $sent,
            ],
        ];
    }

    /**
     * Colonnes des lignes de simulationRow() pour PhishingResult::import().
     *
     * @return array<string, int>
     */
    public static function mappingFor(): array
    {
        return ['identifier' => 0, 'sent' => 1, 'opened' => 2, 'clicked' => 3, 'submitted' => 4, 'reported' => 5];
    }

    /**
     * Simulations regroupées par mois d'envoi : lignes, modèles et première date d'envoi.
     *
     * @param list<array<string, mixed>> $simulations
     * @return array<string, array{rows: list<list<string>>, templates: list<string>, first: string}>
     */
    public static function groupByMonth(array $simulations): array
    {
        $months = [];
        foreach ($simulations as $simulation) {
            $line = self::simulationRow($simulation);
            if ($line === null) {
                continue;
            }
            $month = $line['month'];
            $months[$month] ??= ['rows' => [], 'templates' => [], 'first' => $line['row'][6]];
            $months[$month]['rows'][] = $line['row'];
            if ($line['template'] !== '' && !in_array($line['template'], $months[$month]['templates'], true)) {
                $months[$month]['templates'][] = $line['template'];
            }
            if (strcmp($line['row'][6], $months[$month]['first']) < 0) {
                $months[$month]['first'] = $line['row'][6];
            }
        }
        ksort($months);

        return $months;
    }

    /**
     * Empreinte des lignes d'un mois : une campagne n'est réimportée que si elle a changé (pas
     * d'historique à chaque passage).
     *
     * @param list<list<string>> $rows
     */
    public static function fingerprint(array $rows): string
    {
        sort($rows);

        return hash('sha256', (string) json_encode($rows));
    }

    /**
     * Taux de réalisation (%) des leçons auxquelles la personne est abonnée, recalculé depuis les
     * deux compteurs explicites (completed_subscribed_lessons_count / subscribed_lessons_count) ;
     * null sans leçon.
     */
    public static function completionRate(int $completedSubscribed, int $subscribed): ?float
    {
        return $subscribed > 0 ? round(min(100.0, 100 * $completedSubscribed / $subscribed), 1) : null;
    }

    /**
     * Personne lue dans /awareness/users, réduite à ce qui sert au suivi (ni nom, ni langue, ni
     * service) ; null sans adresse.
     *
     * @param array<string, mixed> $user
     * @return array{email: string, mantra_user_id: int, status: string, subscribed: int,
     *     completed_subscribed: int, completed: int, last_activity: ?string, last_completion: ?string}|null
     */
    public static function awarenessUser(array $user): ?array
    {
        $email = trim((string) ($user['email'] ?? ''));
        if ($email === '') {
            return null;
        }
        $status = (string) ($user['status'] ?? '');

        return [
            'email'                => $email,
            'mantra_user_id'       => max(0, (int) ($user['user_id'] ?? 0)),
            'status'               => in_array($status, self::USER_STATUSES, true) ? $status : '',
            'subscribed'           => max(0, (int) ($user['subscribed_lessons_count'] ?? 0)),
            'completed_subscribed' => max(0, (int) ($user['completed_subscribed_lessons_count'] ?? 0)),
            'completed'            => max(0, (int) ($user['completed_lessons_count'] ?? 0)),
            'last_activity'        => self::date($user['last_activity_date'] ?? null),
            'last_completion'      => self::date($user['last_completion_date'] ?? null),
        ];
    }

    /**
     * Leçon lue dans /awareness/lessons ; null sans identifiant ni nom.
     *
     * @param array<string, mixed> $lesson
     * @return array{lesson_id: int, name: string, mandatory: bool, deprecated: bool}|null
     */
    public static function lesson(array $lesson): ?array
    {
        $id = (int) ($lesson['lesson_id'] ?? 0);
        $name = trim((string) ($lesson['name'] ?? ''));
        if ($id <= 0 || $name === '') {
            return null;
        }

        return [
            'lesson_id'  => $id,
            'name'       => mb_substr($name, 0, 255),
            // Leçon attribuée (société, service ou personne) : obligatoire pour ceux qui la suivent.
            'mandatory'  => in_array(
                (string) ($lesson['subscription_scope'] ?? ''),
                ['company', 'department', 'user'],
                true
            ),
            'deprecated' => ($lesson['deprecated'] ?? false) === true,
        ];
    }
}
