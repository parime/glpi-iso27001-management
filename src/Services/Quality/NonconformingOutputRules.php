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

namespace GlpiPlugin\Grcmanager\Services\Quality;

/**
 * Issue #1507 (lot 5) : règles des éléments de sortie non conformes (ISO 9001, 8.7), sans accès à la
 * base. Un produit ou un service non conforme est enregistré ouvert ; une personne habilitée décide de
 * son traitement (reprise ou correction, dérogation ou acceptation par le client, rebut, retour ou
 * rappel, autre), puis l'élément est clos. Le statut ne change jamais seul : l'utilisateur le choisit,
 * ces règles refusent seulement un passage incohérent (clore sans décision, décision incomplète).
 */
final class NonconformingOutputRules
{
    public const STATUS_OPEN = 'open';
    public const STATUS_DECIDED = 'decided';
    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [self::STATUS_OPEN, self::STATUS_DECIDED, self::STATUS_CLOSED];

    /** Reprise ou correction. */
    public const DECISION_REWORK = 'rework';
    /** Dérogation ou acceptation par le client. */
    public const DECISION_CONCESSION = 'concession';
    /** Rebut. */
    public const DECISION_SCRAP = 'scrap';
    /** Retour ou rappel. */
    public const DECISION_RECALL = 'recall';
    public const DECISION_OTHER = 'other';

    public const DECISIONS = [
        self::DECISION_REWORK, self::DECISION_CONCESSION, self::DECISION_SCRAP, self::DECISION_RECALL,
        self::DECISION_OTHER,
    ];

    /** Champs manquants signalés par missing(). */
    public const MISSING_DECISION = 'decision';
    public const MISSING_DECIDER = 'users_id_decision';
    public const MISSING_DECISION_DATE = 'decision_date';
    public const MISSING_JUSTIFICATION = 'justification';
    public const MISSING_CUSTOMER = 'customer_informed';

    /** Statut connu, sinon ouvert. */
    public static function status(mixed $value): string
    {
        return in_array($value, self::STATUSES, true) ? (string) $value : self::STATUS_OPEN;
    }

    /** Décision connue, sinon aucune (chaîne vide). */
    public static function decision(mixed $value): string
    {
        return in_array($value, self::DECISIONS, true) ? (string) $value : '';
    }

    /** Date au format AAAA-MM-JJ si elle existe, null sinon. */
    public static function date(mixed $value): ?string
    {
        return CalibrationRules::date($value);
    }

    /** Une dérogation et une décision « autre » doivent être justifiées. */
    public static function needsJustification(string $decision): bool
    {
        return in_array($decision, [self::DECISION_CONCESSION, self::DECISION_OTHER], true);
    }

    /** Une dérogation ou un rappel suppose que le client soit informé. */
    public static function needsCustomer(string $decision): bool
    {
        return in_array($decision, [self::DECISION_CONCESSION, self::DECISION_RECALL], true);
    }

    /**
     * Passage de statut permis : ouvert vers décidé ; décidé vers clos ou de nouveau ouvert (décision
     * revue) ; clos vers décidé (réouverture). Clore directement un élément ouvert est refusé : il
     * faut d'abord enregistrer la décision.
     */
    public static function canTransition(string $from, string $to): bool
    {
        $from = self::status($from);
        $to = self::status($to);
        if ($from === $to) {
            return true;
        }

        return match ($from) {
            self::STATUS_OPEN    => $to === self::STATUS_DECIDED,
            self::STATUS_DECIDED => true,
            default              => $to === self::STATUS_DECIDED,
        };
    }

