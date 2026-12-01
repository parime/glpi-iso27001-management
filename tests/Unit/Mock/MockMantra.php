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

namespace GlpiPlugin\Grcmanager\Tests\Mock;

/**
 * Issue #1225 : faux serveur de l'API publique de Mantra, bâti uniquement sur la spécification
 * officielle (https://api.mantra.ms/docs/openapi2-production.yaml, « mantra-public-api » 1.0.0,
 * basePath /v1) : routes, paramètres, codes de réponse et schémas (JWTTokenResponseDTO,
 * SimulationsDTO, AwarenessLessonsDTO, AwarenessUsersDTO, AwarenessLessonProgressPageDTO,
 * PaginationDTO, AwarenessMetaDTO). Données fictives (adresses en example.test).
 *
 * La spécification ne donne pas d'exemple de valeur : les dates sont écrites en ISO 8601
 * (AAAA-MM-JJ, ou AAAA-MM-JJTHH:MM:SSZ pour les simulations), format supposé. Les données sont
 * relatives à la date du jour (mois courant et mois précédent).
 *
 * - POST /v1/token, corps JSON { client_id, client_secret } : CLIENT/SECRET : companies_id [COMPANY] ;
 *   MULTI_CLIENT/SECRET : deux sociétés ; NODATA_CLIENT/SECRET : société sans données de
 *   sensibilisation (404 documenté sur /awareness/*) ; corps absent ou invalide : 400 ; autre : 401 ;
 * - autres routes : en-tête « authorization: Bearer <jeton> » (401 sinon), société du jeton (403
 *   sinon, « company mismatch » documenté) ; pagination page / page_size ramené entre 10 et 1000 ;
 * - toute méthode autre que GET (hors /token) : 405 (rien ne doit être modifié dans Mantra).
 * Chaque requête est notée dans $calls (méthode, chemin, requête).
 */
final class MockMantra
{
    public const CLIENT = 'mock-mantra-client';
    public const SECRET = 'mock-mantra-secret';
    public const MULTI_CLIENT = 'mock-mantra-multi';
    public const NODATA_CLIENT = 'mock-mantra-nodata';
    public const COMPANY = 4242;
    public const OTHER_COMPANY = 4343;
    public const NODATA_COMPANY = 4444;

    /** Adresses des personnes fictives (rapprochées par les tests). */
    public const EMAILS = [
        'phpunit-mantra-1@example.test',
        'phpunit-mantra-2@example.test',
        'phpunit-mantra-3@example.test',
    ];
    public const UNKNOWN_EMAIL = 'phpunit-mantra-unknown@example.test';

    /** @var list<array{method: string, path: string, query: array<string, mixed>}> */
    public array $calls = [];

    private int $now;

