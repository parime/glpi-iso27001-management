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
use Computer;
use Document_Item;
use Enclosure;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Grcmanager\Compat\Base\EnergyConsumptionBase;
use GlpiPlugin\Grcmanager\Install\EnergyTables;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyConsumptionCsv;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyConsumptionRules as Rules;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyUseRules;
use GlpiPlugin\Grcmanager\Services\Energy\Iso50001ClauseCatalog;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalAspectRules as AspectRules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as NumberRules;
use GlpiPlugin\Grcmanager\Traits\Iso50001ScopedTrait;
use GlpiPlugin\Grcmanager\Traits\QualityRegisterTrait;
use Html;
use Location;
use Log;
use NetworkEquipment;
use PassiveDCEquipment;
use PDU;
use Peripheral;
use Printer;
use Rack;

/**
 * Issue #1812, lot 3 : relevés de consommation d'énergie par période (collecte des données
 * énergétiques, ISO 50001:2018, exigences 6.6 et 9.1.1), page de la rubrique « Énergie (ISO 50001) ».
 *
 * Un relevé par fiche : période (début, fin), énergie, quantité et unité, équivalent en kWh (calculé
 * pour une unité d'énergie, saisi sinon), usage énergétique concerné, lieu de GLPI (salle serveurs,
 * bâtiment) et élément du parc (serveur, baie, PDU...), tous facultatifs. Saisie à la main ou import
 * d'un fichier CSV (EnergyConsumptionCsv), simulation d'abord, sans doublon : un relevé de même
 * période, énergie, usage, lieu et élément n'est pas créé une deuxième fois. Aucun connecteur payant.
 *
 * Aucun texte de norme n'est repris. Droits : ceux de la rubrique (SectionRights::ENERGY), l'accès à
 * ISO 50001 et la norme active (Iso50001ScopedTrait), les entités de la session.
 */
class EnergyConsumption extends EnergyConsumptionBase
{
    use Iso50001ScopedTrait;
    use QualityRegisterTrait;

    public const RIGHTNAME = SectionRights::ENERGY;

    /** Exigence de la norme (collecte des données énergétiques). */
    public const CLAUSE = '6.6';

    /** Éléments du parc auxquels un relevé peut être rattaché (compteur d'une baie, d'un serveur...). */
    public const ITEMTYPES = [
        Computer::class, NetworkEquipment::class, Rack::class, PDU::class, Enclosure::class,
        PassiveDCEquipment::class, Peripheral::class, Printer::class,
    ];

    /** Options de recherche des filtres. */
    public const SEARCH_USE = 3;
    public const SEARCH_END = 5;

    /** Fenêtre des compteurs « 12 derniers mois », en jours. */
    public const RECENT_DAYS = 365;

    public static function getTable($classname = null)
    {
        return EnergyTables::CONSUMPTIONS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Energy reading', 'Energy readings', $nb, 'grcmanager');
    }

