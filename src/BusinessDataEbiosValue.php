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
use GlpiPlugin\Grcmanager\Compat\Base\BusinessDataEbiosValueBase;
use GlpiPlugin\Grcmanager\Install\BusinessDataTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use Log;
use Session;

/**
 * Issue #1372 : donnée métier citée par une valeur métier d'une étude EBIOS RM (atelier 1).
 *
 * Le lien se choisit sur la valeur métier, dans l'atelier 1 de l'étude : il faut pouvoir modifier
 * l'étude (droit des registres sensibles et entité) et lire la donnée (droit de la continuité et
 * entité). L'onglet « EBIOS RM » de la donnée liste, en lecture, les études et valeurs qui la
 * citent. Une étude ou une donnée que la personne ne peut pas lire n'est jamais nommée : elle est
 * seulement comptée.
 */
class BusinessDataEbiosValue extends BusinessDataEbiosValueBase
{
    public const RIGHTNAME = Installer::CONTINUITY_RIGHT;

    public const DATA_FIELD = 'plugin_grcmanager_businessdatas_id';
    public const VALUE_FIELD = 'plugin_grcmanager_ebiosvalues_id';

    public static function getTable($classname = null)
    {
        return BusinessDataTables::EBIOS_VALUES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Business data of a business value', 'Business data of business values', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-diamond';
    }

    /**
     * Les deux registres sont lisibles : la continuité (données) et les registres sensibles (études).
     */
    public static function canSeeBothSides(): bool
    {
        return BusinessData::canView() && EbiosStudy::canView();
    }

    /**
     * Valeurs métier lisibles qui citent la donnée, avec leur étude.
     *
     * @return array{values: list<array<string, mixed>>, hidden: int}
     */
    public static function valuesForData(BusinessData $data): array
    {
        $value = new EbiosValue();
        $study = new EbiosStudy();
        $statuses = EbiosStudy::getStatuses();
        $rows = [];
        $hidden = 0;
        foreach ((new self())->find([self::DATA_FIELD => (int) $data->getID()]) as $link) {
            if (
                !$value->getFromDB((int) $link[self::VALUE_FIELD])
                || !$study->getFromDB((int) $value->fields[EbiosElement::STUDY_FK]) || !$study->canViewItem()
            ) {
                $hidden++;
                continue;
            }
            $rows[] = [
                'link_id'    => (int) $link['id'],
                'value'      => (string) $value->fields['name'],
                'study'      => (string) $study->fields['name'],
                'status'     => $statuses[(string) ($study->fields['status'] ?? '')] ?? '',
                // L'étude s'ouvre sur son atelier 1, où la valeur métier est décrite.
                'url'        => TabLink::forItem(EbiosStudy::class, (int) $study->getID(), EbiosStudy::class, 1),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => [$a['study'], $a['value']] <=> [$b['study'], $b['value']]);

        return ['values' => $rows, 'hidden' => $hidden];
    }

    /**
     * Données lisibles citées par chaque valeur métier de l'étude (atelier 1), et nombre de celles que
     * la personne ne voit pas.
     *
     * @param list<int> $valueIds
     * @return array<int, array{data: list<array<string, mixed>>, hidden: int, used: list<int>}>
     */
    public static function dataForValues(array $valueIds): array
    {
        $result = [];
        foreach ($valueIds as $valueId) {
            $result[$valueId] = ['data' => [], 'hidden' => 0, 'used' => []];
        }
        if ($valueIds === [] || !BusinessData::canView()) {
            return $result;
        }
        $data = new BusinessData();
        foreach ((new self())->find([self::VALUE_FIELD => $valueIds]) as $link) {
            $valueId = (int) $link[self::VALUE_FIELD];
            $result[$valueId]['used'][] = (int) $link[self::DATA_FIELD];
            if (!$data->getFromDB((int) $link[self::DATA_FIELD]) || !$data->canViewItem()) {
                $result[$valueId]['hidden']++;
                continue;
            }
            $result[$valueId]['data'][] = [
                'link_id'  => (int) $link['id'],
                'name'     => (string) $data->fields['name'],
                'url'      => $data->getLinkURL(),
                'personal' => (int) $data->fields['is_personal_data'] === 1,
            ];
        }
        foreach ($result as &$entry) {
            usort($entry['data'], static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
        }

        return $result;
    }

    /**
     * Données métier que la personne peut lire, à proposer sur une valeur métier.
     *
     * @return array<int, string>
     */
    public static function dataChoices(): array
    {
        if (!BusinessData::canView()) {
            return [];
        }
        $data = new BusinessData();
        $choices = [];
        foreach ($data->find([], ['name ASC']) as $row) {
            if ($data->getFromDB((int) $row['id']) && $data->canViewItem()) {
                $choices[(int) $row['id']] = (string) $row['name'];
            }
        }

        return $choices;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof BusinessData || $item->isNewItem() || !self::canSeeBothSides()) {
            return '';
        }

        return self::createTabEntry(
            'EBIOS RM',
            countElementsInTable(self::getTable(), [self::DATA_FIELD => $item->getID()]),
            $item::class,
            self::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : droits revérifiés.
        if (
            !$item instanceof BusinessData || $item->isNewItem() || !self::canSeeBothSides()
            || !$item->canViewItem()
        ) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/business_data_ebios.html.twig', [
            'analysis'   => self::valuesForData($item),
            'studies_url' => EbiosStudy::getSearchURL(),
        ]);

        return true;
    }

