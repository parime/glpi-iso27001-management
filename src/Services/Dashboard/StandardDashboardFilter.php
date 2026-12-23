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

use Dropdown;
use Glpi\Dashboard\Filters\AbstractFilter;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\ItemStandardSearch;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\Policy;

/**
 * Issue #1505 (lot 2) : filtre « Norme » du tableau de bord (Hooks::DASHBOARD_FILTERS, setup.php).
 *
 * La personne choisit une norme active à laquelle elle a accès, ou « Sans rattachement » ; les
 * cartes des objets communs (PROVIDERS) ne comptent plus que les objets de cette norme et ceux sans
 * rattachement, qui relèvent de toute norme (ItemStandardSearch::criteria()). Le filtre ne fait que
 * restreindre : les cartes gardent le périmètre des entités et des normes de la session, et une
 * valeur qui n'est plus proposée (norme désactivée, accès retiré) ne retient aucun objet.
 */
final class StandardDashboardFilter extends AbstractFilter
{
    /** Fournisseur sécurisé (SecuredDashboardCards::<nom>) de chaque carte filtrée => classe comptée. */
    public const PROVIDERS = [
        'openNonconformitiesCount'      => Nonconformity::class,
        'overdueCapaCount'              => Nonconformity::class,
        'auditsByStatus'                => Audit::class,
        'managementReviewsByStatus'     => ManagementReview::class,
        'policiesPendingReviewCount'    => Policy::class,
        'policiesByStatus'              => Policy::class,
        'obligationsNonCompliantCount'  => ComplianceObligation::class,
        'obligationsPendingReviewCount' => ComplianceObligation::class,
        'obligationsByType'             => ComplianceObligation::class,
        'obligationsByComplianceStatus' => ComplianceObligation::class,
        'objectivesByStatus'            => Objective::class,
    ];

    public static function getName(): string
    {
        return _x('dashboard filter', 'Standard', 'grcmanager');
    }

    public static function getId(): string
    {
        return 'grcmanager_standard_filter';
    }

    public static function canBeApplied(string $table): bool
    {
        return self::itemtypeOf($table) !== null;
    }

    /**
     * Objet commun de la table, retrouvé dans ItemStandard::ITEMTYPES et non par
     * getItemTypeForTable() : GLPI garde en mémoire la dernière classe vue pour une table, qui peut
     * différer par la casse du nom (ce qui faisait échouer la comparaison stricte selon l'ordre des
     * appels).
     */
    private static function itemtypeOf(string $table): ?string
    {
        foreach (ItemStandard::ITEMTYPES as $itemtype) {
            if ($itemtype::getTable() === $table) {
                return $itemtype;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getCriteria(string $table, $value): array
    {
        $itemtype = self::itemtypeOf($table);
        if (!is_string($value) || $value === '' || $itemtype === null) {
            return [];
        }

        return ['WHERE' => [ItemStandardSearch::criteria($itemtype, $table, $value, true)]];
    }

    /**
     * Critères de la liste ouverte depuis une carte : la norme choisie ou « Sans rattachement ».
     *
     * @return list<array<string, mixed>>
     */
    public static function getSearchCriteria(string $table, $value): array
    {
        if (!is_string($value) || $value === '' || !self::canBeApplied($table)) {
            return [];
        }
        $criterion = static fn (string $link, string $standard): array => [
            'link'       => $link,
            'field'      => ItemStandardSearch::SEARCH_OPTION,
            'searchtype' => 'equals',
            'value'      => $standard,
        ];
        if ($value === ItemStandardSearch::NONE) {
            return [$criterion('AND', ItemStandardSearch::NONE)];
        }

        return [[
            'link'     => 'AND',
            'criteria' => [$criterion('AND', $value), $criterion('OR', ItemStandardSearch::NONE)],
        ]];
    }

    public static function getHtml($value): string
    {
        return self::displayList(self::getName(), is_string($value) ? $value : '', self::getId(), self::class);
    }

    /**
     * Liste du filtre, appelée par AbstractFilter::displayList() comme Dropdown::dropdown() : un
     * premier choix vide, pour qu'aucune norme ne soit appliquée tant que rien n'est choisi.
     *
     * @param array<string, mixed> $options
     */
    public static function dropdown(array $options): string
    {
        $options['display'] = false;
        $options['display_emptychoice'] = false;

        return (string) Dropdown::showFromArray(
            (string) $options['name'],
            ['' => Dropdown::EMPTY_VALUE] + ItemStandardSearch::choices(),
            $options
        );
    }

    /**
     * Critères des cartes communes pour le filtre choisi ($params['apply_filters']) : aucun sans
     * filtre ou pour une carte qui n'est pas celle d'un objet commun.
     *
     * @param array<string, mixed> $params
     * @return list<array<int|string, mixed>>
     */
    public static function cardCriteria(string $itemtype, string $table, array $params): array
    {
        $value = $params['apply_filters'][self::getId()] ?? '';
        if (!is_string($value) || $value === '' || !in_array($itemtype, ItemStandard::ITEMTYPES, true)) {
            return [];
        }

        return [ItemStandardSearch::criteria($itemtype, $table, $value, true)];
    }

    /**
     * Catalogue des cartes (hook.php) : les cartes des objets communs déclarent le filtre, pour que
     * le tableau de bord les recalcule quand il change.
     *
     * @param array<string, array<string, mixed>> $cards
     * @return array<string, array<string, mixed>>
     */
    public static function decorate(array $cards): array
    {
        $prefix = SecuredDashboardCards::class . '::';
        foreach ($cards as $key => $card) {
            $provider = (string) ($card['provider'] ?? '');
            if (str_starts_with($provider, $prefix) && isset(self::PROVIDERS[substr($provider, strlen($prefix))])) {
                $cards[$key]['filters'] = array_values(array_unique(array_merge(
                    (array) ($card['filters'] ?? []),
                    [self::getId()]
                )));
            }
        }

        return $cards;
    }
}
