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
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\ServiceReviewBase;
use GlpiPlugin\Grcmanager\Install\ServiceAgreementTables;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementRules as Rules;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceCustomerScope;
use GlpiPlugin\Grcmanager\Traits\ServiceAgreementRecordTrait;
use Html;
use Log;
use Session;

/**
 * Issue #1901 : revue de service tenue avec le client d'un accord (ISO/IEC 20000-1, 8.3.2) : date,
 * participants, constats, décisions, et non-conformités qui en portent les actions. Close, elle est
 * figée ; l'avancement des actions se suit ensuite dans les non-conformités.
 */
class ServiceReview extends ServiceReviewBase
{
    use ServiceAgreementRecordTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    private const FK = 'plugin_grcmanager_servicereviews_id';
    private const REPORT_FK = 'plugin_grcmanager_servicereports_id';

    /** Rubriques du compte rendu. */
    private const TEXTS = ['participants', 'performance', 'complaints', 'upcoming_changes', 'conclusions'];

    /** Exigence reprise dans la non-conformité créée. */
    private const CLAUSE = 'ISO/IEC 20000-1 8.3.2';

    public static function getTable($classname = null)
    {
        return ServiceAgreementTables::REVIEWS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Service review', 'Service reviews', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-users-group';
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::REVIEW_PLANNED => __('Planned', 'grcmanager'),
            Rules::REVIEW_CLOSED  => __('Closed', 'grcmanager'),
        ];
    }

    public static function frozenStatus(): string
    {
        return Rules::REVIEW_CLOSED;
    }

    protected static function internalFields(): array
    {
        return ['status', 'data', 'date_closed', 'users_id_closer'];
    }

    // ------------------------------------------------------------------ Saisie.

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd, ServiceAgreement $agreement): array|false
    {
        $input = self::trimTexts($input, self::TEXTS);
        if ($isAdd || array_key_exists('review_date', $input)) {
            $input['review_date'] = Rules::date($input['review_date'] ?? null);
            if ($input['review_date'] === null) {
                return self::refuse(__('Give the date of the review.', 'grcmanager'));
            }
        }
        if (array_key_exists(self::REPORT_FK, $input)) {
            $input[self::REPORT_FK] = max(0, (int) $input[self::REPORT_FK]);
            $reports = self::reportChoices((int) $agreement->getID());
            if ($input[self::REPORT_FK] > 0 && !isset($reports[$input[self::REPORT_FK]])) {
                return self::refuse(__('Choose a report of the same agreement.', 'grcmanager'));
            }
        }
        $merged = $input + $this->fields;
        if (($merged['name'] ?? '') === '') {
            $input['name'] = sprintf(
                __('Service review of %s', 'grcmanager'),
                Html::convDate((string) $merged['review_date'])
            );
        }

        return $input;
    }

    /** @return array<int, string> rapports de l'accord */
    private static function reportChoices(int $agreementId): array
    {
        global $DB;

        $choices = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => ServiceAgreementTables::REPORTS,
                'WHERE'  => [ServiceAgreement::FK => $agreementId],
                'ORDER'  => 'period_end DESC',
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row['name'];
        }

        return $choices;
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $DB->delete(ServiceAgreementTables::REVIEW_ACTIONS, [self::FK => (int) $this->getID()]);
    }

    // ------------------------------------------------------------------ Clôture.

    /** Fige le compte rendu et l'état des actions (droit de modification vérifié par l'appelant). */
    public function close(): bool
    {
        $agreement = $this->agreement();
        $date = Rules::date($this->fields['review_date'] ?? null);
        $error = match (true) {
            $agreement === null || $this->isFrozen()              => __(
                'This review cannot be closed.',
                'grcmanager'
            ),
            $date === null || $date > CalibrationPlan::today()    => __(
                'The review has not taken place yet: close it from the day it is held.',
                'grcmanager'
            ),
            trim((string) $this->fields['participants']) === ''
                || trim((string) $this->fields['conclusions']) === '' => __(
                    'Give the participants and the decisions before closing the review.',
                    'grcmanager'
                ),
            default                                               => '',
        };
        if ($error !== '') {
            return self::refuse($error);
        }
        $actions = [];
        foreach ($this->actionIds() as $ncId) {
            $nc = new Nonconformity();
            if ($nc->getFromDB($ncId)) {
                $actions[] = [
                    'id' => $ncId, 'name' => (string) $nc->fields['title'], 'status' => (string) $nc->fields['status'],
                ];
            }
        }
        $data = json_encode(
            ['actions' => $actions],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        $done = $data !== false && $this->updateInternally([
            'status'          => Rules::REVIEW_CLOSED,
            'data'            => $data,
            'date_closed'     => date('Y-m-d H:i:s'),
            'users_id_closer' => (int) Session::getLoginUserID(),
        ]);
        if ($done) {
            $agreement->refreshDates();
        }

        return $done;
    }

    protected static function formActions(): array
    {
        return [
            // Les champs de la fiche sont enregistrés d'abord : ce qui est à l'écran est ce qui est figé.
            'close_review'         => static function (self $item, array $post): void {
                if ($item->update($post) && $item->close()) {
                    Session::addMessageAfterRedirect(htmlescape(__('Review closed.', 'grcmanager')));
                }
            },
            'link_nonconformity'   => static fn (self $item, array $post): bool => $item->linkNonconformity(
                (int) ($post['nonconformities_id'] ?? 0)
            ),
            'unlink_nonconformity' => static fn (self $item, array $post): bool => $item->unlinkNonconformity(
                (int) $post['unlink_nonconformity']
            ),
            'create_nonconformity' => static fn (self $item, array $post): int => $item->createNonconformity(
                trim((string) ($post['title'] ?? '')),
                trim((string) ($post['description'] ?? '')),
                (int) ($post['users_id'] ?? 0)
            ),
        ];
    }

    // ------------------------------------------------------------------ Actions (non-conformités).

    /** @return list<int> */
    public function actionIds(): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['nonconformities_id'],
                'FROM'   => ServiceAgreementTables::REVIEW_ACTIONS,
                'WHERE'  => [self::FK => (int) $this->getID()],
                'ORDER'  => 'id',
            ]) as $row
        ) {
            $ids[] = (int) $row['nonconformities_id'];
        }

        return $ids;
    }

    /** Relie une non-conformité lisible, qui est au client ou commune. */
    public function linkNonconformity(int $ncId): bool
    {
        global $DB;

        $agreement = $this->agreement();
        if (
            $this->isFrozen() || $agreement === null
            || !ServiceCustomerScope::accepts(Nonconformity::class, $ncId, $agreement->fields)
        ) {
            return self::refuse(
                __('Choose a nonconformity you can view, which belongs to this customer.', 'grcmanager')
            );
        }
        if (!in_array($ncId, $this->actionIds(), true)) {
            $DB->insert(ServiceAgreementTables::REVIEW_ACTIONS, [
                self::FK => (int) $this->getID(), 'nonconformities_id' => $ncId,
            ]);
        }

        return true;
    }

    public function unlinkNonconformity(int $ncId): bool
    {
        global $DB;

        return !$this->isFrozen() && (bool) $DB->delete(
            ServiceAgreementTables::REVIEW_ACTIONS,
            [self::FK => (int) $this->getID(), 'nonconformities_id' => $ncId]
        );
    }

    /** Crée la non-conformité d'une action décidée, dans l'entité de la revue, et la relie. */
    public function createNonconformity(string $title, string $description, int $owner): int
    {
        if ($this->isFrozen() || !Nonconformity::canCreate()) {
            self::refuse(__('You cannot create a nonconformity from this review.', 'grcmanager'));

            return 0;
        }
        if ($title === '') {
            self::refuse(__('Describe the action in a few words.', 'grcmanager'));

            return 0;
        }
        $ncId = (int) (new Nonconformity())->add([
            'title'                 => mb_substr($title, 0, 255),
            'description'           => $description,
            'entities_id'           => (int) $this->fields['entities_id'],
            'requirement_reference' => self::CLAUSE,
            'severity'              => 'minor',
            'users_id'              => max(0, $owner),
        ]);

        return $ncId > 0 && $this->linkNonconformity($ncId) ? $ncId : 0;
    }

    /**
     * Actions prêtes à afficher : figées si la revue est close. Une non-conformité que la personne ne
     * peut pas lire n'a ni nom ni statut.
     *
     * @return list<array{id: int, name: string, url: string, status: string}>
     */
    private function actions(): array
    {
        $frozen = $this->frozenData()['actions'] ?? null;
        $rows = $frozen ?? array_map(static function (int $ncId): array {
            $nc = new Nonconformity();

            return ['id' => $ncId, 'name' => '', 'status' => $nc->getFromDB($ncId) ? $nc->fields['status'] : ''];
        }, $this->actionIds());

        return array_map(static function (array $row): array {
            $link = ServiceCustomerScope::link(Nonconformity::class, (int) $row['id'], (string) $row['name']);

            return ['id' => (int) $row['id']] + $link + [
                'status' => $link['name'] === '' ? '' : (Nonconformity::getStatuses()[$row['status']] ?? ''),
            ];
        }, $rows);
    }

    /** @return array<int, string> non-conformités du client que la personne peut relier */
    private function linkableNonconformities(ServiceAgreement $agreement): array
    {
        global $DB;

        $choices = [];
        if (!Nonconformity::canView()) {
            return $choices;
        }
        $table = Nonconformity::getTable();
        $entities = ServiceCustomerScope::perimeter($agreement->fields)['entities']
            ?? [(int) $agreement->fields['entities_id']];
        $used = $this->actionIds();
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title'],
                'FROM'   => $table,
                'WHERE'  => array_merge(
                    [[$table . '.entities_id' => $entities]],
                    ItemStandard::perimeter(Nonconformity::class, $table)
                ),
                'ORDER'  => ['id DESC'],
                'LIMIT'  => 500,
            ]) as $row
        ) {
            if (!in_array((int) $row['id'], $used, true)) {
                $choices[(int) $row['id']] = sprintf('%s (%d)', (string) $row['title'], (int) $row['id']);
            }
        }

        return $choices;
    }

    // ------------------------------------------------------------------ Affichage.

    /** @return array<string, mixed> variables communes à la fiche et au PDF */
    private function viewData(): array
    {
        $report = new ServiceReport();
        $reportId = (int) ($this->fields[self::REPORT_FK] ?? 0);
        $closer = (int) ($this->fields['users_id_closer'] ?? 0);

        return $this->agreementContext($this->agreement()) + [
            'item'     => $this,
            'frozen'   => $this->isFrozen(),
            'sections' => self::sectionLabels(),
            'actions'  => $this->actions(),
            'closer'   => $closer > 0 ? (string) getUserName($closer) : '',
            'report'   => $reportId > 0 && $report->can($reportId, READ) ? [
                'name' => (string) $report->fields['name'], 'url' => ServiceReport::getFormURLWithID($reportId),
            ] : null,
        ];
    }

    /** @return array<string, string> rubriques du compte rendu et leur titre */
    private static function sectionLabels(): array
    {
        return array_combine(self::TEXTS, [
            __('Participants', 'grcmanager'),
            __('Performance and trends', 'grcmanager'),
            __('Satisfaction and complaints', 'grcmanager'),
            __('Upcoming changes and new needs', 'grcmanager'),
            __('Findings and decisions', 'grcmanager'),
        ]);
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $isNew = $this->isNewItem();
        if ($isNew) {
            FormPreset::forget($this, [ServiceAgreement::FK, self::REPORT_FK, 'name', 'review_date', ...self::TEXTS]);
            $this->fields[ServiceAgreement::FK] = self::presetAgreement((int) ($options[ServiceAgreement::FK] ?? 0));
        }

        TemplateRenderer::getInstance()->display('@grcmanager/service_review_form.html.twig', ($isNew ? [
            'item' => $this, 'frozen' => false, 'sections' => self::sectionLabels(),
        ] : $this->viewData()) + [
            'params'     => $options,
            'is_new'     => $isNew,
            'agreements' => $isNew ? ServiceAgreement::editableChoices() : [],
            'reports'    => $isNew ? [] : self::reportChoices((int) $this->fields[ServiceAgreement::FK]),
            'can_edit'   => !$isNew && (bool) $this->can((int) $this->getID(), UPDATE),
            'pdf_url'    => $isNew ? '' : self::pdfUrl((int) $this->getID()),
        ]);

        return true;
    }

    public static function pdfUrl(int $id): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/servicereview.pdf.php?id=' . $id;
    }

    public function renderPdf(): string
    {
        return PdfRenderer::renderHtmlToPdf(TemplateRenderer::getInstance()->render(
            '@grcmanager/pdf/service_review.html.twig',
            $this->viewData() + [
                'report_title'       => (string) $this->fields['name'],
                'generated_at_label' => sprintf(
                    __('Generated on %s', 'grcmanager'),
                    Html::convDateTime(date('Y-m-d H:i:s'))
                ),
            ]
        ));
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(self::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!self::isModuleEnabled()) {
            return '';
        }
        if ($item instanceof ServiceAgreement) {
            return self::agreementTab($item);
        }

        return !$item instanceof self || $item->isNewItem() || !self::canView() ? '' : self::createTabEntry(
            __('Actions decided', 'grcmanager'),
            count($item->actionIds()),
            self::class,
            'ti ti-checklist'
        );
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof ServiceAgreement) {
            return self::showAgreementTab(
                $item,
                '@grcmanager/tabs/service_agreement_reviews.html.twig',
                'review_date'
            );
        }
        if (!$item instanceof self || $item->isNewItem() || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        $agreement = $item->agreement();
        $canEdit = $agreement !== null && (bool) $item->can((int) $item->getID(), UPDATE);
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/service_review_actions.html.twig', [
            'review'     => $item,
            'actions'    => $item->actions(),
            'frozen'     => $item->isFrozen(),
            'can_edit'   => $canEdit,
            'can_create' => $canEdit && (bool) Nonconformity::canCreate(),
            'choices'    => $canEdit ? $item->linkableNonconformities($agreement) : [],
            'action'     => self::getFormURL(),
        ]);

        return true;
    }

    public function rawSearchOptions()
    {
        return self::listOptions([
            3 => ['review_date', __('Date of the review', 'grcmanager'), 'date'],
            4 => ['date_closed', __('Closed on', 'grcmanager'), 'datetime'],
            5 => ['date_mod', __('Last update'), 'datetime'],
        ]);
    }
}