    /**
     * La personne peut-elle gérer ce lien ? Elle modifie l'étude de la valeur métier et lit la donnée.
     */
    public static function canManage(int $dataId, int $valueId): bool
    {
        $data = new BusinessData();
        $value = new EbiosValue();
        if (!$data->getFromDB($dataId) || !$data->canViewItem() || !$value->getFromDB($valueId)) {
            return false;
        }

        return $value->canUpdateItem();
    }

    public function prepareInputForAdd($input)
    {
        $dataId = (int) ($input[self::DATA_FIELD] ?? 0);
        $valueId = (int) ($input[self::VALUE_FIELD] ?? 0);
        if ($dataId <= 0 || $valueId <= 0) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Choose the business data to link to the business value.', 'grcmanager')),
                false,
                ERROR
            );

            return false;
        }
        if (!self::canManage($dataId, $valueId)) {
            return false;
        }
        $existing = [self::DATA_FIELD => $dataId, self::VALUE_FIELD => $valueId];
        if (countElementsInTable(self::getTable(), $existing) > 0) {
            Session::addMessageAfterRedirect(
                htmlescape(__('This business data is already linked to the business value.', 'grcmanager')),
                false,
                WARNING
            );

            return false;
        }

        return $existing;
    }

    public function prepareInputForUpdate($input)
    {
        // Rien à modifier : un lien se crée ou se retire.
        return false;
    }

    public function post_addItem()
    {
        $this->history(Log::HISTORY_ADD_SUBITEM);
    }

    public function post_purgeItem()
    {
        $this->history(Log::HISTORY_DELETE_SUBITEM);
    }

    /**
     * Historique des deux fiches : la donnée et l'étude de la valeur métier.
     */
    private function history(int $action): void
    {
        $value = new EbiosValue();
        $studyId = $value->getFromDB((int) $this->fields[self::VALUE_FIELD])
            ? (int) $value->fields[EbiosElement::STUDY_FK]
            : 0;
        $sides = [
            [BusinessData::class, (int) $this->fields[self::DATA_FIELD], EbiosValue::getTypeName(1), self::VALUE_FIELD],
            [EbiosStudy::class, $studyId, BusinessData::getTypeName(1), self::DATA_FIELD],
        ];
        foreach ($sides as [$itemtype, $itemsId, $otherLabel, $otherField]) {
            if ($itemsId <= 0) {
                continue;
            }
            $label = sprintf('%s #%d', $otherLabel, (int) $this->fields[$otherField]);
            Log::history(
                $itemsId,
                $itemtype,
                $action === Log::HISTORY_ADD_SUBITEM ? [0, '', $label] : [0, $label, ''],
                self::class,
                $action
            );
        }
    }

    /**
     * Une valeur métier retirée de son étude ne cite plus aucune donnée.
     */
    public static function forgetValue(int $valueId): void
    {
        (new self())->deleteByCriteria([self::VALUE_FIELD => $valueId]);
    }
}
