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

namespace GlpiPlugin\Grcmanager\Services\Access;

/**
 * Issue #1269 : règles pures des comptes des plateformes de conteneurs (comptes Portainer, sujets
 * Kubernetes) repris dans une campagne de revue des accès (A.5.18, A.8.2).
 *
 * Source : GlpiPlugin\Dockerinventory\Api\Evidence::accessReview() du plugin Inventaire Docker
 * (parime/glpi-docker-inventory, src/Api/Evidence.php, 0.20.0) ; chaque compte porte platform,
 * source, connections_id, account, kind (user, group, service_account), privileged, role, scope,
 * findings [code, label, severity], severity, glpi_users_id, glpi_user_active (true, false ou null),
 * entities_id et url ; « sources » donne la dernière lecture de chaque connexion.
 *
 * Rien n'est modifié sur Portainer ni sur Kubernetes : le relecteur décide, le plugin note.
 */
final class ContainerAccountReviewRules
{
    public const PLATFORM_PORTAINER = 'portainer';
    public const PLATFORM_KUBERNETES = 'kubernetes';

    public const R_GLPI_DISABLED = 'container_glpi_disabled';
    public const R_ADMIN = 'container_admin';
    public const R_NO_GLPI_USER = 'container_no_glpi_user';
    public const R_ALL_ENVIRONMENTS = 'container_all_environments';
    public const R_HIGH_FINDING = 'container_high_finding';
    public const R_NO_SIGNAL = 'container_no_signal';

    /** Écart Portainer « accès à tous les environnements » (PortainerAccessMapper::ALL_ENVIRONMENTS). */
    public const FINDING_ALL_ENVIRONMENTS = 'all_environments';

    /** Gravités du plugin (RbacMapper::SEVERITIES), de la plus haute à la plus basse. */
    public const SEVERITIES = ['critical', 'high', 'medium', 'low'];

    /** Au-delà, la lecture de la plateforme est jugée ancienne : la revue porterait sur un état périmé. */
    public const STALE_DAYS = 7;

    /** Comptes demandés à l'API (au-delà, la campagne le signale). */
    public const FETCH_LIMIT = 2000;

    /** Décisions possibles (pas de « modifier » : un rôle se change dans la plateforme). */
    public const DECISIONS = [AccessReviewLogic::DECISION_KEEP, AccessReviewLogic::DECISION_REMOVE];

    public const USER_ACTIVE = 'active';
    public const USER_INACTIVE = 'inactive';

    /**
     * Suggestion d'un compte : utilisateur GLPI désactivé à retirer ; administrateur, personne sans
     * utilisateur GLPI, accès à tous les environnements ou écart grave à examiner ; sinon garder.
     *
     * @param array<string, mixed> $account ligne de accessReview()['accounts']
     * @return array{suggestion: string, reasons: list<string>}
     */
    public static function suggest(array $account): array
    {
        $reasons = [];
        $remove = false;
        if (($account['glpi_user_active'] ?? null) === false) {
            $reasons[] = self::R_GLPI_DISABLED;
            $remove = true;
        }
        if (($account['privileged'] ?? false) === true) {
            $reasons[] = self::R_ADMIN;
        }
        if ((string) ($account['kind'] ?? 'user') === 'user' && (int) ($account['glpi_users_id'] ?? 0) <= 0) {
            $reasons[] = self::R_NO_GLPI_USER;
        }
        $codes = self::findingCodes($account['findings'] ?? []);
        if (in_array(self::FINDING_ALL_ENVIRONMENTS, $codes, true)) {
            $reasons[] = self::R_ALL_ENVIRONMENTS;
        }
        if ($reasons === [] && in_array((string) ($account['severity'] ?? ''), ['critical', 'high'], true)) {
            $reasons[] = self::R_HIGH_FINDING;
        }
        if ($reasons === []) {
            return ['suggestion' => AccessReviewSuggestionRules::KEEP, 'reasons' => [self::R_NO_SIGNAL]];
        }

        return [
            'suggestion' => $remove ? AccessReviewSuggestionRules::REMOVE : AccessReviewSuggestionRules::EXAMINE,
            'reasons'    => $reasons,
        ];
    }

