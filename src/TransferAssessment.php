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
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\TransferAssessmentBase;
use GlpiPlugin\Grcmanager\Install\DataTransferTables;
use GlpiPlugin\Grcmanager\Services\Privacy\TransferRules as Rules;
use GlpiPlugin\Grcmanager\Traits\GdprScopedTrait;
use Html;
use Log;
use Session;
use Supplier;

/**
 * Issue #615 : évaluation d'un transfert de données personnelles hors de l'EEE (RGPD, chapitre V) :
 * traitement concerné, destinataire (fournisseur ou sous-traitant ultérieur), pays, outil de
 * transfert (décision d'adéquation, garanties de l'article 46 dont les clauses contractuelles
 * types de 2021, dérogation de l'article 49), évaluation de la législation du pays destinataire
 * et du risque d'accès par ses autorités, mesures complémentaires, conclusion, date et revue.
 * Preuves : documents GLPI liés, réservés au même droit (RestrictedDocument).
 *
 * Droit « Protection des données personnelles » (registre des traitements), entités de la
 * session. Page dans GRC > Vie privée (RGPD), onglet « Transferts hors EEE » sur la fiche du
 * traitement et sur celle du sous-traitant ultérieur. Les alertes (transfert sans base, TIA à
 * faire ou échu, sous-traitant ultérieur hors EEE non évalué, traitement déclarant un transfert
 * sans évaluation) sont calculées, jamais appliquées : rien n'est modifié automatiquement.
 *
 * Liste des pays adéquats : TransferRules::ADEQUACY, datée et sourcée (page de la Commission).
 */
class TransferAssessment extends TransferAssessmentBase
{
    // Issue #1531 : proposé seulement quand la norme RGPD est active.
    use GdprScopedTrait;

    public const RIGHTNAME = ProcessingActivity::RIGHTNAME;

    public const ACTIVITY_FK = 'plugin_grcmanager_processingactivities_id';
    public const SUBPROCESSOR_FK = 'plugin_grcmanager_subprocessors_id';

