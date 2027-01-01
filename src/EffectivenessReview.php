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

namespace GlpiPlugin\Grcmanager;

use Config;
use GlpiPlugin\Grcmanager\Install\NonconformityActionTables as Tables;
use GlpiPlugin\Grcmanager\Services\Capa\CapaRequirementService;
use GlpiPlugin\Grcmanager\Services\Capa\EffectivenessRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\ControlTestRules;
use Session;
use User;

/**
 * Issue #2060 (articles 10.2 d) et e)) : vérification de l'efficacité des actions d'une non-conformité.
 *
 * Une fiche a au plus une vérification prévue (date, résultat attendu, vérificateur). Une fois conclue,
 * elle ne change plus et reste dans l'historique ; « non efficace » rouvre la fiche. Le statut
 * « Vérifiée » n'est accepté qu'avec une dernière vérification « efficace » (verifiedError()), quel que
 * soit le chemin : formulaire, action massive, API, tableau d'équipe.
 *
 * L'appelant a contrôlé le droit de modifier la fiche (can()).
 */
final class EffectivenessReview
{
    public const TABLE = Tables::REVIEWS;
    public const FK = Tables::FK;

    public const CONFIG_CONTEXT = 'plugin:grcmanager';

    /** Règle : le responsable d'une action ne vérifie pas seul son efficacité. */
    public const SEPARATION_KEY = 'nonconformity_review_separation';

    /** @return array<string, array{class: string, icon: string, label: string}> */
    public static function results(): array
    {
        return [
            Rules::RESULT_EFFECTIVE   => [
                'class' => 'bg-green-subtle text-green-emphasis', 'icon' => 'ti-circle-check',
                'label' => __('Effective', 'grcmanager'),
            ],
            Rules::RESULT_INEFFECTIVE => [
                'class' => 'bg-red-subtle text-red-emphasis', 'icon' => 'ti-circle-x',
                'label' => __('Not effective', 'grcmanager'),
            ],
        ];
    }

