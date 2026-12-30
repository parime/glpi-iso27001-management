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
use GlpiPlugin\Grcmanager\Compat\Base\SubProcessorBase;
use GlpiPlugin\Grcmanager\Install\DataTransferTables;
use GlpiPlugin\Grcmanager\Services\Privacy\TransferRules as Rules;
use GlpiPlugin\Grcmanager\Traits\GdprScopedTrait;
use Log;
use Session;
use Supplier;

/**
 * Issue #615 : sous-traitants ultérieurs d'un fournisseur (RGPD, article 28.2 et 28.4). Une ligne
 * par sous-traitant ultérieur : prestation, pays de traitement et de stockage, données concernées,
 * autorisation (générale ou spécifique), date d'information du changement, décision du responsable
 * et revue. La chaîne se décrit par le rang supérieur (sous-traitant ultérieur d'un sous-traitant
 * ultérieur). Les transferts hors EEE s'évaluent dans TransferAssessment.
 *
 * Même droit que le registre des traitements (« Protection des données personnelles »), dans les
 * entités de la session ; affichés dans l'onglet « Sécurité » de la fiche Fournisseur.
 */
class SubProcessor extends SubProcessorBase
{
    // Issue #1531 : proposé seulement quand la norme RGPD est active.
    use GdprScopedTrait;

    public const RIGHTNAME = ProcessingActivity::RIGHTNAME;

    public const PARENT_FK = 'plugin_grcmanager_subprocessors_id';

    public static function getTable($classname = null)
    {
        return DataTransferTables::SUBPROCESSORS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Sub-processor', 'Sub-processors', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-hierarchy-2';
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(TransferAssessment::class, $tabs, $options)
            ->addStandardTab(\Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    /**
     * @return array<string, string>
     */
    public static function getAuthorizations(): array
    {
        return [
            'general'  => __('General written authorisation (informed of changes)', 'grcmanager'),
            'specific' => __('Specific written authorisation (approved one by one)', 'grcmanager'),
        ];
    }

    /**
     * Décision => [libellé, classes du badge, icône].
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function getDecisions(): array
    {
        return [
            'pending'  => [__('To be examined', 'grcmanager'), 'bg-orange-subtle text-orange-emphasis', 'ti-hourglass'],
            'accepted' => [__('Accepted', 'grcmanager'), 'bg-green-subtle text-green-emphasis', 'ti-check'],
            'objected' => [__('Objected', 'grcmanager'), 'bg-red-subtle text-red-emphasis', 'ti-ban'],
            'ended'    => [
                __('No longer used', 'grcmanager'),
                'bg-secondary-subtle text-secondary-emphasis',
                'ti-archive',
            ],
        ];
    }

    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }

        return $this->checkInput($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->checkInput(EntityPerimeter::guardUpdate($input), false);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        if ($isAdd || array_key_exists('name', $input)) {
            $input['name'] = trim((string) ($input['name'] ?? ''));
            if ($input['name'] === '') {
                return self::refuse(__('Give the name of the sub-processor.', 'grcmanager'));
            }
        }
        $currentSupplier = $isAdd ? 0 : (int) ($this->fields['suppliers_id'] ?? 0);
        if (FormPreset::isHidden(Supplier::class, $currentSupplier)) {
            // Fournisseur enregistré que la personne ne peut pas lire : gardé.
            unset($input['suppliers_id']);
        }
        if ($isAdd || array_key_exists('suppliers_id', $input)) {
            $input['suppliers_id'] = (int) ($input['suppliers_id'] ?? 0);
            if (!self::canSeeSupplier($input['suppliers_id'])) {
                return self::refuse(__('Choose the supplier (processor) that uses this sub-processor.', 'grcmanager'));
            }
        }
        foreach (['processing_country', 'storage_country'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::normalizeCountry($input[$field]);
            }
        }
        if ($isAdd || array_key_exists('authorization_type', $input)) {
            $input['authorization_type'] = Rules::normalizeAuthorization($input['authorization_type'] ?? '');
        }
        if ($isAdd || array_key_exists('decision', $input)) {
            $input['decision'] = Rules::normalizeDecision($input['decision'] ?? '');
        }
        foreach (['notification_date', 'decision_date', 'next_review_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $date = Rules::normalizeDate($input[$field]);
                $input[$field] = $date === '' ? null : $date;
            }
        }
        if (array_key_exists(self::PARENT_FK, $input)) {
            $input[self::PARENT_FK] = $this->checkParent(
                max(0, (int) $input[self::PARENT_FK]),
                (int) ($input['suppliers_id'] ?? $this->fields['suppliers_id'] ?? 0)
            );
        }

        return $input;
    }

    /**
     * Rang supérieur : un sous-traitant ultérieur visible du même fournisseur, sans boucle ; sinon 0.
     */
    private function checkParent(int $parentId, int $suppliersId): int
    {
        if ($parentId <= 0) {
            return 0;
        }
        $parent = new self();
        if (
            !$parent->getFromDB($parentId) || !$parent->can($parent->getID(), READ)
            || (int) $parent->fields['suppliers_id'] !== $suppliersId
        ) {
            return 0;
        }
        $id = $this->isNewItem() ? 0 : (int) $this->getID();
        if ($id > 0) {
            $byId = [];
            foreach (self::rowsForSupplier($suppliersId) as $row) {
                $byId[(int) $row['id']] = $row;
            }
            $byId[$id] = [self::PARENT_FK => $parentId, 'id' => $id];
            if (Rules::loops($byId, $id)) {
                return 0;
            }
        }

        return $parentId;
    }

    private static function canSeeSupplier(int $suppliersId): bool
    {
        $supplier = new Supplier();

        return $suppliersId > 0 && $supplier->can($suppliersId, READ);
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /**
     * Sous-traitants ultérieurs d'un fournisseur, dans les entités de la session.
     *
     * @return list<array<string, mixed>>
     */
    public static function rowsForSupplier(int $suppliersId): array
    {
        global $DB;

        if ($suppliersId <= 0 || !$DB->tableExists(self::getTable())) {
            return [];
        }

        return array_values(iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['suppliers_id' => $suppliersId] + getEntitiesRestrictCriteria(self::getTable(), '', '', true),
            'ORDER' => ['name', 'id'],
        ]), false));
    }