    /**
     * Comptes des entités de la campagne, normalisés pour être figés (tailles bornées, types sûrs).
     * Une ligne sans plateforme connue ou sans nom est ignorée.
     *
     * @param mixed $review résultat de accessReview()
     * @param list<int> $entities entités de la campagne
     * @return list<array<string, mixed>>
     */
    public static function accountsFor(mixed $review, array $entities): array
    {
        if (!is_array($review) || !is_array($review['accounts'] ?? null)) {
            return [];
        }
        $dates = self::sourceDates($review['sources'] ?? []);
        $allowed = array_flip(array_map('intval', $entities));
        $rows = [];
        foreach ($review['accounts'] as $account) {
            if (!is_array($account)) {
                continue;
            }
            $platform = (string) ($account['platform'] ?? '');
            $name = trim((string) ($account['account'] ?? ''));
            $entity = (int) ($account['entities_id'] ?? -1);
            if (
                !in_array($platform, [self::PLATFORM_PORTAINER, self::PLATFORM_KUBERNETES], true)
                || $name === ''
                || !isset($allowed[$entity])
            ) {
                continue;
            }
            $connection = (int) ($account['connections_id'] ?? 0);
            $active = $account['glpi_user_active'] ?? null;
            $suggested = self::suggest($account);
            $rows[] = [
                'platform'       => $platform,
                'source'         => mb_substr((string) ($account['source'] ?? ''), 0, 255),
                'connections_id' => $connection,
                'source_date'    => $dates[$platform . ':' . $connection] ?? null,
                'account'        => mb_substr($name, 0, 255),
                'kind'           => mb_substr((string) ($account['kind'] ?? 'user'), 0, 32),
                'is_privileged'  => ($account['privileged'] ?? false) === true ? 1 : 0,
                'role'           => mb_substr((string) ($account['role'] ?? ''), 0, 255),
                'scope'          => mb_substr((string) ($account['scope'] ?? ''), 0, 2000),
                'findings'       => json_encode(self::findings($account['findings'] ?? [])),
                'severity'       => in_array((string) ($account['severity'] ?? ''), self::SEVERITIES, true)
                    ? (string) $account['severity'] : '',
                'users_id'       => max(0, (int) ($account['glpi_users_id'] ?? 0)),
                'user_state'     => $active === true ? self::USER_ACTIVE
                    : ($active === false ? self::USER_INACTIVE : ''),
                'entities_id'    => $entity,
                'url'            => self::safeUrl((string) ($account['url'] ?? '')),
                'suggestion'     => $suggested['suggestion'],
                'reasons'        => json_encode($suggested['reasons']),
            ];
        }

        return $rows;
    }

    /**
     * Lecture ancienne (ou jamais faite) par rapport au moment de référence (lancement de la revue).
     */
    public static function isStale(?string $sourceDate, string $reference): bool
    {
        $read = $sourceDate !== null && $sourceDate !== '' ? strtotime($sourceDate) : false;
        $ref = strtotime($reference);
        if ($read === false || $ref === false) {
            return true;
        }

        return $ref - $read > self::STALE_DAYS * 86400;
    }

    public static function isDecision(string $decision): bool
    {
        return in_array($decision, self::DECISIONS, true);
    }

    /**
     * Seuls les liens http(s) sont gardés (le lien est affiché tel quel dans la campagne).
     */
    public static function safeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || mb_strlen($url) > 500) {
            return '';
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (in_array($scheme, ['http', 'https'], true)) {
            return $url;
        }

        return str_starts_with($url, '/') && !str_starts_with($url, '//') ? $url : '';
    }

    /**
     * @param mixed $findings
     * @return list<array{code: string, label: string, severity: string}>
     */
    public static function findings(mixed $findings): array
    {
        $list = [];
        foreach (is_array($findings) ? $findings : [] as $finding) {
            if (!is_array($finding)) {
                continue;
            }
            $list[] = [
                'code'     => mb_substr((string) ($finding['code'] ?? ''), 0, 64),
                'label'    => mb_substr((string) ($finding['label'] ?? $finding['code'] ?? ''), 0, 255),
                'severity' => in_array((string) ($finding['severity'] ?? ''), self::SEVERITIES, true)
                    ? (string) $finding['severity'] : '',
            ];
        }

        return $list;
    }

    /**
     * @param mixed $findings
     * @return list<string>
     */
    private static function findingCodes(mixed $findings): array
    {
        return array_column(self::findings($findings), 'code');
    }

    /**
     * Date de dernière lecture par « plateforme:connexion ».
     *
     * @param mixed $sources
     * @return array<string, string|null>
     */
    private static function sourceDates(mixed $sources): array
    {
        $dates = [];
        foreach (is_array($sources) ? $sources : [] as $source) {
            if (!is_array($source)) {
                continue;
            }
            $date = (string) ($source['date'] ?? '');
            $dates[(string) ($source['platform'] ?? '') . ':' . (int) ($source['connections_id'] ?? 0)]
                = $date !== '' && strtotime($date) !== false ? date('Y-m-d H:i:s', (int) strtotime($date)) : null;
        }

        return $dates;
    }
}
