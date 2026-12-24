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
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\Compat\Base\QrqcBoardBase;
use GlpiPlugin\Grcmanager\Install\QrqcBoardTables;
use GlpiPlugin\Grcmanager\Services\Hse\QrqcRules;
use GlpiPlugin\Grcmanager\Traits\Iso45001ScopedTrait;
use Group;
use Html;
use Location;
use Log;
use Session;
use Toolbox;

/**
 * Issue #1832 : tableau QRQC d'équipe, page de la rubrique « Santé et sécurité au travail ».
 *
 * Un tableau par équipe (groupe GLPI ou lieu), affiché semaine par semaine. Il ne recopie rien : il
 * montre et alimente les fiches existantes.
 * - Sécurité : croix du mois et jours sans accident tirés du registre des accidents du travail,
 *   incidents et presque-accidents (WorkIncident) ; les boutons créent une fiche dans ce registre,
 *   sous ses droits. Seule la validation « jour sûr » est propre au tableau (QrqcSafety).
 * - Actions : non-conformités suivies par l'équipe, en quatre états jusqu'à « efficacité vérifiée »
 *   (QrqcActions).
 *
 * Droits : celui de la rubrique (SectionRights::HSE), l'accès à ISO 45001 et la norme active
 * (Iso45001ScopedTrait), l'entité du tableau (can). Chaque envoi du tableau revérifie le droit sur le
 * tableau et sur la fiche visée, et que la fiche est bien liée à ce tableau.
 */
class QrqcBoard extends QrqcBoardBase
{
    use Iso45001ScopedTrait;

    public const RIGHTNAME = SectionRights::HSE;

    public static function getTable($classname = null)
    {
        return QrqcBoardTables::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('QRQC board', 'QRQC boards', $nb, 'grcmanager');
    }

