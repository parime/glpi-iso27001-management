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

use Change;
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\IsmsChangeBase;
use GlpiPlugin\Grcmanager\Install\IsmsChangeTables;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsChangeConfig;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsChangeRules as Rules;
use GlpiPlugin\Grcmanager\Services\Ui\Badge;
use Html;
use Log;
use NotificationEvent;
use Project;
use Session;

/**
 * Issue #1864 : planification des modifications du SMSI (exigence 6.3).
 *
 * Registre des modifications du système de management lui-même (nouveau site, rachat, changement
 * d'hébergeur, réorganisation, nouveau référentiel, départ du RSSI...) : objet et motif, conséquences
 * possibles, maintien de l'intégrité du SMSI pendant la modification, ressources, demandeur,
 * responsable, date prévue, approbation, revue après la mise en œuvre. L'analyse d'impact crée une
 * tâche de mise à jour par domaine touché (IsmsChangeTask) ; la modification ne passe à « réalisée »
 * que lorsque ses tâches sont faites ou écartées avec une justification.
 *
 * Les changements techniques restent ceux de GLPI (contrôlés pour A.8.32) : une modification peut
 * seulement pointer vers le changement ou le projet de GLPI qui porte sa mise en œuvre, sans rien
 * dupliquer. Page de la rubrique « Non-conformités et amélioration », droit de la rubrique
 * (SectionRights::IMPROVEMENT), entités de la session. Aucun point d'entrée hors session.
 */
class IsmsChange extends IsmsChangeBase
{
    public const RIGHTNAME = SectionRights::IMPROVEMENT;

    public const EVENT_APPROVAL = 'ismschange_approval';

    /** Exigence couverte (catalogue des clauses, preuve sur la fiche de l'exigence). */
    public const CLAUSE = '6.3';

    /** Objets de GLPI qui peuvent porter la mise en œuvre technique. */
    public const LINK_ITEMTYPES = [Change::class, Project::class];

    /** Écran du périmètre du SMSI (#1863), relié dès qu'il existe. */
    public const SCOPE_CLASS = 'GlpiPlugin\\Grcmanager\\IsmsScope';

    public const SEARCH_STATUS = 3;
    public const SEARCH_REASON = 4;
    public const SEARCH_PLANNED = 5;

    /** Champs posés seulement par l'approbation (jamais par la fiche). */
    private const APPROVAL_FIELDS = ['users_id_approval', 'date_approval', 'approval_comment'];

    /**
     * Vrai seulement pendant approve() : un drapeau de l'objet, jamais une valeur reçue du formulaire
     * (un envoi forgé ne peut pas se faire passer pour une approbation).
     */
    private bool $approving = false;

