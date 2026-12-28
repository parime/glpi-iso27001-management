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

use Appliance;
use CommonGLPI;
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\ServiceReportBase;
use GlpiPlugin\Grcmanager\Install\ServiceAgreementTables;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementRules as Rules;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceCustomerScope;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceReportBuilder;
use GlpiPlugin\Grcmanager\Traits\ServiceAgreementRecordTrait;
use Html;
use Log;
use Session;
use SLA;
use SLM;
use Ticket;

/**
 * Issue #1901 : rapport de service d'un accord, sur une période (ISO/IEC 20000-1, 9.4).
 *
 * Brouillon : chiffres calculés à l'affichage, avec les droits de la personne. Émis : chiffres figés
 * avec l'analyse, plus rien ne change. Rien n'est envoyé au client : le PDF se télécharge.
 */
class ServiceReport extends ServiceReportBase
{
    use ServiceAgreementRecordTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    public static function getTable($classname = null)
    {
        return ServiceAgreementTables::REPORTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Service report', 'Service reports', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-report-analytics';
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::REPORT_DRAFT  => __('Draft', 'grcmanager'),
            Rules::REPORT_ISSUED => __('Issued', 'grcmanager'),
        ];
    }

    public static function frozenStatus(): string
    {
        return Rules::REPORT_ISSUED;
    }

    protected static function internalFields(): array
    {
        return ['status', 'data', 'date_issued', 'users_id_issuer'];
    }

    // ------------------------------------------------------------------ Saisie.

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd, ServiceAgreement $agreement): array|false
    {
        $input = self::trimTexts($input, ['comment']);
        foreach (['period_start', 'period_end'] as $field) {
            if ($isAdd || array_key_exists($field, $input)) {
                $input[$field] = Rules::date($input[$field] ?? null);
            }
        }
        $merged = $input + $this->fields;
        $error = Rules::periodError(Rules::date($merged['period_start']), Rules::date($merged['period_end']));
        if ($error !== '') {
            return self::refuse(self::periodMessage($error));
        }
        if (($merged['name'] ?? '') === '') {
            $input['name'] = sprintf(
                __('Service report from %1$s to %2$s', 'grcmanager'),
                Html::convDate((string) $merged['period_start']),
                Html::convDate((string) $merged['period_end'])
            );
        }

        return $input;
    }

    private static function periodMessage(string $error): string
    {
        return match ($error) {
            Rules::ERROR_PERIOD_MISSING => __('Give the first and the last day of the period.', 'grcmanager'),
            Rules::ERROR_PERIOD_ORDER   => __('The end of the period cannot precede its start.', 'grcmanager'),
            default                     => __(
                'The period is not over yet: issue the report from the day after its last day.',
                'grcmanager'
            ),
        };
    }

    // ------------------------------------------------------------------ Émission.

    /** Fige les chiffres et l'analyse (droit de modification vérifié par l'appelant). */
    public function issue(): bool
    {
        $agreement = $this->agreement();
        if ($agreement === null || $this->isFrozen()) {
            return self::refuse(__('This report cannot be issued.', 'grcmanager'));
        }
        $start = Rules::date($this->fields['period_start']);
        $end = Rules::date($this->fields['period_end']);
        $error = Rules::periodError($start, $end, CalibrationPlan::today());
        if ($error !== '') {
            return self::refuse(self::periodMessage($error));
        }
        $data = json_encode(
            ServiceReportBuilder::build($agreement, (string) $start, (string) $end),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($data === false) {
            return self::refuse(__('This report cannot be issued.', 'grcmanager'));
        }
        $done = $this->updateInternally([
            'status'          => Rules::REPORT_ISSUED,
            'data'            => $data,
            'date_issued'     => date('Y-m-d H:i:s'),
            'users_id_issuer' => (int) Session::getLoginUserID(),
        ]);
        if ($done) {
            $agreement->refreshDates();
        }

        return $done;
    }

    protected static function formActions(): array
    {
        return [
            // Les champs de la fiche sont enregistrés d'abord : ce qui est à l'écran est ce qui est émis.
            'issue' => static function (self $item, array $post): void {
                if ($item->update($post) && $item->issue()) {
                    Session::addMessageAfterRedirect(htmlescape(
                        __('Report issued. Download the PDF to give it to the customer.', 'grcmanager')
                    ));
                }
            },
        ];
    }

    // ------------------------------------------------------------------ Affichage.

    /**
     * Chiffres du rapport prêts à afficher : figés s'il est émis, sinon calculés maintenant. Les objets
     * cités ne sont nommés qu'à qui peut les lire.
     *
     * @return array<string, mixed>|null null si l'accord ou les données manquent
     */
    public function figures(): ?array
    {
        $agreement = $this->agreement();
        $start = Rules::date($this->fields['period_start'] ?? null);
        $end = Rules::date($this->fields['period_end'] ?? null);
        $data = $this->isFrozen()
            ? $this->frozenData()
            : ($agreement === null || $start === null || $end === null
                ? null
                : ServiceReportBuilder::build($agreement, $start, $end));
        if ($data === null) {
            return null;
        }
        $data['customer'] = ServiceAgreement::customerLink($data['customer']);
        $data['services'] = self::named(Appliance::class, $data['services']);
        $data['commitments'] = array_map(
            static fn (array $row): array => $row + [
                'type_label'   => match ($row['type']) {
                    SLM::TTR => __('Time to resolve'),
                    SLM::TTO => __('Time to own'),
                    default  => '',
                },
                'result_label' => self::resultLabels()[$row['result']],
                'result_style' => Rules::resultStyle($row['result']),
            ],
            self::named(SLA::class, $data['commitments'])
        );
        $data['major']['rows'] = self::named(Ticket::class, $data['major']['rows'] ?? []);

        return $data;
    }

    /**
     * @param class-string $itemtype
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function named(string $itemtype, array $rows): array
    {
        return array_map(static fn (array $row): array => ServiceCustomerScope::link(
            $itemtype,
            (int) $row['id'],
            (string) $row['name']
        ) + $row, $rows);
    }

    /** @return array<string, string> */
    private static function resultLabels(): array
    {
        return [
            Rules::RESULT_MET       => __('Met', 'grcmanager'),
            Rules::RESULT_MISSED    => __('Not met', 'grcmanager'),
            Rules::RESULT_UNKNOWN   => __('Unknown', 'grcmanager'),
            Rules::RESULT_NO_TARGET => __('No target', 'grcmanager'),
        ];
    }

    /** Pourquoi une partie est inconnue. @return array<string, string> */
    private static function reasonLabels(): array
    {
        return [
            ServiceReportBuilder::REASON_CUSTOMER => __(
                'the customer is not a GLPI entity, so its tickets cannot be told apart',
                'grcmanager'
            ),
            ServiceReportBuilder::REASON_ENTITIES => __(
                'the person who computed the report cannot see all the entities of the customer',
                'grcmanager'
            ),
            ServiceReportBuilder::REASON_RIGHT    => __(
                'the person who computed the report cannot read these items',
                'grcmanager'
            ),
        ];
    }

    /** @return array<string, mixed> variables communes à la fiche et au PDF */
    private function viewData(): array
    {
        $issuer = (int) ($this->fields['users_id_issuer'] ?? 0);

        return $this->agreementContext($this->agreement()) + [
            'item'    => $this,
            'frozen'  => $this->isFrozen(),
            'figures' => $this->figures(),
            'reasons' => self::reasonLabels(),
            'issuer'  => $issuer > 0 ? (string) getUserName($issuer) : '',
        ];
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $isNew = $this->isNewItem();
        if ($isNew) {
            FormPreset::forget($this, [ServiceAgreement::FK, 'name', 'comment', 'period_start', 'period_end']);
            $this->presetPeriod(self::presetAgreement((int) ($options[ServiceAgreement::FK] ?? 0)));
        }

        TemplateRenderer::getInstance()->display('@grcmanager/service_report_form.html.twig', ($isNew ? [
            'item' => $this, 'frozen' => false, 'figures' => null,
        ] : $this->viewData()) + [
            'params'     => $options,
            'is_new'     => $isNew,
            'agreements' => $isNew ? ServiceAgreement::editableChoices() : [],
            'can_edit'   => !$isNew && (bool) $this->can((int) $this->getID(), UPDATE),
            'pdf_url'    => $isNew ? '' : self::pdfUrl((int) $this->getID()),
            'today'      => CalibrationPlan::today(),
        ]);

        return true;
    }

    /** Période proposée : à la suite du dernier rapport émis de l'accord. */
    private function presetPeriod(int $agreementId): void
    {
        $agreement = new ServiceAgreement();
        if ($agreementId <= 0 || !$agreement->getFromDB($agreementId)) {
            return;
        }
        $period = Rules::suggestedPeriod(
            self::lastFrozenDate($agreementId, 'period_end'),
            Rules::date($agreement->fields['start_date'] ?? null),
            (int) $agreement->fields['report_months'],
            CalibrationPlan::today()
        );
        $this->fields[ServiceAgreement::FK] = $agreementId;
        $this->fields['period_start'] = $period['start'];
        $this->fields['period_end'] = $period['end'];
    }

    public static function pdfUrl(int $id): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/servicereport.pdf.php?id=' . $id;
    }

    public function renderPdf(): string
    {
        return PdfRenderer::renderHtmlToPdf(TemplateRenderer::getInstance()->render(
            '@grcmanager/pdf/service_report.html.twig',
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
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        return self::isModuleEnabled() && $item instanceof ServiceAgreement ? self::agreementTab($item) : '';
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        return $item instanceof ServiceAgreement
            && self::showAgreementTab($item, '@grcmanager/tabs/service_agreement_reports.html.twig', 'period_end');
    }

    public function rawSearchOptions()
    {
        return self::listOptions([
            3 => ['period_start', __('Start of the period', 'grcmanager'), 'date'],
            4 => ['period_end', __('End of the period', 'grcmanager'), 'date'],
            5 => ['date_issued', __('Issued on', 'grcmanager'), 'datetime'],
            6 => ['date_mod', __('Last update'), 'datetime'],
        ]);
    }
}