    public static function getMenuName()
    {
        return __('Team QRQC boards', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-layout-board';
    }

    /** Adresse du tableau, à la semaine du lundi $monday (semaine en cours si vide). */
    public static function boardURL(int $id, string $monday = ''): string
    {
        $query = ['id' => $id];
        if ($monday !== '') {
            $query['week'] = $monday;
        }

        return self::assetURL('front/qrqcboard.board.php?' . http_build_query($query));
    }

    /** Adresse d'un fichier du plugin (page, feuille de style, script), servi par GLPI. */
    public static function assetURL(string $path): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/' . $path;
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    public function prepareInputForAdd($input)
    {
        $input = $this->checkInput(is_array($input) ? $input : [], true);
        if ($input === false) {
            return false;
        }
        $input['users_id'] = (int) Session::getLoginUserID();

        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        $input = is_array($input) ? $input : [];
        unset($input['users_id']);

        return $this->checkInput($input, false);
    }

    /**
     * Nom obligatoire, groupe et lieu visibles des entités de la session, date de départ valide.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        if ($isAdd || array_key_exists('name', $input)) {
            $input['name'] = QrqcRules::text($input['name'] ?? '');
            if ($input['name'] === '') {
                return self::refuse(__('Give the name of the team.', 'grcmanager'));
            }
        }
        $links = [
            'groups_id'    => [Group::class, __('Choose a group of your entities.', 'grcmanager')],
            'locations_id' => [Location::class, __('Choose a location of your entities.', 'grcmanager')],
        ];
        foreach ($links as $field => [$itemtype, $message]) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $input[$field] = max(0, (int) $input[$field]);
            $unchanged = $input[$field] === (int) ($this->fields[$field] ?? 0);
            if ($input[$field] > 0 && !$unchanged && !self::inSessionEntities($itemtype, $input[$field])) {
                return self::refuse($message);
            }
        }
        if (array_key_exists('start_date', $input)) {
            $input['start_date'] = QrqcRules::date($input['start_date']);
        }

        return $input;
    }

    /**
     * Groupe ou lieu existant, rattaché à une entité de la session (ou visible depuis elle).
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    public static function inSessionEntities(string $itemtype, int $id): bool
    {
        $item = new $itemtype();
        if ($id <= 0 || !$item->getFromDB($id)) {
            return false;
        }

        return Session::haveAccessToEntity(
            (int) ($item->fields['entities_id'] ?? 0),
            (bool) ($item->fields['is_recursive'] ?? false)
        );
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    // ------------------------------------------------------------------
    // Liens vers les fiches existantes
    // ------------------------------------------------------------------

    /** Lie la fiche $itemtype n° $id au tableau (une seule fois). */
    public static function link(int $boardId, string $itemtype, int $id): void
    {
        global $DB;

        if ($boardId <= 0 || $id <= 0 || self::isLinked($boardId, $itemtype, $id)) {
            return;
        }
        $DB->insert(QrqcBoardTables::ITEMS, [
            QrqcBoardTables::FK => $boardId,
            'itemtype'          => $itemtype,
            'items_id'          => $id,
            'date_creation'     => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ]);
    }

    public static function unlink(int $boardId, string $itemtype, int $id): void
    {
        global $DB;

        $DB->delete(
            QrqcBoardTables::ITEMS,
            [QrqcBoardTables::FK => $boardId, 'itemtype' => $itemtype, 'items_id' => $id]
        );
    }

    public static function isLinked(int $boardId, string $itemtype, int $id): bool
    {
        return in_array($id, self::linkedIds($boardId, $itemtype), true);
    }

    /** @return list<int> */
    public static function linkedIds(int $boardId, string $itemtype): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['items_id'],
                'FROM'   => QrqcBoardTables::ITEMS,
                'WHERE'  => [QrqcBoardTables::FK => $boardId, 'itemtype' => $itemtype],
            ]) as $row
        ) {
            $ids[] = (int) $row['items_id'];
        }

        return $ids;
    }

    /** Hooks::ITEM_PURGE d'une fiche liée (accident, non-conformité) : le lien disparaît. */
    public static function forgetItem(CommonDBTM $item): void
    {
        global $DB;

        $DB->delete(QrqcBoardTables::ITEMS, ['itemtype' => $item::class, 'items_id' => (int) $item->getID()]);
    }

    public function cleanDBonPurge()
    {
        global $DB;

        foreach ([QrqcBoardTables::ITEMS, QrqcBoardTables::SAFE_DAYS] as $table) {
            $DB->delete($table, [QrqcBoardTables::FK => (int) $this->getID()]);
        }
    }

    // ------------------------------------------------------------------
    // Fiche et liste
    // ------------------------------------------------------------------

    /** Équipe : groupe puis lieu, ou chaîne vide. */
    public function teamLabel(): string
    {
        $parts = [];
        foreach (['groups_id' => Group::getTable(), 'locations_id' => Location::getTable()] as $field => $table) {
            $id = (int) ($this->fields[$field] ?? 0);
            if ($id > 0) {
                $parts[] = (string) Dropdown::getDropdownName($table, $id);
            }
        }

        return implode(' · ', $parts);
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);

        TemplateRenderer::getInstance()->display('@grcmanager/qrqc_board_form.html.twig', [
            'item'      => $this,
            'params'    => $options,
            'board_url' => $this->isNewItem() ? '' : self::boardURL((int) $this->getID()),
        ]);

        return true;
    }

    public function rawSearchOptions()
    {
        $table = self::getTable();

        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            ['id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Team', 'grcmanager'),
                'datatype' => 'itemlink', 'massiveaction' => false],
            ['id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number',
                'massiveaction' => false],
            ['id' => 3, 'table' => Group::getTable(), 'field' => 'completename', 'linkfield' => 'groups_id',
                'name' => Group::getTypeName(1), 'datatype' => 'dropdown'],
            ['id' => 4, 'table' => Location::getTable(), 'field' => 'completename', 'linkfield' => 'locations_id',
                'name' => Location::getTypeName(1), 'datatype' => 'dropdown'],
            ['id' => 5, 'table' => $table, 'field' => 'start_date',
                'name' => __('Start of the days without accident', 'grcmanager'), 'datatype' => 'date'],
            ['id' => 6, 'table' => $table, 'field' => 'comment', 'name' => __('Comments'), 'datatype' => 'text',
                'massiveaction' => false],
            ...EntityPerimeter::searchOptions($table),
        ];
    }

    /**
     * Tableaux lisibles par la session (50 au plus), pour les liens d'ouverture de la liste.
     *
     * @return list<array{name: string, team: string, url: string}>
     */
    public static function readableBoards(): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $boards = [];
        $table = self::getTable();
        foreach (
            $DB->request([
                'FROM'  => $table,
                'WHERE' => EntityPerimeter::criteria($table),
                'ORDER' => ['name ASC'],
                'LIMIT' => 50,
            ]) as $row
        ) {
            $board = new self();
            $board->fields = $row;
            $boards[] = [
                'name' => (string) $row['name'],
                'team' => $board->teamLabel(),
                'url'  => self::boardURL((int) $row['id']),
            ];
        }

        return $boards;
    }

    /** Encadré de la liste : ouvrir un tableau, ou en créer un. */
    public static function showBoardLinks(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/qrqc_board_links.html.twig', [
            'boards'  => self::readableBoards(),
            'add_url' => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    // ------------------------------------------------------------------
    // Tableau
    // ------------------------------------------------------------------

    /**
     * Semaine affichée : lundi, numéro, libellé des dates, semaines voisines.
     *
     * @return array{monday: string, sunday: string, number: int, from: string, to: string, previous: string,
     *     next: string, current: string, is_current: bool}
     */
    public static function week(mixed $value, string $today): array
    {
        $monday = QrqcRules::monday($value, $today);
        $sunday = QrqcRules::shiftDay($monday, 6);
        $current = QrqcRules::monday(null, $today);

        return [
            'monday'     => $monday,
            'sunday'     => $sunday,
            'number'     => QrqcRules::weekNumber($monday),
            'from'       => self::dayLabel($monday),
            'to'         => self::dayLabel($sunday),
            'previous'   => QrqcRules::shiftWeek($monday, -1),
            'next'       => QrqcRules::shiftWeek($monday, 1),
            'current'    => $current,
            'is_current' => $monday === $current,
        ];
    }

    /** « 21 décembre » : jour et mois traduits par GLPI. */
    public static function dayLabel(string $date): string
    {
        [, $month, $day] = array_map('intval', explode('-', $date));

        return sprintf('%d %s', $day, mb_strtolower((string) Toolbox::getMonthsOfYearArray()[$month]));
    }

    /** Mois et année traduits (« décembre 2026 »). */
    public static function monthLabel(int $year, int $month): string
    {
        return sprintf('%s %d', (string) Toolbox::getMonthsOfYearArray()[$month], $year);
    }

    /**
     * Envoi d'un formulaire du tableau (front/qrqcboard.board.php). Le tableau est déjà vérifié en
     * lecture ; chaque action revérifie ce qu'elle exige. Refus : AccessDeniedHttpException (403).
     *
     * @param array<string, mixed> $post
     */
    public function handleBoardPost(array $post): void
    {
        $today = CalibrationPlan::today();
        match (true) {
            isset($post['safe_day'])      => QrqcSafety::toggleSafeDay($this, $post['safe_day'], $today),
            isset($post['event'])         => QrqcSafety::report($this, $post, $today),
            isset($post['add_action'])    => QrqcActions::create($this, $post),
            isset($post['action_status']) => QrqcActions::changeStatus($this, $post),
            isset($post['link_action'])   => QrqcActions::linkExisting($this, $post),
            isset($post['unlink_action']) => QrqcActions::unlinkAction($this, $post),
            default                       => throw new AccessDeniedHttpException(),
        };
    }

    /** Affiche le tableau de la semaine $week (AAAA-MM-JJ, semaine en cours si vide ou illisible). */
    public function showBoard(mixed $week): void
    {
        $today = CalibrationPlan::today();
        $week = self::week($week, $today);
        $id = (int) $this->getID();

        TemplateRenderer::getInstance()->display('@grcmanager/qrqc_board.html.twig', [
            'board'     => [
                'id'        => $id,
                'name'      => (string) $this->fields['name'],
                'team'      => $this->teamLabel(),
                'form_url'  => self::getFormURLWithID($id),
                'can_edit'  => (bool) $this->can($id, UPDATE),
                'entity'    => (int) $this->fields['entities_id'],
            ],
            'week'      => $week,
            'today'     => $today,
            'action'    => self::boardURL($id, $week['monday']),
            'url'       => [
                'previous' => self::boardURL($id, $week['previous']),
                'next'     => self::boardURL($id, $week['next']),
                'current'  => self::boardURL($id),
            ],
            'css'       => self::assetURL('css/grcmanager-qrqc.css'),
            'safety'    => QrqcSafety::data($this, $week['monday'], $today),
            'actions'   => QrqcActions::data($this, $week['monday'], $today),
        ]);
    }

    /** Retour au tableau après un envoi, à la semaine affichée. */
    public function redirectToBoard(mixed $week): void
    {
        Html::redirect(self::boardURL((int) $this->getID(), QrqcRules::monday($week, CalibrationPlan::today())));
    }
}