    public static function getTable($classname = null)
    {
        return IsmsChangeTables::CHANGES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('ISMS change', 'ISMS changes', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-arrows-exchange';
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_PROPOSED    => __('Proposed, approval expected', 'grcmanager'),
            Rules::STATUS_APPROVED    => _x('isms change', 'Approved', 'grcmanager'),
            Rules::STATUS_IN_PROGRESS => _x('isms change', 'In progress', 'grcmanager'),
            Rules::STATUS_DONE        => _x('isms change', 'Done', 'grcmanager'),
            Rules::STATUS_ABANDONED   => __('Abandoned or rejected', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [
            Rules::REASON_ORGANISATION => __('Reorganisation or change of management', 'grcmanager'),
            Rules::REASON_SITE         => __('New site, move or site closure', 'grcmanager'),
            Rules::REASON_ACQUISITION  => __('Acquisition, merger or sale of an activity', 'grcmanager'),
            Rules::REASON_SUPPLIER     => __('Change of hosting provider or key supplier', 'grcmanager'),
            Rules::REASON_TECHNOLOGY   => __('Major change of the information system', 'grcmanager'),
            Rules::REASON_PEOPLE       => __('Departure or arrival of a key role (CISO...)', 'grcmanager'),
            Rules::REASON_FRAMEWORK    => __('New standard or framework adopted', 'grcmanager'),
            Rules::REASON_REGULATION   => __('New legal or contractual requirement', 'grcmanager'),
            Rules::REASON_IMPROVEMENT  => __('Improvement decided (review, audit, incident)', 'grcmanager'),
            Rules::REASON_OTHER        => __('Other reason', 'grcmanager'),
        ];
    }

    /**
     * Domaines de l'analyse d'impact : libellé, icône, écran du plugin à mettre à jour (null : aucun).
     *
     * @return array<string, array{label: string, icon: string, module: string|null}>
     */
    public static function areas(): array
    {
        return [
            Rules::AREA_SCOPE            => [
                'label'  => __('ISMS scope', 'grcmanager'),
                'icon'   => 'ti-border-outer',
                'module' => class_exists(self::SCOPE_CLASS) ? self::SCOPE_CLASS : null,
            ],
            Rules::AREA_CONTEXT          => [
                'label'  => __('Context and interested parties', 'grcmanager'),
                'icon'   => 'ti-world',
                'module' => ContextItem::class,
            ],
            Rules::AREA_RISKS            => [
                'label'  => __('Risk reassessment', 'grcmanager'),
                'icon'   => 'ti-shield-exclamation',
                'module' => Risk::class,
            ],
            Rules::AREA_SOA              => [
                'label'  => __('Statement of Applicability (new version to approve)', 'grcmanager'),
                'icon'   => 'ti-file-certificate',
                'module' => Control::class,
            ],
            Rules::AREA_POLICIES         => [
                'label'  => __('Policies and procedures', 'grcmanager'),
                'icon'   => 'ti-file-text',
                'module' => Policy::class,
            ],
            Rules::AREA_RESPONSIBILITIES => [
                'label'  => __('Responsibility matrix', 'grcmanager'),
                'icon'   => 'ti-users-group',
                'module' => ResponsibilityActivity::class,
            ],
            Rules::AREA_TRAINING         => [
                'label'  => __('Training and awareness', 'grcmanager'),
                'icon'   => 'ti-school',
                'module' => Training::class,
            ],
            Rules::AREA_COMMUNICATION    => [
                'label'  => __('Communication to the people concerned', 'grcmanager'),
                'icon'   => 'ti-speakerphone',
                'module' => null,
            ],
            Rules::AREA_OTHER            => [
                'label'  => __('Other update', 'grcmanager'),
                'icon'   => 'ti-dots',
                'module' => null,
            ],
        ];
    }

    /**
     * Écran à mettre à jour pour un domaine, si la session peut le lire.
     *
     * @return array{label: string, url: string}|null
     */
    public static function areaScreen(string $area): ?array
    {
        $module = self::areas()[Rules::area($area)]['module'];
        if ($module === null || !class_exists($module) || !$module::canView()) {
            return null;
        }

        return ['label' => (string) $module::getTypeName(2), 'url' => (string) $module::getSearchURL()];
    }

    public static function statusBadge(mixed $value): string
    {
        $status = Rules::status($value);
        $style = Rules::statusStyle($status);

        return Badge::html(
            sprintf('bg-%1$s-subtle text-%1$s-emphasis', $style['color']),
            $style['icon'],
            self::statusLabels()[$status]
        );
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }
        foreach (array_merge(self::APPROVAL_FIELDS, ['date_done', 'date_review', 'review_comment']) as $field) {
            unset($input[$field]);
        }
        // Une modification commence toujours proposée, au nom de la personne qui la saisit par défaut.
        $input['status'] = Rules::STATUS_PROPOSED;
        if ((int) ($input['users_id_requester'] ?? 0) <= 0) {
            $input['users_id_requester'] = (int) Session::getLoginUserID();
        }

        return $this->checkInput($input, true);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        $input = EntityPerimeter::guardUpdate($input);
        // L'approbation passe par approve() : la fiche ne pose ni l'approbateur ni sa date.
        if (!$this->approving) {
            foreach (self::APPROVAL_FIELDS as $field) {
                unset($input[$field]);
            }
        }
        unset($input['users_id_requester']);

        return $this->checkInput($input, false);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = self::normalize($input);
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Say what changes in the management system.', 'grcmanager'));
        }
        $input = $this->checkLinkedItem($input);
        $reviewId = (int) ($input['plugin_grcmanager_managementreviews_id'] ?? 0);
        if (
            $reviewId > 0
            && $reviewId !== (int) ($this->fields['plugin_grcmanager_managementreviews_id'] ?? 0)
            && FormPreset::readableId(ManagementReview::class, $reviewId) === 0
        ) {
            return self::refuse(__('Choose a management review you can view.', 'grcmanager'));
        }
        if ($isAdd) {
            return $input;
        }

        $old = Rules::status($this->fields['status'] ?? '');
        $new = Rules::status($input['status'] ?? $old);
        if (!$this->approving) {
            $error = Rules::transitionError($old, $new, IsmsChangeTask::forChange((int) $this->getID()));
            if ($error !== '') {
                return self::refuse(self::errorMessage($error));
            }
        }
        if ($new === Rules::STATUS_DONE && $old !== Rules::STATUS_DONE && empty($input['date_done'])) {
            $input['date_done'] = date('Y-m-d');
        }
        $merged = $input + $this->fields;
        // Une modification réalisée puis rouverte garde sa revue.
        $error = $old === Rules::STATUS_DONE ? '' : Rules::reviewError(
            $new,
            Rules::date($merged['date_review'] ?? null),
            (string) ($merged['review_comment'] ?? '')
        );
        if ($error !== '') {
            return self::refuse(self::errorMessage($error));
        }

        return $input;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function normalize(array $input): array
    {
        if (array_key_exists('name', $input)) {
            $input['name'] = mb_substr(trim((string) $input['name']), 0, 255);
        }
        if (array_key_exists('status', $input)) {
            $input['status'] = Rules::status($input['status']);
        }
        if (array_key_exists('reason', $input)) {
            $input['reason'] = Rules::reason($input['reason']);
        }
        foreach (['date_planned', 'date_done', 'date_review'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::date($input[$field]);
            }
        }
        foreach (['users_id', 'users_id_requester', 'groups_id', 'plugin_grcmanager_managementreviews_id'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = max(0, (int) $input[$field]);
            }
        }

        return $input;
    }

    /**
     * Changement ou projet de GLPI : type permis et objet lisible, sinon aucun lien. Un lien déjà
     * enregistré et inchangé est gardé.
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
        $unchanged = $itemtype === (string) ($this->fields['itemtype'] ?? '')
            && $itemsId === (int) ($this->fields['items_id'] ?? 0);
        if (
            !$unchanged
            && (!in_array($itemtype, self::LINK_ITEMTYPES, true) || FormPreset::readableId($itemtype, $itemsId) === 0)
        ) {
            $itemsId = 0;
        }
        $input['itemtype'] = $itemsId > 0 ? $itemtype : '';
        $input['items_id'] = $itemsId;

        return $input;
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    public static function errorMessage(string $error): string
    {
        return match ($error) {
            Rules::ERROR_APPROVE_BY_LIST  => __(
                'Use the "Approve" button: the status list cannot approve a change.',
                'grcmanager'
            ),
            Rules::ERROR_TASKS_OPEN       => __(
                'Close every update task, or set aside with a justification those that are not needed, before '
                    . 'marking the change done.',
                'grcmanager'
            ),
            Rules::ERROR_NOT_PROPOSED     => __('Only a proposed change can be approved or rejected.', 'grcmanager'),
            Rules::ERROR_SELF_APPROVAL    => __('The person who requested the change cannot approve it.', 'grcmanager'),
            Rules::ERROR_NOT_APPROVER     => __(
                'Only the approvers set in the configuration of GRC Manager can approve a change.',
                'grcmanager'
            ),
            Rules::ERROR_REJECTION_REASON => __('Give the reason for the rejection.', 'grcmanager'),
            Rules::ERROR_REVIEW_TOO_EARLY => __(
                'The review after implementation is recorded once the change is done.',
                'grcmanager'
            ),
            Rules::ERROR_JUSTIFICATION    => __('Say why this update is not needed.', 'grcmanager'),
            default                       => __('This status change is not possible.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------
    // Approbation et notification
    // ------------------------------------------------------------------

    /** Code d'erreur de l'approbation par la session, '' si elle peut approuver ou refuser. */
    public function approvalErrorForSession(): string
    {
        if ($this->isNewItem() || !$this->can($this->getID(), UPDATE)) {
            return Rules::ERROR_NOT_APPROVER;
        }

        return Rules::approvalError(
            Rules::status($this->fields['status'] ?? ''),
            (int) Session::getLoginUserID(),
            (int) ($this->fields['users_id_requester'] ?? 0),
            IsmsChangeConfig::approvers()
        );
    }

    /**
     * Approuve ($approve vrai) ou refuse la modification, avec le commentaire de l'approbateur ; un
     * refus la passe à « abandonnée ». Renvoie vrai si c'est enregistré.
     */
    public function approve(bool $approve, string $comment): bool
    {
        $comment = trim($comment);
        $error = $this->approvalErrorForSession();
        if ($error === '' && !$approve) {
            $error = Rules::rejectionError($comment);
        }
        if ($error !== '') {
            self::refuse(self::errorMessage($error));

            return false;
        }

        $this->approving = true;
        try {
            return (bool) $this->update([
                'id'                => (int) $this->getID(),
                'status'            => $approve ? Rules::STATUS_APPROVED : Rules::STATUS_ABANDONED,
                'users_id_approval' => (int) Session::getLoginUserID(),
                'date_approval'     => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
                'approval_comment'  => $comment,
            ]);
        } finally {
            $this->approving = false;
        }
    }

    /**
     * Les approbateurs sont-ils prévenus ? Le compte doit pouvoir modifier le registre dans l'entité.
     *
     * @param array<string, mixed> $fields
     */
    public static function canApproveIn(int $usersId, array $fields): bool
    {
        return NotificationSupport::canReceive(
            $usersId,
            (int) ($fields['entities_id'] ?? 0),
            (bool) ($fields['is_recursive'] ?? false),
            [self::RIGHTNAME => UPDATE]
        );
    }

    public function post_addItem()
    {
        NotificationEvent::raiseEvent(self::EVENT_APPROVAL, $this);
    }

    public function post_updateItem($history = true)
    {
        // Une modification abandonnée puis proposée de nouveau attend une nouvelle approbation.
        $old = (string) ($this->oldvalues['status'] ?? '');
        if ($old !== '' && $old !== Rules::STATUS_PROPOSED && $this->fields['status'] === Rules::STATUS_PROPOSED) {
            NotificationEvent::raiseEvent(self::EVENT_APPROVAL, $this);
        }
    }

    public function cleanDBonPurge()
    {
        IsmsChangeTask::purgeForChange((int) $this->getID());
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(IsmsChangeTask::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $isNew = $this->isNewItem();
        if ($isNew) {
            FormPreset::forget($this, ['itemtype', 'items_id', 'plugin_grcmanager_managementreviews_id']);
            $this->fields['status'] = Rules::STATUS_PROPOSED;
            $this->fields['users_id_requester'] = (int) Session::getLoginUserID();
        }
        $status = Rules::status($this->fields['status'] ?? '');
        $reviewId = (int) ($this->fields['plugin_grcmanager_managementreviews_id'] ?? 0);
        $tasks = $isNew ? [] : IsmsChangeTask::forChange((int) $this->getID());
        $approvalError = $isNew ? Rules::ERROR_NOT_PROPOSED : $this->approvalErrorForSession();

        TemplateRenderer::getInstance()->display('@grcmanager/isms_change_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'is_new'          => $isNew,
            'status'          => $status,
            'status_badge_html' => self::statusBadge($status),
            'statuses'        => self::statusChoices($status),
            'reasons'         => self::reasonLabels(),
            'link_itemtypes'  => self::readableLinkItemtypes(),
            'linked'          => self::linkedItem(
                (string) ($this->fields['itemtype'] ?? ''),
                (int) ($this->fields['items_id'] ?? 0)
            ),
            'reviews'         => self::reviewChoices($reviewId),
            'review'          => self::readableReview($reviewId),
            'approval'        => self::approvalInfo($this->fields),
            'can_approve'     => $approvalError === '',
            'approval_hint'   => $status === Rules::STATUS_PROPOSED && $approvalError !== ''
                ? self::errorMessage($approvalError) : '',
            'approvers'       => array_map('getUserName', IsmsChangeConfig::approvers()),
            'requester'       => (int) ($this->fields['users_id_requester'] ?? 0) > 0
                ? getUserName((int) $this->fields['users_id_requester']) : '',
            'tasks_total'     => count($tasks),
            'tasks_open'      => count(array_filter($tasks, static fn (array $t): bool => !Rules::taskClosed($t))),
            'tasks_url'       => $isNew
                ? '' : TabLink::forItem(self::class, (int) $this->getID(), IsmsChangeTask::class),
            'overdue'         => Rules::isOverdue($this->fields['date_planned'] ?? null, $status, date('Y-m-d')),
        ]);

        return true;
    }

    /**
     * Statuts proposés par la liste : le statut actuel et ceux qu'on peut atteindre (jamais
     * « approuvée », réservé au bouton).
     *
     * @return array<string, string>
     */
    public static function statusChoices(string $current): array
    {
        $choices = [];
        foreach (self::statusLabels() as $status => $label) {
            if ($status === $current || Rules::transitionError($current, $status, []) === '') {
                $choices[$status] = $label;
            }
        }

        return $choices;
    }

    /**
     * Approbation enregistrée (qui, quand, commentaire), null sinon.
     *
     * @param array<string, mixed> $fields
     * @return array{user: string, date: string, comment: string, approved: bool}|null
     */
    public static function approvalInfo(array $fields): ?array
    {
        $usersId = (int) ($fields['users_id_approval'] ?? 0);
        if ($usersId <= 0) {
            return null;
        }

        return [
            'user'     => getUserName($usersId),
            'date'     => Html::convDateTime((string) ($fields['date_approval'] ?? '')),
            'comment'  => (string) ($fields['approval_comment'] ?? ''),
            'approved' => Rules::status($fields['status'] ?? '') !== Rules::STATUS_ABANDONED,
        ];
    }

    /** @return list<string> */
    public static function readableLinkItemtypes(): array
    {
        return array_values(array_filter(
            self::LINK_ITEMTYPES,
            static fn (string $itemtype): bool => (bool) $itemtype::canView()
        ));
    }

    /** @return array{name: string, url: string, type: string}|null */
    public static function linkedItem(string $itemtype, int $itemsId): ?array
    {
        if (!in_array($itemtype, self::LINK_ITEMTYPES, true) || FormPreset::readableId($itemtype, $itemsId) === 0) {
            return null;
        }
        $item = new $itemtype();
        $item->getFromDB($itemsId);

        return [
            'name' => (string) $item->getName(),
            'url'  => $itemtype::getFormURLWithID($itemsId),
            'type' => (string) $itemtype::getTypeName(1),
        ];
    }

    /**
     * Revues de direction lisibles (entités et normes de la session), les plus récentes d'abord ; la
     * revue déjà liée reste proposée si elle est lisible.
     *
     * @return array<int, string>
     */
    public static function reviewChoices(int $current = 0): array
    {
        global $DB;

        $choices = [0 => Dropdown::EMPTY_VALUE];
        if (!ManagementReview::canView()) {
            return $choices;
        }
        $table = ManagementReview::getTable();
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title', 'review_date'],
                'FROM'   => $table,
                'WHERE'  => ItemStandard::perimeter(ManagementReview::class, $table),
                'ORDER'  => ['review_date DESC', 'id DESC'],
                'LIMIT'  => 200,
            ]) as $row
        ) {
            $date = (string) ($row['review_date'] ?? '');
            $choices[(int) $row['id']] = $date === ''
                ? (string) $row['title']
                : sprintf('%s (%s)', (string) $row['title'], Html::convDate($date));
        }
        $readable = $current > 0 && !isset($choices[$current]) ? self::readableReview($current) : null;
        if ($readable !== null) {
            $choices[$current] = $readable['name'];
        }

        return $choices;
    }

    /** @return array{name: string, url: string}|null */
    public static function readableReview(int $id): ?array
    {
        if (FormPreset::readableId(ManagementReview::class, $id) === 0) {
            return null;
        }
        $review = new ManagementReview();
        $review->getFromDB($id);

        return ['name' => (string) $review->fields['title'], 'url' => ManagementReview::getFormURLWithID($id)];
    }

    // ------------------------------------------------------------------
    // Recherche et liste
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            [
                'id' => 1, 'table' => $table, 'field' => 'name',
                'name' => __('Change to the management system', 'grcmanager'),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            [
                'id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number',
                'massiveaction' => false,
            ],
            [
                'id' => self::SEARCH_STATUS, 'table' => $table, 'field' => 'status', 'name' => __('Status'),
                'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
            ],
            [
                'id' => self::SEARCH_REASON, 'table' => $table, 'field' => 'reason',
                'name' => __('Reason for the change', 'grcmanager'), 'datatype' => 'specific',
                'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
            ],
            [
                'id' => self::SEARCH_PLANNED, 'table' => $table, 'field' => 'date_planned',
                'name' => __('Planned date', 'grcmanager'), 'datatype' => 'date',
            ],
            [
                'id' => 6, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
                'name' => _x('owner', 'Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            ],
            [
                'id' => 7, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_requester',
                'name' => __('Requested by', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
                'massiveaction' => false,
            ],
            [
                'id' => 8, 'table' => 'glpi_groups', 'field' => 'completename', 'linkfield' => 'groups_id',
                'name' => __('Responsible group', 'grcmanager'), 'datatype' => 'dropdown',
            ],
            [
                'id' => 9, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_approval',
                'name' => __('Approved or rejected by', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
                'massiveaction' => false,
            ],
            [
                'id' => 10, 'table' => $table, 'field' => 'date_approval', 'name' => __('Approval date', 'grcmanager'),
                'datatype' => 'datetime', 'massiveaction' => false,
            ],
            [
                'id' => 11, 'table' => $table, 'field' => 'date_done', 'name' => __('Date done', 'grcmanager'),
                'datatype' => 'date', 'massiveaction' => false,
            ],
            [
                'id' => 12, 'table' => $table, 'field' => 'date_review',
                'name' => __('Review after implementation', 'grcmanager'), 'datatype' => 'date',
                'massiveaction' => false,
            ],
            [
                'id' => 13, 'table' => $table, 'field' => 'description', 'name' => __('Description'),
                'datatype' => 'text', 'massiveaction' => false,
            ],
            [
                'id' => 14, 'table' => $table, 'field' => 'consequences',
                'name' => __('Possible consequences', 'grcmanager'),
                'datatype' => 'text', 'massiveaction' => false,
            ],
            [
                'id' => 15, 'table' => ManagementReview::getTable(), 'field' => 'title',
                'linkfield' => 'plugin_grcmanager_managementreviews_id', 'name' => ManagementReview::getTypeName(1),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
        ];
        foreach (EntityPerimeter::searchOptions($table) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;
        if ($field === 'status') {
            return self::statusBadge($value);
        }
        if ($field === 'reason') {
            return htmlescape(self::reasonLabels()[Rules::reason($value)]);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        $options['display'] = false;
        $options['value'] = is_array($values) ? ($values[$field] ?? '') : $values;
        if ($field === 'status') {
            return Dropdown::showFromArray($name, self::statusLabels(), $options);
        }
        if ($field === 'reason') {
            return Dropdown::showFromArray($name, self::reasonLabels(), $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    /** Adresse de la liste filtrée sur un statut ($operator 'equals' ou 'notequals'), ou de toute la liste. */
    public static function listUrl(string $status = '', string $operator = 'equals'): string
    {
        if ($status === '') {
            return self::getSearchURL();
        }

        return self::getSearchURL() . '?' . http_build_query([
            'criteria' => [['field' => self::SEARCH_STATUS, 'searchtype' => $operator, 'value' => $status]],
            'reset'    => 'reset',
        ]);
    }

    /**
     * Nombre de modifications par statut, des entités de la session ; rien sans le droit.
     *
     * @return array<string, int>
     */
    public static function counts(): array
    {
        global $DB;

        $counts = array_fill_keys(Rules::STATUSES, 0);
        if (!self::canView()) {
            return $counts;
        }
        foreach (
            $DB->request([
                'SELECT'  => ['status', 'COUNT' => 'id AS total'],
                'FROM'    => self::getTable(),
                'WHERE'   => EntityPerimeter::criteria(self::getTable()),
                'GROUPBY' => ['status'],
            ]) as $row
        ) {
            $counts[Rules::status($row['status'])] += (int) $row['total'];
        }

        return $counts;
    }

    /** Encadré de la liste : un compteur par statut menant à la liste filtrée, et les retards. */
    public static function showOverview(): void
    {
        $counts = self::counts();
        $cards = [];
        foreach (self::statusLabels() as $status => $label) {
            $cards[] = [
                'label' => $label,
                'count' => $counts[$status],
                'style' => Rules::statusStyle($status),
                'url'   => self::listUrl($status),
            ];
        }
        $summary = self::summary();
        TemplateRenderer::getInstance()->display('@grcmanager/isms_change_overview.html.twig', [
            'cards'   => $cards,
            'summary' => $summary,
            'add_url' => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    // ------------------------------------------------------------------
    // Synthèse : preuve de 6.3, revue de direction, tableau de bord
    // ------------------------------------------------------------------

    /**
     * Modifications des entités de la session (et leurs tâches), synthétisées depuis $start.
     *
     * @return array<string, mixed>
     */
    public static function summary(?string $start = null, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $start ??= Rules::evidenceStart($today);
        [$changes, $tasks] = self::rowsWithTasks();

        return Rules::summarize($changes, $tasks, $start, $today);
    }

    /**
     * Lignes des modifications lisibles et leurs tâches (vides sans le droit).
     *
     * @return array{0: list<array<string, mixed>>, 1: array<int, list<array<string, mixed>>>}
     */
    private static function rowsWithTasks(): array
    {
        global $DB;

        if (!self::canView()) {
            return [[], []];
        }
        $changes = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => EntityPerimeter::criteria(self::getTable()),
                'ORDER' => ['date_planned ASC', 'id ASC'],
            ]) as $row
        ) {
            $changes[] = $row;
        }

        return [$changes, IsmsChangeTask::forChanges(array_map(static fn (array $r): int => (int) $r['id'], $changes))];
    }

    /**
     * Cadre de preuve de l'exigence 6.3 (fiche de l'exigence), null pour une autre exigence ou sans
     * le droit de lire le registre.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== self::CLAUSE || !self::canView()) {
            return null;
        }

        return self::summary() + [
            'date' => Html::convDate(date('Y-m-d')),
            'url'  => self::getSearchURL(),
        ];
    }

    /**
     * Section « Modifications du SMSI » du dossier de la revue de direction : synthèse de la période
     * et liste des modifications ouvertes ou réalisées pendant la période. Null sans le droit.
     *
     * @return array<string, mixed>|null
     */
    public static function managementReviewSummary(string $start, string $end): ?array
    {
        if (!self::canView()) {
            return null;
        }
        [$changes, $tasks] = self::rowsWithTasks();
        $listed = [];
        foreach ($changes as $row) {
            $status = Rules::status($row['status'] ?? '');
            $created = substr((string) ($row['date_creation'] ?? ''), 0, 10);
            $done = (string) ($row['date_done'] ?? '');
            $inPeriod = ($created >= $start && $created <= $end) || ($done !== '' && $done >= $start && $done <= $end);
            if (!in_array($status, Rules::OPEN_STATUSES, true) && !$inPeriod) {
                continue;
            }
            $changeTasks = $tasks[(int) $row['id']] ?? [];
            $listed[] = [
                'name'       => (string) $row['name'],
                'reason'     => self::reasonLabels()[Rules::reason($row['reason'] ?? '')],
                'status'     => self::statusLabels()[$status],
                'planned'    => Html::convDate($row['date_planned'] ?? null),
                'overdue'    => Rules::isOverdue($row['date_planned'] ?? null, $status, $end),
                'tasks'      => count($changeTasks),
                'tasks_open' => count(array_filter($changeTasks, static fn (array $t): bool => !Rules::taskClosed($t))),
                'reviewed'   => Rules::date($row['date_review'] ?? null) !== null,
            ];
        }

        return [
            'summary' => Rules::summarize($changes, $tasks, $start, $end),
            'changes' => $listed,
        ];
    }

    /**
     * Carte « Modifications du SMSI en cours » (proposées, approuvées, en cours). Vide sans le droit.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function openCard(array $params = []): array
    {
        $counts = self::counts();
        $open = 0;
        foreach (Rules::OPEN_STATUSES as $status) {
            $open += $counts[$status];
        }

        return [
            'number' => $open,
            'url'    => self::canView() ? self::getSearchURL() : '',
            'label'  => $params['label'] ?? __('ISMS changes in progress', 'grcmanager'),
            'icon'   => 'ti ti-arrows-exchange',
        ];
    }
}
