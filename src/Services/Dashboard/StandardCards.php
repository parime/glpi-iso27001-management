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

namespace GlpiPlugin\Grcmanager\Services\Dashboard;

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;

/**
 * Issue #1563 : cartes du tableau de bord propres à une norme.
 *
 * - ISO 27001 : les cartes de la Déclaration d'applicabilité (ISO27001_CARDS), déjà enregistrées
 *   dans hook.php ; elles ne sont placées par défaut que si la norme est active.
 * - ISO 9001, 14001, 45001, TAPA et RGPD : un jeu de trois cartes chacune (non-conformités ouvertes,
 *   audits et objectifs par statut), qui ne comptent que les objets rattachés à la norme (onglet
 *   « Normes »). Elles réutilisent les fournisseurs sécurisés des cartes communes, avec la norme en
 *   paramètre : mêmes droits de rubrique, plus l'accès à la norme.
 *
 * Les cartes communes (risques, non-conformités, actions, audits...) restent quelles que soient les
 * normes. Une carte d'une norme inactive n'est ni proposée ni placée ; celles déjà placées restent
 * sur le tableau de bord (masquées tant que la norme est inactive).
 */
final class StandardCards
{
    /** Cartes de la SoA, propres à ISO 27001. */
    public const ISO27001_CARDS = [
        'grcmanager_soa_reviewed',
        'grcmanager_soa_by_applicability',
        'grcmanager_soa_by_implementation_status',
        'grcmanager_soa_implementation_by_concept',
        'grcmanager_soa_implementation_by_type',
        'grcmanager_soa_implementation_by_property',
    ];

    /** Normes qui ont le jeu de cartes par norme. */
    public const SCOPED = [
        StandardRules::ISO9001,
        StandardRules::ISO14001,
        StandardRules::ISO50001,
        StandardRules::ISO45001,
        StandardRules::ISO37301,
        StandardRules::ISO37001,
        StandardRules::TAPA,
        StandardRules::GDPR,
        StandardRules::SAPIN2,
    ];

    /** Jeu de cartes : suffixe de l'identifiant => fournisseur sécurisé et forme par défaut. */
    private const SET = [
        'open_nonconformities' => ['openNonconformitiesCount', 'bigNumber'],
        'audits_by_status'     => ['auditsByStatus', 'pie'],
        'objectives_by_status' => ['objectivesByStatus', 'pie'],
    ];

    /** Première rangée des cartes par norme, sous les cartes communes du tableau de bord seedé. */
    public const FIRST_ROW = 48;

    public static function cardId(string $standard, string $suffix): string
    {
        return 'grcmanager_standard_' . $standard . '_' . $suffix;
    }

    /** Norme d'une carte (clé de StandardRules), ou null pour une carte commune. */
    public static function standardOf(string $cardId): ?string
    {
        if (in_array($cardId, self::ISO27001_CARDS, true)) {
            return StandardRules::ISO27001;
        }
        foreach (self::SCOPED as $standard) {
            if (str_starts_with($cardId, 'grcmanager_standard_' . $standard . '_')) {
                return $standard;
            }
        }

        return null;
    }

    /**
     * Cartes à placer par défaut parmi $items : sans celles des normes absentes de $active.
     *
     * @param list<array<string, mixed>> $items
     * @param list<string> $active
     * @return list<array<string, mixed>>
     */
    public static function offered(array $items, array $active): array
    {
        return array_values(array_filter($items, static function (array $item) use ($active): bool {
            $standard = self::standardOf((string) $item['card_id']);

            return $standard === null || in_array($standard, $active, true);
        }));
    }

    /**
     * Cartes par norme placées par défaut, une rangée par norme active, sous les cartes communes.
     *
     * @param list<string> $active
     * @return list<array<string, mixed>>
     */
    public static function defaultItems(array $active): array
    {
        $items = [];
        $y = self::FIRST_ROW;
        foreach (self::SCOPED as $standard) {
            if (!in_array($standard, $active, true)) {
                continue;
            }
            $x = 0;
            foreach (self::SET as $suffix => [, $widget]) {
                $id = self::cardId($standard, $suffix);
                $big = $widget === 'bigNumber';
                $items[] = [
                    'gridstack_id' => $id . '_default',
                    'card_id'      => $id,
                    'x'            => $x,
                    'y'            => $y,
                    'width'        => 6,
                    'height'       => $big ? 2 : 4,
                    'card_options' => [
                        'color'        => $big ? '#fa5f1c' : '#f9fafb',
                        'widgettype'   => $widget,
                        'use_gradient' => $big ? '0' : '1',
                    ],
                ];
                $x += 6;
            }
            $y += 4;
        }

        return $items;
    }

    /**
     * Cartes par norme du catalogue : normes actives auxquelles la session a accès. Le fournisseur
     * sécurisé vérifie en plus le droit de la rubrique (SecuredDashboardCards::filterCatalog()).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function catalog(): array
    {
        $labels = [
            'open_nonconformities' => __('Open non-conformities (%s)', 'grcmanager'),
            'audits_by_status'     => __('Internal audits by status (%s)', 'grcmanager'),
            'objectives_by_status' => __('Objectives by status (%s)', 'grcmanager'),
        ];
        $cards = [];
        foreach (self::SCOPED as $standard) {
            if (!StandardRights::has($standard)) {
                continue;
            }
            $name = ActiveStandards::label($standard);
            foreach (self::SET as $suffix => [$provider, $widget]) {
                $label = sprintf($labels[$suffix], $name);
                $cards[self::cardId($standard, $suffix)] = [
                    'widgettype' => $widget === 'bigNumber'
                        ? ['bigNumber'] : ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
                    'label'      => $label,
                    'provider'   => SecuredDashboardCards::class . '::' . $provider,
                    'args'       => ['params' => ['label' => $label, 'grcmanager_standard' => $standard]],
                ];
            }
        }

        return $cards;
    }
}
