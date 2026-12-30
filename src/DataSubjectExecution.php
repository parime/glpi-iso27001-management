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

use CommonGLPI;
use Document;
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\DataSubjectExecutionTables as Tables;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Privacy\DataSubjectRequestRules;
use GlpiPlugin\Grcmanager\Services\Privacy\PersonalDataEraser;
use GlpiPlugin\Grcmanager\Services\Privacy\PersonalDataInventory;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionExceptions;
use Html;
use Session;
use User;

/**
 * Issue #1824 : exécuter une demande d'exercice des droits dans GLPI, depuis l'onglet « Exécution
 * dans GLPI » de la demande.
 *
 * - La demande désigne le compte GLPI de la personne concernée.
 * - Inventaire de ses données par catégorie, avec compteurs et liens (lecture de la demande et du compte).
 * - Droit d'accès (article 15) : rapport PDF joint à la demande comme document GLPI, et export JSON
 *   téléchargé à la demande (modification de la demande).
 * - Droit à l'effacement (article 17) : aperçu de l'anonymisation (PersonalDataEraser), confirmation
 *   explicite, exécution, rapport joint. Jamais par une tâche automatique.
 *
 * Chaque export et chaque anonymisation est tracé dans le journal d'audit et dans la liste des
 * exécutions de la demande ; les documents joints ne se lisent qu'avec le droit RGPD et l'entité de la
 * demande (RestrictedDocument).
 */
class DataSubjectExecution extends CommonGLPI
{
    public const ACTION_ACCESS_EXPORT = 'access_export';

    public const ACTION_ERASURE = 'erasure';