    /**
     * Lignes prêtes à afficher (chaîne ordonnée, pays, décision, alertes) d'un fournisseur.
     *
     * @return list<array<string, mixed>>
     */
    public static function viewRows(int $suppliersId): array
    {
        $rows = Rules::chain(self::rowsForSupplier($suppliersId));
        $assessed = TransferAssessment::assessedSubProcessors(array_map(
            static fn (array $row): int => (int) $row['id'],
            $rows
        ));
        $out = [];
        foreach ($rows as $row) {
            $out[] = self::viewRow($row, in_array((int) $row['id'], $assessed, true));
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function viewRow(array $row, bool $hasAssessment): array
    {
        $id = (int) $row['id'];
        $alerts = Rules::subProcessorAlerts($row, $hasAssessment);

        return [
            'id'               => $id,
            'tier'             => (int) ($row['tier'] ?? 1),
            'name'             => (string) $row['name'],
            'url'              => self::getFormURLWithID($id),
            'service'          => (string) $row['service'],
            'processing'       => TransferAssessment::countryView((string) $row['processing_country']),
            'storage'          => TransferAssessment::countryView((string) $row['storage_country']),
            'authorization'    => self::getAuthorizations()[(string) $row['authorization_type']] ?? '',
            'notification'     => (string) ($row['notification_date'] ?? ''),
            'decision'         => self::getDecisions()[Rules::normalizeDecision($row['decision'])],
            'alerts'           => TransferAssessment::alertViews($alerts),
            'assess_url'       => TransferAssessment::canCreate() && in_array(
                Rules::ALERT_SUBPROCESSOR_UNASSESSED,
                $alerts,
                true
            ) ? TransferAssessment::getFormURL() . '?' . self::PARENT_FK . '=' . $id : '',
        ];
    }

    /**
     * Choix du rang supérieur : les autres sous-traitants ultérieurs visibles du même fournisseur.
     *
     * @return array<int, string>
     */
    public function parentChoices(): array
    {
        $choices = [0 => __('None: engaged directly by the supplier', 'grcmanager')];
        foreach (Rules::chain(self::rowsForSupplier((int) ($this->fields['suppliers_id'] ?? 0))) as $row) {
            if ((int) $row['id'] === (int) ($this->fields['id'] ?? 0)) {
                continue;
            }
            $choices[(int) $row['id']] = str_repeat('- ', (int) $row['tier'] - 1) . (string) $row['name'];
        }

        return $choices;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            // Issue #1534 : fournisseur reçu dans l'URL repris seulement s'il est lisible dans la session.
            $this->fields['suppliers_id'] = FormPreset::readableId(
                Supplier::class,
                (int) ($options['suppliers_id'] ?? 0)
            );
            $this->fields['authorization_type'] = Rules::DEFAULT_AUTHORIZATION;
            $this->fields['decision'] = Rules::DEFAULT_DECISION;
            $this->fields['notification_date'] = date('Y-m-d');
            $this->fields[self::PARENT_FK] = FormPreset::readableId(
                self::class,
                (int) ($options[self::PARENT_FK] ?? 0)
            );
        }

        TemplateRenderer::getInstance()->display('@grcmanager/sub_processor_form.html.twig', [
            'item'           => $this,
            'params'         => $options,
            'countries'      => TransferAssessment::countryChoices(),
            'authorizations' => self::getAuthorizations(),
            'decisions'      => array_map(static fn (array $d): string => $d[0], self::getDecisions()),
            'parents'        => $this->parentChoices(),
            'zone'           => [
                'processing' => TransferAssessment::countryView((string) ($this->fields['processing_country'] ?? '')),
                'storage'    => TransferAssessment::countryView((string) ($this->fields['storage_country'] ?? '')),
            ],
            'show_supplier'  => FormPreset::canChoose(Supplier::class, (int) ($this->fields['suppliers_id'] ?? 0)),
            'supplier_name'  => FormPreset::linkName(Supplier::class, (int) ($this->fields['suppliers_id'] ?? 0)),
            'adequacy_as_of' => Rules::ADEQUACY_AS_OF,
            'adequacy_url'   => Rules::ADEQUACY_SOURCE,
        ]);

        return true;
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
            'id' => 3, 'table' => 'glpi_suppliers', 'field' => 'name', 'linkfield' => 'suppliers_id',
            'name' => __('Processor (supplier)', 'grcmanager'), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 4, 'table' => $table, 'field' => 'service', 'name' => __('Service provided', 'grcmanager'),
            'datatype' => 'string',
        ];
        $tab[] = [
            'id' => 5, 'table' => $table, 'field' => 'processing_country',
            'name' => __('Processing country', 'grcmanager'), 'datatype' => 'specific', 'searchtype' => ['equals'],
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'storage_country',
            'name' => __('Storage country', 'grcmanager'), 'datatype' => 'specific', 'searchtype' => ['equals'],
        ];
        $tab[] = [
            'id' => 7, 'table' => $table, 'field' => 'decision', 'name' => __('Decision', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 8, 'table' => $table, 'field' => 'notification_date',
            'name' => __('Informed on', 'grcmanager'), 'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 9, 'table' => $table, 'field' => 'next_review_date',
            'name' => __('Next review', 'grcmanager'), 'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 10, 'table' => $table, 'field' => 'authorization_type',
            'name' => __('Authorisation', 'grcmanager'), 'datatype' => 'specific', 'searchtype' => ['equals'],
        ];
        $tab[] = [
            'id' => 11, 'table' => $table, 'field' => 'data_concerned', 'name' => __('Data concerned', 'grcmanager'),
            'datatype' => 'text',
        ];
        foreach (EntityPerimeter::searchOptions($table) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = (string) ($values[$field] ?? '');

        return match ($field) {
            'processing_country', 'storage_country' => htmlescape(TransferAssessment::countryName($value)),
            'decision'           => htmlescape(self::getDecisions()[Rules::normalizeDecision($value)][0]),
            'authorization_type' => htmlescape(self::getAuthorizations()[Rules::normalizeAuthorization($value)]),
            default              => parent::getSpecificValueToDisplay($field, $values, $options),
        };
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        $choices = match ($field) {
            'processing_country', 'storage_country' => TransferAssessment::countryChoices(),
            'decision'           => array_map(static fn (array $d): string => $d[0], self::getDecisions()),
            'authorization_type' => self::getAuthorizations(),
            default              => null,
        };
        if ($choices !== null) {
            return Dropdown::showFromArray($name, $choices, ['display' => false] + $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    /**
     * Section « Sous-traitants ultérieurs » de l'onglet Sécurité d'une fiche Fournisseur.
     *
     * @return array<string, mixed>
     */
    public static function supplierTabData(int $suppliersId): array
    {
        return [
            'rows'       => self::viewRows($suppliersId),
            'create_url' => self::canCreate() ? self::getFormURL() . '?suppliers_id=' . $suppliersId : '',
            'list_url'   => self::getSearchURL(),
            'as_of'      => Rules::ADEQUACY_AS_OF,
        ];
    }
}
