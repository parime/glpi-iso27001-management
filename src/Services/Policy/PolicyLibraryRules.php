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

namespace GlpiPlugin\Grcmanager\Services\Policy;

/**
 * Issue #1783 : règles de la bibliothèque « Mes politiques » (sans GLPI, testées en unitaire).
 *
 * Une politique est dans la bibliothèque d'une personne quand elle fait partie du public de sa
 * campagne de prise de connaissance en cours (PolicyAcknowledgement::isInAudience()) et qu'elle a une
 * version approuvée en vigueur : approuvée, ou repassée en brouillon pour préparer une nouvelle
 * version avec le texte figé de la dernière approbation. Une politique archivée (retirée) en sort ;
 * l'historique des confirmations reste.
 */
final class PolicyLibraryRules
{
    public const CODE_MAX_LENGTH = 32;
    public const QUERY_MAX_LENGTH = 100;

    public const STATE_CONFIRMED = 'confirmed';
    public const STATE_TO_CONFIRM = 'to_confirm';
    public const STATE_NOT_CONFIRMED = 'not_confirmed';

    /** Code court de la politique (POL-SI-001) : vide devient null (colonne unique par entité). */
    public static function sanitizeCode(mixed $code): ?string
    {
        if (!is_scalar($code)) {
            return null;
        }
        $code = trim((string) $code);

        return $code === '' ? null : $code;
    }

    /** Lettres, chiffres, point, tiret, tiret bas et barre oblique ; commence par une lettre ou un chiffre. */
    public static function isValidCode(?string $code): bool
    {
        return $code === null
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]{0,' . (self::CODE_MAX_LENGTH - 1) . '}$/', $code) === 1;
    }

    public static function isWithdrawn(string $status): bool
    {
        return $status === PolicyLifecycle::STATUS_ARCHIVED;
    }

    /**
     * Version approuvée en vigueur ? Approuvée, ou brouillon d'une nouvelle version qui garde le texte
     * figé de la dernière approbation. Jamais une politique retirée, jamais un premier brouillon.
     */
    public static function hasApprovedVersion(string $status, ?string $approvedText): bool
    {
        if (self::isWithdrawn($status)) {
            return false;
        }

        return $status === PolicyLifecycle::STATUS_APPROVED || $approvedText !== null;
    }

    /**
     * Version affichée : celle de la politique quand elle est approuvée, celle de la campagne (la
     * dernière version diffusée) quand une nouvelle version est en préparation.
     */
    public static function displayedVersion(string $status, string $policyVersion, string $campaignVersion): string
    {
        return $status === PolicyLifecycle::STATUS_APPROVED && $policyVersion !== ''
            ? $policyVersion
            : $campaignVersion;
    }

    /** État de la confirmation de la personne sur la campagne en cours. */
    public static function acknowledgementState(?string $acknowledged, string $campaignStatus): string
    {
        if ($acknowledged !== null && $acknowledged !== '') {
            return self::STATE_CONFIRMED;
        }

        return $campaignStatus === AcknowledgementRules::STATUS_OPEN
            ? self::STATE_TO_CONFIRM
            : self::STATE_NOT_CONFIRMED;
    }

    public static function sanitizeQuery(mixed $query): string
    {
        if (!is_scalar($query)) {
            return '';
        }

        return mb_substr(trim((string) $query), 0, self::QUERY_MAX_LENGTH);
    }

    /**
     * Recherche par code et par nom, sans tenir compte de la casse. Appliquée seulement aux politiques
     * de la bibliothèque de la personne : le filtre de public passe avant.
     *
     * @param array{code?: ?string, title?: string} $row
     */
    public static function matches(array $row, string $query): bool
    {
        if ($query === '') {
            return true;
        }
        foreach ([(string) ($row['code'] ?? ''), (string) ($row['title'] ?? '')] as $value) {
            if ($value !== '' && mb_stripos($value, $query) !== false) {
                return true;
            }
        }

        return false;
    }
}
