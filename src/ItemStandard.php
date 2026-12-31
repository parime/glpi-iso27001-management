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

use GlpiPlugin\Grcmanager\Install\ItemStandardsTables;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Glpi\DBAL\QuerySubQuery;

/**
 * Issue #1529 : rattachement des objets communs à plusieurs normes (audits, non-conformités,
 * objectifs, revues de direction, politiques) à une ou plusieurs normes. Issue #1505 (lot 1) : les
 * enjeux et parties intéressées (ContextItem) et les obligations légales (ComplianceObligation) aussi.
 *
 * Un objet rattaché n'est visible que d'un profil qui a accès à au moins une de ses normes
 * (StandardRights). Un objet sans rattachement est visible de tout profil qui a accès à au moins une
 * norme : une installation ISO 9001 seule voit ainsi ses objets, et à la mise à jour, où toutes les
 * données sont celles du SMSI, chaque profil qui avait un accès garde le même (migration de
 * StandardRightsTables). Le rattachement ne remplace jamais le droit de la rubrique : il s'y ajoute.
 */
final class ItemStandard
{
    public const TABLE = ItemStandardsTables::TABLE;

    /** Classes communes filtrées par norme (StandardFilteredTrait). */
    public const ITEMTYPES = [
        Audit::class, Nonconformity::class, Objective::class, ManagementReview::class, Policy::class,
        ContextItem::class, ComplianceObligation::class,
    ];

    /** @var array<string, list<string>> */
    private static array $cache = [];