    public static function getTypeName($nb = 0)
    {
        return __('Execution in GLPI', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-user-search';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/datasubjectexecution.form.php';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof DataSubjectRequest || $item->isNewItem() || !DataSubjectRequest::canView()) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(1), 0, $item::class, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : droits revérifiés.
        if (
            !$item instanceof DataSubjectRequest || $item->isNewItem() || !DataSubjectRequest::canView()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        $requestId = (int) $item->getID();
        $subjectId = self::subjectOf($requestId);
        $subject = self::readableUser($subjectId);
        $canUpdate = (bool) $item->can($item->getID(), UPDATE);
        $categories = $subject !== null ? PersonalDataInventory::collect($subjectId) : [];

        TemplateRenderer::getInstance()->display('@grcmanager/privacy/data_subject_execution_tab.html.twig', [
            'item'           => $item,
            'form_url'       => self::getFormURL(),
            'subject_id'     => $subjectId,
            'subject_name'   => $subject !== null ? (string) $subject->getFriendlyName() : '',
            'subject_url'    => $subject !== null ? User::getFormURLWithID($subjectId) : '',
            'subject_hidden' => $subjectId > 0 && $subject === null,
            'groups'         => PersonalDataInventory::grouped($categories),
            'empty_count'    => count(array_filter($categories, static fn(array $c): bool => (int) $c['count'] === 0)),
            'can_update'     => $canUpdate && (bool) User::canView(),
            'no_user_right'  => !User::canView(),
            'can_export'     => $canUpdate && $subject !== null && (bool) Document::canCreate(),
            'is_erasure'     => (string) ($item->fields['request_type'] ?? '') === 'erasure',
            'erasure_blockers' => $subject !== null ? self::erasureBlockers($item, $subject) : [],
            'executions'     => self::executions($requestId),
        ]);

        return true;
    }

    /** Compte GLPI désigné sur la demande, 0 sinon. */
    public static function subjectOf(int $requestId): int
    {
        global $DB;

        if (!$DB->tableExists(Tables::SUBJECTS)) {
            return 0;
        }
        $row = $DB->request([
            'SELECT' => ['users_id'],
            'FROM'   => Tables::SUBJECTS,
            'WHERE'  => ['plugin_grcmanager_datasubjectrequests_id' => $requestId],
        ])->current();

        return (int) ($row['users_id'] ?? 0);
    }

    /** Compte que la personne connectée peut lire, null sinon (absent, autre entité). */
    public static function readableUser(int $usersId): ?User
    {
        // Droit du profil sur les comptes, puis entité. Pas de can() : sous GLPI 12 il refuse les comptes tant
        // que le mot de passe n'a pas été ressaisi ; la page le demande elle-même (ReAuthentication).
        $user = new User();
        // nosemgrep: glpi-item-method-without-can
        if ($usersId <= 0 || !User::canView() || !$user->getFromDB($usersId) || !$user->canViewItem()) {
            return null;
        }

        return $user;
    }

    /**
     * Désigne (ou retire, avec 0) le compte de la personne. L'appelant a vérifié le droit de modifier la
     * demande ; le compte doit être lisible par la personne connectée.
     */
    public static function setSubject(DataSubjectRequest $request, int $usersId): bool
    {
        global $DB;

        if (!User::canView() || ($usersId > 0 && self::readableUser($usersId) === null)) {
            return false;
        }
        $requestId = (int) $request->getID();
        $DB->updateOrInsert(
            Tables::SUBJECTS,
            ['users_id' => max(0, $usersId), 'date_mod' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')],
            ['plugin_grcmanager_datasubjectrequests_id' => $requestId]
        );
        AuditLog::record('update', DataSubjectRequest::class, $requestId, 0, 'success', [
            'fields' => ['users_id_subject'], 'users_id_subject' => max(0, $usersId),
        ]);

        return true;
    }

    /** Lignes liées à une demande purgée. */
    public static function forgetRequest(int $requestId): void
    {
        global $DB;

        foreach ([Tables::SUBJECTS, Tables::EXECUTIONS] as $table) {
            if ($DB->tableExists($table)) {
                $DB->delete($table, ['plugin_grcmanager_datasubjectrequests_id' => $requestId]);
            }
        }
    }

    /**
     * Raisons qui empêchent l'anonymisation (vide : permise). Exige le droit de supprimer définitivement
     * dans le registre RGPD et le droit de modifier le compte.
     *
     * @return list<string>
     */
    public static function erasureBlockers(DataSubjectRequest $request, User $subject): array
    {
        $blockers = [];
        if ((string) ($request->fields['request_type'] ?? '') !== 'erasure') {
            $blockers[] = __('Only an erasure request (article 17) can anonymize an account.', 'grcmanager');
        }
        if ((string) ($request->fields['status'] ?? '') === 'refused') {
            $blockers[] = __('The request was refused.', 'grcmanager');
        }
        // Issue #1907 : contentieux, gel légal ou obligation légale en cours sur ce compte.
        if (RetentionExceptions::isActive('User', (int) $subject->getID())) {
            $blockers[] = __(
                'A retention exception is in progress for this account: end it first if it no longer applies.',
                'grcmanager'
            );
        }
        if ((int) $subject->getID() === (int) Session::getLoginUserID()) {
            $blockers[] = __('You cannot anonymize your own account.', 'grcmanager');
        }
        if (
            !$request->can($request->getID(), UPDATE)
            || !(bool) Session::haveRight(DataSubjectRequest::$rightname, PURGE)
        ) {
            $blockers[] = __('Your profile cannot permanently delete in the GDPR registers.', 'grcmanager');
        }
        // Compte : même raison que readableUser().
        // nosemgrep: glpi-item-method-without-can
        if (!(bool) User::canUpdate() || !$subject->canUpdateItem()) {
            $blockers[] = __('Your profile cannot update this user account.', 'grcmanager');
        }

        return $blockers;
    }

    /**
     * Données exportées (droit d'accès), avec les lignes de chaque catégorie non vide.
     *
     * @return array<string, mixed>
     */
    public static function accessData(DataSubjectRequest $request, int $usersId): array
    {
        $categories = array_values(array_filter(
            PersonalDataInventory::collect($usersId, true),
            static fn(array $category): bool => (int) $category['count'] > 0
        ));
        foreach ($categories as &$category) {
            unset($category['url'], $category['icon']);
        }
        unset($category);

        return [
            'request'      => (int) $request->getID(),
            'users_id'     => $usersId,
            'generated_at' => (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')),
            'limit'        => PersonalDataInventory::EXPORT_LIMIT,
            'categories'   => $categories,
        ];
    }

    /** Export JSON (portabilité, lisible par une machine), tracé. */
    public static function accessJson(DataSubjectRequest $request, int $usersId): string
    {
        $data = self::accessData($request, $usersId);
        $counts = self::countsOf($data['categories']) + ['format_json' => 1];
        self::recordExecution($request, $usersId, self::ACTION_ACCESS_EXPORT, 0, $counts);
        AuditLog::record('export', DataSubjectRequest::class, (int) $request->getID(), 0, 'success', [
            'format' => 'json', 'users_id_subject' => $usersId,
        ]);

        return (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Rapport PDF des données de la personne, joint à la demande. Renvoie l'identifiant du document,
     * 0 en cas d'échec.
     */
    public static function attachAccessReport(DataSubjectRequest $request, int $usersId): int
    {
        $data = self::accessData($request, $usersId);
        $title = sprintf(
            __('Personal data of the person, request no. %1$d (%2$s)', 'grcmanager'),
            (int) $request->getID(),
            Html::convDate(date('Y-m-d'))
        );
        $html = TemplateRenderer::getInstance()->render('@grcmanager/pdf/personal_data_report.html.twig', [
            'data'    => $data,
            'request' => $request,
            'subject' => (string) (self::readableUser($usersId)?->getFriendlyName() ?? ''),
            'labels'  => self::columnLabels(),
        ] + self::pdfHeader($title));
        $documentsId = self::attachPdf(
            $request,
            $html,
            sprintf('donnees-personnelles-demande-%d', (int) $request->getID()),
            $title
        );
        if ($documentsId > 0) {
            $counts = self::countsOf($data['categories']);
            self::recordExecution($request, $usersId, self::ACTION_ACCESS_EXPORT, $documentsId, $counts);
            AuditLog::record('export', DataSubjectRequest::class, (int) $request->getID(), 0, 'success', [
                'format' => 'pdf', 'users_id_subject' => $usersId, 'documents_id' => $documentsId,
            ]);
        }

        return $documentsId;
    }

    /**
     * Anonymise le compte après confirmation, si l'aperçu n'a pas changé. L'appelant a vérifié le jeton
     * CSRF ; les droits sont revérifiés ici (erasureBlockers()).
     *
     * @return array{done: bool, message: string, documents_id: int}
     */
    public static function erase(
        DataSubjectRequest $request,
        int $usersId,
        string $fingerprint,
        bool $markAnswered
    ): array {
        $subject = self::readableUser($usersId);
        if ($subject === null || self::subjectOf((int) $request->getID()) !== $usersId) {
            return [
                'done'         => false,
                'message'      => __('The person is no longer the one designated on the request.', 'grcmanager'),
                'documents_id' => 0,
            ];
        }
        $blockers = self::erasureBlockers($request, $subject);
        if ($blockers !== []) {
            return ['done' => false, 'message' => implode(' ', $blockers), 'documents_id' => 0];
        }
        $plan = PersonalDataEraser::plan($usersId);
        $kept = self::keptCategories($usersId);
        $result = PersonalDataEraser::execute($usersId, $fingerprint);
        if (!$result['done']) {
            AuditLog::record('gdpr_erasure', DataSubjectRequest::class, (int) $request->getID(), 0, 'denied', [
                'users_id_subject' => $usersId, 'reason' => $result['reason'],
            ]);

            return [
                'done'         => false,
                'message'      => $result['reason'] === 'changed'
                    ? __(
                        'The data changed since the preview: nothing was done. Check the new preview and confirm '
                            . 'again.',
                        'grcmanager'
                    )
                    : __('The anonymization failed: nothing was changed.', 'grcmanager'),
                'documents_id' => 0,
            ];
        }
        $title = sprintf(
            __('Anonymization report, request no. %1$d (%2$s)', 'grcmanager'),
            (int) $request->getID(),
            Html::convDate(date('Y-m-d'))
        );
        $html = TemplateRenderer::getInstance()->render('@grcmanager/pdf/erasure_report.html.twig', [
            'request'    => $request,
            'users_id'   => $usersId,
            'operations' => $plan['operations'],
            'kept'       => $kept,
            'login'      => $plan['login'],
            'date'       => Html::convDateTime((string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'))),
            'executor'   => (string) getUserName((int) Session::getLoginUserID()),
        ] + self::pdfHeader($title));
        $documentsId = self::attachPdf(
            $request,
            $html,
            sprintf('anonymisation-demande-%d', (int) $request->getID()),
            $title
        );
        self::recordExecution($request, $usersId, self::ACTION_ERASURE, $documentsId, $result['counts']);
        AuditLog::record('gdpr_erasure', DataSubjectRequest::class, (int) $request->getID(), 0, 'success', [
            'users_id_subject' => $usersId, 'counts' => $result['counts'], 'documents_id' => $documentsId,
        ]);
        if ($markAnswered && !DataSubjectRequestRules::isClosed((string) ($request->fields['status'] ?? ''))) {
            $request->update(['id' => (int) $request->getID(), 'status' => 'answered']);
        }

        return ['done' => true, 'message' => '', 'documents_id' => $documentsId];
    }

    /**
     * Catégories gardées lors de l'anonymisation, avec la raison : les liens restent, seul le compte
     * change. Compteurs de l'inventaire (entités de la session).
     *
     * @return list<array{label: string, count: int, reason: string}>
     */
    public static function keptCategories(int $usersId): array
    {
        $reasons = [
            'itil'      => __(
                'Kept and linked to the anonymized account. Their text is not changed: read it again if it names '
                    . 'the person.',
                'grcmanager'
            ),
            'documents' => __(
                'Kept: the documents may be needed as evidence. Delete by hand those that are not.',
                'grcmanager'
            ),
            'assets'    => __(
                'The link is kept: assign the equipment to someone else by hand if needed.',
                'grcmanager'
            ),
            'account'   => __(
                'Kept with the disabled account (rights, groups, personal notes, reservations).',
                'grcmanager'
            ),
            'grc'       => __(
                'Kept as evidence of compliance (acknowledgements, training, audit log), linked to the anonymized '
                    . 'account.',
                'grcmanager'
            ),
        ];
        $kept = [];
        foreach (PersonalDataInventory::collect($usersId) as $category) {
            $key = (string) $category['key'];
            $changed = in_array($key, ['account', 'emails', 'history_account', 'history_author'], true);
            if ((int) $category['count'] === 0 || $changed) {
                continue;
            }
            $reason = match (true) {
                $category['group'] === PersonalDataInventory::GROUP_GRC => $reasons['grc'],
                str_starts_with($key, 'glpi_tickets') || str_starts_with($key, 'glpi_problems')
                    || str_starts_with($key, 'glpi_changes') || str_ends_with($key, 'tasks') => $reasons['itil'],
                $key === 'documents'                => $reasons['documents'],
                str_starts_with($key, 'asset_')     => $reasons['assets'],
                default                             => $reasons['account'],
            };
            $kept[] = [
                'label'  => (string) $category['label'],
                'count'  => (int) $category['count'],
                'reason' => $reason,
            ];
        }

        return $kept;
    }

    /**
     * Dernières exécutions de la demande.
     *
     * @return list<array{date: string, action: string, user: string, document_url: string, document_name: string}>
     */
    public static function executions(int $requestId): array
    {
        global $DB;

        if (!$DB->tableExists(Tables::EXECUTIONS)) {
            return [];
        }
        $labels = [
            self::ACTION_ACCESS_EXPORT => __('Access: export of the data', 'grcmanager'),
            self::ACTION_ERASURE       => __('Erasure: anonymization of the account', 'grcmanager'),
        ];
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::EXECUTIONS,
                'WHERE' => ['plugin_grcmanager_datasubjectrequests_id' => $requestId],
                'ORDER' => 'id DESC',
                'LIMIT' => 50,
            ]) as $row
        ) {
            $document = new Document();
            $hasDocument = (int) $row['documents_id'] > 0
                && $document->can((int) $row['documents_id'], READ);
            $rows[] = [
                'date'          => Html::convDateTime((string) $row['date']),
                'action'        => ($labels[(string) $row['action']] ?? (string) $row['action'])
                    . ((string) $row['action'] === self::ACTION_ACCESS_EXPORT && (int) $row['documents_id'] === 0
                        ? ' (JSON)' : ''),
                'user'          => (string) getUserName((int) $row['users_id']),
                'document_url'  => $hasDocument ? Document::getFormURLWithID((int) $row['documents_id']) : '',
                'document_name' => $hasDocument ? (string) $document->fields['name'] : '',
            ];
        }

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $categories
     * @return array<string, int>
     */
    private static function countsOf(array $categories): array
    {
        $counts = [];
        foreach ($categories as $category) {
            $counts[(string) $category['key']] = (int) $category['count'];
        }

        return $counts;
    }

    /** @param array<string, int> $counts */
    private static function recordExecution(
        DataSubjectRequest $request,
        int $usersId,
        string $action,
        int $documentsId,
        array $counts
    ): void {
        global $DB;

        $DB->insert(Tables::EXECUTIONS, [
            'plugin_grcmanager_datasubjectrequests_id' => (int) $request->getID(),
            'users_id_subject' => $usersId,
            'action'           => $action,
            'users_id'         => (int) Session::getLoginUserID(),
            'date'             => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
            'documents_id'     => $documentsId,
            'summary'          => (string) json_encode($counts),
        ]);
    }

    /**
     * Libellés des colonnes du rapport du droit d'accès, lisibles par la personne (libellés du cœur).
     *
     * @return array<string, string>
     */
    public static function columnLabels(): array
    {
        return [
            'id'                  => __('ID'),
            'name'                => __('Name'),
            'realname'            => __('Surname'),
            'firstname'           => __('First name'),
            'middlename'          => __('Other names', 'grcmanager'),
            'nickname'            => __('Other names', 'grcmanager'),
            'phone'               => __('Phone'),
            'phone2'              => __('Phone 2'),
            'mobile'              => __('Mobile phone'),
            'registration_number' => __('Administrative number'),
            'comment'             => __('Comments'),
            'language'            => __('Language'),
            'is_active'           => __('Active'),
            'authtype'            => __('Authentication'),
            'user_dn'             => __('Link to the directory (LDAP)', 'grcmanager'),
            'begin_date'          => __('Valid since'),
            'end_date'            => __('Valid until'),
            'last_login'          => __('Last login'),
            'date_creation'       => __('Creation date'),
            'date_mod'            => __('Last update'),
            'email'               => __('Email'),
            'is_default'          => __('Default'),
            'entities_id'         => __('Entity'),
            'date'                => __('Date'),
            'status'              => __('Status'),
            'item'                => __('Item'),
            'content'             => __('Description'),
            'filename'            => __('File'),
            'serial'              => __('Serial number'),
            'otherserial'         => __('Inventory number'),
            'itemtype'            => __('Item type'),
            'items_id'            => __('Item'),
            'begin'               => __('Start date'),
            'end'                 => __('End date'),
            'old_value'           => __('Former value', 'grcmanager'),
            'new_value'           => __('New value', 'grcmanager'),
        ];
    }

    /**
     * En-tête et pied de page communs des rapports PDF.
     *
     * @return array{report_title: string, generated_at_label: string, generated_by: string}
     */
    private static function pdfHeader(string $title): array
    {
        return [
            'report_title'       => $title,
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'generated_by'       => (string) getUserName((int) Session::getLoginUserID()),
        ];
    }

    /** PDF joint à la demande, lisible seulement avec le droit RGPD et l'entité de la demande. */
    private static function attachPdf(DataSubjectRequest $request, string $html, string $baseName, string $title): int
    {
        try {
            $pdf = PdfRenderer::renderHtmlToPdf($html);
        } catch (\Throwable) {
            return 0;
        }
        $fileName = sprintf('%s-%s.pdf', $baseName, date('Ymd-His'));
        if (file_put_contents(GLPI_TMP_DIR . '/' . $fileName, $pdf) === false) {
            return 0;
        }
        // Document::add() empile des messages techniques sans intérêt pour l'utilisateur.
        $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $documentsId = (int) (new Document())->add([
            'name'          => $title,
            'entities_id'   => (int) $request->fields['entities_id'],
            'is_recursive'  => 0,
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        if ($documentsId > 0) {
            RestrictedDocument::register($documentsId, $request);
            (new Document_Item())->add([
                'documents_id' => $documentsId,
                'itemtype'     => DataSubjectRequest::class,
                'items_id'     => (int) $request->getID(),
            ]);
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;

        return $documentsId;
    }
}