    public static function separationRequired(): bool
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::SEPARATION_KEY]);

        return (string) ($values[self::SEPARATION_KEY] ?? '0') === '1';
    }

    public static function setSeparationRequired(bool $required): void
    {
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::SEPARATION_KEY => $required ? '1' : '0']);
    }

    /** @return array<string, mixed>|null */
    public static function planned(int $findingId): ?array
    {
        return self::rows($findingId, ['result' => ''])[0] ?? null;
    }

    /** @return list<array<string, mixed>> de la plus récente à la plus ancienne */
    public static function concluded(int $findingId): array
    {
        return self::rows($findingId, [['NOT' => ['result' => '']]]);
    }

    /**
     * Prévoit la vérification, ou change celle qui est prévue.
     *
     * @param array<string, mixed> $input
     * @return string message d'erreur, vide si elle est enregistrée
     */
    public static function plan(Nonconformity $finding, array $input): string
    {
        global $DB;

        $findingId = (int) $finding->getID();
        $date = ControlTestRules::normalizeDate(self::text($input, 'planned_date'));
        if ($date === null) {
            return __('Choose the date of the effectiveness check. Nothing was saved.', 'grcmanager');
        }
        $criterion = self::text($input, 'criterion');
        if ($criterion === '') {
            return __(
                'Write the expected result, for example "no new case for 3 months". Nothing was saved.',
                'grcmanager'
            );
        }
        $reviewer = max(0, (int) self::text($input, 'users_id_reviewer'));
        if ($reviewer > 0 && self::separationRequired() && self::ownsAction($finding, $reviewer)) {
            return self::message(Rules::REFUSED_OWN_ACTION, 0);
        }
        $now = Session::getCurrentTime();
        $values = [
            'planned_date' => $date, 'criterion' => $criterion, 'users_id_reviewer' => $reviewer, 'date_mod' => $now,
            'reminder_date' => null,
        ];
        $current = self::planned($findingId);
        if ($current === null) {
            $DB->insert(self::TABLE, $values + [self::FK => $findingId, 'date_creation' => $now]);
        } else {
            $DB->update(self::TABLE, $values, ['id' => (int) $current['id']]);
        }
        NonconformityAction::history($findingId, sprintf(
            __('Effectiveness check planned on %1$s: %2$s', 'grcmanager'),
            $date,
            NonconformityAction::excerpt($criterion)
        ));
        MySpace::forgetCount();

        return '';
    }

    /**
     * Enregistre le résultat. « Non efficace » rouvre la fiche ; « efficace » la passe à « Vérifiée » si
     * la personne l'a demandé (mark_verified).
     *
     * @param array<string, mixed> $input
     * @return string message d'erreur, vide si le résultat est enregistré
     */
    public static function record(Nonconformity $finding, array $input): string
    {
        global $DB;

        $findingId = (int) $finding->getID();
        $planned = self::planned($findingId);
        $today = substr(Session::getCurrentTime(), 0, 10);
        $typed = self::text($input, 'review_date');
        $date = $typed === '' ? $today : ControlTestRules::normalizeDate($typed);
        if ($date === null || $date > $today) {
            return __('The date of the check is not valid or is in the future. Nothing was saved.', 'grcmanager');
        }
        $review = [
            'result'            => self::text($input, 'result'),
            'users_id_reviewer' => max(0, (int) self::text($input, 'users_id_reviewer')),
            'users_id_recorder' => (int) Session::getLoginUserID(),
            'comment'           => self::text($input, 'comment'),
            'review_date'       => $date,
        ];
        $actions = NonconformityAction::forFinding($findingId);
        $owner = (int) $finding->fields['users_id'];
        $refusal = Rules::refusal($review, $actions, $owner, self::separationRequired());
        if ($refusal !== null) {
            return self::message($refusal, Rules::unfinished($actions));
        }
        $effective = $review['result'] === Rules::RESULT_EFFECTIVE;
        $verify = $effective && !empty($input['mark_verified']) && $finding->fields['status'] !== 'verified';
        if ($verify && !self::hasCorrectiveAction($findingId, $finding->fields)) {
            return Nonconformity::correctiveActionRequired();
        }

        $now = Session::getCurrentTime();
        $values = $review + ['date_mod' => $now];
        if ($planned === null) {
            $DB->insert(self::TABLE, $values + [self::FK => $findingId, 'date_creation' => $now]);
        } else {
            // Une seule conclusion par vérification prévue, même si le formulaire part deux fois.
            $DB->update(self::TABLE, $values, ['id' => (int) $planned['id'], 'result' => '']);
            if ($DB->affectedRows() === 0) {
                return __('This check has just been recorded by someone else. Reload the page.', 'grcmanager');
            }
        }
        NonconformityAction::history($findingId, sprintf(
            __('Effectiveness check of %1$s: %2$s (%3$s)', 'grcmanager'),
            $date,
            self::results()[$review['result']]['label'],
            NonconformityAction::excerpt($review['comment'])
        ));
        if ($verify) {
            $finding->update(['id' => $findingId, 'status' => 'verified']);
        } elseif (!$effective && in_array($finding->fields['status'], Nonconformity::CLOSED_STATUSES, true)) {
            $finding->update(['id' => $findingId, 'status' => 'open']);
        }
        MySpace::forgetCount();

        return '';
    }

    /**
     * Pourquoi la fiche ne peut pas passer à « Vérifiée » ; vide si elle le peut.
     *
     * @param int                  $findingId 0 pour une fiche à créer
     * @param array<string, mixed> $values    valeurs de la fiche après l'enregistrement demandé
     */
    public static function verifiedError(int $findingId, array $values): string
    {
        if ($findingId <= 0) {
            return __(
                'A new non-conformity cannot be created as "Verified". Create it with another status, then record '
                    . 'the effectiveness check in its Actions tab.',
                'grcmanager'
            );
        }
        $actions = NonconformityAction::forFinding($findingId);
        $refusal = Rules::verifiedRefusal(
            self::concluded($findingId),
            $actions,
            (int) ($values['users_id'] ?? 0),
            self::separationRequired()
        );

        return $refusal === null ? '' : self::message($refusal, Rules::unfinished($actions));
    }

    /** Date de la dernière vérification conclue. */
    public static function lastDate(int $findingId): ?string
    {
        return self::concluded($findingId)[0]['review_date'] ?? null;
    }

    /** Fiche rouverte : ses vérifications passées restent lisibles mais ne la valident plus. */
    public static function supersede(int $findingId): void
    {
        global $DB;

        $DB->update(
            self::TABLE,
            ['is_superseded' => 1],
            [self::FK => $findingId, 'is_superseded' => 0, ['NOT' => ['result' => '']]]
        );
    }

    public static function forget(int $findingId): void
    {
        global $DB;

        $DB->delete(self::TABLE, [self::FK => $findingId]);
    }

    /**
     * @param array<string, mixed> $values valeurs de la fiche
     */
    public static function hasCorrectiveAction(int $findingId, array $values): bool
    {
        return !CapaRequirementService::isCapaMandatory((string) ($values['finding_type'] ?? 'nonconformity'))
            || trim((string) ($values['corrective_action'] ?? '')) !== ''
            || NonconformityAction::hasCorrective($findingId);
    }

    /**
     * Dates des vérifications « non efficace », par fiche.
     *
     * @param list<int> $findingIds
     * @return array<int, list<string>>
     */
    public static function ineffectiveDates(array $findingIds): array
    {
        return array_map(
            static fn (array $rows): array => array_map('strval', array_column($rows, 'review_date')),
            LinkedItems::rowsBy(self::TABLE, self::FK, $findingIds, ['result' => Rules::RESULT_INEFFECTIVE])
        );
    }

    /** Vérifications « non efficace » de la période, dans les entités et les normes de la session. */
    public static function countIneffective(string $start, string $end): int
    {
        global $DB;

        $findings = Nonconformity::getTable();

        return (int) $DB->request([
            'COUNT'      => 'number',
            'FROM'       => self::TABLE,
            'INNER JOIN' => [$findings => ['ON' => [self::TABLE => self::FK, $findings => 'id']]],
            'WHERE'      => array_merge([
                self::TABLE . '.result' => Rules::RESULT_INEFFECTIVE,
                [self::TABLE . '.review_date' => ['>=', $start]],
                [self::TABLE . '.review_date' => ['<=', $end]],
            ], ItemStandard::perimeter(Nonconformity::class, $findings)),
        ])->current()['number'];
    }

    /**
     * Vérifications conclues pour l'affichage.
     *
     * @param list<array<string, mixed>> $reviews
     * @param list<array<string, mixed>> $actions
     * @return list<array<string, mixed>>
     */
    public static function decorate(array $reviews, array $actions, int $findingOwner): array
    {
        $linked = (new LinkedItems())->load(User::class, array_merge(
            array_column($reviews, 'users_id_reviewer'),
            array_column($reviews, 'users_id_recorder')
        ));
        $results = self::results();

        return array_map(static fn (array $review): array => $review + [
            'badge'    => $results[$review['result']] ?? null,
            'reviewer' => $linked->userName((int) $review['users_id_reviewer']),
            'recorder' => (int) $review['users_id_recorder'] !== (int) $review['users_id_reviewer']
                ? $linked->userName((int) $review['users_id_recorder']) : '',
            'own'      => $review['result'] !== '' && Rules::isOwnReview($review, $actions, $findingOwner),
        ], $reviews);
    }

    public static function message(string $refusal, int $unfinished): string
    {
        return match ($refusal) {
            Rules::REFUSED_RESULT     => __(
                'Choose the result of the check: effective or not effective.',
                'grcmanager'
            ),
            Rules::REFUSED_REVIEWER   => __('Choose the person who checked the effectiveness.', 'grcmanager'),
            Rules::REFUSED_COMMENT    => __('Write what was checked and what was found.', 'grcmanager'),
            Rules::REFUSED_UNFINISHED => sprintf(
                _n(
                    '%d action is not done yet: set it to "Done" before concluding that the actions are effective.',
                    '%d actions are not done yet: set them to "Done" before concluding that the actions are effective.',
                    $unfinished,
                    'grcmanager'
                ),
                $unfinished
            ),
            Rules::REFUSED_OWN_ACTION => __(
                'The person responsible for an action cannot check its effectiveness alone: ask someone else to check '
                    . 'it and to record the result with their own account.',
                'grcmanager'
            ),
            default                   => __(
                'The status "Verified" needs an effectiveness check: open the Actions tab and record the result '
                    . '"Effective", the person who checked and a comment.',
                'grcmanager'
            ),
        };
    }

    private static function ownsAction(Nonconformity $finding, int $usersId): bool
    {
        return in_array($usersId, Rules::owners(
            NonconformityAction::forFinding((int) $finding->getID()),
            (int) $finding->fields['users_id']
        ), true);
    }

    /** @param array<string, mixed> $input */
    private static function text(array $input, string $field): string
    {
        $value = $input[$field] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * @param array<int|string, mixed> $where
     * @return list<array<string, mixed>> dans l'ordre inverse de la saisie : une date antérieure ne fait
     *                                    pas passer une conclusion derrière une plus ancienne
     */
    private static function rows(int $findingId, array $where): array
    {
        if ($findingId <= 0) {
            return [];
        }

        return LinkedItems::rowsBy(
            self::TABLE,
            self::FK,
            [$findingId],
            $where,
            ['id DESC']
        )[$findingId] ?? [];
    }
}
