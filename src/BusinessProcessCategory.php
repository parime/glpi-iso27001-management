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

use GlpiPlugin\Grcmanager\Compat\Base\BusinessProcessCategoryBase;
use GlpiPlugin\Grcmanager\Install\Installer;
use Session;

/**
 * Issue #1644 : catégorie de processus métier (production, support, pilotage...), pour regrouper
 * les processus sur la BIA, le plan de continuité et la couverture des sauvegardes.
 *
 * Liste déroulante GLPI (intitulé) commune à toutes les entités, gérée depuis la page de
 * configuration du plugin (onglet Risques, BusinessProcessCategoryBlock) ; sa fiche et sa liste sont
 * les pages génériques des intitulés de GLPI. Même droit que les processus (rubrique continuité) :
 * lecture pour la voir, création, modification et suppression pour la gérer. Une catégorie supprimée
 * est retirée des processus qui l'avaient.
 */
class BusinessProcessCategory extends BusinessProcessCategoryBase
{
    public const RIGHTNAME = Installer::CONTINUITY_RIGHT;

    /** Colonne des processus métier qui désigne leur catégorie (0 : sans catégorie). */
    public const PROCESS_FIELD = 'plugin_grcmanager_businessprocesscategories_id';

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_businessprocesscategories';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Business process category', 'Business process categories', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-category-2';
    }

    /**
     * Fil d'Ariane de la fiche et de la liste génériques : Configuration > Plugins, comme le réglage
     * des catégories (page du plugin), au lieu de Configuration > Intitulés.
     *
     * @return array<int, string>
     */
    public static function getSectorizedDetails(): array
    {
        return ['config', 'plugin'];
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canCreate(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, CREATE);
    }

    public static function canUpdate(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function canDelete(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, DELETE);
    }

    public static function canPurge(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, PURGE);
    }

    /**
     * Catégories, par nom : identifiant => nom.
     *
     * @return array<int, string>
     */
    public static function names(): array
    {
        global $DB;

        $names = [];
        if (!$DB->tableExists(self::getTable())) {
            return $names;
        }
        $request = ['SELECT' => ['id', 'name'], 'FROM' => self::getTable(), 'ORDER' => ['name', 'id']];
        foreach ($DB->request($request) as $row) {
            $names[(int) $row['id']] = (string) $row['name'];
        }

        return $names;
    }

    /**
     * Lignes du réglage : chaque catégorie avec le nombre de processus visibles qui l'ont.
     *
     * @return list<array{id: int, name: string, comment: string, processes: int, url: string}>
     */
    public static function configRows(): array
    {
        global $DB;

        $counts = [];
        if (BusinessProcess::canView()) {
            foreach (
                $DB->request([
                    'SELECT' => [self::PROCESS_FIELD, 'COUNT' => 'id AS total'],
                    'FROM'   => BusinessProcess::getTable(),
                    'WHERE'  => getEntitiesRestrictCriteria(BusinessProcess::getTable(), '', '', true),
                    'GROUPBY' => self::PROCESS_FIELD,
                ]) as $row
            ) {
                $counts[(int) $row[self::PROCESS_FIELD]] = (int) $row['total'];
            }
        }
        $rows = [];
        foreach ($DB->request(['FROM' => self::getTable(), 'ORDER' => ['name', 'id']]) as $row) {
            $id = (int) $row['id'];
            $rows[] = [
                'id'        => $id,
                'name'      => (string) $row['name'],
                'comment'   => (string) ($row['comment'] ?? ''),
                'processes' => $counts[$id] ?? 0,
                'url'       => self::getFormURLWithID($id),
            ];
        }

        return $rows;
    }

    /**
     * Regroupe des lignes par catégorie, dans l'ordre des noms de catégorie, « sans catégorie » en
     * dernier. Fonction pure : $categoryOf donne la liste des catégories d'une ligne (une ligne peut
     * relever de plusieurs catégories, par exemple un actif utilisé par plusieurs processus).
     *
     * @template T
     * @param list<T> $rows
     * @param callable(T): list<int> $categoryOf
     * @param array<int, string> $names identifiant => nom des catégories connues
     * @return list<array{id: int, name: string, rows: list<T>}> id 0 : sans catégorie
     */
    public static function group(array $rows, callable $categoryOf, array $names): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $ids = array_values(array_unique(array_filter(
                $categoryOf($row),
                static fn (int $id): bool => isset($names[$id])
            )));
            foreach ($ids === [] ? [0] : $ids as $id) {
                $groups[$id][] = $row;
            }
        }
        $result = [];
        foreach ($names as $id => $name) {
            if (isset($groups[$id])) {
                $result[] = ['id' => $id, 'name' => $name, 'rows' => $groups[$id]];
            }
        }
        if (isset($groups[0])) {
            $result[] = ['id' => 0, 'name' => '', 'rows' => $groups[0]];
        }

        return $result;
    }

    public function cleanDBonPurge()
    {
        global $DB;

        // Les processus de la catégorie redeviennent « sans catégorie ».
        $DB->update(BusinessProcess::getTable(), [self::PROCESS_FIELD => 0], [self::PROCESS_FIELD => $this->getID()]);
    }
}
