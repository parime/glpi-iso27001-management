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
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\BusinessDataItemBase;
use GlpiPlugin\Grcmanager\Install\BusinessDataTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Continuity\BusinessDataRules as Rules;
use GlpiPlugin\Grcmanager\Services\Impact\ImpactGraph;
use Log;
use Session;

/**
 * Issue #1329 : élément GLPI qui stocke ou traite une donnée métier (application, instance de base
 * de données, serveur, fournisseur en nuage...). Mêmes types que les dépendances d'un processus
 * (BusinessProcessItem::getItemtypes()), qui portent leur RPO sur l'onglet « Classification C/I/D ».
 *
 * - onglet « Stockage et traitement » de la donnée : les éléments, leur RPO, et ceux qui stockent la
 *   donnée sans tenir le RPO qu'elle exige ;
 * - onglet « Données métier » de l'élément, seulement s'il en stocke ou en traite.
 *
 * Lier un élément exige de pouvoir modifier la donnée et de pouvoir lire l'élément. Un élément que
 * la personne ne peut pas lire n'est jamais nommé.
 */
class BusinessDataItem extends BusinessDataItemBase
{
    public const RIGHTNAME = Installer::CONTINUITY_RIGHT;

    public const DATA_FIELD = 'plugin_grcmanager_businessdatas_id';

    public static function getTable($classname = null)
    {
        return BusinessDataTables::ITEMS;
    }

