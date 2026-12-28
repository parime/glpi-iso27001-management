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

namespace GlpiPlugin\Grcmanager\Services\AiSystem;

use GlpiPlugin\Grcmanager\Services\Training\CycleRules;
use GlpiPlugin\Grcmanager\Services\Training\ResultsPrivacy;

/**
 * Issue #1891 : suivi de la formation des personnes qui utilisent ou exploitent un système d'IA
 * (règlement (UE) 2024/1689, article 4), sans base de données.
 *
 * Ce sont des constats sur les formations suivies, jamais une conclusion juridique : l'article 4, dans
 * sa version modifiée par le règlement (UE) 2026/1744, demande des mesures et n'impose aucun niveau.
 */
final class AiLiteracyRules
{
    /** Rôles des groupes de GLPI rattachés à un système. */
    public const ROLE_USER = 'user';
    public const ROLE_OPERATOR = 'operator';
    public const ROLES = [self::ROLE_USER, self::ROLE_OPERATOR];

    /** Où en est une personne, pour une formation attendue ou pour toutes. */
    public const STATE_NONE = 'none';
    public const STATE_FAILED = 'failed';
    public const STATE_RENEW = 'renew';
    public const STATE_PENDING = 'pending';
    public const STATE_TRAINED = 'trained';
    public const STATE_EXEMPTED = 'exempted';

    /** Du plus en retard au plus avancé : l'état d'une personne est le premier de cette liste qu'elle a. */
    private const ORDER = [
        self::STATE_NONE, self::STATE_FAILED, self::STATE_RENEW, self::STATE_PENDING, self::STATE_TRAINED,
        self::STATE_EXEMPTED,
    ];

    /** Où en est un système. */
    public const SYSTEM_UNDEFINED = 'undefined';
    public const SYSTEM_EMPTY = 'empty';
    public const SYSTEM_MASKED = 'masked';
    public const SYSTEM_INCOMPLETE = 'incomplete';
    public const SYSTEM_COMPLETE = 'complete';

    /**
     * État d'une personne pour une formation attendue, d'après ses participations à la formation et à
     * toutes ses sessions : la dernière formation faite compte, tant qu'elle n'est pas à renouveler et
     * que l'échéance d'un cycle plus récent n'est pas passée.
     *
     * @param list<array{status: string, result: string, date: ?string, months: int, due: ?string}> $rows
     */
    public static function trainingState(array $rows, string $today): string
    {
        $dates = [self::STATE_TRAINED => null, self::STATE_FAILED => null, self::STATE_RENEW => null];
        $exempted = false;
        $pending = false;
        $missedCycle = '';
        foreach ($rows as $row) {
            if ($row['status'] === 'exempted') {
                $exempted = true;
            } elseif ($row['status'] === 'completed') {
                $date = (string) $row['date'];
                $state = match (true) {
                    $row['result'] === 'failed'                    => self::STATE_FAILED,
                    self::isExpired($date, $row['months'], $today) => self::STATE_RENEW,
                    default                                        => self::STATE_TRAINED,
                };
                $dates[$state] = max((string) $dates[$state], $date);
            } else {
                $pending = true;
                $due = (string) $row['due'];
                if ($due !== '' && $due < $today) {
                    $missedCycle = max($missedCycle, $due);
                }
            }
        }
        $trained = $dates[self::STATE_TRAINED];
        if ($trained !== null && $dates[self::STATE_FAILED] !== null && $dates[self::STATE_FAILED] > $trained) {
            return self::STATE_FAILED;
        }
        if ($trained !== null) {
            return $missedCycle !== '' && $trained <= $missedCycle ? self::STATE_RENEW : self::STATE_TRAINED;
        }

        return match (true) {
            $exempted && $missedCycle === ''    => self::STATE_EXEMPTED,
            $dates[self::STATE_FAILED] !== null => self::STATE_FAILED,
            $dates[self::STATE_RENEW] !== null  => self::STATE_RENEW,
            $pending                            => self::STATE_PENDING,
            default                             => self::STATE_NONE,
        };
    }

    /** Formation faite depuis plus longtemps que son délai de renouvellement (0 : jamais à refaire). */
    private static function isExpired(string $date, int $months, string $today): bool
    {
        return $months > 0 && $date !== '' && CycleRules::addMonths($date, $months) < $today;
    }

    /**
     * État d'une personne pour l'ensemble des formations attendues.
     *
     * @param list<string> $states
     */
    public static function personState(array $states): string
    {
        foreach (self::ORDER as $state) {
            if (in_array($state, $states, true)) {
                return $state;
            }
        }

        return self::STATE_NONE;
    }

    /** La personne a-t-elle encore une formation à faire ? */
    public static function isToTrain(string $state): bool
    {
        return !in_array($state, [self::STATE_TRAINED, self::STATE_EXEMPTED], true);
    }

    /**
     * Nombres d'un groupe de personnes. Les personnes dispensées ne comptent pas dans le taux ; celui-ci
     * est arrondi à l'inférieur : 100 % seulement quand tout le monde est formé.
     *
     * @param list<string> $states un état par personne
     * @return array{total: int, trained: int, exempted: int, to_train: int, rate: ?int, masked: bool}
     */
    public static function summary(array $states): array
    {
        $total = count($states);
        $trained = count(array_keys($states, self::STATE_TRAINED, true));
        $exempted = count(array_keys($states, self::STATE_EXEMPTED, true));

        return [
            'total'    => $total,
            'trained'  => $trained,
            'exempted' => $exempted,
            'to_train' => $total - $trained - $exempted,
            'rate'     => $total > $exempted ? intdiv($trained * 100, $total - $exempted) : null,
            'masked'   => false,
        ];
    }

    /**
     * Nombres montrés à qui ne peut pas lire les noms : sous le seuil des formations (issue #1426), un
     * taux désignerait une personne, seul le nombre de personnes reste.
     *
     * @param array{total: int, trained: ?int, exempted: ?int, to_train: ?int, rate: ?int, masked: bool} $summary
     * @return array{total: int, trained: ?int, exempted: ?int, to_train: ?int, rate: ?int, masked: bool}
     */
    public static function mask(array $summary, int $minimum): array
    {
        if (!ResultsPrivacy::isMasked($summary['total'], $minimum)) {
            return $summary;
        }

        return [
            'total' => $summary['total'], 'trained' => null, 'exempted' => null, 'to_train' => null, 'rate' => null,
            'masked' => true,
        ];
    }

    /**
     * @param array{total: int, trained: ?int, exempted: ?int, to_train: ?int, rate: ?int, masked: bool} $summary
     */
    public static function systemStatus(int $groups, int $trainings, array $summary): string
    {
        return match (true) {
            $groups === 0 || $trainings === 0 => self::SYSTEM_UNDEFINED,
            $summary['total'] === 0           => self::SYSTEM_EMPTY,
            $summary['masked']                => self::SYSTEM_MASKED,
            $summary['to_train'] === 0        => self::SYSTEM_COMPLETE,
            default                           => self::SYSTEM_INCOMPLETE,
        };
    }
}
