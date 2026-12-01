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

use GlpiPlugin\Grcmanager\Compat\Base\RiskCategoryBase;
use GlpiPlugin\Grcmanager\Services\Risk\RiskTaxonomyRules;
use Session;

/**
 * Issue #1181 : catégorie de la taxonomie des risques.
 *
 * Deux sortes de lignes :
 * - une famille ajoutée par l'organisation (is_family = 1, racine) : stratégique, financier,
 *   conformité... ; elle s'ajoute aux cinq familles d'origine du registre (Risk::getCategories())
 *   sous la clé « tx<id> », et son appétence se règle comme celle d'une famille d'origine
 *   (RiskAppetite) ;
 * - une sous-catégorie, sous une famille (d'origine ou ajoutée) ou sous une autre sous-catégorie,
 *   avec une appétence, une tolérance et une déclaration facultatives : sans réglage propre, elle
 *   hérite de son parent le plus proche qui en a un, puis de la famille (RiskTaxonomyRules).
 *
 * L'arbre se gère dans la page de configuration du plugin (onglet Risques, RiskTaxonomyBlock),
 * l'appétence dans la page « Appétence et tolérance au risque ». Comme le registre, la taxonomie est
 * commune à toutes les entités et relève du droit des registres sensibles. Une catégorie utilisée
 * par un risque, un indicateur ou une sous-catégorie ne se supprime pas.
 */
class RiskCategory extends RiskCategoryBase
{
    public const RIGHTNAME = 'plugin_grcmanager_sensitive';

    /** @var array<int, array<string, mixed>>|null */
    private static ?array $cache = null;

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_riskcategories';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Risk category', 'Risk categories', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-sitemap';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canCreate(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function canUpdate(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function canPurge(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    /**
     * Toutes les lignes, par identifiant.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function nodes(): array
    {
        global $DB;

        if (self::$cache === null) {
            self::$cache = [];
            if ($DB->tableExists(self::getTable())) {
                foreach ($DB->request(['FROM' => self::getTable(), 'ORDER' => ['name', 'id']]) as $row) {
                    self::$cache[(int) $row['id']] = $row;
                }
            }
        }

        return self::$cache;
    }

    public static function clearCache(): void
    {
        self::$cache = null;
    }

    /**
     * Lignes au format de RiskTaxonomyRules.
     *
     * @return array<int, array{parent: int, name: string, is_family: bool, appetite_level: string,
     *     tolerance_level: string, statement: string}>
     */
    public static function ruleNodes(): array
    {
        $nodes = [];
        foreach (self::nodes() as $id => $row) {
            $nodes[$id] = [
                'parent'          => (int) $row['plugin_grcmanager_riskcategories_id'],
                'name'            => (string) $row['name'],
                'is_family'       => (int) $row['is_family'] === 1,
                'appetite_level'  => (string) $row['appetite_level'],
                'tolerance_level' => (string) $row['tolerance_level'],
                'statement'       => (string) ($row['statement'] ?? ''),
            ];
        }

        return $nodes;
    }

    /**
     * Familles ajoutées : clé « tx<id> » => libellé.
     *
     * @return array<string, string>
     */
    public static function families(): array
    {
        $families = [];
        foreach (self::nodes() as $id => $row) {
            if ((int) $row['is_family'] === 1) {
                $families[RiskTaxonomyRules::familyKey($id)] = (string) $row['name'];
            }
        }

        return $families;
    }

    /** Clé de la famille d'une ligne (la sienne pour une famille ajoutée), vide si inconnue. */
    public static function familyOf(int $id): string
    {
        $row = self::nodes()[$id] ?? null;
        if ($row === null) {
            return '';
        }

        return (int) $row['is_family'] === 1 ? RiskTaxonomyRules::familyKey($id) : (string) $row['category'];
    }

    /** Sous-catégorie existante (pas une famille). */
    public static function isSubcategory(int $id): bool
    {
        $row = self::nodes()[$id] ?? null;

        return $row !== null && (int) $row['is_family'] === 0;
    }

    /** Libellé complet « Famille > Parent > Catégorie ». */
    public static function pathLabel(int $id): string
    {
        $family = self::familyOf($id);

        return RiskTaxonomyRules::path(self::ruleNodes(), $id, Risk::getCategories()[$family] ?? '');
    }

