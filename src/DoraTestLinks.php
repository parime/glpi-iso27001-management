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
use GlpiPlugin\Grcmanager\Install\DoraTestingTables;
use GlpiPlugin\Grcmanager\Services\Dora\RegisterTemplates;
use Supplier;

/**
 * Issue #1893 : liens d'un test de résilience (DoraTest) ou d'un TLPT (DoraTlpt) vers les processus
 * métier qu'il couvre (fonctions du registre DORA, DoraFunction) et vers les non-conformités qui
 * suivent ses constats. Un processus que la personne ne peut pas lire n'est jamais nommé, et son lien
 * est gardé quand elle enregistre la fiche.
 */
final class DoraTestLinks
{
    /**
     * @param class-string<CommonDBTM> $linkedType
     * @return list<int>
     */
    public static function ids(CommonDBTM $item, string $linkedType): array
    {
        return self::byItem($item::class, [(int) $item->getID()], $linkedType)[(int) $item->getID()] ?? [];
    }

    /**
     * Objets liés de plusieurs fiches, en une requête.
     *
     * @param list<int> $ids
     * @param class-string<CommonDBTM> $linkedType
     * @return array<int, list<int>> fiche => objets liés
     */
    public static function byItem(string $itemtype, array $ids, string $linkedType): array
    {
        global $DB;

        $links = [];
        if ($ids === []) {
            return $links;
        }
        foreach (
            $DB->request([
                'FROM'  => DoraTestingTables::LINKS,
                'WHERE' => ['itemtype' => $itemtype, 'items_id' => $ids, 'linked_type' => $linkedType],
                'ORDER' => 'id',
            ]) as $row
        ) {
            $links[(int) $row['items_id']][] = (int) $row['linked_id'];
        }

        return $links;
    }

    /** @param class-string<CommonDBTM> $linkedType */
    public static function add(CommonDBTM $item, string $linkedType, int $linkedId): void
    {
        global $DB;

        if ($linkedId > 0 && !in_array($linkedId, self::ids($item, $linkedType), true)) {
            $DB->insert(DoraTestingTables::LINKS, [
                'itemtype'    => $item::class,
                'items_id'    => (int) $item->getID(),
                'linked_type' => $linkedType,
                'linked_id'   => $linkedId,
            ]);
        }
    }

    /** @param class-string<CommonDBTM> $linkedType */
    public static function remove(CommonDBTM $item, string $linkedType, int $linkedId): void
    {
        global $DB;

        $DB->delete(DoraTestingTables::LINKS, [
            'itemtype'    => $item::class,
            'items_id'    => (int) $item->getID(),
            'linked_type' => $linkedType,
            'linked_id'   => $linkedId,
        ]);
    }

    /**
     * Enregistre les fonctions choisies. Seuls des processus lisibles sont ajoutés ou retirés.
     *
     * @return bool vrai si la liste a changé
     */
    public static function saveFunctions(CommonDBTM $item, mixed $chosen): bool
    {
        $chosen = array_map('intval', array_filter(is_array($chosen) ? $chosen : [], 'is_scalar'));
        $before = self::ids($item, BusinessProcess::class);
        $added = array_keys(self::functions(array_values(array_diff($chosen, $before))));
        $removed = array_keys(self::functions(array_values(array_diff($before, $chosen))));
        foreach ($added as $id) {
            self::add($item, BusinessProcess::class, $id);
        }
        foreach ($removed as $id) {
            self::remove($item, BusinessProcess::class, $id);
        }

        return $added !== [] || $removed !== [];
    }

    /**
     * Processus lisibles (droit de la continuité, entités de la session) : tous, ou parmi $ids, avec leur
     * qualification « critique ou importante » du registre DORA, ces derniers d'abord.
     *
     * @param list<int>|null $ids
     * @return array<int, array{name: string, url: string, critical: bool}>
     */
    public static function functions(?array $ids = null): array
    {
        global $DB;

        if ($ids === [] || !BusinessProcess::canView()) {
            return [];
        }
        $processes = BusinessProcess::getTable();
        $dora = DoraFunction::getTable();
        $functions = [];
        foreach (
            $DB->request([
                'SELECT'    => ["$processes.id", "$processes.name", "$dora.criticality"],
                'FROM'      => $processes,
                'LEFT JOIN' => [
                    $dora => ['FKEY' => [$processes => 'id', $dora => 'plugin_grcmanager_businessprocesses_id']],
                ],
                'WHERE'     => array_merge(
                    $ids === null ? [] : ["$processes.id" => $ids],
                    EntityPerimeter::criteria($processes)
                ),
                'ORDER'     => "$processes.name",
            ]) as $row
        ) {
            $functions[(int) $row['id']] = [
                'name'     => (string) $row['name'],
                'url'      => BusinessProcess::getFormURLWithID((int) $row['id']),
                'critical' => (int) $row['criticality'] === RegisterTemplates::CRITICAL,
            ];
        }
        uasort($functions, static fn (array $a, array $b): int => $b['critical'] <=> $a['critical']);

        return $functions;
    }

    /**
     * Fonctions à proposer dans une fiche, les critiques ou importantes signalées.
     *
     * @return array<int, string>
     */
    public static function functionChoices(): array
    {
        return array_map(
            static fn (array $function): string => $function['critical']
                ? sprintf(__('%s (critical or important)', 'grcmanager'), $function['name'])
                : $function['name'],
            self::functions()
        );
    }

    /** Objet supprimé : les tests et TLPT ne le citent plus ; test supprimé : ses liens partent. */
    public static function forget(CommonDBTM $item): void
    {
        global $DB;

        if (!$DB->tableExists(DoraTestingTables::LINKS)) {
            return;
        }
        $id = (int) $item->getID();
        if ($item instanceof Supplier) {
            $DB->update(DoraTestingTables::TESTS, ['suppliers_id' => 0], ['suppliers_id' => $id]);
            foreach (['suppliers_id', 'suppliers_id_intelligence'] as $field) {
                $DB->update(DoraTestingTables::TLPTS, [$field => 0], [$field => $id]);
            }
        } elseif ($item instanceof DoraTest || $item instanceof DoraTlpt) {
            $DB->delete(DoraTestingTables::LINKS, ['itemtype' => $item::class, 'items_id' => $id]);
        } elseif ($item instanceof BusinessProcess || $item instanceof Nonconformity) {
            $DB->delete(DoraTestingTables::LINKS, ['linked_type' => $item::class, 'linked_id' => $id]);
        }
    }
}
