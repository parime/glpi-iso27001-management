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

use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\BusinessDataBase;
use GlpiPlugin\Grcmanager\Install\BusinessDataTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Classification\ClassificationLevels;
use GlpiPlugin\Grcmanager\Services\Continuity\BusinessImpactRules;
use Log;
use Session;

/**
 * Issue #1329 : registre des données métier (fichier clients, paie, plans de fabrication...),
 * distinct des actifs informatiques. Une donnée a un responsable, une classification C/I/D, un RPO
 * (perte maximale admissible) et peut contenir des données personnelles.
 *
 * - onglet « Processus métier » : les processus qui la créent, la modifient ou la lisent
 *   (BusinessDataProcess), et le RPO qu'ils lui imposent ; même lien depuis le processus (onglet
 *   « Données métier ») : on part du processus comme de la donnée ;
 * - onglet « Stockage et traitement » : les applications, bases, serveurs ou fournisseurs qui la
 *   stockent ou la traitent (BusinessDataItem), avec leur RPO ;
 * - issue #1372 : traitements du registre RGPD qui la citent (onglet du registre des traitements,
 *   lien géré des deux côtés) et valeurs métier des études EBIOS RM qui la recouvrent (onglet
 *   « EBIOS RM », lien choisi dans l'atelier 1 de l'étude) ;
 * - actif support d'un risque du registre (onglet « Risques ») ;
 * - couche « Données métier » de la cartographie du SI, entre les applications et les processus.
 *
 * Même droit que les processus métier (Installer::CONTINUITY_RIGHT), contrôlé avec l'entité.
 */
class BusinessData extends BusinessDataBase
{
    public const RIGHTNAME = Installer::CONTINUITY_RIGHT;

    public static function getTable($classname = null)
    {
        return BusinessDataTables::DATA;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Business data', 'Business data', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-file-database';
    }