    public function __construct(?int $now = null)
    {
        $this->now = $now ?? time();
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int}
     */
    public function handle(string $method, string $path, array $query, array $headers, ?string $body = null): array
    {
        $method = strtoupper($method);
        $this->calls[] = ['method' => $method, 'path' => $path, 'query' => $query];
        if ($path === '/v1/token') {
            return $method === 'POST' ? $this->token($body) : $this->json(405, ['detail' => 'Method Not Allowed']);
        }
        if ($method !== 'GET') {
            return $this->json(405, ['detail' => 'Method Not Allowed']);
        }
        $headers = array_change_key_case($headers);
        $companies = $this->companiesOf((string) ($headers['authorization'] ?? ''));
        if ($companies === null) {
            return $this->json(401, ['detail' => 'Unauthorized']);
        }
        if (preg_match('#^/v1/companies/(\d+)(/.*)$#', $path, $m) !== 1) {
            return $this->json(404, ['detail' => 'Not Found']);
        }
        $company = (int) $m[1];
        if (!in_array($company, $companies, true)) {
            return $this->json(403, ['detail' => 'Forbidden']);
        }
        $route = $m[2];
        if (str_starts_with($route, '/awareness/') && $company === self::NODATA_COMPANY) {
            return $this->json(404, ['detail' => 'No awareness data found for this company']);
        }
        $data = match ($route) {
            '/simulations'               => [$this->simulations(), null],
            '/awareness/lessons'         => [$this->lessons(), $this->meta()],
            '/awareness/users'           => [$this->users(), $this->meta()],
            '/awareness/lesson-progress' => [$this->progress(), $this->meta()],
            default                      => null,
        };
        if ($data === null) {
            return $this->json(404, ['detail' => 'Not Found']);
        }
        [$items, $meta] = $data;
        if ($company === self::OTHER_COMPANY) {
            $items = [];
        }
        $page = max(1, (int) ($query['page'] ?? 1));
        $size = max(10, min(1000, (int) ($query['page_size'] ?? 50)));
        $pages = max(1, (int) ceil(count($items) / $size));
        $out = [
            'items'      => array_slice($items, ($page - 1) * $size, $size),
            'pagination' => [
                'page' => $page, 'page_size' => $size, 'total_items' => count($items), 'total_pages' => $pages,
            ],
        ];
        if ($meta !== null) {
            $out['meta'] = $meta;
        }

        return $this->json(200, $out);
    }

    private function token(?string $body): array
    {
        $params = json_decode((string) $body, true);
        if (
            !is_array($params) || !is_string($params['client_id'] ?? null)
            || !is_string($params['client_secret'] ?? null)
        ) {
            return $this->json(400, ['detail' => 'Bad request']);
        }
        $companies = match ([$params['client_id'], $params['client_secret']]) {
            [self::CLIENT, self::SECRET]        => [self::COMPANY],
            [self::MULTI_CLIENT, self::SECRET]  => [self::COMPANY, self::OTHER_COMPANY],
            [self::NODATA_CLIENT, self::SECRET] => [self::NODATA_COMPANY],
            default                             => null,
        };
        if ($companies === null) {
            return $this->json(401, ['detail' => 'Unauthorized']);
        }

        return $this->json(200, [
            'access_token' => 'mock-jwt.' . implode('-', $companies),
            'token_type'   => 'Bearer',
            'expires_in'   => 3600,
            'companies_id' => $companies,
        ]);
    }

    /** @return list<int>|null */
    private function companiesOf(string $authorization): ?array
    {
        if (preg_match('/^Bearer mock-jwt\.([\d-]+)$/', $authorization, $m) !== 1) {
            return null;
        }

        return array_map('intval', explode('-', $m[1]));
    }

    /** @return array<string, mixed> */
    private function meta(): array
    {
        return ['min_score_to_pass' => 80, 'generated_at' => gmdate('Y-m-d\TH:i:s\Z', $this->now)];
    }

    private function day(int $daysAgo): string
    {
        return gmdate('Y-m-d', $this->now - $daysAgo * 86400);
    }

