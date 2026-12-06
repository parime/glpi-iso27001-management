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
use Document;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\QuestionnaireAnswerBase;
use GlpiPlugin\Grcmanager\Install\CustomerQuestionnaireTables as Tables;
use GlpiPlugin\Grcmanager\Services\ApprovedApplication\ApprovedApplicationRules;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;
use GlpiPlugin\Grcmanager\Services\Questionnaire\AnswerLibraryRules as Rules;
use Log;
use Session;
use User;

/**
 * Issue #544 : bibliothèque des réponses aux questionnaires de sécurité que nos clients nous
 * envoient (sens inverse des questionnaires fournisseurs, SupplierQuestionnaireTemplate).
 *
 * Une réponse a un sujet, une question type, un texte, des mots-clés, un propriétaire, un état
 * (brouillon, validée, retirée), une version et une date de revue. Elle s'appuie sur des mesures de
 * la SoA, des politiques et des validités de preuves du plugin : une réponse dont une preuve (liée
 * directement, ou rattachée à une mesure ou une politique liée) a expiré est signalée. Modifier le
 * texte crée une nouvelle version (onglet « Versions ») ; une réponse validée modifiée doit être
 * validée de nouveau. Droit général du plugin, dans les entités de la session.
 */
class QuestionnaireAnswer extends QuestionnaireAnswerBase
{
    public const RIGHTNAME = 'plugin_grcmanager';

    /** Marqueur envoyé par le formulaire : seule cette saisie remplace les liens. */
    public const LINKS_MARKER = '_qa_links';

    public const SEARCH_STATUS = 3;

    /** @var array<string, mixed>|null champs avant modification (archive de la version) */
    private ?array $before = null;

    public static function getTable($classname = null)
    {
        return Tables::ANSWERS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Questionnaire answer', 'Questionnaire answers', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-message-check';
    }

    /**
     * Sous-page de la rubrique « Politiques et procédures » (CustomerQuestionnaireFeature).
     *
     * @return array<string, mixed>|false
     */
    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => __('Questionnaire answers', 'grcmanager'),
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
            ->addStandardTab(self::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof self || $item->isNewItem() || !self::canView()) {
            return '';
        }