    public function maybeRecursive()
    {
        return true;
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(Session::getPluralNumber()),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
            'links' => [
                'search' => self::getSearchURL(false),
                'add'    => self::canCreate() ? self::getFormURL(false) : '',
            ],
        ];
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(BusinessDataProcess::class, $tabs, $options)
            ->addStandardTab(BusinessDataItem::class, $tabs, $options)
            // Issue #1372 : traitements du registre RGPD qui la citent (droit RGPD) et études EBIOS RM
            // dont une valeur métier la recouvre (droit des registres sensibles).
            ->addStandardTab(ProcessingActivity::class, $tabs, $options)
            ->addStandardTab(BusinessDataEbiosValue::class, $tabs, $options)
            // Actif support des risques du registre (droit des registres sensibles).
            ->addStandardTab(Risk::class, $tabs, $options)
            ->addStandardTab(Cartography::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    /**
     * Niveaux de classification proposés, avec « non classée ».
     *
     * @return array<string, string>
     */
    public static function levelChoices(): array
    {
        return ['' => __('Not classified', 'grcmanager')] + AssetClassification::getLevels();
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        TemplateRenderer::getInstance()->display('@grcmanager/business_data_form.html.twig', [
            'item'       => $this,
            'params'     => $options,
            'levels'     => self::levelChoices(),
            'durations'  => [0 => Dropdown::EMPTY_VALUE] + BusinessProcess::getDurationOptions(),
            'gdpr_url'   => ProcessingActivity::canView() ? ProcessingActivity::getSearchURL() : '',
            // Issue #1372 : traitements qui la citent, pour garder l'indicateur cohérent.
            'gdpr_count' => !$this->isNewItem() && ProcessingActivity::canView()
                ? count(ProcessingActivity::getForItem($this)) : 0,
        ]);

        return true;
    }

    public function prepareInputForAdd($input)
    {
        return $this->checkInput($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        // Le droit est contrôlé sur l'entité actuelle : un formulaire forgé ne la change pas.
        unset($input['entities_id']);

        return $this->checkInput($input, false);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd)
    {
        if ($isAdd || array_key_exists('name', $input)) {
            $input['name'] = trim((string) ($input['name'] ?? ''));
            if ($input['name'] === '') {
                Session::addMessageAfterRedirect(
                    htmlescape(__('Give the business data a name.', 'grcmanager')),
                    false,
                    ERROR
                );

                return false;
            }
        }
        foreach (ClassificationLevels::AXES as $axis) {
            if (array_key_exists($axis, $input)) {
                $input[$axis] = ClassificationLevels::sanitize(is_string($input[$axis]) ? $input[$axis] : null) ?? '';
            }
        }
        if (array_key_exists('rpo_hours', $input)) {
            $input['rpo_hours'] = BusinessImpactRules::sanitizeDuration($input['rpo_hours']);
        }
        if (array_key_exists('is_personal_data', $input)) {
            $input['is_personal_data'] = (int) (bool) $input['is_personal_data'];
        }

        return $input;
    }

    public function cleanDBonPurge()
    {
        $criteria = ['plugin_grcmanager_businessdatas_id' => $this->getID()];
        (new BusinessDataProcess())->deleteByCriteria($criteria);
        (new BusinessDataItem())->deleteByCriteria($criteria);
        // Issue #1372 : ni citée par une valeur métier EBIOS RM, ni par le registre des traitements.
        (new BusinessDataEbiosValue())->deleteByCriteria($criteria);
        ProcessingActivity::forgetItem($this);
        // La donnée n'est plus l'actif support d'aucun risque.
        Risk::forgetLinkedItem($this);
    }

    /**
     * Classification C/I/D des données visibles, par identifiant (libellés des listes du risque).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function classificationsById(): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'SELECT' => array_merge(['id'], ClassificationLevels::AXES),
                'FROM'   => self::getTable(),
            ]) as $row
        ) {
            $rows[(int) $row['id']] = $row;
        }

        return $rows;
    }

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = [];
        $tab[] = ['id' => 'common', 'name' => self::getTypeName(1)];
        $tab[] = [
            'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Name'),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = ['id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number'];
        $tab[] = [
            'id' => 3, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
            'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
        ];
        $tab[] = [
            'id' => 4, 'table' => 'glpi_groups', 'field' => 'completename', 'linkfield' => 'groups_id',
            'name' => __('Group'), 'datatype' => 'dropdown',
        ];
        $tab[] = [
            'id' => 5, 'table' => $table, 'field' => 'confidentiality', 'name' => __('Confidentiality', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'integrity', 'name' => __('Integrity', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 7, 'table' => $table, 'field' => 'availability', 'name' => __('Availability', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 8, 'table' => $table, 'field' => 'rpo_hours', 'name' => 'RPO',
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 9, 'table' => $table, 'field' => 'is_personal_data',
            'name' => __('Contains personal data', 'grcmanager'), 'datatype' => 'bool',
        ];
        $tab[] = [
            'id' => 10, 'table' => $table, 'field' => 'description', 'name' => __('Description'),
            'datatype' => 'text',
        ];
        $tab[] = [
            'id' => 11, 'table' => $table, 'field' => 'date_mod', 'name' => __('Last update'),
            'datatype' => 'datetime', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => __('Entity'),
            'datatype' => 'dropdown', 'massiveaction' => false,
        ];

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        if (in_array($field, ClassificationLevels::AXES, true)) {
            $value = $values[$field] ?? null;

            return AssetClassification::levelBadge(is_string($value) ? $value : null);
        }
        if ($field === 'rpo_hours') {
            return htmlescape(BusinessProcess::getDurationOptions()[(int) ($values[$field] ?? 0)] ?? '');
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        if (in_array($field, ClassificationLevels::AXES, true)) {
            return Dropdown::showFromArray($name, self::levelChoices(), [
                'value' => $values[$field] ?? '', 'display' => false,
            ]);
        }
        if ($field === 'rpo_hours') {
            $durations = [0 => Dropdown::EMPTY_VALUE] + BusinessProcess::getDurationOptions();

            return Dropdown::showFromArray($name, $durations, ['value' => $values[$field] ?? 0, 'display' => false]);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }
}
