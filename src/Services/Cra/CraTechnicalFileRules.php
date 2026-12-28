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

namespace GlpiPlugin\Grcmanager\Services\Cra;

/**
 * Issue #1895 : liste de contrôle de la documentation technique (article 31 et annexe VII du règlement (UE)
 * 2024/2847, lus le 28/12/2026 sur EUR-Lex, voir CraConformityRules). Une ligne par point de l'annexe VII.
 * L'annexe demande ces éléments « selon le produit concerné » : un point peut être non applicable, avec sa
 * justification, sauf l'évaluation des risques (article 13, paragraphe 4) et la copie de la déclaration
 * (article 13, paragraphe 12), dues pour tout produit. Logique pure, sans GLPI.
 */
final class CraTechnicalFileRules
{
    public const STATUS_TODO = '';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_READY = 'ready';
    public const STATUS_NOT_APPLICABLE = 'not_applicable';
    public const STATUSES = [
        self::STATUS_TODO, self::STATUS_IN_PROGRESS, self::STATUS_READY, self::STATUS_NOT_APPLICABLE,
    ];

    /** Preuve tenue par la déclaration UE de conformité du produit (CraDeclaration). */
    public const LINK_DECLARATION = 'declaration';

    /** Point de l'annexe VII => preuves que le plugin tient déjà. */
    public const SECTIONS = [
        'VII.1.a' => [],
        'VII.1.b' => [],
        'VII.1.c' => [],
        'VII.1.d' => [],
        'VII.2.a' => [],
        'VII.2.b' => [CraCatalogDefaults::LINK_SBOM, CraCatalogDefaults::LINK_CONTACT],
        'VII.2.c' => [],
        'VII.3'   => [],
        'VII.4'   => [CraCatalogDefaults::LINK_SUPPORT],
        'VII.5'   => [],
        'VII.6'   => [],
        'VII.7'   => [self::LINK_DECLARATION],
        'VII.8'   => [CraCatalogDefaults::LINK_SBOM],
    ];

    private const ALWAYS_DUE = ['VII.3', 'VII.7'];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::SECTIONS);
    }

    public static function canBeNotApplicable(string $code): bool
    {
        return isset(self::SECTIONS[$code]) && !in_array($code, self::ALWAYS_DUE, true);
    }

    /** Contrôle d'une saisie : null si elle est acceptable, sinon le code de l'erreur (CraRules::ERROR_*). */
    public static function check(string $code, mixed $status, string $justification): ?string
    {
        if (!is_scalar($status) || !in_array((string) $status, self::STATUSES, true)) {
            return CraRules::ERROR_STATUS;
        }
        if ((string) $status !== self::STATUS_NOT_APPLICABLE) {
            return null;
        }
        if (!self::canBeNotApplicable($code)) {
            return CraRules::ERROR_NOT_APPLICABLE;
        }

        return trim($justification) === '' ? CraRules::ERROR_JUSTIFICATION : null;
    }

    /**
     * Taux de complétude : points prêts sur points applicables.
     *
     * @param array<string, array<string, mixed>> $byCode lignes enregistrées par code
     * @return array{ready: int, applicable: int, rate: int}
     */
    public static function summary(array $byCode): array
    {
        $ready = 0;
        $applicable = 0;
        foreach (self::codes() as $code) {
            $status = (string) ($byCode[$code]['status'] ?? '');
            $applicable += $status === self::STATUS_NOT_APPLICABLE ? 0 : 1;
            $ready += $status === self::STATUS_READY ? 1 : 0;
        }

        return ['ready' => $ready, 'applicable' => $applicable, 'rate' => (int) floor($ready * 100 / $applicable)];
    }
}
