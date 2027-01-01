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
use Computer;
use CronTask;
use Document;
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\CalibrationPlanBase;
use GlpiPlugin\Grcmanager\Install\CalibrationTables;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\Services\Quality\CalibrationRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\Traits\Iso9001ScopedTrait;
use Html;
use NetworkEquipment;
use NotificationEvent;
use PassiveDCEquipment;
use Peripheral;
use Session;

/**
 * Issue #1507 (lot 4) : équipements de surveillance et de mesure (ISO 9001, 7.1.5).
 *
 * Le parc n'est pas dupliqué : un matériel de GLPI (ITEMTYPES) devient un équipement de mesure quand
 * il a un plan d'étalonnage (une ligne de cette classe : périodicité, délai d'alerte, responsable,
 * prochaine échéance). Chaque étalonnage ou vérification (table CalibrationTables::RECORDS : date,
 * échéance, résultat, organisme ou personne, certificat) recalcule l'échéance. L'onglet
 * « Étalonnage » de la fiche du matériel montre et saisit le tout ; la liste des équipements à
 * échéance est la page de la rubrique « Qualité (ISO 9001) ».
 *
 * Droits : celui de la rubrique (SectionRights::QUALITY), l'accès à ISO 9001 et la norme active
 * (Iso9001ScopedTrait), la lecture du type de matériel, les entités de la session. Un résultat non
 * conforme propose une non-conformité rattachée à ISO 9001 ; rien n'est créé ni modifié
 * automatiquement, à part l'échéance recalculée et l'alerte de la tâche « calibrationdue ».
 */
class CalibrationPlan extends CalibrationPlanBase
{
    use Iso9001ScopedTrait;

    public const RIGHTNAME = SectionRights::QUALITY;

    /** Types de matériels qui peuvent recevoir un plan d'étalonnage (onglet sur leur fiche). */
    public const ITEMTYPES = [
        Peripheral::class, NetworkEquipment::class, Computer::class, PassiveDCEquipment::class,
    ];

    public const FK = 'plugin_grcmanager_calibrationplans_id';

    public const CRON_NAME = 'calibrationdue';

    public const EVENT = 'calibration_due';

    /** Exigence de la norme reprise dans la non-conformité proposée. */
    public const CLAUSE = '7.1.5';

    public static function getTable($classname = null)
    {
        return CalibrationTables::PLANS;
    }

    public static function getTypeName($nb = 0)
    {
        // Nom invariable en anglais : un seul msgid, sans forme plurielle.
        return __('Measuring equipment', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-ruler-measure';
    }

    /** Issue #1507 : entrée de la rubrique « Qualité (ISO 9001) » (src/Navigation/Section/). */
    public static function getMenuContent()
    {
        $menu = parent::getMenuContent();
        // Un plan se crée depuis l'onglet « Étalonnage » d'un matériel : pas de bouton « Ajouter ».
        if (is_array($menu)) {
            unset($menu['links']['add']);
        }

        return Menu::withSubPages(self::class, $menu);
    }

    // ------------------------------------------------------------------
    // Droits
    // ------------------------------------------------------------------

    /** Lecture de la rubrique, de la norme et du type de matériel. */
    public static function canViewType(string $itemtype): bool
    {
        return in_array($itemtype, self::ITEMTYPES, true)
            && self::canView()
            && (bool) Session::haveRight($itemtype::$rightname, READ);
    }

    /** Le matériel peut-il porter un plan, et la session le lire ? */
    public static function canViewAsset(CommonGLPI $item): bool
    {
        return $item instanceof CommonDBTM
            && !$item->isNewItem()
            && self::canViewType($item::class)
            && $item->can($item->getID(), READ);
    }

    /** Modifier le plan et ses étalonnages : droit de modifier la rubrique (ou de créer le plan). */
    public static function canEditAsset(CommonDBTM $item, ?self $plan): bool
    {
        if (!self::canViewAsset($item)) {
            return false;
        }

        return $plan === null ? (bool) self::canCreate() : (bool) $plan->can((int) $plan->getID(), UPDATE);
    }

    // ------------------------------------------------------------------
    // Onglet « Étalonnage » des matériels
    // ------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!self::canViewAsset($item)) {
            return '';
        }
        $count = 0;
        if ($_SESSION['glpishow_count_on_tabs'] ?? false) {
            $plan = $item instanceof CommonDBTM ? self::forAsset($item::class, (int) $item->getID()) : null;
            $count = $plan === null ? 0 : count(self::records((int) $plan->getID()));
        }

