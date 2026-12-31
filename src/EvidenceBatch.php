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

use CommonDBTM;
use Document;
use Document_Item;
use Dropdown;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;

/**
 * Droits de lecture de plusieurs preuves à la fois (mesures bloquées, contrôles de cohérence,
 * preuves récurrentes) : les éléments porteurs, les documents et leurs restrictions sont lus en une
 * requête par type, au lieu d'une dizaine de requêtes par preuve.
 *
 * Les contrôles sont ceux d'Evidence::can() (droit, entité, élément, document, restrictions des
 * plugins), faits preuve par preuve : seule la lecture en base est groupée. Un lot ne sert qu'au calcul
 * qui l'a créé ; rien n'est gardé d'un calcul à l'autre.
 */
final class EvidenceBatch
{
    /** @var array<string, array<int, CommonDBTM|null>> élément porteur par type et identifiant */
    private array $parents = [];

    /** @var array<int, Document|null> */
    private array $documents = [];

    /** @var array<int, bool> */
    private array $readableDocuments = [];

    /**
     * Preuves dont le document est toujours rattaché à l'élément, dans le même ordre
     * (Evidence::isDocumentLinked() pour chacune).
     *
     * @param iterable<array<string, mixed>> $rows lignes avec itemtype, items_id et documents_id
     * @return list<array<string, mixed>>
     */
    public static function linkedRows(iterable $rows): array
    {
        global $DB;

        $rows = is_array($rows) ? array_values($rows) : iterator_to_array($rows, false);
        if ($rows === []) {
            return [];
        }
        $links = [];
        foreach (
            $DB->request([
                'SELECT'   => ['itemtype', 'items_id', 'documents_id'],
                'DISTINCT' => true,
                'FROM'     => Document_Item::getTable(),
                'WHERE'    => [
                    'itemtype'     => array_values(array_unique(array_column($rows, 'itemtype'))),
                    'documents_id' => self::ids($rows, 'documents_id'),
                ],
            ]) as $link
        ) {
            $links[self::linkKey($link)] = true;
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => isset($links[self::linkKey($row)])
        ));
    }

    /**
     * Preuves que la personne peut lire, dans le même ordre.
     *
     * @param list<array<string, mixed>> $rows lignes entières de la table des preuves
     * @return list<array<string, mixed>>
     */
    public function readableRows(array $rows): array
    {
        $this->load($rows);
        $evidence = Evidence::withBatch($this);

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => EntityPerimeter::canRow($evidence, $row)
        ));
    }

    /**
     * Identifiants des preuves que la personne peut lire, parmi $ids.
     *
     * @param list<int> $ids
     * @return array<int, true>
     */
    public function readableIds(array $ids): array
    {
        global $DB;

        if ($ids === []) {
            return [];
        }
        $rows = $DB->request(['FROM' => Evidence::getTable(), 'WHERE' => ['id' => array_values(array_unique($ids))]]);
        $readable = $this->readableRows(iterator_to_array($rows, false));

        return array_fill_keys(self::ids($readable, 'id'), true);
    }

    /** Comme Evidence::loadParent(), sans relire un élément du lot. */
    public function parent(string $itemtype, int $itemsId): ?CommonDBTM
    {
        if (!array_key_exists($itemsId, $this->parents[$itemtype] ?? [])) {
            $this->parents[$itemtype][$itemsId] = Evidence::loadParent($itemtype, $itemsId);
        }

        return $this->parents[$itemtype][$itemsId];
    }

    /** Comme Evidence::canReadDocument(), sans relire un document du lot. */
    public function canReadDocument(int $documentsId): bool
    {
        if (!array_key_exists($documentsId, $this->documents)) {
            return Evidence::canReadDocument($documentsId);
        }
        $document = $this->documents[$documentsId];

        return $this->readableDocuments[$documentsId] ??= $document !== null
            && (bool) $document->can($documentsId, READ);
    }

    /** Nom d'un document lisible par la personne, comme FormPreset::linkName(). */
    public function documentName(int $documentsId): string
    {
        $document = $this->documents[$documentsId] ?? null;
        if ($document === null || !$this->canReadDocument($documentsId)) {
            return FormPreset::linkName(Document::class, $documentsId);
        }
        $name = (string) ($document->fields['name'] ?? '');

        // Sans nom : la valeur par défaut de GLPI, sans requête (identifiant 0).
        return empty($name) ? (string) Dropdown::getDropdownName(Document::getTable(), 0) : $name;
    }

    /**
     * Lit les éléments et documents des preuves qui ne sont pas encore dans le lot.
     *
     * @param list<array<string, mixed>> $rows
     */
    private function load(array $rows): void
    {
        $byType = [];
        foreach ($rows as $row) {
            $byType[(string) $row['itemtype']][] = $row;
        }
        foreach ($byType as $itemtype => $typeRows) {
            if (!EvidenceValidity::isSupportedItemtype($itemtype) || !is_a($itemtype, CommonDBTM::class, true)) {
                continue;
            }
            $ids = self::ids($typeRows, 'items_id');
            $this->parents[$itemtype] = self::read($itemtype, $ids, $this->parents[$itemtype] ?? []);
            ItemStandard::preload($itemtype, $ids);
        }
        $documentIds = self::ids($rows, 'documents_id');
        $this->documents = self::read(Document::class, $documentIds, $this->documents);
        RestrictedDocument::preload($documentIds);
    }

    /**
     * Objets de $ids ajoutés à ceux déjà lus ($known) ; null pour un objet qui n'existe pas.
     *
     * @template T of CommonDBTM
     * @param class-string<T> $itemtype
     * @param list<int> $ids
     * @param array<int, T|null> $known
     * @return array<int, T|null>
     */
    private static function read(string $itemtype, array $ids, array $known): array
    {
        global $DB;

        $missing = array_values(array_filter(
            $ids,
            static fn (int $id): bool => !array_key_exists($id, $known)
        ));
        if ($missing === []) {
            return $known;
        }
        $known += array_fill_keys($missing, null);
        foreach ($DB->request(['FROM' => $itemtype::getTable(), 'WHERE' => ['id' => $missing]]) as $row) {
            // Type de la liste blanche EvidenceValidity::ITEMTYPES, ou Document.
            // nosemgrep: php.lang.security.injection.tainted-object-instantiation.tainted-object-instantiation
            $item = new $itemtype();
            $item->getFromResultSet($row);
            $known[(int) $row['id']] = $item;
        }

        return $known;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<int> valeurs distinctes de la colonne $field
     */
    private static function ids(array $rows, string $field): array
    {
        return array_values(array_unique(array_map(static fn (array $row): int => (int) $row[$field], $rows)));
    }

    /**
     * Clé d'un rattachement ; MariaDB compare les types sans tenir compte de la casse.
     *
     * @param array<string, mixed> $row
     */
    private static function linkKey(array $row): string
    {
        return strtolower((string) $row['itemtype']) . '#' . (int) $row['items_id'] . '#' . (int) $row['documents_id'];
    }
}