    public static function getTable($classname = null)
    {
        return DataTransferTables::ASSESSMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        // Deux chaînes simples : « Transfer impact assessment » sert aussi de titre de section.
        return $nb > 1
            ? __('Transfers outside the EEA', 'grcmanager')
            : __('Transfer impact assessment', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-world-share';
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
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    /**
     * @return array<string, string>
     */
    public static function getTools(): array
    {
        return [
            'adequacy'           => __('Adequacy decision (art. 45)', 'grcmanager'),
            'scc'                => __('Standard contractual clauses (art. 46.2.c)', 'grcmanager'),
            'bcr'                => __('Binding corporate rules (art. 47)', 'grcmanager'),
            'code_certification' => __('Code of conduct or certification (art. 46.2.e and f)', 'grcmanager'),
            'ad_hoc'             => __('Ad hoc clauses authorised by the authority (art. 46.3)', 'grcmanager'),
            'derogation'         => __('Derogation for a specific situation (art. 49)', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getSccModules(): array
    {
        return [
            'c2c' => __('Module 1: controller to controller', 'grcmanager'),
            'c2p' => __('Module 2: controller to processor', 'grcmanager'),
            'p2p' => __('Module 3: processor to processor', 'grcmanager'),
            'p2c' => __('Module 4: processor to controller', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getAccessRisks(): array
    {
        return [
            'low'    => __('Low: no problematic law or practice identified', 'grcmanager'),
            'medium' => __('Medium: laws allow access, mitigated by the measures', 'grcmanager'),
            'high'   => __('High: access likely without effective remedy', 'grcmanager'),
        ];
    }

    /**
     * Conclusion => [libellé, classes du badge, icône].
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function getConclusions(): array
    {
        return [
            'pending'                  => [
                __('Assessment in progress', 'grcmanager'),
                'bg-secondary-subtle text-secondary-emphasis',
                'ti-hourglass',
            ],
            'acceptable'               => [
                __('Transfer acceptable', 'grcmanager'),
                'bg-green-subtle text-green-emphasis',
                'ti-circle-check',
            ],
            'acceptable_with_measures' => [
                __('Acceptable with supplementary measures', 'grcmanager'),
                'bg-blue-subtle text-blue-emphasis',
                'ti-shield-check',
            ],
            'not_acceptable'           => [
                __('Not acceptable: suspend or end the transfer', 'grcmanager'),
                'bg-red-subtle text-red-emphasis',
                'ti-ban',
            ],
        ];
    }

    public static function getAlertLabel(string $alert): string
    {
        return match ($alert) {
            Rules::ALERT_NO_BASIS                 => __('Transfer outside the EEA without a legal basis', 'grcmanager'),
            Rules::ALERT_TIA_MISSING              => __('Transfer impact assessment to be completed', 'grcmanager'),
            Rules::ALERT_REVIEW_OVERDUE           => __('Review of the assessment overdue', 'grcmanager'),
            Rules::ALERT_NOT_ACCEPTABLE           => __('Transfer concluded not acceptable', 'grcmanager'),
            Rules::ALERT_ADEQUACY_NOT_LISTED      => __('Country not in the list of adequacy decisions', 'grcmanager'),
            Rules::ALERT_SUBPROCESSOR_UNASSESSED  => __(
                'Sub-processor outside the EEA without assessment',
                'grcmanager'
            ),
            Rules::ALERT_DECISION_PENDING         => __('Change of sub-processor to be examined', 'grcmanager'),
            Rules::ALERT_ACTIVITY_UNASSESSED      => __(
                'Transfer outside the EU declared without assessment',
                'grcmanager'
            ),
            default                               => $alert,
        };
    }

    /**
     * @param list<string> $alerts
     * @return list<array{key: string, label: string, blocking: bool}>
     */
    public static function alertViews(array $alerts): array
    {
        return array_map(static fn (string $alert): array => [
            'key'      => $alert,
            'label'    => self::getAlertLabel($alert),
            'blocking' => Rules::isBlocking($alert),
        ], $alerts);
    }

    /** Nom du pays dans la langue de l'utilisateur (extension intl), le code à défaut. */
    public static function countryName(string $code): string
    {
        $code = Rules::normalizeCountry($code);
        if ($code === '') {
            return '';
        }
        $language = (string) ($_SESSION['glpilanguage'] ?? 'en_GB');
        $name = class_exists(\Locale::class) ? (string) \Locale::getDisplayRegion('-' . $code, $language) : '';

        return $name !== '' && $name !== $code ? $name : $code;
    }

    /**
     * Pays triés par nom, la valeur vide en tête.
     *
     * @return array<string, string>
     */
    public static function countryChoices(): array
    {
        $choices = [];
        foreach (Rules::COUNTRIES as $code) {
            $choices[$code] = self::countryName($code) . ' (' . $code . ')';
        }
        asort($choices, SORT_LOCALE_STRING);

        return ['' => Dropdown::EMPTY_VALUE] + $choices;
    }

    /**
     * Pays et situation : EEE, décision d'adéquation (portée limitée éventuelle), pays tiers.
     *
     * @return array<string, string>
     */
    public static function countryView(string $code): array
    {
        $zone = Rules::zone($code);
        [$label, $class] = match ($zone) {
            Rules::ZONE_EEA      => [__('EEA', 'grcmanager'), 'bg-green-subtle text-green-emphasis'],
            Rules::ZONE_ADEQUATE => [__('Adequacy decision', 'grcmanager'), 'bg-blue-subtle text-blue-emphasis'],
            Rules::ZONE_THIRD    => [
                __('Third country without adequacy', 'grcmanager'),
                'bg-orange-subtle text-orange-emphasis',
            ],
            default              => ['', ''],
        };
        $scope = match (Rules::adequacyScope($code)) {
            'commercial' => __('Commercial organisations only', 'grcmanager'),
            'dpf'        => __('Only organisations certified under the EU-US Data Privacy Framework', 'grcmanager'),
            default      => '',
        };

        return [
            'code'  => Rules::normalizeCountry($code),
            'name'  => self::countryName($code),
            'zone'  => $zone,
            'label' => $label,
            'class' => $class,
            'scope' => $scope,
        ];
    }

    public function prepareInputForAdd($input)
    {
        // L'évaluation naît dans l'entité de son traitement quand la session la voit.
        $activityId = (int) ($input[self::ACTIVITY_FK] ?? 0);
        $activity = new ProcessingActivity();
        if (!isset($input['entities_id']) && $activityId > 0 && $activity->getFromDB($activityId)) {
            $entity = (int) $activity->fields['entities_id'];
            if (Session::haveAccessToEntity($entity)) {
                $input['entities_id'] = $entity;
            }
        }
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }
        $input['users_id'] = (int) Session::getLoginUserID();
        $input['conclusion'] ??= Rules::DEFAULT_CONCLUSION;

        return $this->checkInput($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        $input = EntityPerimeter::guardUpdate($input);
        unset($input['users_id']);

        return $this->checkInput($input, false);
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
                return self::refuse(
                    __('Give the assessment a name, e.g. the transfer and its recipient.', 'grcmanager')
                );
            }
        }
        if ($isAdd || array_key_exists('destination_country', $input)) {
            $input['destination_country'] = Rules::normalizeCountry($input['destination_country'] ?? '');
            if ($input['destination_country'] === '') {
                return self::refuse(__('Choose the country where the data are sent.', 'grcmanager'));
            }
        }
        $links = [
            self::ACTIVITY_FK     => ProcessingActivity::class,
            // Avant le fournisseur, qui en est repris.
            self::SUBPROCESSOR_FK => SubProcessor::class,
            'suppliers_id'        => Supplier::class,
        ];
        foreach ($links as $field => $itemtype) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $input[$field] = max(0, (int) $input[$field]);
            $current = $isAdd ? 0 : (int) ($this->fields[$field] ?? 0);
            if (FormPreset::isHidden($itemtype, $current)) {
                // Lien enregistré que la personne ne peut pas lire : gardé.
                unset($input[$field]);
                continue;
            }
            if ($field === 'suppliers_id' && (int) ($input[self::SUBPROCESSOR_FK] ?? 0) > 0) {
                // Repris plus bas du sous-traitant ultérieur, déjà contrôlé.
                continue;
            }
            if ($input[$field] > 0 && $input[$field] !== $current && !self::canSee($itemtype, $input[$field])) {
                return self::refuse(
                    __('A linked processing activity, supplier or sub-processor cannot be found.', 'grcmanager')
                );
            }
        }
        // Un sous-traitant ultérieur désigne aussi son fournisseur.
        if ((int) ($input[self::SUBPROCESSOR_FK] ?? 0) > 0) {
            $sub = new SubProcessor();
            $sub->getFromDB((int) $input[self::SUBPROCESSOR_FK]);
            $input['suppliers_id'] = (int) $sub->fields['suppliers_id'];
        }
        $enums = [
            'transfer_tool' => Rules::normalizeTool(...),
            'scc_module'    => Rules::normalizeSccModule(...),
            'access_risk'   => Rules::normalizeAccessRisk(...),
            'conclusion'    => Rules::normalizeConclusion(...),
        ];
        foreach ($enums as $field => $normalize) {
            if (array_key_exists($field, $input)) {
                $input[$field] = $normalize($input[$field]);
            }
        }
        if (array_key_exists('transfer_tool', $input) && $input['transfer_tool'] !== 'scc') {
            $input['scc_module'] = '';
        }
        foreach (['assessment_date', 'next_review_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $date = Rules::normalizeDate($input[$field]);
                $input[$field] = $date === '' ? null : $date;
            }
        }
        // Revue proposée un an après l'évaluation, si rien n'est saisi.
        $noReview = array_key_exists('next_review_date', $input)
            ? $input['next_review_date'] === null
            : $isAdd || ($this->fields['next_review_date'] ?? null) === null;
        if (array_key_exists('assessment_date', $input) && $input['assessment_date'] !== null && $noReview) {
            $input['next_review_date'] = Rules::suggestedReview((string) $input['assessment_date']);
        }

        return $input;
    }

    /**
     * L'élément lié existe-t-il et la personne peut-elle le lire ? Types fixés par le code.
     */
    private static function canSee(string $itemtype, int $id): bool
    {
        $item = match ($itemtype) {
            ProcessingActivity::class => new ProcessingActivity(),
            SubProcessor::class       => new SubProcessor(),
            default                   => new Supplier(),
        };

        return $item->can($id, READ);
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /**
     * Traitements visibles (droit et entités de la session).
     *
     * @return array<int, string>
     */
    public static function activityChoices(): array
    {
        global $DB;

        $table = ProcessingActivity::getTable();
        $choices = [0 => Dropdown::EMPTY_VALUE];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => $table,
                'WHERE'  => ['is_deleted' => 0] + getEntitiesRestrictCriteria($table, '', '', true),
                'ORDER'  => 'name',
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row['name'];
        }

        return $choices;
    }

    /**
     * Sous-traitants ultérieurs visibles, avec leur fournisseur (nommé seulement s'il est lisible).
     *
     * @return array<int, string>
     */
    public static function subProcessorChoices(): array
    {
        global $DB;

        $table = SubProcessor::getTable();
        $suppliers = [];
        $choices = [0 => Dropdown::EMPTY_VALUE];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'suppliers_id'],
                'FROM'   => $table,
                'WHERE'  => getEntitiesRestrictCriteria($table, '', '', true),
                'ORDER'  => ['name'],
            ]) as $row
        ) {
            $suppliersId = (int) $row['suppliers_id'];
            $suppliers[$suppliersId] ??= FormPreset::linkName(Supplier::class, $suppliersId);
            $choices[(int) $row['id']] = sprintf(__('%1$s (%2$s)'), (string) $row['name'], $suppliers[$suppliersId]);
        }

        return $choices;
    }

    /**
     * Valeurs proposées à la création depuis un traitement, un fournisseur ou un sous-traitant.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function preset(array $options): array
    {
        $preset = [];
        // Issue #1534 : objets reçus dans l'URL repris seulement s'ils sont lisibles dans la session.
        $activityId = FormPreset::readableId(ProcessingActivity::class, (int) ($options[self::ACTIVITY_FK] ?? 0));
        if ($activityId > 0) {
            $preset[self::ACTIVITY_FK] = $activityId;
        }
        $suppliersId = FormPreset::readableId(Supplier::class, (int) ($options['suppliers_id'] ?? 0));
        if ($suppliersId > 0) {
            $preset['suppliers_id'] = $suppliersId;
        }
        $subId = FormPreset::readableId(SubProcessor::class, (int) ($options[self::SUBPROCESSOR_FK] ?? 0));
        $sub = new SubProcessor();
        if ($subId > 0 && $sub->getFromDB($subId)) {
            $preset[self::SUBPROCESSOR_FK] = $subId;
            $preset['suppliers_id'] = FormPreset::readableId(Supplier::class, (int) $sub->fields['suppliers_id']);
            // Pays à évaluer : celui du stockage s'il est hors EEE sans adéquation, sinon du traitement.
            $storage = (string) $sub->fields['storage_country'];
            $preset['destination_country'] = Rules::zone($storage) === Rules::ZONE_THIRD
                ? $storage : (string) $sub->fields['processing_country'];
            $preset['name'] = sprintf(
                __('%1$s: %2$s'),
                (string) $sub->fields['name'],
                self::countryName((string) $preset['destination_country'])
            );
        }

        return $preset;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            $this->fields['conclusion'] = Rules::DEFAULT_CONCLUSION;
            $this->fields['assessment_date'] = date('Y-m-d');
            // Issue #1534 : seuls les objets lisibles reçus dans l'URL sont repris (preset()).
            FormPreset::forget($this, [self::ACTIVITY_FK, self::SUBPROCESSOR_FK, 'suppliers_id']);
            foreach (self::preset($options) as $field => $value) {
                $this->fields[$field] = $value;
            }
        }
        $activities = $this->keepLinked(self::activityChoices(), self::ACTIVITY_FK);
        $subs = $this->keepLinked(self::subProcessorChoices(), self::SUBPROCESSOR_FK);
        $country = (string) ($this->fields['destination_country'] ?? '');

        TemplateRenderer::getInstance()->display('@grcmanager/transfer_assessment_form.html.twig', [
            'item'           => $this,
            'params'         => $options,
            'countries'      => self::countryChoices(),
            'country'        => self::countryView($country),
            'tools'          => ['' => Dropdown::EMPTY_VALUE] + self::getTools(),
            'scc_modules'    => ['' => Dropdown::EMPTY_VALUE] + self::getSccModules(),
            'access_risks'   => ['' => Dropdown::EMPTY_VALUE] + self::getAccessRisks(),
            'conclusions'    => array_map(static fn (array $c): string => $c[0], self::getConclusions()),
            'activities'     => $activities,
            'subprocessors'  => $subs,
            'alerts'         => $this->isNewItem() ? [] : self::alertViews(
                Rules::assessmentAlerts($this->fields, date('Y-m-d'))
            ),
            'show_supplier'  => FormPreset::canChoose(Supplier::class, (int) ($this->fields['suppliers_id'] ?? 0)),
            'supplier_name'  => FormPreset::linkName(Supplier::class, (int) ($this->fields['suppliers_id'] ?? 0)),
            'adequacy_as_of' => Rules::ADEQUACY_AS_OF,
            'adequacy_url'   => Rules::ADEQUACY_SOURCE,
            'scc_url'        => Rules::SCC_SOURCE,
            'edpb_url'       => Rules::EDPB_SOURCE,
            'report_url'     => $this->isNewItem() ? '' : self::getReportURL((int) $this->getID()),
        ]);

        return true;
    }

    /**
     * Une fiche liée que la personne ne voit plus garde son lien, sans être nommée.
     *
     * @param array<int, string> $choices
     * @return array<int, string>
     */
    private function keepLinked(array $choices, string $field): array
    {
        $current = (int) ($this->fields[$field] ?? 0);
        if ($current > 0 && !isset($choices[$current])) {
            $choices[$current] = sprintf(__('%1$s (%2$s)'), __('Not visible', 'grcmanager'), $current);
        }

        return $choices;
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
            'id' => 3, 'table' => $table, 'field' => 'destination_country',
            'name' => __('Destination country', 'grcmanager'), 'datatype' => 'specific', 'searchtype' => ['equals'],
        ];
        $tab[] = [
            'id' => 4, 'table' => $table, 'field' => 'transfer_tool', 'name' => __('Transfer tool', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 5, 'table' => $table, 'field' => 'conclusion', 'name' => __('Conclusion', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'assessment_date',
            'name' => __('Assessment date', 'grcmanager'), 'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 7, 'table' => $table, 'field' => 'next_review_date',
            'name' => __('Next review', 'grcmanager'), 'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 8, 'table' => ProcessingActivity::getTable(), 'field' => 'name', 'linkfield' => self::ACTIVITY_FK,
            'name' => ProcessingActivity::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 9, 'table' => 'glpi_suppliers', 'field' => 'name', 'linkfield' => 'suppliers_id',
            'name' => Supplier::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 10, 'table' => SubProcessor::getTable(), 'field' => 'name', 'linkfield' => self::SUBPROCESSOR_FK,
            'name' => SubProcessor::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 11, 'table' => $table, 'field' => 'access_risk',
            'name' => __('Risk of access by public authorities', 'grcmanager'), 'datatype' => 'specific',
            'searchtype' => ['equals'],
        ];
        $tab[] = [
            'id' => 12, 'table' => $table, 'field' => 'supplementary_measures',
            'name' => __('Supplementary measures', 'grcmanager'), 'datatype' => 'text',
        ];
        $tab[] = [
            'id' => 13, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
            'name' => __('Assessed by', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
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
            'destination_country' => htmlescape(self::countryName($value)),
            'transfer_tool'       => htmlescape(self::getTools()[$value] ?? ''),
            'conclusion'          => htmlescape(self::getConclusions()[Rules::normalizeConclusion($value)][0]),
            'access_risk'         => htmlescape(self::getAccessRisks()[$value] ?? ''),
            default               => parent::getSpecificValueToDisplay($field, $values, $options),
        };
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        $choices = match ($field) {
            'destination_country' => self::countryChoices(),
            'transfer_tool'       => self::getTools(),
            'conclusion'          => array_map(static fn (array $c): string => $c[0], self::getConclusions()),
            'access_risk'         => self::getAccessRisks(),
            default               => null,
        };
        if ($choices !== null) {
            return Dropdown::showFromArray($name, $choices, ['display' => false] + $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    /**
     * Évaluations visibles selon un critère (entités de la session), plus récentes d'abord.
     *
     * @param array<string, mixed> $where
     * @return list<array<string, mixed>>
     */
    public static function rows(array $where = []): array
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return [];
        }

        return array_values(iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => $where + getEntitiesRestrictCriteria(self::getTable(), '', '', true),
            'ORDER' => ['assessment_date DESC', 'id DESC'],
        ]), false));
    }

    /**
     * Parmi ces sous-traitants ultérieurs, ceux qu'une évaluation conclue (pas « en cours ») vise.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public static function assessedSubProcessors(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = self::rows([self::SUBPROCESSOR_FK => $ids, 'NOT' => ['conclusion' => 'pending']]);

        return array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row[self::SUBPROCESSOR_FK],
            $rows
        )));
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function viewRow(array $row, string $today): array
    {
        $id = (int) $row['id'];

        return [
            'id'          => $id,
            'name'        => (string) $row['name'],
            'url'         => self::getFormURLWithID($id),
            'country'     => self::countryView((string) $row['destination_country']),
            'tool'        => self::getTools()[(string) $row['transfer_tool']] ?? '',
            'conclusion'  => self::getConclusions()[Rules::normalizeConclusion($row['conclusion'])],
            'date'        => (string) ($row['assessment_date'] ?? ''),
            'next_review' => (string) ($row['next_review_date'] ?? ''),
            'alerts'      => self::alertViews(Rules::assessmentAlerts($row, $today)),
        ];
    }

    /**
     * Fournisseurs cités par un traitement (onglet « Éléments liés » de la fiche).
     *
     * @return list<int>
     */
    public static function suppliersOfActivity(int $activityId): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['items_id'],
                'FROM'   => ProcessingActivity::ITEMS_TABLE,
                'WHERE'  => [
                    'plugin_grcmanager_processingactivities_id' => $activityId,
                    'itemtype'                                  => Supplier::class,
                ],
            ]) as $row
        ) {
            $ids[] = (int) $row['items_id'];
        }

        return $ids;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (
            !($item instanceof ProcessingActivity || $item instanceof SubProcessor)
            || $item->isNewItem() || !self::canView()
        ) {
            return '';
        }
        $count = (bool) ($_SESSION['glpishow_count_on_tabs'] ?? false)
            ? count(self::rows([self::fkFor($item) => (int) $item->getID()])) : 0;

        return self::createTabEntry(
            self::getTypeName(Session::getPluralNumber()),
            $count,
            $item::class,
            self::getIcon()
        );
    }

    private static function fkFor(CommonGLPI $item): string
    {
        return $item instanceof SubProcessor ? self::SUBPROCESSOR_FK : self::ACTIVITY_FK;
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !($item instanceof ProcessingActivity || $item instanceof SubProcessor)
            || $item->isNewItem() || !self::canView() || !$item->can((int) $item->getID(), READ)
        ) {
            return false;
        }
        TemplateRenderer::getInstance()->display(
            '@grcmanager/tabs/transfer_assessments.html.twig',
            self::tabData($item, date('Y-m-d'))
        );

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public static function tabData(CommonDBTM $item, string $today): array
    {
        $id = (int) $item->getID();
        $fk = self::fkFor($item);
        $assessments = array_map(
            static fn (array $row): array => self::viewRow($row, $today),
            self::rows([$fk => $id])
        );
        $alerts = [];
        $subprocessors = [];
        if ($item instanceof ProcessingActivity) {
            if (
                Rules::activityNeedsAssessment(
                    (bool) ($item->fields['transfers_outside_eu'] ?? 0),
                    (string) ($item->fields['transfer_safeguards'] ?? ''),
                    count($assessments)
                )
            ) {
                $alerts[] = Rules::ALERT_ACTIVITY_UNASSESSED;
            }
            // Sous-traitants ultérieurs des fournisseurs cités par le traitement.
            foreach (self::suppliersOfActivity($id) as $suppliersId) {
                $supplier = new Supplier();
                // Droit de lire le fournisseur vérifié plus bas, avant de le nommer.
                // nosemgrep: glpi-item-method-without-can, glpi-visibility-from-canviewitem-only
                if (!$supplier->getFromDB($suppliersId) || !$supplier->canViewItem()) {
                    continue;
                }
                // Entité lisible : les sous-traitants du registre RGPD restent montrés, le fournisseur
                // n'est nommé qu'avec le droit de lire les fournisseurs.
                $supplierName = $supplier->can($suppliersId, READ)
                    ? (string) $supplier->fields['name'] : __('Supplier not visible', 'grcmanager');
                foreach (SubProcessor::viewRows($suppliersId) as $row) {
                    $subprocessors[] = $row + ['supplier' => $supplierName];
                }
            }
        }

        return [
            'is_activity'   => $item instanceof ProcessingActivity,
            'assessments'   => $assessments,
            'alerts'        => self::alertViews($alerts),
            'subprocessors' => $subprocessors,
            'create_url'    => self::canCreate() && $item->can($id, READ)
                ? self::getFormURL() . '?' . $fk . '=' . $id : '',
            'list_url'      => self::getSearchURL(),
            'as_of'         => Rules::ADEQUACY_AS_OF,
            'adequacy_url'  => Rules::ADEQUACY_SOURCE,
        ];
    }

    /**
     * Points à traiter dans les entités de la session : évaluations en alerte, sous-traitants
     * ultérieurs hors EEE sans évaluation ou à examiner, traitements déclarant un transfert hors UE
     * sans évaluation.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function overview(?string $today = null): array
    {
        global $DB;

        $today ??= date('Y-m-d');
        $assessments = [];
        foreach (self::rows() as $row) {
            $view = self::viewRow($row, $today);
            if ($view['alerts'] !== []) {
                $assessments[] = $view;
            }
        }

        $subprocessors = [];
        $subTable = SubProcessor::getTable();
        $subRows = array_values(iterator_to_array($DB->request([
            'FROM'  => $subTable,
            'WHERE' => getEntitiesRestrictCriteria($subTable, '', '', true),
            'ORDER' => ['name'],
        ]), false));
        $assessed = self::assessedSubProcessors(array_map(static fn (array $r): int => (int) $r['id'], $subRows));
        foreach ($subRows as $row) {
            $view = SubProcessor::viewRow($row, in_array((int) $row['id'], $assessed, true));
            if ($view['alerts'] !== []) {
                $subprocessors[] = $view + [
                    'supplier' => FormPreset::linkName(Supplier::class, (int) $row['suppliers_id']),
                ];
            }
        }

        $activities = [];
        $table = ProcessingActivity::getTable();
        $counted = [];
        foreach (self::rows(['NOT' => [self::ACTIVITY_FK => 0]]) as $row) {
            $counted[(int) $row[self::ACTIVITY_FK]] = true;
        }
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'transfer_safeguards', 'transfer_countries'],
                'FROM'   => $table,
                'WHERE'  => ['is_deleted' => 0, 'transfers_outside_eu' => 1]
                    + getEntitiesRestrictCriteria($table, '', '', true),
                'ORDER'  => 'name',
            ]) as $row
        ) {
            $id = (int) $row['id'];
            $assessed = isset($counted[$id]) ? 1 : 0;
            if (Rules::activityNeedsAssessment(true, (string) $row['transfer_safeguards'], $assessed)) {
                $activities[] = [
                    'name'       => (string) $row['name'],
                    'url'        => ProcessingActivity::getFormURLWithID($id),
                    'countries'  => (string) $row['transfer_countries'],
                    'assess_url' => self::canCreate() ? self::getFormURL() . '?' . self::ACTIVITY_FK . '=' . $id : '',
                ];
            }
        }

        return ['assessments' => $assessments, 'subprocessors' => $subprocessors, 'activities' => $activities];
    }

    /**
     * Encadré de la page des évaluations : points à traiter et liste des pays adéquats datée.
     */
    public static function showOverview(): void
    {
        $adequate = [];
        foreach (array_keys(Rules::ADEQUACY) as $code) {
            $adequate[] = self::countryView($code);
        }
        usort($adequate, static fn (array $a, array $b): int => strcoll($a['name'], $b['name']));
        $template = '@grcmanager/transfer_assessment_overview.html.twig';
        TemplateRenderer::getInstance()->display($template, self::overview() + [
            'adequate'       => $adequate,
            'adequacy_as_of' => Rules::ADEQUACY_AS_OF,
            'adequacy_url'   => Rules::ADEQUACY_SOURCE,
            'edpb_url'       => Rules::EDPB_SOURCE,
            'subprocessors_url' => SubProcessor::getSearchURL(),
        ]);
    }

    /**
     * Cadre de preuve sur la mesure A.5.34 : évaluations, conclues ou non, et points à traiter.
     * Null pour une autre mesure ou sans le droit du registre des traitements.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== 'A.5.34' || !self::canView()) {
            return null;
        }
        $rows = self::rows();
        $overview = self::overview();

        return [
            'assessments' => count($rows),
            'concluded'   => count(array_filter(
                $rows,
                static fn (array $row): bool => Rules::normalizeConclusion($row['conclusion']) !== 'pending'
            )),
            'issues'      => count($overview['assessments']) + count($overview['subprocessors'])
                + count($overview['activities']),
            'date'        => (string) Html::convDateTime(Session::getCurrentTime() ?? date('Y-m-d H:i:s')),
            'url'         => self::getSearchURL(),
        ];
    }

    /**
     * Rapport PDF d'une évaluation (à la demande, jamais persisté).
     */
    public function renderReport(): string
    {
        $fields = $this->fields;
        $activity = new ProcessingActivity();
        $supplier = new Supplier();
        $sub = new SubProcessor();

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/transfer_assessment_report.html.twig', [
            'report_title'       => sprintf(__('%1$s: %2$s'), self::getTypeName(1), (string) $fields['name']),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'fields'             => $fields,
            'country'            => self::countryView((string) $fields['destination_country']),
            'tool'               => self::getTools()[(string) $fields['transfer_tool']] ?? '',
            'scc_module'         => self::getSccModules()[(string) $fields['scc_module']] ?? '',
            'access_risk'        => self::getAccessRisks()[(string) $fields['access_risk']] ?? '',
            'conclusion'         => self::getConclusions()[Rules::normalizeConclusion($fields['conclusion'])][0],
            'activity'           => (int) $fields[self::ACTIVITY_FK] > 0
                && $activity->getFromDB((int) $fields[self::ACTIVITY_FK]) && $activity->can($activity->getID(), READ)
                ? (string) $activity->fields['name'] : '',
            'supplier'           => (int) $fields['suppliers_id'] > 0
                && $supplier->can((int) $fields['suppliers_id'], READ)
                ? (string) $supplier->fields['name'] : '',
            'subprocessor'       => (int) $fields[self::SUBPROCESSOR_FK] > 0
                && $sub->getFromDB((int) $fields[self::SUBPROCESSOR_FK]) && $sub->can($sub->getID(), READ)
                ? (string) $sub->fields['name'] : '',
            'assessor'           => (int) $fields['users_id'] > 0 ? getUserName((int) $fields['users_id']) : '',
            'alerts'             => self::alertViews(Rules::assessmentAlerts($fields, date('Y-m-d'))),
            'adequacy_as_of'     => Rules::ADEQUACY_AS_OF,
            'adequacy_url'       => Rules::ADEQUACY_SOURCE,
        ]);
    }

    public static function getReportURL(int $id): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/transferassessment.report.php?id=' . $id;
    }
}