    /** @return list<array<string, mixed>> */
    private function lessons(): array
    {
        $lesson = static fn (int $id, string $name, string $scope): array => [
            'lesson_id'                 => $id,
            'name'                      => $name,
            'name_language'             => 'en',
            'available_languages'       => ['en', 'fr'],
            'learning_tracks'           => [['id' => 1, 'type' => 'core']],
            'subscription_scope'        => $scope,
            'subscribed_department_ids' => [],
            'deprecated'                => false,
        ];

        return [
            $lesson(9101, 'PHPUNIT-MANTRA-LESSON-1', 'company'),
            $lesson(9102, 'PHPUNIT-MANTRA-LESSON-2', 'department'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function users(): array
    {
        $user = fn (int $id, string $email, string $status, int $subscribed, int $done, int $daysAgo): array => [
            'user_id'                            => $id,
            'email'                              => $email,
            'firstname'                          => 'Prenom' . $id,
            'lastname'                           => 'Nom' . $id,
            'language'                           => 'fr',
            'departments'                        => [['id' => 7, 'name' => 'Service fictif']],
            'status'                             => $status,
            'subscribed_lessons_count'           => $subscribed,
            'completed_subscribed_lessons_count' => $done,
            'completed_lessons_count'            => $done,
            'completion_rate'                    => $subscribed > 0 ? $done / $subscribed : 0,
            'last_activity_date'                 => $this->day($daysAgo),
            'last_completion_date'               => $done > 0 ? $this->day($daysAgo) : null,
        ];

        return [
            $user(501, self::EMAILS[0], 'on_track', 2, 2, 3),
            $user(502, self::EMAILS[1], 'drop_off', 2, 1, 60),
            $user(503, self::EMAILS[2], 'not_started', 2, 0, 90),
            $user(504, self::UNKNOWN_EMAIL, 'on_track', 2, 1, 5),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function progress(): array
    {
        $row = fn (int $userId, string $email, int $lessonId, string $status, ?float $score, ?int $daysAgo): array => [
            'user_id'         => $userId,
            'email'           => $email,
            'lesson_id'       => $lessonId,
            'lesson_name'     => 'PHPUNIT-MANTRA-LESSON-' . ($lessonId - 9100),
            'status'          => $status,
            'score'           => $score,
            'completion_date' => $daysAgo === null ? null : $this->day($daysAgo),
            'is_subscribed'   => true,
        ];

        return [
            $row(501, self::EMAILS[0], 9101, 'finished', 95.0, 10),
            $row(501, self::EMAILS[0], 9102, 'finished', 85.5, 3),
            $row(502, self::EMAILS[1], 9101, 'viewed', 40.0, 60),
            $row(502, self::EMAILS[1], 9102, 'ongoing', null, null),
            $row(503, self::EMAILS[2], 9101, 'not_started', null, null),
            $row(503, self::EMAILS[2], 9102, 'not_available_in_user_language', null, null),
            $row(504, self::UNKNOWN_EMAIL, 9101, 'finished', 90.0, 5),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function simulations(): array
    {
        $month = gmdate('Y-m', $this->now);
        $previous = gmdate('Y-m', strtotime($month . '-01 -1 month', $this->now) ?: $this->now);
        $sim = static fn (
            string $email,
            string $date,
            bool $open,
            bool $click,
            bool $report,
            bool $compromised
        ): array => [
            'template'             => ['name' => 'PHPUNIT-MANTRA-TEMPLATE', 'language_code' => 'fr'],
            'user'                 => [
                'firstname' => 'Prenom', 'lastname' => 'Nom', 'email' => $email,
                'created' => '2026-01-05T08:00:00Z', 'onboarding_sent' => '2026-01-05T08:00:00Z', 'active' => true,
            ],
            'sent_date'            => $date . 'T09:00:00Z',
            'open_date'            => $open ? $date . 'T09:30:00Z' : null,
            'click_date'           => $click ? $date . 'T09:31:00Z' : null,
            'reported_date'        => $report ? $date . 'T09:40:00Z' : null,
            'from_email'           => 'security@example.test',
            'departments'          => 'Service fictif',
            'payload_type'         => 'link',
            'user_was_compromised' => $compromised,
        ];

        return [
            $sim(self::EMAILS[0], $previous . '-03', true, false, true, false),
            $sim(self::EMAILS[1], $previous . '-03', true, true, false, true),
            $sim(self::EMAILS[2], $previous . '-04', false, false, false, false),
            $sim(self::EMAILS[0], $month . '-01', true, true, false, false),
            $sim(self::UNKNOWN_EMAIL, $month . '-01', true, false, true, false),
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{status: int, body: string, retry_after: int}
     */
    private function json(int $status, array $data): array
    {
        return ['status' => $status, 'body' => (string) json_encode($data), 'retry_after' => 0];
    }
}