    /**
     * Sous-catégories, dans l'ordre de l'arbre, famille par famille : identifiant => libellé complet.
     *
     * @return array<int, string>
     */
    public static function subcategoryOptions(): array
    {
        $nodes = self::ruleNodes();
        $options = [];
        foreach (Risk::getCategories() as $family => $label) {
            foreach (array_keys(self::familyTree($family)) as $id) {
                $options[$id] = RiskTaxonomyRules::path($nodes, $id, $label);
            }
        }

        return $options;
    }

    /**
     * Sous-catégories d'une famille dans l'ordre de l'arbre : identifiant => profondeur (1 = enfant
     * direct de la famille). La ligne d'une famille ajoutée n'y figure pas.
     *
     * @return array<int, int>
     */
    public static function familyTree(string $family): array
    {
        $nodes = self::ruleNodes();
        $familyId = RiskTaxonomyRules::familyNodeId($family);
        if ($familyId > 0) {
            return isset($nodes[$familyId]) && $nodes[$familyId]['is_family'] ? array_map(
                static fn (int $depth): int => $depth + 1,
                RiskTaxonomyRules::treeOrder($nodes, $familyId)
            ) : [];
        }
        // Famille d'origine : racines rattachées à la famille par leur colonne `category`.
        $order = [];
        foreach (self::nodes() as $id => $row) {
            if (
                (int) $row['is_family'] === 1
                || (int) $row['plugin_grcmanager_riskcategories_id'] !== 0
                || (string) $row['category'] !== $family
            ) {
                continue;
            }
            $order[$id] = 1;
            foreach (RiskTaxonomyRules::treeOrder($nodes, $id) as $child => $depth) {
                $order[$child] = $depth + 2;
            }
        }

        return $order;
    }

    /**
     * Appétence effective pour un risque de la famille $category, rangé dans la sous-catégorie
     * $nodeId (0 : la famille seule). Une sous-catégorie d'une autre famille est ignorée.
     *
     * @return array{appetite: string, tolerance: string, statement: string, source: int, defined: bool}
     */
    public static function effective(string $category, int $nodeId): array
    {
        $family = RiskAppetite::all()[$category] ?? null;
        if ($nodeId > 0 && (!self::isSubcategory($nodeId) || self::familyOf($nodeId) !== $category)) {
            $nodeId = 0;
        }

        return RiskTaxonomyRules::effective(self::ruleNodes(), $nodeId, is_array($family) ? [
            'appetite_level'  => (string) $family['appetite_level'],
            'tolerance_level' => (string) ($family['tolerance_level'] ?? ''),
            'statement'       => (string) ($family['statement'] ?? ''),
        ] : null);
    }

    /**
     * Le libellé d'où vient l'appétence : la sous-catégorie qui la fixe, ou la famille.
     *
     * @param array{source: int, defined: bool} $effective
     */
    public static function sourceLabel(array $effective, string $category): string
    {
        if (!$effective['defined']) {
            return '';
        }

        return $effective['source'] > 0
            ? self::pathLabel($effective['source'])
            : (Risk::getCategories()[$category] ?? '');
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $input = $this->cleanInput($input);
        if ($input === false) {
            return false;
        }
        $parent = (int) ($input['plugin_grcmanager_riskcategories_id'] ?? 0);
        $category = (string) ($input['category'] ?? '');
        $nodes = self::ruleNodes();
        if ($parent > 0) {
            // Sous une famille ajoutée ou une sous-catégorie : la famille vient du parent.
            if (!isset($nodes[$parent])) {
                return $this->refuse(__('The parent category does not exist.', 'grcmanager'));
            }
            if (RiskTaxonomyRules::depth($nodes, $parent) >= RiskTaxonomyRules::MAX_DEPTH) {
                return $this->refuse(sprintf(
                    __('The taxonomy is limited to %d levels under a family.', 'grcmanager'),
                    RiskTaxonomyRules::MAX_DEPTH
                ));
            }
            $input['category']  = self::familyOf($parent);
            $input['is_family'] = 0;
        } elseif ($category === '') {
            // Nouvelle famille, à la racine.
            $input['is_family'] = 1;
            $input['plugin_grcmanager_riskcategories_id'] = 0;
        } elseif (array_key_exists($category, Risk::builtinCategories())) {
            // Sous-catégorie directement sous une famille d'origine.
            $input['is_family'] = 0;
            $input['plugin_grcmanager_riskcategories_id'] = 0;
        } elseif (isset(self::families()[$category])) {
            // Directement sous une famille ajoutée : rattachée à sa ligne.
            $input['plugin_grcmanager_riskcategories_id'] = RiskTaxonomyRules::familyNodeId($category);
            $input['is_family'] = 0;
        } else {
            return $this->refuse(__('Unknown risk family.', 'grcmanager'));
        }
        $input['date_creation'] = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');

        return $input;
    }

