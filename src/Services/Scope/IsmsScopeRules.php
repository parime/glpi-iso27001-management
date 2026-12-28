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

namespace GlpiPlugin\Grcmanager\Services\Scope;

use DateTimeImmutable;
use GlpiPlugin\Grcmanager\Services\Approval\FrozenContentRules;

/**
 * Issue #1863 : règles pures (sans GLPI) du périmètre du SMSI (exigence 4.3).
 *
 * Copie figée (« snapshot ») : ['statement', 'boundaries_org', 'boundaries_physical',
 * 'boundaries_technical', 'items' => [['kind', 'itemtype', 'items_id', 'name', 'label',
 * 'justification', 'nature']]]. Le nom de l'objet GLPI (« name ») est gardé pour que l'historique
 * se lise encore quand l'objet a disparu, mais il n'entre pas dans l'empreinte : renommer un lieu
 * n'appelle pas de nouvelle approbation ; ajouter, retirer ou reformuler un élément, si.
 */
final class IsmsScopeRules implements FrozenContentRules
{
    public const KIND_INCLUDED = 'included';
    public const KIND_EXCLUDED = 'excluded';
    public const KIND_INTERFACE = 'interface';

    public const KINDS = [self::KIND_INCLUDED, self::KIND_EXCLUDED, self::KIND_INTERFACE];

    /** Textes de la déclaration, dans l'ordre d'affichage. */
    public const TEXT_FIELDS = ['statement', 'boundaries_org', 'boundaries_physical', 'boundaries_technical'];

    /** Objets GLPI qu'un élément peut désigner (vide : texte libre). */
    public const ITEMTYPES = [
        'Entity',
        'Location',
        'GlpiPlugin\\Grcmanager\\BusinessProcess',
        'Appliance',
        'Group',
        'Supplier',
    ];

    public const ERROR_NONE = '';
    public const ERROR_KIND = 'kind';
    public const ERROR_TARGET = 'target';
    public const ERROR_JUSTIFICATION = 'justification';
    public const ERROR_NATURE = 'nature';

    /** Ce qui manque avant de pouvoir faire approuver. */
    public const MISSING_STATEMENT = 'statement';
    public const MISSING_INCLUDED = 'included';

    public const DEFAULT_REVIEW_MONTHS = 12;
    public const MIN_REVIEW_MONTHS = 1;
    public const MAX_REVIEW_MONTHS = 36;

    /**
     * Contrôle d'un élément saisi : sorte connue, objet GLPI ou texte libre, justification d'une
     * exclusion, nature d'une interface.
     */
    public static function validateItem(
        string $kind,
        string $itemtype,
        int $itemsId,
        string $label,
        string $justification,
        string $nature
    ): string {
        if (!in_array($kind, self::KINDS, true)) {
            return self::ERROR_KIND;
        }
        $hasObject = in_array($itemtype, self::ITEMTYPES, true) && $itemsId > 0;
        if (!$hasObject && trim($label) === '') {
            return self::ERROR_TARGET;
        }
        if ($kind === self::KIND_EXCLUDED && trim($justification) === '') {
            return self::ERROR_JUSTIFICATION;
        }
        if ($kind === self::KIND_INTERFACE && trim($nature) === '') {
            return self::ERROR_NATURE;
        }

        return self::ERROR_NONE;
    }

    /**
     * Ce qui manque pour qu'une version ait un sens : un résumé du périmètre et au moins un élément
     * inclus.
     *
     * @param array<string, mixed> $snapshot
     * @return list<string>
     */
    public static function missing(array $snapshot): array
    {
        $missing = [];
        if (trim((string) ($snapshot['statement'] ?? '')) === '') {
            $missing[] = self::MISSING_STATEMENT;
        }
        if (self::count($snapshot, self::KIND_INCLUDED) === 0) {
            $missing[] = self::MISSING_INCLUDED;
        }

        return $missing;
    }