    public static function getTypeName($nb = 0)
    {
        return __('Storage and processing', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-database';
    }

    /**
     * @return list<string>
     */
    public static function getItemtypes(): array
    {
        return BusinessProcessItem::getItemtypes();
    }

    /**
     * @return array<string, string>
     */
    public static function getRoles(): array
    {
        return [
            Rules::ROLE_STORAGE    => __('Stores it', 'grcmanager'),
            Rules::ROLE_PROCESSING => __('Processes it', 'grcmanager'),
        ];
    }

    /**
     * Éléments lisibles liés à la donnée, avec leur RPO et l'écart face au RPO exigé.
     *
     * @return array{items: list<array<string, mixed>>, effective_rpo: int, hidden: int}
     */
    public static function itemsForData(BusinessData $data, int $requiredRpo): array
    {
        $durations = BusinessProcess::getDurationOptions();
        $effective = Rules::effectiveRpo((int) $data->fields['rpo_hours'], $requiredRpo);
        $rows = [];
        $hidden = 0;
        foreach ((new self())->find([self::DATA_FIELD => (int) $data->getID()], ['itemtype', 'id']) as $link) {
            $node = ImpactAnalysis::describe(ImpactGraph::key((string) $link['itemtype'], (int) $link['items_id']));
            if (!$node['visible']) {
                $hidden++;
                continue;
            }
            $role = Rules::normalizeRole($link['role']);
            $rows[] = [
                'link_id'   => (int) $link['id'],
                'label'     => (string) $node['label'],
                'url'       => (string) $node['url'],
                'role'      => $role,
                'comment'   => (string) $link['comment'],
                'rpo_label' => $durations[(int) $node['rpo']] ?? '',
                'late'      => Rules::storageLate($role, (int) $node['rpo'], $effective),
            ];
        }

        return ['items' => $rows, 'effective_rpo' => $effective, 'hidden' => $hidden];
    }

    /**
     * Données lisibles stockées ou traitées par l'élément.
     *
     * @return list<array<string, mixed>>
     */
    public static function dataForItem(string $itemtype, int $itemsId): array
    {
        if (!BusinessData::canView()) {
            return [];
        }
        $data = new BusinessData();
        $rows = [];
        foreach ((new self())->find(['itemtype' => $itemtype, 'items_id' => $itemsId]) as $link) {
            if (!$data->getFromDB((int) $link[self::DATA_FIELD]) || !$data->can($data->getID(), READ)) {
                continue;
            }
            $rows[] = [
                'name'    => (string) $data->fields['name'],
                'url'     => $data->getLinkURL(),
                'role'    => Rules::normalizeRole($link['role']),
                'comment' => (string) $link['comment'],
                'confidentiality' => (string) $data->fields['confidentiality'],
                'integrity'       => (string) $data->fields['integrity'],
                'availability'    => (string) $data->fields['availability'],
            ];
        }
        usort($rows, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $rows;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || $item->isNewItem() || !BusinessData::canView()) {
            return '';
        }
        if ($item instanceof BusinessData) {
            return self::createTabEntry(
                self::getTypeName(Session::getPluralNumber()),
                countElementsInTable(self::getTable(), [self::DATA_FIELD => $item->getID()]),
                $item::class,
                self::getIcon()
            );
        }
        if (!in_array($item::class, self::getItemtypes(), true)) {
            return '';
        }
        // Sur un actif, l'onglet n'apparaît que s'il porte des données métier : pas d'onglet vide.
        $count = count(self::dataForItem($item::class, (int) $item->getID()));
        if ($count === 0) {
            return '';
        }

        return self::createTabEntry(
            BusinessData::getTypeName(Session::getPluralNumber()),
            $count,
            $item::class,
            BusinessData::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : droits revérifiés.
        if (
            !$item instanceof CommonDBTM || $item->isNewItem() || !BusinessData::canView()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        if ($item instanceof BusinessData) {
            $required = BusinessDataProcess::processesForData($item)['required'];
            TemplateRenderer::getInstance()->display('@grcmanager/tabs/business_data_items.html.twig', [
                'item'      => $item,
                'analysis'  => self::itemsForData($item, $required['rpo']),
                'roles'     => self::getRoles(),
                'durations' => BusinessProcess::getDurationOptions(),
                'itemtypes' => self::getItemtypes(),
                'can_edit'  => $item->can($item->getID(), UPDATE),
                'form_url'  => self::getFormURL(),
            ]);

            return true;
        }
        if (!in_array($item::class, self::getItemtypes(), true)) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/item_business_data.html.twig', [
            'data'   => self::dataForItem($item::class, (int) $item->getID()),
            'roles'  => self::getRoles(),
            'levels' => AssetClassification::getLevels(),
        ]);

        return true;
    }

    public function prepareInputForAdd($input)
    {
        $dataId = (int) ($input[self::DATA_FIELD] ?? 0);
        $itemtype = (string) ($input['itemtype'] ?? '');
        $itemsId = (int) ($input['items_id'] ?? 0);
        $data = new BusinessData();
        if (!$data->getFromDB($dataId) || !$data->can($data->getID(), UPDATE)) {
            return false;
        }
        if (!in_array($itemtype, self::getItemtypes(), true) || $itemsId <= 0) {
            Session::addMessageAfterRedirect(htmlescape(__('Choose an item to link.', 'grcmanager')), false, ERROR);

            return false;
        }
        // $itemtype est borné par la liste blanche des types liables juste au-dessus.
        // nosemgrep: php.lang.security.injection.tainted-object-instantiation.tainted-object-instantiation
        $item = new $itemtype();
        if (!$item->can($itemsId, READ)) {
            return false;
        }
        $existing = [self::DATA_FIELD => $dataId, 'itemtype' => $itemtype, 'items_id' => $itemsId];
        if (countElementsInTable(self::getTable(), $existing) > 0) {
            Session::addMessageAfterRedirect(
                htmlescape(__('This item is already linked to the business data.', 'grcmanager')),
                false,
                WARNING
            );

            return false;
        }

        return $existing + [
            'role'    => Rules::normalizeRole($input['role'] ?? ''),
            'comment' => mb_substr(trim((string) ($input['comment'] ?? '')), 0, 255),
        ];
    }

    public function prepareInputForUpdate($input)
    {
        // Seuls le rôle et le commentaire changent : la donnée et l'élément restent ceux du lien.
        $clean = ['id' => (int) ($input['id'] ?? 0)];
        if (array_key_exists('role', $input)) {
            $clean['role'] = Rules::normalizeRole($input['role']);
        }
        if (array_key_exists('comment', $input)) {
            $clean['comment'] = mb_substr(trim((string) $input['comment']), 0, 255);
        }

        return $clean;
    }

    public function post_addItem()
    {
        $this->history(Log::HISTORY_ADD_SUBITEM);
    }

    public function post_purgeItem()
    {
        $this->history(Log::HISTORY_DELETE_SUBITEM);
    }

    private function history(int $action): void
    {
        $label = sprintf('%s #%d', $this->fields['itemtype'], $this->fields['items_id']);
        Log::history(
            (int) $this->fields[self::DATA_FIELD],
            BusinessData::class,
            $action === Log::HISTORY_ADD_SUBITEM ? [0, '', $label] : [0, $label, ''],
            self::class,
            $action
        );
    }

    /**
     * Hooks::ITEM_PURGE (hook.php) : un élément supprimé définitivement ne stocke plus aucune donnée.
     */
    public static function forgetItem(CommonDBTM $item): void
    {
        global $DB;

        if ($DB->tableExists(self::getTable())) {
            $DB->delete(self::getTable(), ['itemtype' => $item::class, 'items_id' => (int) $item->getID()]);
        }
    }
}
