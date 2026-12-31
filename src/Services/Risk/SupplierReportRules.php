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

namespace GlpiPlugin\Grcmanager\Services\Risk;

/**
 * Issue #1445 : règles du signalement par les fournisseurs (sans base de données).
 *
 * Ce qu'envoie un fournisseur est une déclaration à trier, jamais une donnée qui compte d'elle-même :
 * ni preuve, ni risque ou incident créé automatiquement, ni modification d'un objet existant. Le
 * RSSI la transforme, sur clic, en risque fournisseur ou en incident de sécurité, la rattache à un
 * risque fournisseur existant (sans le modifier) ou la rejette. Jeton, état du lien et limitation de
 * débit : ceux du lien des questionnaires (SupplierPortalRules, issue #865).
 */
final class SupplierReportRules
{
    public const KIND_RISK = 'risk';
    public const KIND_INCIDENT = 'incident';
    public const KINDS = [self::KIND_RISK, self::KIND_INCIDENT];

    public const STATUS_NEW = 'new';
    public const STATUS_RISK_CREATED = 'risk_created';
    public const STATUS_INCIDENT_CREATED = 'incident_created';
    public const STATUS_MERGED = 'merged';
    public const STATUS_REJECTED = 'rejected';
    public const STATUSES = [
        self::STATUS_NEW, self::STATUS_RISK_CREATED, self::STATUS_INCIDENT_CREATED,
        self::STATUS_MERGED, self::STATUS_REJECTED,
    ];
    /** Décisions du tri (le statut qui en résulte porte le même code). */
    public const DECISIONS = [
        self::STATUS_RISK_CREATED, self::STATUS_INCIDENT_CREATED, self::STATUS_MERGED, self::STATUS_REJECTED,
    ];

    /** Un lien sert plusieurs déclarations : durée et nombre d'envois plus larges que le questionnaire. */
    public const DEFAULT_DAYS = 90;
    public const MAX_DAYS = 365;
    public const DEFAULT_USES = 10;
    public const MAX_USES = 50;

    public const NAME_MAX = 255;
    public const DESCRIPTION_MAX = 5000;
    public const CONTACT_MAX = 255;
    public const REASON_MAX = 5000;

    public const ERROR_KIND = 'kind';
    public const ERROR_NAME_REQUIRED = 'name_required';
    public const ERROR_NAME_TOO_LONG = 'name_too_long';
    public const ERROR_DESCRIPTION_REQUIRED = 'description_required';
    public const ERROR_DESCRIPTION_TOO_LONG = 'description_too_long';
    public const ERROR_CONTACT_TOO_LONG = 'contact_too_long';
    public const ERROR_UNKNOWN_DECISION = 'unknown_decision';
    public const ERROR_ALREADY_DECIDED = 'already_decided';
    public const ERROR_REASON_REQUIRED = 'reason_required';
    public const ERROR_REASON_TOO_LONG = 'reason_too_long';
    public const ERROR_RISK_REQUIRED = 'risk_required';

    public static function normalizeDays(mixed $days): int
    {
        return self::bounded($days, self::DEFAULT_DAYS, self::MAX_DAYS);
    }

    public static function normalizeUses(mixed $uses): int
    {
        return self::bounded($uses, self::DEFAULT_USES, self::MAX_USES);
    }

    /** Champ du formulaire public concerné par une erreur, ou une chaîne vide (issue #663). */
    public static function errorField(string $error): string
    {
        return match ($error) {
            self::ERROR_KIND                                                    => 'kind',
            self::ERROR_NAME_REQUIRED, self::ERROR_NAME_TOO_LONG               => 'name',
            self::ERROR_DESCRIPTION_REQUIRED, self::ERROR_DESCRIPTION_TOO_LONG => 'description',
            self::ERROR_CONTACT_TOO_LONG                                        => 'contact',
            default                                                             => '',
        };
    }

    /**
     * Déclaration reçue, nettoyée et contrôlée. Seuls ces champs sont lus : le fournisseur, l'entité
     * et le lien viennent du jeton, jamais du formulaire. Un texte trop long est refusé, pas tronqué.
     *
     * @param array<mixed> $post
     * @return array{values: array{kind: string, name: string, description: string, severity: string,
     *               contact: string}, errors: list<string>}
     */
    public static function collect(array $post): array
    {
        $text = static fn (string $key): string => is_string($post[$key] ?? null)
            ? trim(str_replace("\0", '', (string) $post[$key])) : '';
        $kind = $text('kind');
        $values = [
            'kind'        => $kind,
            'name'        => preg_replace('/\s+/u', ' ', $text('name')) ?? '',
            'description' => $text('description'),
            'severity'    => ReportedRiskRules::normalizeSeverity($text('severity')),
            'contact'     => preg_replace('/\s+/u', ' ', $text('contact')) ?? '',
        ];
        $errors = [];
        if (!in_array($kind, self::KINDS, true)) {
            $errors[] = self::ERROR_KIND;
        }
        if ($values['name'] === '') {
            $errors[] = self::ERROR_NAME_REQUIRED;
        } elseif (mb_strlen($values['name']) > self::NAME_MAX) {
            $errors[] = self::ERROR_NAME_TOO_LONG;
        }
        if ($values['description'] === '') {
            $errors[] = self::ERROR_DESCRIPTION_REQUIRED;
        } elseif (mb_strlen($values['description']) > self::DESCRIPTION_MAX) {
            $errors[] = self::ERROR_DESCRIPTION_TOO_LONG;
        }
        if (mb_strlen($values['contact']) > self::CONTACT_MAX) {
            $errors[] = self::ERROR_CONTACT_TOO_LONG;
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Contrôle d'une décision : seule une déclaration nouvelle se trie, un rejet exige un motif, un
     * rattachement exige le risque fournisseur choisi.
     */
    public static function decisionError(string $status, string $decision, string $reason, int $riskId): ?string
    {
        if (!in_array($decision, self::DECISIONS, true)) {
            return self::ERROR_UNKNOWN_DECISION;
        }
        if ($status !== self::STATUS_NEW) {
            return self::ERROR_ALREADY_DECIDED;
        }
        if (mb_strlen(trim($reason)) > self::REASON_MAX) {
            return self::ERROR_REASON_TOO_LONG;
        }
        if ($decision === self::STATUS_REJECTED && trim($reason) === '') {
            return self::ERROR_REASON_REQUIRED;
        }
        if ($decision === self::STATUS_MERGED && $riskId <= 0) {
            return self::ERROR_RISK_REQUIRED;
        }

        return null;
    }

    /**
     * Nombre de déclarations par statut (tous les statuts présents, à zéro au besoin).
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, int>
     */
    public static function summary(array $rows): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? '');
            if (isset($counts[$status])) {
                $counts[$status]++;
            }
        }

        return $counts;
    }

    private static function bounded(mixed $value, int $default, int $max): int
    {
        if (!is_numeric($value)) {
            return $default;
        }

        return max(1, min($max, (int) $value));
    }
}