    /**
     * Nombre d'éléments d'une sorte.
     *
     * @param array<string, mixed> $snapshot
     */
    public static function count(array $snapshot, string $kind): int
    {
        $count = 0;
        foreach (self::items($snapshot) as $item) {
            if ((string) ($item['kind'] ?? '') === $kind) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Clé d'un élément : sorte, objet ou texte, justification et nature (sans le nom affiché).
     *
     * @param array<string, mixed> $item
     */
    public static function itemKey(array $item): string
    {
        $itemtype = (string) ($item['itemtype'] ?? '');
        $itemsId = (int) ($item['items_id'] ?? 0);
        $target = in_array($itemtype, self::ITEMTYPES, true) && $itemsId > 0 ? $itemtype . ':' . $itemsId : '';

        return implode('|', [
            (string) ($item['kind'] ?? ''),
            $target,
            self::normalize((string) ($item['label'] ?? '')),
            self::normalize((string) ($item['justification'] ?? '')),
            self::normalize((string) ($item['nature'] ?? '')),
        ]);
    }

    /**
     * Empreinte du périmètre ; chaîne vide quand il est entièrement vide.
     *
     * @param array<string, mixed> $snapshot
     */
    public static function fingerprint(array $snapshot): string
    {
        $parts = [];
        foreach (self::TEXT_FIELDS as $field) {
            $text = self::normalize((string) ($snapshot[$field] ?? ''));
            if ($text !== '') {
                $parts[] = $field . '=' . $text;
            }
        }
        $keys = array_map(self::itemKey(...), self::items($snapshot));
        sort($keys, SORT_STRING);
        $parts = array_merge($parts, array_values(array_unique($keys)));

        return $parts === [] ? '' : hash('sha256', implode("\n", $parts));
    }

    /**
     * Changements entre deux versions (null : aucune version de référence) : textes modifiés,
     * éléments ajoutés ou retirés, avec les noms figés de chaque version.
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed> $after
     * @return array{texts: list<string>, added: list<array<string, mixed>>, removed: list<array<string, mixed>>}
     */
    public static function changes(?array $before, array $after): array
    {
        $before ??= [];
        $texts = [];
        foreach (self::TEXT_FIELDS as $field) {
            $oldText = self::normalize((string) ($before[$field] ?? ''));
            if ($oldText !== self::normalize((string) ($after[$field] ?? ''))) {
                $texts[] = $field;
            }
        }
        $old = self::index($before);
        $new = self::index($after);

        return [
            'texts'   => $texts,
            'added'   => array_values(array_diff_key($new, $old)),
            'removed' => array_values(array_diff_key($old, $new)),
        ];
    }

    /**
     * @param array<string, mixed> $changes
     */
    public static function changeCount(array $changes): int
    {
        $count = 0;
        foreach (['texts', 'added', 'removed'] as $key) {
            $count += count((array) ($changes[$key] ?? []));
        }

        return $count;
    }

    /** Fréquence de revue réglée, bornée (12 mois par défaut). */
    public static function normalizeReviewMonths(mixed $value): int
    {
        $months = is_numeric($value) ? (int) $value : self::DEFAULT_REVIEW_MONTHS;

        return max(self::MIN_REVIEW_MONTHS, min(self::MAX_REVIEW_MONTHS, $months));
    }

    /** Date de la prochaine revue proposée : $months mois après la date donnée. */
    public static function nextReviewDate(string $from, int $months = self::DEFAULT_REVIEW_MONTHS): string
    {
        $date = self::validDate(substr($from, 0, 10)) ?? date('Y-m-d');

        return (new DateTimeImmutable($date))
            ->modify('+' . self::normalizeReviewMonths($months) . ' months')
            ->format('Y-m-d');
    }

    /**
     * Date de prochaine revue saisie : une date valide postérieure à aujourd'hui, sinon la date par
     * défaut.
     */
    public static function chosenReviewDate(
        mixed $input,
        string $today,
        int $months = self::DEFAULT_REVIEW_MONTHS
    ): string {
        $date = is_string($input) ? self::validDate(trim($input)) : null;

        return $date !== null && $date > $today ? $date : self::nextReviewDate($today, $months);
    }

    /**
     * Fournisseurs à risque élevé ou critique absents des interfaces du périmètre.
     *
     * @param list<int> $criticalSuppliers
     * @param list<int> $interfaceSuppliers
     * @return list<int>
     */
    public static function missingSuppliers(array $criticalSuppliers, array $interfaceSuppliers): array
    {
        $missing = array_values(array_diff(array_unique($criticalSuppliers), $interfaceSuppliers));
        sort($missing);

        return $missing;
    }

    /**
     * Identifiants des objets d'un type cités par les éléments d'une sorte.
     *
     * @param array<string, mixed> $snapshot
     * @return list<int>
     */
    public static function objectIds(array $snapshot, string $kind, string $itemtype): array
    {
        $ids = [];
        foreach (self::items($snapshot) as $item) {
            if ((string) ($item['kind'] ?? '') === $kind && (string) ($item['itemtype'] ?? '') === $itemtype) {
                $id = (int) ($item['items_id'] ?? 0);
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
        }

        return array_values($ids);
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private static function items(array $snapshot): array
    {
        return array_values(array_filter((array) ($snapshot['items'] ?? []), 'is_array'));
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return array<string, array<string, mixed>>
     */
    private static function index(array $snapshot): array
    {
        $index = [];
        foreach (self::items($snapshot) as $item) {
            $index[self::itemKey($item)] = $item;
        }

        return $index;
    }

    /** Espaces et fins de ligne normalisés : une retouche d'espaces n'est pas un changement. */
    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private static function validDate(string $date): ?string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date ? $date : null;
    }
}