    /**
     * Ce qui manque pour le statut $status (décidé ou clos) : décision, personne qui décide, date de
     * la décision, justification (dérogation, autre), client informé (dérogation, rappel). Rien n'est
     * exigé d'un élément ouvert.
     *
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function missing(string $status, array $fields): array
    {
        if (self::status($status) === self::STATUS_OPEN) {
            return [];
        }
        $decision = self::decision($fields['decision'] ?? '');
        $missing = [];
        if ($decision === '') {
            $missing[] = self::MISSING_DECISION;
        }
        if ((int) ($fields['users_id_decision'] ?? 0) <= 0) {
            $missing[] = self::MISSING_DECIDER;
        }
        if (self::date($fields['decision_date'] ?? null) === null) {
            $missing[] = self::MISSING_DECISION_DATE;
        }
        if (self::needsJustification($decision) && trim((string) ($fields['justification'] ?? '')) === '') {
            $missing[] = self::MISSING_JUSTIFICATION;
        }
        if (self::needsCustomer($decision) && (int) ($fields['customer_informed'] ?? 0) !== 1) {
            $missing[] = self::MISSING_CUSTOMER;
        }

        return $missing;
    }

    /**
     * Erreur de dates, ou chaîne vide : détection et décision au plus tard aujourd'hui, décision au
     * plus tôt le jour de la détection.
     */
    public static function dateError(?string $detection, ?string $decision, string $today): string
    {
        $detection = self::date($detection);
        $decision = self::date($decision);
        if ($detection !== null && strcmp($detection, $today) > 0) {
            return 'detection_future';
        }
        if ($decision !== null && strcmp($decision, $today) > 0) {
            return 'decision_future';
        }
        if ($detection !== null && $decision !== null && strcmp($decision, $detection) < 0) {
            return 'decision_before_detection';
        }

        return '';
    }

    /** Un élément attend une décision : ouvert, avec une personne habilitée désignée. */
    public static function awaitsDecision(string $status, int $deciderId): bool
    {
        return self::status($status) === self::STATUS_OPEN && $deciderId > 0;
    }

    /**
     * La personne habilitée est-elle à prévenir ? Quand l'élément se met à attendre une décision :
     * création, personne désignée ou changée, ou retour au statut ouvert.
     */
    public static function shouldNotify(
        bool $isNew,
        string $oldStatus,
        int $oldDecider,
        string $newStatus,
        int $newDecider
    ): bool {
        if (!self::awaitsDecision($newStatus, $newDecider)) {
            return false;
        }

        return $isNew || $oldDecider !== $newDecider || !self::awaitsDecision($oldStatus, $oldDecider);
    }

    /** Élément encore à traiter (carte du tableau de bord) : ouvert ou décidé, pas clos. */
    public static function isOpen(string $status): bool
    {
        return self::status($status) !== self::STATUS_CLOSED;
    }

    /**
     * Couleur et icône Tabler du statut (badges bg-<couleur>-subtle text-<couleur>-emphasis).
     *
     * @return array{color: string, icon: string}
     */
    public static function statusStyle(string $status): array
    {
        return match (self::status($status)) {
            self::STATUS_OPEN    => ['color' => 'orange', 'icon' => 'ti-alert-triangle'],
            self::STATUS_DECIDED => ['color' => 'blue', 'icon' => 'ti-gavel'],
            default              => ['color' => 'green', 'icon' => 'ti-circle-check'],
        };
    }

    /**
     * Couleur et icône Tabler de la décision.
     *
     * @return array{color: string, icon: string}
     */
    public static function decisionStyle(string $decision): array
    {
        return match (self::decision($decision)) {
            self::DECISION_REWORK     => ['color' => 'cyan', 'icon' => 'ti-tool'],
            self::DECISION_CONCESSION => ['color' => 'purple', 'icon' => 'ti-file-certificate'],
            self::DECISION_SCRAP      => ['color' => 'red', 'icon' => 'ti-trash-x'],
            self::DECISION_RECALL     => ['color' => 'orange', 'icon' => 'ti-truck-return'],
            self::DECISION_OTHER      => ['color' => 'secondary', 'icon' => 'ti-dots'],
            default                   => ['color' => 'secondary', 'icon' => 'ti-help'],
        };
    }
}