    public static function getMenuName()
    {
        return __('Energy consumption readings', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-meter-cube';
    }

    public static function getImportURL(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/energyconsumption.import.php';
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function unitLabels(): array
    {
        return [
            Rules::UNIT_KWH   => __('kWh', 'grcmanager'),
            Rules::UNIT_WH    => __('Wh', 'grcmanager'),
            Rules::UNIT_MWH   => __('MWh', 'grcmanager'),
            Rules::UNIT_GWH   => __('GWh', 'grcmanager'),
            Rules::UNIT_GJ    => __('GJ', 'grcmanager'),
            Rules::UNIT_M3    => __('m3 (gas)', 'grcmanager'),
            Rules::UNIT_LITRE => __('Litres (liquid fuel)', 'grcmanager'),
            Rules::UNIT_KG    => __('kg (wood pellets, other solid fuel)', 'grcmanager'),
            Rules::UNIT_TONNE => __('Tonnes', 'grcmanager'),
            Rules::UNIT_OTHER => __('Other', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function sourceLabels(): array
    {
        return [
            Rules::SOURCE_MANUAL => __('Entered by hand', 'grcmanager'),
            Rules::SOURCE_CSV    => __('CSV import', 'grcmanager'),
        ];
    }

    /**
     * Éléments du parc que la session peut lire (choix de la fiche).
     *
     * @return list<string>
     */
    public static function readableItemtypes(): array
    {
        return array_values(array_filter(
            self::ITEMTYPES,
            static fn (string $itemtype): bool => (bool) $itemtype::canView()
        ));
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    protected static function fixedFields(): array
    {
        return ['users_id', 'source'];
    }

    protected static function selectChoices(): array
    {
        return [
            'energy_type' => EnergyUse::energyLabels(),
            'unit'        => self::unitLabels(),
            'source'      => self::sourceLabels(),
        ];
    }

    /** @return array<string, string> code d'erreur => message */
    public static function errorMessages(): array
    {
        return [
            Rules::ERROR_MISSING_PERIOD   => __('Give the start and the end of the period.', 'grcmanager'),
            Rules::ERROR_PERIOD_ORDER     => __('The end of the period cannot be before its start.', 'grcmanager'),
            Rules::ERROR_PERIOD_FUTURE    => __('The period cannot start in the future.', 'grcmanager'),
            Rules::ERROR_PERIOD_TOO_LONG  => sprintf(
                __('A reading covers %d days at most: split longer periods.', 'grcmanager'),
                Rules::MAX_PERIOD_DAYS
            ),
            Rules::ERROR_MISSING_QUANTITY => __('Give the quantity consumed.', 'grcmanager'),
            Rules::ERROR_NEGATIVE         => __('The consumption cannot be negative.', 'grcmanager'),
            Rules::ERROR_OUT_OF_RANGE     => __('This value is too large.', 'grcmanager'),
            Rules::ERROR_KWH_REQUIRED     => __(
                'This unit is not an energy: give the equivalent in kWh, shown on the invoice of the supplier.',
                'grcmanager'
            ),
        ];
    }

    /**
     * Normalise et vérifie la saisie, puis calcule l'équivalent en kWh et le nom par défaut.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = self::cleanInput($input, $isAdd);
        $merged = $input + ($isAdd ? [] : $this->fields);
        $error = Rules::error($merged, CalibrationPlan::today());
        $message = $error !== '' ? self::errorMessages()[$error] : $this->unreadableLinkMessage($input, [
            EnergyUse::FK  => [EnergyUse::class, __('Choose an energy use you can view.', 'grcmanager')],
            'locations_id' => [Location::class, __('Choose a location you can view.', 'grcmanager')],
        ]);
        if ($message !== '') {
            return self::refuse($message);
        }
        $input = $this->checkLinkedItem($input);
        $input['kwh'] = Rules::kwh($merged);
        if ($isAdd || array_key_exists('name', $input)) {
            $name = (string) ($input['name'] ?? '');
            $input['name'] = $name !== '' ? $name : self::defaultName($merged);
        }

        return $input;
    }

    /**
     * Saisie remise en forme : textes coupés, listes fermées, nombres, dates, identifiants.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function cleanInput(array $input, bool $isAdd): array
    {
        if (array_key_exists('name', $input)) {
            $input['name'] = mb_substr(trim((string) $input['name']), 0, 255);
        }
        if ($isAdd || array_key_exists('energy_type', $input)) {
            $input['energy_type'] = EnergyUseRules::energy($input['energy_type'] ?? null);
        }
        if ($isAdd || array_key_exists('unit', $input)) {
            $input['unit'] = Rules::unit($input['unit'] ?? Rules::UNIT_KWH);
        }
        if ($isAdd) {
            $csv = ($input['source'] ?? '') === Rules::SOURCE_CSV;
            $input['source'] = $csv ? Rules::SOURCE_CSV : Rules::SOURCE_MANUAL;
        }
        foreach (['quantity', 'kwh'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = NumberRules::number($input[$field]);
            }
        }
        foreach (['period_start', 'period_end'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = NumberRules::date($input[$field]);
            }
        }
        foreach (array_intersect([EnergyUse::FK, 'locations_id', 'items_id'], array_keys($input)) as $field) {
            $input[$field] = AspectRules::id($input[$field]);
        }

        return $input;
    }

    /**
     * Élément du parc : gardé s'il est inchangé, sinon accepté seulement s'il est d'un type prévu et
     * lisible par la session ; vidé autrement.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function checkLinkedItem(array $input): array
    {
        if (!array_key_exists('itemtype', $input) && !array_key_exists('items_id', $input)) {
            return $input;
        }
        $itemtype = (string) ($input['itemtype'] ?? $this->fields['itemtype'] ?? '');
        $itemsId = (int) ($input['items_id'] ?? $this->fields['items_id'] ?? 0);
        $kept = $itemtype === (string) ($this->fields['itemtype'] ?? '')
            && $itemsId === (int) ($this->fields['items_id'] ?? 0);
        if (!$kept && self::readableItem($itemtype, $itemsId) === null) {
            $itemsId = 0;
        }
        $input['itemtype'] = $itemsId > 0 ? $itemtype : '';
        $input['items_id'] = $itemsId;

        return $input;
    }

    /** Élément du parc de la liste ITEMTYPES, lisible par la session ; null sinon. */
    private static function readableItem(string $itemtype, int $itemsId): ?CommonDBTM
    {
        if (!in_array($itemtype, self::ITEMTYPES, true) || FormPreset::readableId($itemtype, $itemsId) === 0) {
            return null;
        }
        $item = new $itemtype();
        $item->getFromDB($itemsId);

        return $item;
    }

    /**
     * Nom par défaut : énergie et période, par exemple « Électricité, 2026-01-01 au 2026-01-31 ».
     *
     * @param array<string, mixed> $fields
     */
    private static function defaultName(array $fields): string
    {
        return mb_substr(sprintf(
            __('%1$s, %2$s to %3$s', 'grcmanager'),
            EnergyUse::energyLabels()[EnergyUseRules::energy($fields['energy_type'] ?? '')],
            (string) ($fields['period_start'] ?? ''),
            (string) ($fields['period_end'] ?? '')
        ), 0, 255);
    }

    /** Pas de non-conformité sur un relevé : elle se crée depuis l'usage ou l'indicateur. */
    public function createNonconformity(): int
    {
        return 0;
    }

    public function canCreateNonconformity(): bool
    {
        return false;
    }

    // ------------------------------------------------------------------
    // Import CSV
    // ------------------------------------------------------------------

    /**
     * Import d'un fichier CSV de relevés (EnergyConsumptionCsv). En simulation, rien n'est écrit.
     * Usage, lieu et élément du parc sont retrouvés par leur nom parmi ceux que la session peut lire ;
     * un nom inconnu est signalé et laissé vide. Un relevé déjà présent (même période, énergie, usage,
     * lieu et élément, dans les entités de la session) n'est pas créé une deuxième fois.
     *
     * @return array{created: int, skipped: int, kwh: float, errors: list<array{line: int, message: string}>,
     *     rows: list<array<string, mixed>>}
     */
    public static function importCsv(string $content, bool $simulate): array
    {
        $parsed = EnergyConsumptionCsv::parse($content, CalibrationPlan::today());
        $result = ['created' => 0, 'skipped' => 0, 'kwh' => 0.0, 'errors' => [], 'rows' => []];
        foreach ($parsed['errors'] as $error) {
            $result['errors'][] = ['line' => $error['line'], 'message' => self::csvErrorLabel($error['message'])];
        }
        $table = self::getTable();
        foreach ($parsed['rows'] as $row) {
            $fields = [
                'period_start' => $row['period_start'],
                'period_end'   => $row['period_end'],
                'energy_type'  => $row['energy_type'],
            ] + self::importedLinks($row, $result['errors']);
            $exists = countElementsInTable($table, array_merge($fields, EntityPerimeter::criteria($table))) > 0;
            $row['status'] = $exists ? 'skipped' : 'created';
            $result['rows'][] = $row;
            if ($exists) {
                $result['skipped']++;
                continue;
            }
            $result['created']++;
            $result['kwh'] += $row['kwh'];
            if (!$simulate) {
                (new self())->add($fields + [
                    'entities_id' => (int) ($_SESSION['glpiactive_entity'] ?? 0),
                    'quantity'    => $row['quantity'],
                    'unit'        => $row['unit'],
                    'kwh'         => $row['kwh'],
                    'comment'     => $row['comment'],
                    'source'      => Rules::SOURCE_CSV,
                ]);
            }
        }

        return $result;
    }

    /**
     * Usage, lieu et élément du parc d'une ligne, retrouvés par leur nom ; inconnu : signalé, vide.
     *
     * @param array<string, mixed> $row
     * @param list<array{line: int, message: string}> $errors
     * @return array{energyuses_id: int, locations_id: int, itemtype: string, items_id: int}
     */
    private static function importedLinks(array $row, array &$errors): array
    {
        $line = (int) $row['line'];
        $names = [
            'use'      => (string) $row['use'],
            'location' => (string) $row['location'],
            'asset'    => (string) $row['asset'],
        ];
        $use = self::findByName(EnergyUse::class, $names['use']);
        $location = self::findByName(Location::class, $names['location']);
        [$itemtype, $itemsId] = self::findAsset($names['asset']);
        $missing = [
            'use'      => [$use, __('Energy use "%s" not found: reading imported without a use.', 'grcmanager')],
            'location' => [$location, __(
                'Location "%s" not found among the GLPI locations: reading imported without a location.',
                'grcmanager'
            )],
            'asset'    => [$itemsId, __(
                'Item "%s" not found in the GLPI inventory: reading imported without an item.',
                'grcmanager'
            )],
        ];
        foreach ($missing as $key => [$id, $message]) {
            if ($names[$key] !== '' && $id === 0) {
                $errors[] = ['line' => $line, 'message' => sprintf($message, $names[$key])];
            }
        }

        return [EnergyUse::FK => $use, 'locations_id' => $location, 'itemtype' => $itemtype, 'items_id' => $itemsId];
    }

    /**
     * Identifiant d'une fiche lisible par la session, par son nom (ou nom complet d'un lieu), 0 sinon.
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    private static function findByName(string $itemtype, string $name): int
    {
        global $DB;

        if ($name === '' || !(bool) $itemtype::canView()) {
            return 0;
        }
        $table = $itemtype::getTable();
        $names = $itemtype === Location::class
            ? ['OR' => ['name' => $name, 'completename' => $name]]
            : ['name' => $name];
        $scope = $itemtype === EnergyUse::class
            ? EntityPerimeter::criteria($table)
            : [getEntitiesRestrictCriteria($table, '', '', true)];
        $found = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => $table,
            'WHERE'  => array_merge([$names], $scope),
            'LIMIT'  => 1,
        ]);
        foreach ($found as $row) {
            return FormPreset::readableId($itemtype, (int) $row['id']);
        }

        return 0;
    }

    /**
     * Premier élément du parc lisible de ce nom, dans l'ordre de ITEMTYPES.
     *
     * @return array{0: string, 1: int}
     */
    private static function findAsset(string $name): array
    {
        if ($name !== '') {
            foreach (self::readableItemtypes() as $itemtype) {
                $id = self::findByName($itemtype, $name);
                if ($id > 0) {
                    return [$itemtype, $id];
                }
            }
        }

        return ['', 0];
    }

    private static function csvErrorLabel(string $code): string
    {
        $messages = self::errorMessages() + [
            'missing_columns' => __(
                'Header without the required columns: start, end, quantity and unit.',
                'grcmanager'
            ),
            'empty'           => __('Empty file.', 'grcmanager'),
            'invalid_date'    => __('Invalid date: use YYYY-MM-DD or DD/MM/YYYY.', 'grcmanager'),
        ];

        return sprintf(__('%s Line skipped.', 'grcmanager'), $messages[$code] ?? $code);
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            $this->presetNew($options);
        }
        $fields = $this->fields;
        $useId = (int) ($fields[EnergyUse::FK] ?? 0);
        $kwh = NumberRules::number($fields['kwh'] ?? null);
        $days = Rules::days(
            NumberRules::date($fields['period_start'] ?? null),
            NumberRules::date($fields['period_end'] ?? null)
        );
        $item = self::readableItem((string) ($fields['itemtype'] ?? ''), (int) ($fields['items_id'] ?? 0));

        TemplateRenderer::getInstance()->display('@grcmanager/energy_consumption_form.html.twig', [
            'item'           => $this,
            'params'         => $options,
            'reading_label'  => self::getTypeName(1),
            'use_fk'         => EnergyUse::FK,
            'use_label'      => EnergyUse::getTypeName(1),
            'uses'           => EnergyUse::linkChoices(EnergyUse::class, $useId),
            'use'            => EnergyUse::linked(EnergyUse::class, $useId),
            'energies'       => EnergyUse::energyLabels(),
            'units'          => self::unitLabels(),
            'kwh'            => $kwh === null ? '' : EnvironmentalIndicator::formatNumber($kwh),
            'days'           => $days,
            'source_label'   => self::sourceLabels()[(string) ($fields['source'] ?? '')] ?? '',
            'can_locations'  => (bool) Location::canView(),
            'location_label' => Location::getTypeName(1),
            'itemtypes'      => self::readableItemtypes(),
            'linked'         => $item === null ? null : [
                'type' => $item::getTypeName(1),
                'name' => (string) $item->getName(),
                'url'  => $item->getLinkURL(),
            ],
        ]);

        return true;
    }

    /**
     * Nouvelle fiche : usage repris de l'adresse (bouton de sa fiche) seulement s'il est lisible ;
     * énergie et lieu de l'usage proposés ; unité kWh.
     *
     * @param array<string, mixed> $options
     */
    private function presetNew(array $options): void
    {
        FormPreset::forget($this, ['itemtype', 'items_id', 'locations_id']);
        $useId = FormPreset::readableId(EnergyUse::class, (int) ($options[EnergyUse::FK] ?? 0));
        $this->fields[EnergyUse::FK] = $useId;
        $this->fields['unit'] = Rules::UNIT_KWH;
        if ($useId === 0) {
            return;
        }
        $use = new EnergyUse();
        $use->getFromDB($useId);
        $this->fields['energy_type'] = (string) $use->fields['energy_type'];
        $this->fields['locations_id'] = FormPreset::readableId(Location::class, (int) $use->fields['locations_id']);
    }

    // ------------------------------------------------------------------
    // Recherche, liste et indicateurs
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $decimal = ['massiveaction' => false];

        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            self::columnOption(1, 'name', self::getTypeName(1), 'itemlink'),
            self::columnOption(2, 'id', __('ID'), 'number'),
            [
                'id' => self::SEARCH_USE, 'table' => EnergyUse::getTable(), 'field' => 'name',
                'linkfield' => EnergyUse::FK, 'name' => EnergyUse::getTypeName(1),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            self::columnOption(4, 'period_start', __('Period start', 'grcmanager'), 'date'),
            self::columnOption(self::SEARCH_END, 'period_end', __('Period end', 'grcmanager'), 'date'),
            self::columnOption(6, 'energy_type', __('Energy', 'grcmanager'), 'specific'),
            self::columnOption(7, 'quantity', __('Quantity', 'grcmanager'), 'decimal', $decimal),
            self::columnOption(8, 'unit', __('Unit', 'grcmanager'), 'specific'),
            self::columnOption(9, 'kwh', __('Consumption (kWh)', 'grcmanager'), 'decimal', $decimal),
            [
                'id' => 10, 'table' => 'glpi_locations', 'field' => 'completename', 'linkfield' => 'locations_id',
                'name' => Location::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
            ],
            self::columnOption(11, 'source', __('Source', 'grcmanager'), 'specific'),
            ...EntityPerimeter::searchOptions(self::getTable()),
        ];
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;
        $label = match ($field) {
            'energy_type' => EnergyUse::energyLabels()[EnergyUseRules::energy($value)],
            'unit'        => self::unitLabels()[Rules::unit($value)],
            'source'      => self::sourceLabels()[is_string($value) ? $value : ''] ?? '',
            default       => null,
        };
        if ($label !== null) {
            return htmlescape($label);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /** Début de la fenêtre « 12 derniers mois ». */
    public static function recentStart(): string
    {
        return (new \DateTimeImmutable(CalibrationPlan::today()))
            ->modify(sprintf('-%d days', self::RECENT_DAYS))
            ->format('Y-m-d');
    }

    /**
     * Compteurs, entités de la session : relevés, kWh des relevés finis dans les 12 derniers mois,
     * usages significatifs sans relevé sur cette période, dernier jour relevé. Rien sans le droit.
     *
     * @return array{total: int, recent_kwh: float, uses_without: int, last_end: string}
     */
    public static function indicators(): array
    {
        global $DB;

        if (!self::canView()) {
            return ['total' => 0, 'recent_kwh' => 0.0, 'uses_without' => 0, 'last_end' => ''];
        }
        $table = self::getTable();
        $scope = EntityPerimeter::criteria($table);
        $last = $DB->request([
            'SELECT' => ['MAX' => 'period_end AS last_end'],
            'FROM'   => $table,
            'WHERE'  => $scope,
        ])->current();

        return [
            'total'        => countElementsInTable($table, $scope),
            'recent_kwh'   => self::recentKwh([]),
            'uses_without' => self::significantUsesWithoutReading(),
            'last_end'     => (string) ($last['last_end'] ?? ''),
        ];
    }

    /**
     * kWh des relevés finis dans les 12 derniers mois (entités de la session), filtrés par $where.
     *
     * @param array<string, mixed> $where
     */
    public static function recentKwh(array $where): float
    {
        global $DB;

        if (!self::canView()) {
            return 0.0;
        }
        $table = self::getTable();
        $row = $DB->request([
            'SELECT' => ['SUM' => 'kwh AS total'],
            'FROM'   => $table,
            'WHERE'  => array_merge(
                $where,
                ['period_end' => ['>=', self::recentStart()]],
                EntityPerimeter::criteria($table)
            ),
        ])->current();

        return (float) ($row['total'] ?? 0);
    }

    /** Usages significatifs lisibles sans relevé fini dans les 12 derniers mois. */
    private static function significantUsesWithoutReading(): int
    {
        global $DB;

        if (!EnergyUse::canView()) {
            return 0;
        }
        $uses = EnergyUse::getTable();
        $table = self::getTable();
        $row = $DB->request([
            'COUNT' => 'cpt',
            'FROM'  => $uses,
            'WHERE' => array_merge([
                'is_significant' => 1,
                'NOT'            => [
                    'id' => new QuerySubQuery([
                        'SELECT' => EnergyUse::FK,
                        'FROM'   => $table,
                        'WHERE'  => array_merge(
                            ['period_end' => ['>=', self::recentStart()]],
                            EntityPerimeter::criteria($table)
                        ),
                    ]),
                ],
            ], EntityPerimeter::criteria($uses)),
        ])->current();

        return (int) ($row['cpt'] ?? 0);
    }

    /** Liste filtrée : relevés finis dans les 12 derniers mois. */
    public static function recentUrl(): string
    {
        return self::getSearchURL() . '?' . http_build_query([
            'reset'    => 'reset',
            'criteria' => [[
                'field' => self::SEARCH_END, 'searchtype' => 'morethan', 'value' => self::recentStart(),
            ]],
        ]);
    }

    /** Encadré de la liste : kWh des 12 derniers mois, usages significatifs sans relevé, import. */
    public static function showOverview(): void
    {
        $counts = self::indicators();

        TemplateRenderer::getInstance()->display('@grcmanager/energy_consumption_overview.html.twig', [
            'counts'     => $counts,
            'recent_kwh' => EnvironmentalIndicator::formatNumber($counts['recent_kwh']),
            'recent_tj'  => EnvironmentalIndicator::formatNumber(Iso50001ClauseCatalog::kwhToTj($counts['recent_kwh'])),
            'last_end'   => $counts['last_end'] === '' ? '' : Html::convDate($counts['last_end']),
            'recent_url' => self::recentUrl(),
            'uses_url'   => EnergyUse::filteredUrl(EnergyUse::SEARCH_SIGNIFICANT, '1'),
            'add_url'    => self::canCreate() ? self::getFormURL() : '',
            'import_url' => self::canCreate() ? self::getImportURL() : '',
        ]);
    }

    /**
     * Carte « Usages significatifs sans relevé depuis 12 mois ». Vide sans le droit de la rubrique,
     * l'accès à ISO 50001 ou la norme active.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function missingReadingsCard(array $params = []): array
    {
        $visible = self::canView();

        return [
            'number' => $visible ? self::indicators()['uses_without'] : 0,
            'url'    => $visible ? EnergyUse::filteredUrl(EnergyUse::SEARCH_SIGNIFICANT, '1') : '',
            'label'  => $params['label'] ?? __('Significant energy uses without a reading for 12 months', 'grcmanager'),
            'icon'   => 'ti ti-meter-cube',
        ];
    }
}