    /**
     * Seuls le libellé, le code et le commentaire changent ici : la place dans l'arbre est fixée à la
     * création (déplacer une catégorie changerait la famille de ses risques). L'appétence se règle
     * dans sa page (RiskAppetite::saveSubcategories(), qui passe la clé « _appetite »).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        $appetite = !empty($input['_appetite']);
        unset(
            $input['_appetite'],
            $input['plugin_grcmanager_riskcategories_id'],
            $input['category'],
            $input['is_family']
        );
        if (!$appetite) {
            unset(
                $input['appetite_level'],
                $input['tolerance_level'],
                $input['statement'],
                $input['users_id_approval'],
                $input['is_direction_approval'],
                $input['date_approval']
            );
        }
        if (array_key_exists('name', $input) || array_key_exists('code', $input)) {
            $clean = $this->cleanInput($input + ['name' => $this->fields['name'] ?? '']);
            if ($clean === false) {
                return false;
            }
            $input = $clean;
        }
        $input['date_mod'] = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');

        return $input;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function cleanInput(array $input): array|false
    {
        $input['name'] = trim((string) ($input['name'] ?? ''));
        if ($input['name'] === '') {
            return $this->refuse(__('A risk category needs a name.', 'grcmanager'));
        }
        $input['name'] = mb_substr($input['name'], 0, 255);
        if (array_key_exists('code', $input)) {
            $input['code'] = mb_substr(trim((string) $input['code']), 0, 32);
        }
        if (!isset($input['id'])) {
            // Création : aucune appétence ni approbation ne vient de la requête.
            unset(
                $input['appetite_level'],
                $input['tolerance_level'],
                $input['statement'],
                $input['users_id_approval'],
                $input['is_direction_approval'],
                $input['date_approval']
            );
        }

        return $input;
    }

    private function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /**
     * Pourquoi cette catégorie ne peut pas être supprimée (vide : elle peut l'être).
     */
    public function deletionBlocker(): string
    {
        $id = (int) ($this->fields['id'] ?? 0);
        if (countElementsInTable(self::getTable(), ['plugin_grcmanager_riskcategories_id' => $id]) > 0) {
            return __('This category has sub-categories: delete them first.', 'grcmanager');
        }
        $isFamily = (int) ($this->fields['is_family'] ?? 0) === 1;
        $risks = $isFamily
            ? ['category' => RiskTaxonomyRules::familyKey($id)]
            : ['plugin_grcmanager_riskcategories_id' => $id];
        if (countElementsInTable(Risk::getTable(), $risks) > 0) {
            return __('Risks are filed in this category: move them to another category first.', 'grcmanager');
        }
        if (
            $isFamily
            && countElementsInTable(RiskIndicator::getTable(), ['category' => RiskTaxonomyRules::familyKey($id)]) > 0
        ) {
            return __('Risk indicators use this family: change their category first.', 'grcmanager');
        }

        return '';
    }

    public function pre_deleteItem()
    {
        $blocker = $this->deletionBlocker();
        if ($blocker !== '') {
            $this->refuse($blocker);

            return false;
        }

        return true;
    }

    public function post_addItem()
    {
        self::clearCache();
        AuditLog::record('config_change', self::class, (int) $this->fields['id'], 0, 'success', [
            'risk_category' => 'add', 'family' => self::familyOf((int) $this->fields['id']),
        ]);
    }

    public function post_updateItem($history = true)
    {
        self::clearCache();
        if ($this->updates !== []) {
            AuditLog::record('config_change', self::class, (int) $this->fields['id'], 0, 'success', [
                'risk_category' => 'update', 'fields' => array_values($this->updates),
            ]);
        }
    }

    public function post_purgeItem()
    {
        global $DB;

        self::clearCache();
        $id = (int) $this->fields['id'];
        if ((int) $this->fields['is_family'] === 1) {
            // L'appétence d'une famille supprimée n'a plus d'objet.
            $DB->delete(RiskAppetite::getTable(), ['category' => RiskTaxonomyRules::familyKey($id)]);
            RiskAppetite::clearCache();
        }
        AuditLog::record('config_change', self::class, $id, 0, 'success', ['risk_category' => 'purge']);
    }
}
