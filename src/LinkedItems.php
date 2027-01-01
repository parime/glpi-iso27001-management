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

namespace GlpiPlugin\Grcmanager;

use CommonDBTM;
use CommonDropdown;
use Computer;
use Contact;
use Document;
use Dropdown;
use Glpi\Socket;
use Session;
use User;

/**
 * Issue 2042 : objets liés d'une liste (documents, comptes, fournisseurs…) lus par lots, au lieu de deux à
 * trois requêtes par ligne affichée.
 *
 * Les réponses sont celles des lectures une à une : même contrôle de lecture (FormPreset::isReadable(), donc
 * can() avec les entités, les normes et les documents restreints), mêmes noms. Un objet qui n'a pas été
 * annoncé par load() est lu à la demande. L'instance vit le temps d'une liste : rien n'est gardé après.
 */
final class LinkedItems
{
    private const CHUNK = 1000;

    /** @var array<class-string, array<int, array<string, mixed>|null>> */
    private array $rows = [];

    /** @var array<string, string> */
    private array $names = [];

    /** @var array<string, bool> */
    private array $readable = [];

    /** @var array<string, bool> */
    private array $allowed = [];

    /**
     * Lit en une requête les objets $ids de la classe $itemtype.
     *
     * @param class-string<CommonDBTM> $itemtype
     * @param iterable<int|string|null> $ids
     */
    public function load(string $itemtype, iterable $ids): self
    {
        global $DB;

        $missing = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0 && !array_key_exists($id, $this->rows[$itemtype] ?? [])) {
                $missing[$id] = $id;
            }
        }
        foreach (array_chunk($missing, self::CHUNK) as $chunk) {
            $this->rows[$itemtype] = array_fill_keys($chunk, null) + ($this->rows[$itemtype] ?? []);
            foreach ($DB->request(['FROM' => $itemtype::getTable(), 'WHERE' => ['id' => $chunk]]) as $row) {
                $this->rows[$itemtype][(int) $row['id']] = $row;
            }
        }
        if ($missing !== []) {
            ItemStandard::preload($itemtype, array_values($missing));
            if ($itemtype === Document::class) {
                RestrictedDocument::preload(array_values($missing));
            }
        }

        return $this;
    }

    /**
     * L'objet, comme après getFromDB() ; null s'il n'existe pas.
     *
     * @template T of CommonDBTM
     * @param class-string<T> $itemtype
     * @return T|null
     */
    public function get(string $itemtype, int $id): ?CommonDBTM
    {
        $row = $this->load($itemtype, [$id])->rows[$itemtype][$id] ?? null;

        return $row === null ? null : self::fromRow($itemtype, $row);
    }

    /**
     * L'objet d'une ligne déjà lue en entier (« SELECT * »), comme après getFromDB() mais sans la relire.
     *
     * @template T of CommonDBTM
     * @param class-string<T> $itemtype
     * @param array<string, mixed> $row
     * @return T
     */
    public static function fromRow(string $itemtype, array $row): CommonDBTM
    {
        $item = new $itemtype();
        $item->getFromResultSet($row);
        $item->post_getFromDB();

        return $item;
    }

    /**
     * Même réponse que FormPreset::readableId() > 0.
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    public function canRead(string $itemtype, int $id): bool
    {
        if ($id <= 0 || !$itemtype::canView()) {
            return false;
        }
        $key = $itemtype . '#' . $id;
        if (!isset($this->readable[$key])) {
            $item = $this->get($itemtype, $id);
            $this->readable[$key] = $item !== null && FormPreset::isReadable($item);
        }

        return $this->readable[$key];
    }

    /**
     * Même réponse que CommonDBTM::can() sur un nouvel objet.
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    public function can(string $itemtype, int $id, int $right = READ): bool
    {
        return $id > 0 && (
            $this->allowed["$itemtype#$id#$right"] ??= (bool) $this->get($itemtype, $id)?->can($id, $right)
        );
    }

    /**
     * Même réponse que FormPreset::linkName() : « non visible » si la personne ne peut pas lire l'objet.
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    public function linkName(string $itemtype, int $id): string
    {
        if ($id <= 0) {
            return '';
        }
        $row = $this->load($itemtype, [$id])->rows[$itemtype][$id] ?? null;
        if ($row !== null && EntityPerimeter::hasSession() && !$this->canRead($itemtype, $id)) {
            return FormPreset::hiddenName($itemtype);
        }

        return $this->names[$itemtype . '#' . $id] ??= $this->dropdownName($itemtype, $id, $row);
    }

    /**
     * Lignes de $table dont la colonne $field vaut l'un de $ids, rangées par valeur de cette colonne : une
     * requête, au lieu d'une par valeur. L'ordre de $order est gardé dans chaque groupe.
     *
     * @param iterable<int|string|null> $ids
     * @param array<int|string, mixed> $where
     * @param list<string> $order
     * @return array<int, list<array<string, mixed>>>
     */
    public static function rowsBy(
        string $table,
        string $field,
        iterable $ids,
        array $where = [],
        array $order = []
    ): array {
        global $DB;

        $values = [];
        foreach ($ids as $id) {
            $values[(int) $id] = (int) $id;
        }
        $rows = [];
        foreach (array_chunk($values, self::CHUNK) as $chunk) {
            $criteria = ['FROM' => $table, 'WHERE' => [$field => $chunk] + $where];
            foreach ($DB->request($order === [] ? $criteria : $criteria + ['ORDER' => $order]) as $row) {
                $rows[(int) $row[$field]][] = $row;
            }
        }

        return $rows;
    }

    /** Même réponse que getUserName(). */
    public function userName(int $id): string
    {
        if ($id <= 0) {
            return '';
        }
        // Interface simplifiée : GLPI peut cacher le nom des techniciens.
        if (Session::getCurrentInterface() === 'helpdesk') {
            return $this->names['user#' . $id] ??= (string) getUserName($id);
        }

        return $this->names['user#' . $id] ??= (string) $this->get(User::class, $id)?->getName();
    }

    /**
     * Même réponse que Dropdown::getDropdownName(). Un intitulé peut être traduit ou composé : lu par GLPI.
     *
     * @param class-string<CommonDBTM> $itemtype
     * @param array<string, mixed>|null $row
     */
    private function dropdownName(string $itemtype, int $id, ?array $row): string
    {
        if (
            is_a($itemtype, CommonDropdown::class, true) || in_array($itemtype, [Contact::class, Socket::class], true)
        ) {
            return (string) Dropdown::getDropdownName($itemtype::getTable(), $id);
        }
        $name = (string) ($row[$itemtype::getNameField()] ?? '');

        return $name === '' && $row !== null && $itemtype === Computer::class ? "($id)" : $name;
    }
}