    /**
     * Normes auxquelles l'objet est rattaché, dans l'ordre de StandardRules::KNOWN.
     *
     * @return list<string>
     */
    public static function of(string $itemtype, int $id): array
    {
        global $DB;

        $key = $itemtype . '#' . $id;
        if (!isset(self::$cache[$key])) {
            $found = [];
            if ($id > 0) {
                $rows = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['itemtype' => $itemtype, 'items_id' => $id]]);
                foreach ($rows as $row) {
                    $found[] = (string) $row['standard'];
                }
            }
            self::$cache[$key] = StandardRules::normalize($found);
        }

        return self::$cache[$key];
    }

    /**
     * Lit en une requête les normes de plusieurs objets d'une classe commune, avant de vérifier leurs
     * droits un par un (EntityPerimeter::readableRows()). Sans effet pour une autre classe.
     *
     * @param list<int> $ids
     */
    public static function preload(string $itemtype, array $ids): void
    {
        global $DB;

        if (!in_array($itemtype, self::ITEMTYPES, true)) {
            return;
        }
        $missing = array_values(array_unique(array_filter(
            $ids,
            static fn (int $id): bool => $id > 0 && !isset(self::$cache[$itemtype . '#' . $id])
        )));
        if ($missing === []) {
            return;
        }
        $found = array_fill_keys($missing, []);
        $rows = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['itemtype' => $itemtype, 'items_id' => $missing]]);
        foreach ($rows as $row) {
            $found[(int) $row['items_id']][] = (string) $row['standard'];
        }
        foreach ($found as $id => $standards) {
            self::$cache[$itemtype . '#' . $id] = StandardRules::normalize($standards);
        }
    }

    /**
     * Rattache l'objet aux normes $standards (normes connues seulement), à la place des précédentes.
     * Une liste vide retire tout rattachement.
     *
     * @param list<string> $standards
     */
    public static function set(string $itemtype, int $id, array $standards): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['itemtype' => $itemtype, 'items_id' => $id]);
        foreach (StandardRules::normalize($standards) as $standard) {
            $DB->insert(self::TABLE, ['itemtype' => $itemtype, 'items_id' => $id, 'standard' => $standard]);
        }
        unset(self::$cache[$itemtype . '#' . $id]);
    }

    /** L'objet supprimé définitivement emporte ses rattachements. */
    public static function forget(string $itemtype, int $id): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['itemtype' => $itemtype, 'items_id' => $id]);
        unset(self::$cache[$itemtype . '#' . $id]);
    }

    /** Vide le cache (tests). */
    public static function reset(): void
    {
        self::$cache = [];
    }

    /**
     * Un objet rattaché aux normes $standards est-il visible de la session ? Il faut l'accès à au
     * moins une norme active, et, si l'objet est rattaché, à au moins une de ses normes.
     *
     * @param list<string> $standards
     * @param list<string> $granted normes auxquelles la session a accès (StandardRights::granted())
     */
    public static function visibleWith(array $standards, array $granted): bool
    {
        if ($granted === []) {
            return false;
        }

        return $standards === [] || array_intersect($standards, $granted) !== [];
    }

    /** L'objet $itemtype n° $id est-il visible de la session (périmètre des normes seulement) ? */
    public static function isVisible(string $itemtype, int $id): bool
    {
        return self::visibleWith(self::of($itemtype, $id), StandardRights::granted());
    }

    /**
     * Issue #1505 : un lecteur secondaire (titre d'un objet lié, liste de liens) peut-il nommer
     * l'objet $itemtype n° $id ? Toujours vrai hors session (tâche automatique) et pour une classe
     * qui n'est pas commune à plusieurs normes ; sinon ItemStandard::isVisible().
     */
    public static function allows(string $itemtype, int $id): bool
    {
        if (!EntityPerimeter::hasSession() || !in_array($itemtype, self::ITEMTYPES, true)) {
            return true;
        }

        return self::isVisible($itemtype, $id);
    }

    /**
     * Critères de requête : objets de $itemtype (table $table) visibles de la session. Sert aux
     * recherches (Hooks::ADD_DEFAULT_WHERE) et aux cartes du tableau de bord.
     *
     * @return array<int|string, mixed>
     */
    public static function criteria(string $itemtype, string $table): array
    {
        $granted = StandardRights::granted();
        if ($granted === []) {
            return [$table . '.id' => 0];
        }
        $linked = static fn (array $where): QuerySubQuery => new QuerySubQuery([
            'SELECT' => 'items_id',
            'FROM'   => self::TABLE,
            'WHERE'  => ['itemtype' => $itemtype] + $where,
        ]);

        return [
            'OR' => [
                ['NOT' => [$table . '.id' => $linked([])]],
                [$table . '.id' => $linked(['standard' => $granted])],
            ],
        ];
    }

    /**
     * Issue #1563 : critère des objets de $itemtype rattachés à la norme $standard (cartes du
     * tableau de bord propres à une norme). Aucun critère si $standard est vide.
     *
     * @return list<array<int|string, mixed>>
     */
    public static function linkedTo(string $itemtype, string $table, string $standard): array
    {
        if ($standard === '') {
            return [];
        }

        return [[$table . '.id' => new QuerySubQuery([
            'SELECT' => 'items_id',
            'FROM'   => self::TABLE,
            'WHERE'  => ['itemtype' => $itemtype, 'standard' => $standard],
        ])]];
    }

    /**
     * Issue #1592 : critères des autres lecteurs (cartes, Mon espace, exports, MCP), entités puis
     * normes de la session. Hors session (tâche automatique), aucune restriction, comme
     * EntityPerimeter::criteria().
     *
     * @return list<array<int|string, mixed>>
     */
    public static function perimeter(string $itemtype, string $table): array
    {
        if (!EntityPerimeter::hasSession()) {
            return [];
        }

        return array_merge(EntityPerimeter::criteria($table), [self::criteria($itemtype, $table)]);
    }

    /**
     * Issue #1598 : critère des normes de la session pour les calculs agrégés (maturité, préparation,
     * cohérence, stock des écarts), à fusionner (array_merge) avec leur critère d'entité. Liste vide
     * pour une classe qui n'est pas commune à plusieurs normes, et hors session (tâche automatique),
     * comme ItemStandard::perimeter().
     *
     * @return list<array<int|string, mixed>>
     */
    public static function sessionCriteria(string $itemtype, ?string $table = null): array
    {
        if (!EntityPerimeter::hasSession() || !in_array($itemtype, self::ITEMTYPES, true)) {
            return [];
        }

        return [self::criteria($itemtype, $table ?? $itemtype::getTable())];
    }

    /**
     * Issue #1592 : un destinataire de notification n'est prévenu d'un objet rattaché que si l'un de
     * ses profils dans l'entité de l'objet donne accès à l'une de ses normes. Un objet sans
     * rattachement ne change rien : les destinataires désignés restent prévenus comme avant.
     */
    public static function canReceive(string $itemtype, int $id, int $usersId, int $entitiesId, bool $recursive): bool
    {
        $standards = self::of($itemtype, $id);
        if ($standards === []) {
            return true;
        }
        foreach (NotificationSupport::profilesIn($usersId, $entitiesId, $recursive) as $profileId) {
            if (self::visibleWith($standards, StandardRights::grantedToProfile($profileId))) {
                return true;
            }
        }

        return false;
    }

    /**
     * ItemStandard::canReceive() pour l'objet notifié, d'après ses champs (id, entité, récursivité).
     *
     * @param array<string, mixed> $fields
     */
    public static function canReceiveItem(string $itemtype, array $fields, int $usersId): bool
    {
        return self::canReceive(
            $itemtype,
            (int) ($fields['id'] ?? 0),
            $usersId,
            (int) ($fields['entities_id'] ?? 0),
            (bool) ($fields['is_recursive'] ?? false)
        );
    }

    /**
     * Hooks::ADD_DEFAULT_WHERE : la recherche d'une classe commune ne montre que ses objets visibles.
     *
     * @param array<int|string, mixed> $criteria
     * @return array<int|string, mixed>
     */
    public static function restrictSearch(string $itemtype, array $criteria): array
    {
        if (!in_array($itemtype, self::ITEMTYPES, true)) {
            return $criteria;
        }
        $criteria[] = self::criteria($itemtype, $itemtype::getTable());

        return $criteria;
    }
}