        return self::createTabEntry(
            _n('Version', 'Versions', Session::getPluralNumber()),
            (int) $item->fields['version'],
            null,
            'ti ti-versions'
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : mêmes contrôles.
        if (!$item instanceof self || $item->isNewItem() || !$item->can($item->getID(), READ)) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/questionnaire_answer_versions.html.twig', [
            'current'  => [
                'version'   => (int) $item->fields['version'],
                'answer'    => (string) ($item->fields['answer'] ?? ''),
                'status'    => self::statusBadge((string) $item->fields['status']),
                'validator' => self::userName((int) $item->fields['users_id_validator']),
                'validated' => (string) ($item->fields['date_validation'] ?? ''),
                'date'      => (string) ($item->fields['date_mod'] ?? ''),
            ],
            'versions' => self::versions($item->getID()),
        ]);

        return true;
    }

    // ------------------------------------------------------------------ Libellés et badges.

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_DRAFT     => _x('answer status', 'Draft', 'grcmanager'),
            Rules::STATUS_VALIDATED => _x('answer status', 'Validated', 'grcmanager'),
            Rules::STATUS_RETIRED   => _x('answer status', 'Retired', 'grcmanager'),
        ];
    }

    /** @return array{label: string, class: string, icon: string} */
    public static function statusBadge(string $status): array
    {
        $status = Rules::sanitizeStatus($status);
        [$class, $icon] = match ($status) {
            Rules::STATUS_VALIDATED => ['bg-green-lt', 'ti-circle-check'],
            Rules::STATUS_RETIRED   => ['bg-secondary-lt', 'ti-circle-dashed'],
            default                 => ['bg-blue-lt', 'ti-loader'],
        };

        return ['label' => self::statusLabels()[$status], 'class' => $class, 'icon' => $icon];
    }

    /** @return array{key: string, label: string, class: string, icon: string} */
    public static function evidenceBadge(string $state): array
    {
        $badges = [
            EvidenceValidity::STATUS_EXPIRED  => [
                'label' => __('Evidence expired', 'grcmanager'),
                'class' => 'bg-red-lt',
                'icon'  => 'ti-alert-octagon',
            ],
            EvidenceValidity::STATUS_EXPIRING => [
                'label' => __('Evidence to renew soon', 'grcmanager'),
                'class' => 'bg-orange-lt',
                'icon'  => 'ti-alert-triangle',
            ],
            EvidenceValidity::STATUS_VALID    => [
                'label' => __('Evidence valid', 'grcmanager'),
                'class' => 'bg-green-lt',
                'icon'  => 'ti-circle-check',
            ],
            EvidenceValidity::STATUS_NONE     => [
                'label' => __('No dated evidence', 'grcmanager'),
                'class' => 'bg-secondary-lt',
                'icon'  => 'ti-circle-dashed',
            ],
        ];
        $state = isset($badges[$state]) ? $state : EvidenceValidity::STATUS_NONE;

        return ['key' => $state] + $badges[$state];
    }

    /** @return array{key: string, label: string, class: string, icon: string} */
    public static function reviewBadge(string $state): array
    {
        $badges = ApprovedApplication::reviewBadges();
        $state = isset($badges[$state]) ? $state : ApprovedApplicationRules::REVIEW_NONE;

        return ['key' => $state] + $badges[$state];
    }

    // ------------------------------------------------------------------ Saisie.

    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }
        unset($input['users_id_validator'], $input['date_validation']);
        $input = $this->checkInput($input, true);
        if ($input === false) {
            return false;
        }
        $input['version'] = 1;
        if ($input['status'] === Rules::STATUS_VALIDATED) {
            $input = Rules::validation($input, (int) Session::getLoginUserID(), date('Y-m-d H:i:s'));
        }

        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        $input = EntityPerimeter::guardUpdate($input);
        unset($input['version'], $input['users_id_validator'], $input['date_validation']);
        $input = $this->checkInput($input, false);
        if ($input === false) {
            return false;
        }
        $result = Rules::applyUpdate($this->fields, $input, (int) Session::getLoginUserID(), date('Y-m-d H:i:s'));
        $this->before = $result['archive'] ? $this->fields : null;
        if ($result['revalidate']) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('The text changed: version %d is a draft and must be validated again.', 'grcmanager'),
                (int) $result['input']['version']
            )), false, WARNING);
        }

        return $result['input'];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        if ($isAdd || array_key_exists('name', $input)) {
            $input['name'] = Rules::cleanText($input['name'] ?? '', Rules::MAX_NAME_LENGTH);
            if ($input['name'] === '') {
                return self::refuse(__('Give the subject of the answer.', 'grcmanager'));
            }
        }
        if ($isAdd || array_key_exists('answer', $input)) {
            $input['answer'] = Rules::cleanText($input['answer'] ?? '', Rules::MAX_ANSWER_LENGTH);
            if ($input['answer'] === '') {
                return self::refuse(__('Write the text of the answer.', 'grcmanager'));
            }
        }
        if ($isAdd || array_key_exists('status', $input)) {
            $input['status'] = Rules::sanitizeStatus($input['status'] ?? '');
        }
        if (array_key_exists('question', $input)) {
            $input['question'] = Rules::cleanText($input['question']);
        }
        if (array_key_exists('keywords', $input)) {
            $input['keywords'] = Rules::normalizeKeywords($input['keywords']);
        }
        if (array_key_exists('comment', $input)) {
            $input['comment'] = Rules::cleanText($input['comment']);
        }
        if (array_key_exists('review_date', $input)) {
            $input['review_date'] = ApprovedApplicationRules::sanitizeDate($input['review_date']);
        }
        if (array_key_exists('users_id_owner', $input)) {
            $input['users_id_owner'] = max(0, (int) $input['users_id_owner']);
            if ($input['users_id_owner'] > 0 && !(new User())->getFromDB($input['users_id_owner'])) {
                return self::refuse(__('A linked item cannot be found.', 'grcmanager'));
            }
        }

        return $input;
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    public function post_addItem()
    {
        $this->syncLinksFromInput();
    }

    public function post_updateItem($history = true)
    {
        global $DB;

        if ($this->before !== null) {
            $DB->insert(Tables::VERSIONS, [
                Tables::ANSWER_FK    => $this->getID(),
                'version'            => (int) $this->before['version'],
                'answer'             => (string) ($this->before['answer'] ?? ''),
                'status'             => (string) $this->before['status'],
                'users_id_validator' => (int) $this->before['users_id_validator'],
                'date_validation'    => $this->before['date_validation'] ?? null,
                'users_id'           => (int) Session::getLoginUserID(),
                'date_creation'      => date('Y-m-d H:i:s'),
            ]);
            $this->before = null;
        }
        $this->syncLinksFromInput();
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $DB->delete(Tables::VERSIONS, [Tables::ANSWER_FK => $this->getID()]);
        $DB->delete(Tables::LINKS, [Tables::ANSWER_FK => $this->getID()]);
        // Les questionnaires remplis gardent le texte envoyé au client.
        $DB->update(Tables::QUESTIONS, [Tables::ANSWER_FK => 0], [Tables::ANSWER_FK => $this->getID()]);
    }

    // ------------------------------------------------------------------ Liens.

    /**
     * Types liables : champ du formulaire => classe.
     *
     * @return array<string, class-string<CommonDBTM>>
     */
    public static function linkTypes(): array
    {
        return [
            '_linked_controls'  => Control::class,
            '_linked_policies'  => Policy::class,
            '_linked_evidences' => Evidence::class,
        ];
    }

    /**
     * Mesures, politiques et validités de preuves que la personne peut lier.
     *
     * @return array<string, array<int, string>>
     */
    public static function linkChoices(): array
    {
        global $DB;

        $choices = [Control::class => [], Policy::class => [], Evidence::class => []];
        if (Control::canView()) {
            $choices[Control::class] = PolicyCoverage::controlChoices();
        }
        if (Policy::canView()) {
            $request = ['SELECT' => ['id', 'title'], 'FROM' => Policy::getTable(), 'ORDER' => 'title'];
            foreach ($DB->request($request) as $row) {
                $choices[Policy::class][(int) $row['id']] = (string) $row['title'];
            }
        }
        if (Evidence::canView() && Document::canView()) {
            $evidences = Evidence::getTable();
            foreach (
                $DB->request([
                    'SELECT'    => [$evidences . '.id', $evidences . '.valid_until', 'glpi_documents.name'],
                    'FROM'      => $evidences,
                    'LEFT JOIN' => [
                        'glpi_documents' => ['ON' => [$evidences => 'documents_id', 'glpi_documents' => 'id']],
                    ],
                    'WHERE'     => EntityPerimeter::criteria($evidences),
                    'ORDER'     => ['glpi_documents.name', $evidences . '.id'],
                ]) as $row
            ) {
                $name = (string) ($row['name'] ?? '');
                if ($name === '') {
                    $name = '#' . (int) $row['id'];
                }
                $until = (string) ($row['valid_until'] ?? '');
                $choices[Evidence::class][(int) $row['id']] = $until === ''
                    ? $name
                    : sprintf(__('%1$s (valid until %2$s)', 'grcmanager'), $name, $until);
            }
        }

        return $choices;
    }

    /**
     * Identifiants liés par type.
     *
     * @return array<string, list<int>>
     */
    public static function linkedIds(int $answerId): array
    {
        global $DB;

        $ids = [Control::class => [], Policy::class => [], Evidence::class => []];
        if ($answerId <= 0) {
            return $ids;
        }
        foreach ($DB->request(['FROM' => Tables::LINKS, 'WHERE' => [Tables::ANSWER_FK => $answerId]]) as $row) {
            $itemtype = (string) $row['itemtype'];
            if (isset($ids[$itemtype])) {
                $ids[$itemtype][] = (int) $row['items_id'];
            }
        }

        return $ids;
    }

    /**
     * Le formulaire envoie le marqueur : seule cette saisie remplace les liens, et seulement pour les
     * éléments que la personne peut lier (les autres liens restent).
     */
    private function syncLinksFromInput(): void
    {
        global $DB;

        if (!isset($this->input[self::LINKS_MARKER])) {
            return;
        }
        $choices = self::linkChoices();
        $existing = self::linkedIds($this->getID());
        foreach (self::linkTypes() as $field => $itemtype) {
            $wanted = array_values(array_unique(array_filter(
                array_map('intval', (array) ($this->input[$field] ?? [])),
                static fn (int $id): bool => $id > 0
            )));
            foreach (array_diff($existing[$itemtype], $wanted) as $id) {
                if (isset($choices[$itemtype][$id])) {
                    $DB->delete(Tables::LINKS, [
                        Tables::ANSWER_FK => $this->getID(), 'itemtype' => $itemtype, 'items_id' => $id,
                    ]);
                }
            }
            foreach (array_diff($wanted, $existing[$itemtype]) as $id) {
                if (isset($choices[$itemtype][$id])) {
                    $DB->insert(Tables::LINKS, [
                        Tables::ANSWER_FK => $this->getID(),
                        'itemtype'        => $itemtype,
                        'items_id'        => $id,
                        'date_creation'   => date('Y-m-d H:i:s'),
                    ]);
                }
            }
        }
    }

    /**
     * Dates de validité des preuves de chaque réponse : preuves liées directement, et preuves des
     * mesures et politiques liées.
     *
     * @param list<int> $answerIds
     * @return array<int, list<?string>>
     */
    public static function evidenceDates(array $answerIds): array
    {
        global $DB;

        $dates = array_fill_keys($answerIds, []);
        if ($answerIds === []) {
            return $dates;
        }
        $direct = [];
        $carriers = [Control::class => [], Policy::class => []];
        foreach ($DB->request(['FROM' => Tables::LINKS, 'WHERE' => [Tables::ANSWER_FK => $answerIds]]) as $row) {
            $answerId = (int) $row[Tables::ANSWER_FK];
            $itemtype = (string) $row['itemtype'];
            if ($itemtype === Evidence::class) {
                $direct[(int) $row['items_id']][] = $answerId;
            } elseif (isset($carriers[$itemtype])) {
                $carriers[$itemtype][(int) $row['items_id']][] = $answerId;
            }
        }
        $or = [];
        if ($direct !== []) {
            $or[] = ['id' => array_keys($direct)];
        }
        foreach ($carriers as $itemtype => $byItem) {
            if ($byItem !== []) {
                $or[] = ['itemtype' => $itemtype, 'items_id' => array_keys($byItem)];
            }
        }
        if ($or === []) {
            return $dates;
        }
        foreach (
            $DB->request([
                'SELECT' => ['id', 'itemtype', 'items_id', 'valid_until'],
                'FROM'   => Evidence::getTable(),
                'WHERE'  => ['OR' => $or],
            ]) as $row
        ) {
            $until = $row['valid_until'] === null ? null : (string) $row['valid_until'];
            $owners = array_merge(
                $direct[(int) $row['id']] ?? [],
                $carriers[(string) $row['itemtype']][(int) $row['items_id']] ?? []
            );
            foreach (array_unique($owners) as $answerId) {
                $dates[$answerId][] = $until;
            }
        }

        return $dates;
    }

    /**
     * État des preuves de chaque réponse.
     *
     * @param list<int> $answerIds
     * @return array<int, string>
     */
    public static function evidenceStates(array $answerIds, string $today): array
    {
        return array_map(
            static fn (array $dates): string => Rules::evidenceState($dates, $today),
            self::evidenceDates($answerIds)
        );
    }

    /**
     * Éléments liés affichés sur la fiche (ceux que la personne peut voir).
     *
     * @param array<string, array<int, string>> $choices
     * @return list<array{type: string, icon: string, label: string, url: string, badge: ?array<string, string>}>
     */
    private function linkedItems(array $choices): array
    {
        global $DB;

        $types = [
            Control::class  => [Control::getTypeName(1), 'ti-shield-check'],
            Policy::class   => [Policy::getTypeName(1), 'ti-file-certificate'],
            Evidence::class => [__('Evidence', 'grcmanager'), 'ti-calendar-time'],
        ];
        $linked = self::linkedIds($this->getID());
        $evidenceDates = [];
        if ($linked[Evidence::class] !== []) {
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'valid_until'],
                    'FROM'   => Evidence::getTable(),
                    'WHERE'  => ['id' => $linked[Evidence::class]],
                ]) as $row
            ) {
                $evidenceDates[(int) $row['id']] = $row['valid_until'] === null ? null : (string) $row['valid_until'];
            }
        }
        $today = date('Y-m-d');
        $items = [];
        foreach ($linked as $itemtype => $ids) {
            foreach ($ids as $id) {
                if (!isset($choices[$itemtype][$id])) {
                    continue;
                }
                $items[] = [
                    'type'  => $types[$itemtype][0],
                    'icon'  => $types[$itemtype][1],
                    'label' => $choices[$itemtype][$id],
                    'url'   => $itemtype::getFormURLWithID($id),
                    'badge' => $itemtype === Evidence::class
                        ? self::evidenceBadge(EvidenceValidity::status($evidenceDates[$id] ?? null, $today))
                        : null,
                ];
            }
        }

        return $items;
    }

    // ------------------------------------------------------------------ Fiche.

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            $this->fields['status'] = Rules::STATUS_DRAFT;
            $this->fields['users_id_owner'] = (int) Session::getLoginUserID();
        }
        $choices = self::linkChoices();
        $linked = self::linkedIds($this->isNewItem() ? 0 : $this->getID());
        $links = [];
        foreach (self::linkTypes() as $field => $itemtype) {
            $values = array_values(array_filter(
                $linked[$itemtype],
                static fn (int $id): bool => isset($choices[$itemtype][$id])
            ));
            $links[$field] = [
                'choices' => $choices[$itemtype],
                'values'  => $values,
                'hidden'  => count($linked[$itemtype]) - count($values),
            ];
        }
        $summary = null;
        if (!$this->isNewItem()) {
            $today = date('Y-m-d');
            $summary = [
                'status'    => self::statusBadge((string) $this->fields['status']),
                'evidence'  => self::evidenceBadge(
                    self::evidenceStates([$this->getID()], $today)[$this->getID()] ?? EvidenceValidity::STATUS_NONE
                ),
                'review'    => self::reviewBadge(Rules::reviewState(
                    (string) $this->fields['status'],
                    $this->fields['review_date'] ?? null,
                    $today
                )),
                'version'   => (int) $this->fields['version'],
                'validator' => self::userName((int) $this->fields['users_id_validator']),
                'validated' => (string) ($this->fields['date_validation'] ?? ''),
                'items'     => $this->linkedItems($choices),
            ];
        }

        TemplateRenderer::getInstance()->display('@grcmanager/questionnaire_answer_form.html.twig', [
            'item'          => $this,
            'params'        => $options,
            'statuses'      => self::statusLabels(),
            'links'         => $links,
            'links_marker'  => self::LINKS_MARKER,
            'summary'       => $summary,
            'review_months' => Rules::DEFAULT_REVIEW_MONTHS,
        ]);

        return true;
    }

    private static function userName(int $userId): string
    {
        return $userId > 0 ? (string) getUserName($userId) : '';
    }

    /**
     * Versions précédentes, de la plus récente à la plus ancienne.
     *
     * @return list<array<string, mixed>>
     */
    public static function versions(int $answerId): array
    {
        global $DB;

        $versions = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::VERSIONS,
                'WHERE' => [Tables::ANSWER_FK => $answerId],
                'ORDER' => ['version DESC'],
            ]) as $row
        ) {
            $versions[] = [
                'version'   => (int) $row['version'],
                'answer'    => (string) ($row['answer'] ?? ''),
                'status'    => self::statusBadge((string) $row['status']),
                'validator' => self::userName((int) $row['users_id_validator']),
                'validated' => (string) ($row['date_validation'] ?? ''),
                'replaced'  => (string) ($row['date_creation'] ?? ''),
                'by'        => self::userName((int) $row['users_id']),
            ];
        }

        return $versions;
    }

    // ------------------------------------------------------------------ Bibliothèque.

    /**
     * Réponses visibles depuis une entité (les siennes et celles, récursives, de ses parents), parmi
     * les entités de la session ; toutes celles de la session si $entityId est null.
     *
     * @return list<array<string, mixed>>
     */
    public static function library(?int $entityId = null, bool $validatedOnly = false): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $table = self::getTable();
        $where = EntityPerimeter::criteria($table);
        if ($entityId !== null) {
            $where[] = getEntitiesRestrictCriteria($table, '', $entityId, true);
        }
        if ($validatedOnly) {
            $where[] = ['status' => Rules::STATUS_VALIDATED];
        }

        return array_values(iterator_to_array($DB->request([
            'FROM'  => $table,
            'WHERE' => $where,
            'ORDER' => ['name', 'id'],
        ]), false));
    }

    /**
     * Encadré de la page de la bibliothèque : indicateurs et réponses à revoir.
     */
    public static function showOverview(): void
    {
        $today = date('Y-m-d');
        $answers = self::library();
        $states = self::evidenceStates(array_map(static fn (array $a): int => (int) $a['id'], $answers), $today);
        $counts = ['total' => 0, 'validated' => 0, 'draft' => 0, 'expired' => 0, 'overdue' => 0];
        $warnEvidence = [EvidenceValidity::STATUS_EXPIRED, EvidenceValidity::STATUS_EXPIRING];
        $warnReview = [ApprovedApplicationRules::REVIEW_OVERDUE, ApprovedApplicationRules::REVIEW_SOON];
        $attention = [];
        foreach ($answers as $answer) {
            $id = (int) $answer['id'];
            $status = Rules::sanitizeStatus($answer['status']);
            if ($status === Rules::STATUS_RETIRED) {
                continue;
            }
            $counts['total']++;
            $counts[$status === Rules::STATUS_VALIDATED ? 'validated' : 'draft']++;
            $review = Rules::reviewState($status, $answer['review_date'] ?? null, $today);
            $evidence = $states[$id] ?? EvidenceValidity::STATUS_NONE;
            if ($evidence === EvidenceValidity::STATUS_EXPIRED) {
                $counts['expired']++;
            }
            if ($review === ApprovedApplicationRules::REVIEW_OVERDUE) {
                $counts['overdue']++;
            }
            if (in_array($evidence, $warnEvidence, true) || in_array($review, $warnReview, true)) {
                $attention[] = [
                    'name'     => (string) $answer['name'],
                    'url'      => self::getFormURLWithID($id),
                    'evidence' => in_array($evidence, $warnEvidence, true) ? self::evidenceBadge($evidence) : null,
                    'review'   => in_array($review, $warnReview, true) ? self::reviewBadge($review) : null,
                ];
            }
        }
        TemplateRenderer::getInstance()->display('@grcmanager/questionnaire_answer_overview.html.twig', [
            'counts'     => $counts,
            'attention'  => $attention,
            'can_create' => self::canCreate(),
            'add_url'    => self::getFormURL(),
            'nav'        => self::navigation('library'),
        ]);
    }

    /**
     * Boutons entre la bibliothèque et les questionnaires des clients (même onglet du menu).
     *
     * @return list<array{label: string, url: string, icon: string, active: bool}>
     */
    public static function navigation(string $active): array
    {
        $nav = [[
            'label'  => __('Answer library', 'grcmanager'),
            'url'    => self::getSearchURL(),
            'icon'   => self::getIcon(),
            'active' => $active === 'library',
        ]];
        if (CustomerQuestionnaire::canView()) {
            $nav[] = [
                'label'  => __('Customer questionnaires', 'grcmanager'),
                'url'    => CustomerQuestionnaire::getSearchURL(),
                'icon'   => CustomerQuestionnaire::getIcon(),
                'active' => $active === 'customer',
            ];
        }

        return $nav;
    }

    // ------------------------------------------------------------------ Recherche.

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = [];
        $tab[] = ['id' => 'common', 'name' => self::getTypeName(1)];
        $tab[] = [
            'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Subject', 'grcmanager'),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = ['id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number'];
        $tab[] = [
            'id' => self::SEARCH_STATUS, 'table' => $table, 'field' => 'status', 'name' => __('Status'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 4, 'table' => $table, 'field' => 'version', 'name' => _n('Version', 'Versions', 1),
            'datatype' => 'integer', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 5, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_owner',
            'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'review_date', 'name' => __('Next review', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 7, 'table' => $table, 'field' => 'date_mod', 'name' => __('Last update'),
            'datatype' => 'datetime', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 8, 'table' => $table, 'field' => 'keywords', 'name' => __('Keywords', 'grcmanager'),
            'datatype' => 'text',
        ];
        $tab[] = [
            'id' => 9, 'table' => $table, 'field' => 'answer', 'name' => __('Answer text', 'grcmanager'),
            'datatype' => 'text', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 10, 'table' => $table, 'field' => 'question', 'name' => __('Typical question', 'grcmanager'),
            'datatype' => 'text', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 11, 'table' => $table, 'field' => 'date_validation',
            'name' => __('Validation date', 'grcmanager'), 'datatype' => 'datetime', 'massiveaction' => false,
        ];
        foreach (EntityPerimeter::searchOptions($table) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if ($field === 'status') {
            return htmlescape(self::statusLabels()[Rules::sanitizeStatus($values[$field] ?? '')]);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if ($field === 'status') {
            return Dropdown::showFromArray($name, self::statusLabels(), ['display' => false] + $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }
}