        return self::createTabEntry(__('Calibration', 'grcmanager'), $count, $item::class, self::getIcon());
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || !self::canViewAsset($item)) {
            return false;
        }
        TemplateRenderer::getInstance()->display(
            '@grcmanager/tabs/calibration_item.html.twig',
            self::tabData($item)
        );

        return true;
    }

    /** @return array<string, mixed> */
    public static function tabData(CommonDBTM $item): array
    {
        $plan = self::forAsset($item::class, (int) $item->getID());
        $today = self::today();
        $planData = null;
        $records = [];
        if ($plan !== null) {
            $planData = self::describe($plan->fields, $today);
            foreach (self::records((int) $plan->getID()) as $row) {
                $records[] = self::describeRecord($row);
            }
        }

        return [
            'itemtype'       => $item::class,
            'items_id'       => (int) $item->getID(),
            'entity'         => (int) ($item->fields['entities_id'] ?? 0),
            'plan'           => $planData,
            'records'        => $records,
            'can_edit'       => self::canEditAsset($item, $plan),
            'can_delete'     => $plan !== null && (bool) $plan->can((int) $plan->getID(), PURGE),
            'can_nc'         => Nonconformity::canCreate() && StandardRights::has(StandardRules::ISO9001),
            'documents'      => self::assetDocuments($item),
            'results'        => self::resultLabels(),
            'kinds'          => self::kindLabels(),
            'action'         => self::getFormURL(),
            'list_url'       => self::getSearchURL(),
            'today'          => $today,
            'default_period' => Rules::DEFAULT_PERIODICITY,
            'default_alert'  => Rules::DEFAULT_ALERT_DAYS,
            'max_period'     => Rules::MAX_PERIODICITY,
            'max_alert'      => Rules::MAX_ALERT_DAYS,
        ];
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    public static function forAsset(string $itemtype, int $itemsId): ?self
    {
        $plan = new self();
        if ($itemsId <= 0 || !$plan->getFromDBByCrit(['itemtype' => $itemtype, 'items_id' => $itemsId])) {
            return null;
        }

        return $plan;
    }

    /**
     * Étalonnages du plan, du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    public static function records(int $planId): array
    {
        global $DB;

        return iterator_to_array($DB->request([
            'FROM'  => CalibrationTables::RECORDS,
            'WHERE' => [self::FK => $planId],
            'ORDER' => ['calibration_date DESC', 'id DESC'],
        ]), false);
    }

    /**
     * Plan mis en forme pour l'affichage : statut, jours restants, libellés.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function describe(array $fields, string $today): array
    {
        $due = Rules::date($fields['next_due_date'] ?? null);
        $result = (string) ($fields['last_result'] ?? '');
        $status = Rules::status($due, $today, (int) ($fields['alert_days'] ?? Rules::DEFAULT_ALERT_DAYS), $result);
        $usersId = (int) ($fields['users_id'] ?? 0);

        return [
            'id'           => (int) ($fields['id'] ?? 0),
            'periodicity'  => (int) ($fields['periodicity_months'] ?? Rules::DEFAULT_PERIODICITY),
            'alert_days'   => (int) ($fields['alert_days'] ?? Rules::DEFAULT_ALERT_DAYS),
            'next_due'     => $due,
            'days_left'    => Rules::daysLeft($due, $today),
            'status'       => $status,
            'status_label' => self::statusLabels()[$status],
            'status_style' => Rules::statusStyle($status),
            'last_date'    => Rules::date($fields['last_calibration_date'] ?? null),
            'last_result'  => $result,
            'result_label' => $result === '' ? '' : (self::resultLabels()[$result] ?? ''),
            'result_style' => Rules::resultStyle($result),
            'users_id'     => $usersId,
            'responsible'  => $usersId > 0 ? (string) getUserName($usersId) : '',
            'comment'      => (string) ($fields['comment'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function describeRecord(array $row): array
    {
        $result = Rules::result($row['result'] ?? '');
        $kind = Rules::kind($row['kind'] ?? '');
        $ncId = (int) $row['nonconformities_id'];

        return [
            'id'           => (int) $row['id'],
            'date'         => (string) $row['calibration_date'],
            'due_date'     => (string) ($row['due_date'] ?? ''),
            'kind_label'   => self::kindLabels()[$kind],
            'result'       => $result,
            'result_label' => self::resultLabels()[$result],
            'result_style' => Rules::resultStyle($result),
            'performer'    => (string) $row['performer'],
            'reference'    => (string) $row['certificate_reference'],
            'document'     => self::readableDocument((int) $row['documents_id']),
            'comment'      => (string) $row['comment'],
            'by'           => (int) $row['users_id'] > 0 ? (string) getUserName((int) $row['users_id']) : '',
            'needs_nc'     => Rules::needsNonconformity($result) && $ncId === 0,
            'nc'           => self::readableNonconformity($ncId),
            'has_nc'       => $ncId > 0,
            // Issue #1507 (lot 5) : vérifier l'impact sur les mesures déjà faites (élément non conforme).
            'output_url'   => Rules::needsNonconformity($result) && NonconformingOutput::canCreate()
                ? NonconformingOutput::fromCalibrationUrl((int) $row['id'])
                : '',
        ];
    }

    /**
     * Documents de GLPI liés au matériel (onglet Documents), lisibles par la session : le certificat
     * d'un étalonnage est choisi parmi eux.
     *
     * @return array<int, string>
     */
    public static function assetDocuments(CommonDBTM $item): array
    {
        global $DB;

        if (!Document::canView()) {
            return [];
        }
        $choices = [];
        foreach (
            $DB->request([
                'SELECT' => ['documents_id'],
                'FROM'   => Document_Item::getTable(),
                'WHERE'  => ['itemtype' => $item::class, 'items_id' => (int) $item->getID()],
            ]) as $row
        ) {
            $document = self::readableDocument((int) $row['documents_id']);
            if ($document !== null) {
                $choices[(int) $row['documents_id']] = $document['name'];
            }
        }

        return $choices;
    }

    /** @return array{name: string, url: string}|null */
    private static function readableDocument(int $id): ?array
    {
        if ($id <= 0 || !Document::canView()) {
            return null;
        }
        $document = new Document();
        if (!$document->getFromDB($id) || !$document->can($document->getID(), READ)) {
            return null;
        }

        return ['name' => (string) $document->fields['name'], 'url' => Document::getFormURLWithID($id)];
    }

    /** @return array{name: string, url: string}|null */
    private static function readableNonconformity(int $id): ?array
    {
        if ($id <= 0 || !Nonconformity::canView()) {
            return null;
        }
        $item = new Nonconformity();
        if (!$item->getFromDB($id) || !$item->can($item->getID(), READ)) {
            return null;
        }

        return ['name' => (string) $item->fields['title'], 'url' => Nonconformity::getFormURLWithID($id)];
    }

    /**
     * Liste des équipements de mesure des entités de la session, par échéance, dont le type de
     * matériel est lisible. $status filtre sur un statut (CalibrationRules::STATUSES), vide : tous.
     *
     * @return list<array<string, mixed>>
     */
    public static function dueList(string $status = ''): array
    {
        global $DB;

        $today = self::today();
        $plans = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => getEntitiesRestrictCriteria(self::getTable(), '', '', true),
                'ORDER' => ['next_due_date ASC', 'id ASC'],
            ]) as $row
        ) {
            if (self::canViewType((string) $row['itemtype'])) {
                $plans[] = $row;
            }
        }
        $names = self::assetNames($plans);
        $rows = [];
        foreach ($plans as $row) {
            $key = $row['itemtype'] . '#' . $row['items_id'];
            if (!isset($names[$key])) {
                // Matériel supprimé définitivement : plus rien à étalonner.
                continue;
            }
            $plan = self::describe($row, $today);
            if ($status !== '' && $plan['status'] !== $status) {
                continue;
            }
            $itemtype = (string) $row['itemtype'];
            $rows[] = $plan + [
                'asset'     => $names[$key],
                'type'      => $itemtype::getTypeName(1),
                'asset_url' => $itemtype::getFormURLWithID((int) $row['items_id']),
                'entity'    => (string) Dropdown::getDropdownName('glpi_entities', (int) $row['entities_id']),
            ];
        }
        // En retard, puis bientôt dus, à jour, sans échéance ; par échéance dans chaque statut.
        $order = array_flip(Rules::STATUSES);
        $rank = static fn (array $row): array => [$order[(string) $row['status']] ?? 0, (string) $row['next_due']];
        /** @var list<array<string, mixed>> $rows */
        usort($rows, static fn (array $a, array $b): int => $rank($a) <=> $rank($b));

        return $rows;
    }

    /**
     * Nombre d'équipements par statut (cartes de la page).
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, int>
     */
    public static function counts(array $rows): array
    {
        $counts = array_fill_keys(Rules::STATUSES, 0);
        foreach ($rows as $row) {
            $counts[$row['status']]++;
        }

        return $counts;
    }

    /**
     * Noms des matériels des plans, par « type#id » ; un matériel absent n'a pas de clé.
     *
     * @param list<array<string, mixed>> $plans
     * @return array<string, string>
     */
    private static function assetNames(array $plans): array
    {
        global $DB;

        $byType = [];
        foreach ($plans as $row) {
            $byType[(string) $row['itemtype']][] = (int) $row['items_id'];
        }
        $names = [];
        foreach ($byType as $itemtype => $ids) {
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'name'],
                    'FROM'   => $itemtype::getTable(),
                    'WHERE'  => ['id' => array_values(array_unique($ids))],
                ]) as $row
            ) {
                $name = trim((string) $row['name']);
                $names[$itemtype . '#' . $row['id']] = $name !== '' ? $name : '(' . (int) $row['id'] . ')';
            }
        }

        return $names;
    }

    // ------------------------------------------------------------------
    // Saisie (l'appelant a vérifié les droits : front/calibrationplan.form.php)
    // ------------------------------------------------------------------

    /**
     * Crée ou modifie le plan du matériel. L'entité suit celle du matériel.
     *
     * @param array<string, mixed> $input
     * @return int identifiant du plan, 0 si refusé
     */
    public static function savePlan(CommonDBTM $asset, array $input): int
    {
        $fields = [
            'periodicity_months' => Rules::periodicity($input['periodicity_months'] ?? null),
            'alert_days'         => Rules::alertDays($input['alert_days'] ?? null),
            'users_id'           => max(0, (int) ($input['users_id'] ?? 0)),
            'comment'            => trim((string) ($input['comment'] ?? '')),
            'entities_id'        => (int) ($asset->fields['entities_id'] ?? 0),
            'is_recursive'       => (int) ($asset->fields['is_recursive'] ?? 0),
        ];
        $plan = self::forAsset($asset::class, (int) $asset->getID());
        // Première échéance saisie tant qu'aucun étalonnage n'est enregistré.
        if ($plan === null || self::records((int) $plan->getID()) === []) {
            $fields['next_due_date'] = Rules::date($input['next_due_date'] ?? null);
        }
        if ($plan === null) {
            $plan = new self();

            return (int) $plan->add($fields + ['itemtype' => $asset::class, 'items_id' => (int) $asset->getID()]);
        }

        return $plan->update(['id' => (int) $plan->getID()] + $fields) ? (int) $plan->getID() : 0;
    }

    /**
     * Enregistre un étalonnage ou une vérification, puis recalcule l'échéance du plan.
     *
     * @param array<string, mixed> $input
     * @return int identifiant de l'enregistrement, 0 si refusé (date absente ou future)
     */
    public static function addRecord(self $plan, array $input): int
    {
        global $DB;

        $date = Rules::date($input['calibration_date'] ?? null);
        if ($date === null || strcmp($date, self::today()) > 0) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Give the date of the calibration (today or earlier).', 'grcmanager')),
                false,
                ERROR
            );

            return 0;
        }
        $documentId = (int) ($input['documents_id'] ?? 0);
        $asset = $plan->asset();
        if ($documentId > 0 && ($asset === null || !isset(self::assetDocuments($asset)[$documentId]))) {
            $documentId = 0;
        }
        $result = Rules::result($input['result'] ?? '');
        $periodicity = (int) $plan->fields['periodicity_months'];
        $DB->insert(CalibrationTables::RECORDS, [
            self::FK                => (int) $plan->getID(),
            'entities_id'           => (int) $plan->fields['entities_id'],
            'kind'                  => Rules::kind($input['kind'] ?? ''),
            'calibration_date'      => $date,
            'due_date'              => Rules::dueFor($date, $input['due_date'] ?? null, $periodicity),
            'result'                => $result,
            'performer'             => mb_substr(trim((string) ($input['performer'] ?? '')), 0, 255),
            'certificate_reference' => mb_substr(trim((string) ($input['certificate_reference'] ?? '')), 0, 255),
            'documents_id'          => $documentId,
            'comment'               => trim((string) ($input['comment'] ?? '')),
            'users_id'              => (int) Session::getLoginUserID(),
            'date_creation'         => Session::getCurrentTime() ?: date('Y-m-d H:i:s'),
        ]);
        $id = (int) $DB->insertId();
        self::refresh($plan);
        if (Rules::needsNonconformity($result)) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Result not conforming: check the measurements made since the last calibration, then create a '
                    . 'nonconformity to follow up the impact.',
                'grcmanager'
            )), false, WARNING);
        }

        return $id;
    }

    /** Retire un étalonnage du plan, puis recalcule l'échéance. */
    public static function deleteRecord(self $plan, int $recordId): bool
    {
        global $DB;

        if (self::record($plan, $recordId) === null) {
            return false;
        }
        $DB->delete(CalibrationTables::RECORDS, ['id' => $recordId, self::FK => (int) $plan->getID()]);
        self::refresh($plan);

        return true;
    }

    /**
     * Crée la non-conformité d'un étalonnage non conforme, rattachée à ISO 9001, une seule fois.
     *
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    public static function createNonconformity(self $plan, int $recordId): int
    {
        return SourceLock::run(
            CalibrationTables::RECORDS,
            $recordId,
            static fn (): int => self::createNonconformityLocked($plan, $recordId)
        ) ?? 0;
    }

    /**
     * Corps de createNonconformity(), exécuté sous le verrou de l'élément source.
     *
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    private static function createNonconformityLocked(self $plan, int $recordId): int
    {
        global $DB;

        $row = self::record($plan, $recordId);
        if (
            $row === null || !Rules::needsNonconformity((string) $row['result'])
            || (int) $row['nonconformities_id'] > 0
            || !Nonconformity::canCreate() || !StandardRights::has(StandardRules::ISO9001)
        ) {
            return 0;
        }
        $asset = $plan->asset();
        $name = $asset === null ? '' : (string) $asset->getName();
        $lines = [
            sprintf(__('Measuring equipment: %s', 'grcmanager'), $name),
            sprintf(
                __('Calibration of %s: result not conforming.', 'grcmanager'),
                Html::convDate((string) $row['calibration_date'])
            ),
        ];
        if ((string) $row['performer'] !== '') {
            $lines[] = sprintf(__('Performed by: %s', 'grcmanager'), (string) $row['performer']);
        }
        if ((string) $row['certificate_reference'] !== '') {
            $lines[] = sprintf(__('Certificate: %s', 'grcmanager'), (string) $row['certificate_reference']);
        }
        if (trim((string) $row['comment']) !== '') {
            $lines[] = trim((string) $row['comment']);
        }
        $lines[] = __(
            'Check the validity of the measurements made with this equipment since its last conforming calibration.',
            'grcmanager'
        );
        $item = new Nonconformity();
        $item->channelRestricted = true;
        $itemId = (int) $item->add([
            'title'                 => mb_substr(
                sprintf(__('Measuring equipment not conforming: %s', 'grcmanager'), $name),
                0,
                255
            ),
            'description'           => implode("\n", $lines),
            'entities_id'           => (int) $plan->fields['entities_id'],
            'requirement_reference' => self::CLAUSE,
            'severity'              => 'major',
            'users_id'              => (int) $plan->fields['users_id'],
        ]);
        if ($itemId <= 0) {
            return 0;
        }
        ItemStandard::set(Nonconformity::class, $itemId, [StandardRules::ISO9001]);
        $DB->update(CalibrationTables::RECORDS, ['nonconformities_id' => $itemId], ['id' => $recordId]);

        return $itemId;
    }

    /** @return array<string, mixed>|null */
    private static function record(self $plan, int $recordId): ?array
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => CalibrationTables::RECORDS,
            'WHERE' => ['id' => $recordId, self::FK => (int) $plan->getID()],
        ])->current();

        return is_array($row) ? $row : null;
    }

    /** Matériel du plan, s'il existe encore. */
    public function asset(): ?CommonDBTM
    {
        $itemtype = (string) ($this->fields['itemtype'] ?? '');
        if (!in_array($itemtype, self::ITEMTYPES, true)) {
            return null;
        }
        $asset = new $itemtype();

        return $asset->getFromDB((int) $this->fields['items_id']) ? $asset : null;
    }

    /**
     * Échéance, date et résultat du dernier étalonnage, recalculés depuis l'historique. Un nouvel
     * étalonnage remet l'alerte à zéro.
     */
    public static function refresh(self $plan): void
    {
        global $DB;

        $records = self::records((int) $plan->getID());
        $fields = ['last_calibration_date' => null, 'last_result' => ''];
        if ($records !== []) {
            $fields = [
                'last_calibration_date' => (string) $records[0]['calibration_date'],
                'last_result'           => (string) $records[0]['result'],
                'next_due_date'         => $records[0]['due_date'],
                'last_alert_status'     => '',
                'date_last_alert'       => null,
            ];
        }
        $fields['date_mod'] = Session::getCurrentTime() ?: date('Y-m-d H:i:s');
        $DB->update(self::getTable(), $fields, ['id' => (int) $plan->getID()]);
        $plan->getFromDB((int) $plan->getID());
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $DB->delete(CalibrationTables::RECORDS, [self::FK => (int) $this->getID()]);
    }

    /**
     * Hooks::ITEM_PURGE (hook.php) : un matériel supprimé définitivement emporte son plan d'étalonnage et
     * son historique (par CommonDBTM::delete(), qui appelle cleanDBonPurge() et trace la suppression).
     */
    public static function forgetAsset(CommonDBTM $item): void
    {
        if (!in_array($item::class, self::ITEMTYPES, true)) {
            return;
        }
        $plan = self::forAsset($item::class, (int) $item->getID());
        if ($plan !== null) {
            $plan->delete(['id' => (int) $plan->getID()], true);
        }
    }

    // ------------------------------------------------------------------
    // Tâche planifiée et notification
    // ------------------------------------------------------------------

    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? ['description' => __('Warns before the calibration of a measuring equipment is due', 'grcmanager')]
            : [];
    }

    public static function cronCalibrationdue(CronTask $task): int
    {
        $sent = self::runAlerts();
        $task->addVolume($sent);

        return $sent > 0 ? 1 : 0;
    }

    /**
     * Prévient des équipements bientôt dus ou en retard (CalibrationRules::shouldAlert()), norme
     * ISO 9001 active seulement. Ne modifie que la date et le statut de la dernière alerte.
     *
     * @return int nombre d'alertes envoyées
     */
    public static function runAlerts(): int
    {
        global $DB;

        if (!ActiveStandards::isActive(StandardRules::ISO9001)) {
            return 0;
        }
        $today = self::today();
        $sent = 0;
        $rows = iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['NOT' => ['next_due_date' => null]],
        ]), false);
        // Issue #2042 : équipements lus ensemble, par type.
        $assets = [];
        foreach (self::ITEMTYPES as $itemtype) {
            $ids = array_column(
                array_filter($rows, static fn (array $row): bool => $row['itemtype'] === $itemtype),
                'items_id'
            );
            $assets[$itemtype] = LinkedItems::rowsBy($itemtype::getTable(), 'id', $ids);
        }
        foreach ($rows as $row) {
            if (!isset($assets[(string) $row['itemtype']][(int) $row['items_id']])) {
                continue;
            }
            $plan = LinkedItems::fromRow(self::class, $row);
            $status = $plan->currentStatus();
            $lastDate = $plan->fields['date_last_alert'];
            $alert = Rules::shouldAlert(
                $status,
                (string) $plan->fields['last_alert_status'],
                is_string($lastDate) ? $lastDate : null,
                $today
            );
            if (!$alert) {
                continue;
            }
            if (NotificationEvent::raiseEvent(self::EVENT, $plan)) {
                $sent++;
            }
            $DB->update(
                self::getTable(),
                ['last_alert_status' => $status, 'date_last_alert' => $today],
                ['id' => (int) $plan->getID()]
            );
        }

        return $sent;
    }

    /** Statut du plan aujourd'hui (notification). */
    public function currentStatus(): string
    {
        $due = $this->fields['next_due_date'] ?? null;

        return Rules::status(
            is_string($due) ? $due : null,
            self::today(),
            (int) ($this->fields['alert_days'] ?? Rules::DEFAULT_ALERT_DAYS)
        );
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_NONCONFORMING => __('Not conforming: do not use', 'grcmanager'),
            Rules::STATUS_OVERDUE  => __('Overdue', 'grcmanager'),
            Rules::STATUS_DUE_SOON => __('Due soon', 'grcmanager'),
            Rules::STATUS_OK       => __('Up to date', 'grcmanager'),
            Rules::STATUS_NONE     => __('No due date', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function resultLabels(): array
    {
        return [
            Rules::RESULT_CONFORMING    => __('Conforming', 'grcmanager'),
            Rules::RESULT_ADJUSTED      => __('Adjusted, then conforming', 'grcmanager'),
            Rules::RESULT_NONCONFORMING => __('Not conforming', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function kindLabels(): array
    {
        return [
            Rules::KIND_CALIBRATION  => __('Calibration', 'grcmanager'),
            Rules::KIND_VERIFICATION => __('Verification', 'grcmanager'),
        ];
    }

    public static function today(): string
    {
        return substr((string) (Session::getCurrentTime() ?: date('Y-m-d H:i:s')), 0, 10);
    }
}
