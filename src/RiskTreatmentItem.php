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

namespace GlpiPlugin\Grcmanager;

use CommonDBTM;
use CommonGLPI;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentItemRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use GlpiPlugin\Grcmanager\Services\Ui\Badge;
use Project;
use Session;

/**
 * Issue #1200 : un élément du plan de traitement d'un risque peut être un projet GLPI, une
 * politique ou une procédure d'exploitation (RiskTreatmentAction, colonnes `itemtype` et
 * `items_id`). Cette classe, sans table propre :
 * - résout la saisie du formulaire du plan (sorte d'élément et élément choisi) ;
 * - recopie l'état de l'élément lié dans le statut de l'action (TreatmentItemRules), à chaque
 *   lecture du plan et par la tâche planifiée des échéances ;
 * - décrit l'élément lié pour la fiche du risque ;
 * - porte l'onglet inverse « Risques traités » sur la fiche du projet, de la politique et de la
 *   procédure (setup.php, addtabon), limité aux risques des entités de la session et au droit de
 *   lecture du registre des risques.
 */
class RiskTreatmentItem extends CommonGLPI
{
    /** @var array<string, array<string, mixed>|null> éléments lus pendant la requête */
    private static array $items = [];

    public static function getTypeName($nb = 0)
    {
        return __('Risks treated', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-check';
    }

    public static function canView(): bool
    {
        return (bool) Risk::canView();
    }

    /**
     * @return array<string, string> sorte => libellé
     */
    public static function kindLabels(): array
    {
        return [
            Rules::KIND_PROJECT   => __('GLPI project', 'grcmanager'),
            Rules::KIND_POLICY    => __('Policy', 'grcmanager'),
            Rules::KIND_PROCEDURE => __('Operating procedure', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string> sorte => icône Tabler
     */
    public static function kindIcons(): array
    {
        return [
            Rules::KIND_PROJECT   => 'ti-layout-kanban',
            Rules::KIND_POLICY    => 'ti-file-text',
            Rules::KIND_PROCEDURE => 'ti-list-check',
        ];
    }

    /**
     * Sortes que la session peut relier : il faut voir les projets (droit GLPI) ou les textes de la
     * bibliothèque (droit général du plugin).
     *
     * @return array<string, string> sorte => libellé
     */
    public static function availableKinds(): array
    {
        $kinds = self::kindLabels();
        if (!(bool) Project::canView()) {
            unset($kinds[Rules::KIND_PROJECT]);
        }
        if (!(bool) Policy::canView()) {
            unset($kinds[Rules::KIND_POLICY], $kinds[Rules::KIND_PROCEDURE]);
        }

        return $kinds;
    }

    /**
     * Listes du formulaire d'ajout (HTML des listes déroulantes, par sorte), réservées aux sortes
     * disponibles. Les projets sont ceux des entités de la session (ni modèles, ni à la corbeille) ;
     * les textes sont ceux de la bibliothèque qui ne sont pas archivés.
     *
     * @return array<string, string>
     */
    public static function formDropdowns(): array
    {
        global $DB;

        $dropdowns = [];
        $kinds = self::availableKinds();
        if (isset($kinds[Rules::KIND_PROJECT])) {
            $dropdowns[Rules::KIND_PROJECT] = Project::dropdown([
                'name'                => 'items_id_' . Rules::KIND_PROJECT,
                'value'               => 0,
                'display'             => false,
                'entity'              => $_SESSION['glpiactiveentities'] ?? [],
                'entity_sons'         => false,
                'condition'           => ['is_template' => 0, 'is_deleted' => 0],
                'display_emptychoice' => true,
            ]);
        }
        if (isset($kinds[Rules::KIND_POLICY])) {
            $choices = [Rules::KIND_POLICY => [], Rules::KIND_PROCEDURE => []];
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'title', 'version', 'category'],
                    'FROM'   => Policy::getTable(),
                    'WHERE'  => ['NOT' => ['status' => 'archived']],
                    'ORDER'  => 'title ASC',
                ]) as $row
            ) {
                $kind = Rules::kindFor(Rules::ITEMTYPE_POLICY, (string) ($row['category'] ?? ''));
                $choices[$kind][(int) $row['id']] = (string) $row['title']
                    . ((string) $row['version'] !== '' ? ' (' . $row['version'] . ')' : '');
            }
            foreach ($choices as $kind => $list) {
                $dropdowns[$kind] = Dropdown::showFromArray('items_id_' . $kind, $list, [
                    'value'               => 0,
                    'display'             => false,
                    'display_emptychoice' => true,
                ]);
            }
        }

        return $dropdowns;
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    /**
     * Complète la saisie d'une nouvelle action : `link_kind` et `items_id_<sorte>` (formulaire), ou
     * `itemtype` et `items_id` directs. Vérifie que l'élément existe, est de la sorte annoncée et
     * visible de la session ; pose la description (nom de l'élément) et, pour un projet, l'échéance
     * (fin prévue) quand elles manquent, puis recopie l'état de l'élément.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public static function resolveInput(array $input)
    {
        $kind = (string) ($input['link_kind'] ?? '');
        unset($input['link_kind']);
        foreach (Rules::KINDS as $candidate) {
            if ($kind === $candidate) {
                $input['itemtype'] = Rules::itemtypeForKind($kind);
                $input['items_id'] = (int) ($input['items_id_' . $kind] ?? 0);
            }
            unset($input['items_id_' . $candidate]);
        }

        $itemtype = (string) ($input['itemtype'] ?? '');
        $itemsId  = (int) ($input['items_id'] ?? 0);
        if ($itemtype === '' && $itemsId === 0) {
            $input['itemtype'] = '';
            $input['items_id'] = 0;

            return $input;
        }
        if (!Rules::isItemtype($itemtype) || $itemsId <= 0) {
            Session::addMessageAfterRedirect(__('Choose the project or the text to link.', 'grcmanager'), false, ERROR);

            return false;
        }
        $item = self::loadItem($itemtype, $itemsId);
        if ($item === null || !self::sessionReaches($itemtype, $item)) {
            Session::addMessageAfterRedirect(__('Linked item not found.', 'grcmanager'), false, ERROR);

            return false;
        }
        if (
            $itemtype === Rules::ITEMTYPE_POLICY && $kind !== ''
            && !Rules::kindMatchesCategory($kind, (string) ($item['category'] ?? ''))
        ) {
            Session::addMessageAfterRedirect(__('Linked item not found.', 'grcmanager'), false, ERROR);

            return false;
        }

        $input['itemtype'] = $itemtype;
        $input['items_id'] = $itemsId;
        if (trim((string) ($input['description'] ?? '')) === '') {
            $input['description'] = self::itemName($itemtype, $item);
        }
        if (
            $itemtype === Rules::ITEMTYPE_PROJECT
            && (string) ($input['due_date'] ?? '') === ''
            && Rules::dateOrNull($item['plan_end_date'] ?? null) !== null
        ) {
            $input['due_date'] = Rules::dateOrNull($item['plan_end_date']);
        }

        // L'état de l'élément prime sur un statut saisi.
        return array_merge($input, self::mirror($input, $item, date('Y-m-d')));
    }

    /** L'élément est-il visible de la session (entités, pour un projet ; les textes sont globaux) ? */
    private static function sessionReaches(string $itemtype, array $item): bool
    {
        if ($itemtype !== Rules::ITEMTYPE_PROJECT || !EntityPerimeter::hasSession()) {
            return true;
        }

        return (bool) Session::haveAccessToEntity((int) $item['entities_id'], (bool) $item['is_recursive']);
    }

    // ------------------------------------------------------------------
    // Lecture de l'élément lié et recopie de son état
    // ------------------------------------------------------------------

    /**
     * Ligne de l'élément lié (projet avec l'état final de son état, ou texte), null s'il n'existe
     * plus (ou projet à la corbeille).
     *
     * @return array<string, mixed>|null
     */
    public static function loadItem(string $itemtype, int $itemsId): ?array
    {
        global $DB;

        $key = $itemtype . ':' . $itemsId;
        if (array_key_exists($key, self::$items)) {
            return self::$items[$key];
        }
        $item = null;
        if ($itemsId > 0 && $itemtype === Rules::ITEMTYPE_PROJECT) {
            $row = $DB->request([
                'SELECT'    => ['glpi_projects.*', 'glpi_projectstates.is_finished AS state_is_finished'],
                'FROM'      => 'glpi_projects',
                'LEFT JOIN' => [
                    'glpi_projectstates' => [
                        'ON' => ['glpi_projects' => 'projectstates_id', 'glpi_projectstates' => 'id'],
                    ],
                ],
                'WHERE'     => ['glpi_projects.id' => $itemsId, 'glpi_projects.is_deleted' => 0],
            ])->current();
            $item = $row ?: null;
        } elseif ($itemsId > 0 && $itemtype === Rules::ITEMTYPE_POLICY) {
            $row = $DB->request(['FROM' => Policy::getTable(), 'WHERE' => ['id' => $itemsId]])->current();
            $item = $row ?: null;
        }

        return self::$items[$key] = $item;
    }

    /** Oublie les éléments lus (après une modification, dans les tests). */
    public static function clearCache(): void
    {
        self::$items = [];
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function itemName(string $itemtype, array $item): string
    {
        return $itemtype === Rules::ITEMTYPE_PROJECT ? (string) ($item['name'] ?? '') : (string) ($item['title'] ?? '');
    }

    /**
     * Champs recopiés sur une action d'après son élément lié (voir TreatmentItemRules).
     *
     * @param array<string, mixed>      $row
     * @param array<string, mixed>|null $item
     * @return array{status: string, completion_date: ?string}
     */
    public static function mirror(array $row, ?array $item, string $today): array
    {
        if ($item === null) {
            return Rules::mirrorMissing($row);
        }
        if ((string) $row['itemtype'] === Rules::ITEMTYPE_PROJECT) {
            return Rules::mirrorProject(
                (int) ($item['percent_done'] ?? 0),
                (int) ($item['state_is_finished'] ?? 0) === 1,
                isset($item['real_end_date']) ? (string) $item['real_end_date'] : null,
                $today
            );
        }

        return Rules::mirrorPolicy(
            (string) ($item['status'] ?? ''),
            isset($item['approval_date']) ? (string) $item['approval_date'] : null,
            $today
        );
    }

    /**
     * Recopie l'état des éléments liés dans les actions données (lignes brutes de la table) et
     * renvoie les lignes à jour. Écriture directe, sans historique : c'est un reflet, pas une
     * modification faite par quelqu'un.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public static function refresh(array $rows): array
    {
        global $DB;

        $today = date('Y-m-d');
        foreach ($rows as $index => $row) {
            $itemtype = (string) ($row['itemtype'] ?? '');
            if ($itemtype === '' || (int) ($row['items_id'] ?? 0) <= 0) {
                continue;
            }
            $mirror = self::mirror($row, self::loadItem($itemtype, (int) $row['items_id']), $today);
            $changes = [];
            if ((string) ($row['status'] ?? '') !== $mirror['status']) {
                $changes['status'] = $mirror['status'];
            }
            $completion = Rules::dateOrNull(
                isset($row['completion_date']) ? (string) $row['completion_date'] : null
            );
            if ($completion !== $mirror['completion_date']) {
                $changes['completion_date'] = $mirror['completion_date'];
            }
            if ($changes !== []) {
                $DB->update(RiskTreatmentAction::getTable(), $changes, ['id' => (int) $row['id']]);
                $rows[$index] = $changes + $row;
            }
        }

        return $rows;
    }

    /** Toutes les actions reliées à un élément (tâche planifiée des échéances, avant les rappels). */
    public static function refreshAll(): void
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => RiskTreatmentAction::getTable(),
                'WHERE' => ['NOT' => ['itemtype' => '']],
            ]) as $row
        ) {
            $rows[] = $row;
        }
        self::refresh($rows);
    }

    // ------------------------------------------------------------------
    // Affichage
    // ------------------------------------------------------------------

    /**
     * Description de l'élément lié d'une action, pour la fiche du risque et l'export ; null pour une
     * action libre. Le lien n'est donné que si la session peut ouvrir l'élément.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    public static function describe(array $row): ?array
    {
        $itemtype = (string) ($row['itemtype'] ?? '');
        $itemsId  = (int) ($row['items_id'] ?? 0);
        if ($itemtype === '' || $itemsId <= 0) {
            return null;
        }
        $item = self::loadItem($itemtype, $itemsId);
        $kind = Rules::kindFor($itemtype, (string) ($item['category'] ?? ''));
        $out = [
            'kind'        => $kind,
            'kind_label'  => self::kindLabels()[$kind],
            'icon'        => self::kindIcons()[$kind],
            'name'        => $item === null ? '' : self::itemName($itemtype, $item),
            'url'         => '',
            'progress'    => null,
            'state'       => '',
            'state_badge_html' => '',
            'review_due'  => false,
            'next_review' => '',
            'missing'     => $item === null,
        ];
        if ($item === null) {
            $out['state_badge_html'] = Badge::html(
                'bg-red-lt',
                'ti-unlink',
                __('Linked item no longer exists', 'grcmanager')
            );

            return $out;
        }
        if ($itemtype === Rules::ITEMTYPE_PROJECT) {
            $out['progress'] = (int) ($item['percent_done'] ?? 0);
            $stateName = (int) ($item['projectstates_id'] ?? 0) > 0
                ? Dropdown::getDropdownName('glpi_projectstates', (int) $item['projectstates_id']) : '';
            $out['state'] = $stateName;
            $out['state_badge_html'] = Badge::html(
                (int) ($item['state_is_finished'] ?? 0) === 1 ? 'bg-green-lt' : 'bg-blue-lt',
                'ti-progress',
                sprintf('%d %%', $out['progress']) . ($stateName !== '' ? ' ' . $stateName : '')
            );
            if ((bool) Project::canView()) {
                $out['url'] = Project::getFormURLWithID($itemsId);
            }

            return $out;
        }
        $status = (string) ($item['status'] ?? '');
        $out['state'] = Policy::getStatuses()[$status] ?? $status;
        $styles = [
            'draft'    => ['bg-secondary-lt', 'ti-pencil'],
            'approved' => ['bg-green-lt', 'ti-circle-check'],
            'archived' => ['bg-yellow-lt', 'ti-archive'],
        ];
        [$class, $icon] = $styles[$status] ?? ['bg-secondary-lt', 'ti-help'];
        $out['state_badge_html'] = Badge::html($class, $icon, $out['state']);
        $out['next_review'] = Rules::dateOrNull(
            isset($item['next_review_date']) ? (string) $item['next_review_date'] : null
        ) ?? '';
        $out['review_due'] = Rules::isReviewDue($status, $out['next_review'], date('Y-m-d'));
        if ((bool) Policy::canView()) {
            $out['url'] = Policy::getFormURLWithID($itemsId);
        }

        return $out;
    }

    /**
     * Résumé du plan d'un risque pour l'export du registre : avancement, puis chaque élément lié
     * avec son état. Vide sans plan.
     *
     * @param list<array<string, mixed>>|null $actions actions du risque déjà lues, null pour les lire
     */
    public static function planSummary(int $riskId, ?array $actions = null): string
    {
        $actions ??= RiskTreatmentAction::getActionsForRisk($riskId);
        if ($actions === []) {
            return '';
        }
        $done = count(array_filter(
            $actions,
            static fn(array $action): bool => (string) $action['status'] === TreatmentPlanRules::STATUS_DONE
        ));
        $parts = [sprintf(__('%1$d of %2$d actions done', 'grcmanager'), $done, count($actions))];
        foreach ($actions as $action) {
            $item = self::describe($action);
            if ($item === null) {
                continue;
            }
            if ($item['missing']) {
                $state = __('Linked item no longer exists', 'grcmanager');
            } elseif ($item['progress'] !== null) {
                $state = sprintf('%d %%', $item['progress']);
            } else {
                $state = (string) $item['state'];
            }
            $parts[] = sprintf('%1$s: %2$s (%3$s)', $item['kind_label'], $item['name'], $state);
        }

        return implode('; ', $parts);
    }

    // ------------------------------------------------------------------
    // Onglet inverse : risques traités par un projet, une politique, une procédure
    // ------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || !self::concerns($item) || $item->isNewItem() || !self::canView()) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(1),
            $_SESSION['glpishow_count_on_tabs'] ? self::countFor($item::class, (int) $item->getID()) : 0,
            null,
            self::getIcon()
        );
    }

    /**
     * ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici.
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !$item instanceof CommonDBTM || !self::concerns($item) || $item->isNewItem() || !self::canView()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        $isProject = $item instanceof Project;
        TemplateRenderer::getInstance()->display('@grcmanager/risk_treatment_item_tab.html.twig', [
            'rows'         => self::risksFor($item::class, (int) $item->getID()),
            'is_project'   => $isProject,
            'register_url' => Risk::getSearchURL(),
        ]);

        return true;
    }

    private static function concerns(CommonGLPI $item): bool
    {
        return $item instanceof Project || $item instanceof Policy;
    }

    public static function countFor(string $itemtype, int $itemsId): int
    {
        return count(self::risksFor($itemtype, $itemsId));
    }

    /**
     * Risques traités par un élément, dans les entités de la session, avec l'action qui les relie
     * (état recopié à jour).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function risksFor(string $itemtype, int $itemsId): array
    {
        global $DB;

        if (!self::canView() || $itemsId <= 0) {
            return [];
        }
        $risks = Risk::getTable();
        $rows = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'a.*',
                    $risks . '.title AS risk_title',
                    $risks . '.risk_level AS risk_level',
                    $risks . '.treatment AS risk_treatment',
                ],
                'FROM'       => RiskTreatmentAction::getTable() . ' AS a',
                'INNER JOIN' => [
                    $risks => ['ON' => ['a' => 'plugin_grcmanager_risks_id', $risks => 'id']],
                ],
                'WHERE'      => array_merge(
                    ['a.itemtype' => $itemtype, 'a.items_id' => $itemsId],
                    EntityPerimeter::criteria($risks)
                ),
                'ORDER'      => $risks . '.title ASC, a.id ASC',
            ]) as $row
        ) {
            $rows[] = $row;
        }
        $rows = self::refresh($rows);
        $treatments = Risk::getTreatments();
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'risk_id'      => (int) $row['plugin_grcmanager_risks_id'],
                'risk_title'   => (string) $row['risk_title'],
                'risk_url'     => Risk::getFormURLWithID((int) $row['plugin_grcmanager_risks_id']),
                'level_badge_html'  => Risk::riskLevelBadge((string) ($row['risk_level'] ?? '')),
                'treatment'    => $treatments[$row['risk_treatment']] ?? (string) $row['risk_treatment'],
                'description'  => (string) ($row['description'] ?? ''),
                'owner'        => (int) $row['users_id'] > 0 ? getUserName((int) $row['users_id']) : '',
                'due_date'     => (string) ($row['due_date'] ?? ''),
                'status_badge_html' => RiskTreatmentAction::statusBadge((string) $row['status']),
                'overdue'      => TreatmentPlanRules::isOverdue($row['due_date'] ?? null, (string) $row['status']),
            ];
        }

        return $out;
    }

    /**
     * Un projet ou un texte supprimé définitivement : ses actions redeviennent des actions libres
     * (description, responsable, échéance et dernier statut conservés).
     */
    public static function forgetItem(CommonDBTM $item): void
    {
        global $DB;

        if (!self::concerns($item) || !$DB->fieldExists(RiskTreatmentAction::getTable(), 'itemtype')) {
            return;
        }
        $DB->update(RiskTreatmentAction::getTable(), ['itemtype' => '', 'items_id' => 0], [
            'itemtype' => $item::class,
            'items_id' => (int) $item->getID(),
        ]);
        self::clearCache();
    }
}
