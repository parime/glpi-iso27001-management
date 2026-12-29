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

use GlpiPlugin\Grcmanager\Install\SupplierQuestionnaireTables as Tables;
use GlpiPlugin\Grcmanager\Services\Risk\InfrastructureRiskCatalog;
use GlpiPlugin\Grcmanager\Services\Risk\WeightedQuestionnaire;
use GlpiPlugin\Grcmanager\Services\Standard\IntegrityQuestionnaire;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Session;

/**
 * Issue #1881 : partie commune des deux pages de la rubrique « Anticorruption » : exigences d'ISO 37001
 * et mesures de l'article 17 de la loi Sapin II. En plus des exigences évaluées (StandardRequirements),
 * chaque page mène aux registres existants : risques types de corruption, évaluation d'intégrité des
 * tiers, formations, et objets rattachés à la norme (onglet « Normes » de leur fiche). Rien n'est
 * dupliqué, et rien n'est dit des alertes : ni leur nombre, ni leur existence.
 */
abstract class AntiBriberyRequirements extends StandardRequirements
{
    public const RIGHTNAME = SectionRights::ANTIBRIBERY;

    /** Classes rattachables à une norme (ItemStandard) montrées sur la page. */
    private const LINKED = [
        Policy::class, ComplianceObligation::class, Audit::class, Nonconformity::class, ManagementReview::class,
    ];

    /** L'une des deux normes de la rubrique est-elle active et accessible à la session ? */
    public static function hasStandard(): bool
    {
        return StandardRights::has(StandardRules::ISO37001) || StandardRights::has(StandardRules::SAPIN2);
    }

    public static function data(mixed $selected = null): array
    {
        return parent::data($selected) + [
            'resources'                => self::resources(),
            'can_create_questionnaire' => self::canCreateQuestionnaire() && self::questionnaireId() === 0,
        ];
    }

    /** @param array<string, mixed> $post */
    public static function handle(array $post): string
    {
        if (!isset($post['create_questionnaire'])) {
            return parent::handle($post);
        }
        $id = self::createQuestionnaire();
        if ($id === 0) {
            Session::addMessageAfterRedirect(
                htmlescape(__('The integrity questionnaire could not be created.', 'grcmanager')),
                false,
                ERROR
            );

            return static::getSearchURL();
        }
        Session::addMessageAfterRedirect(
            htmlescape(__('Integrity questionnaire created: review its questions before use.', 'grcmanager'))
        );

        return SupplierQuestionnaireTemplate::getFormURLWithID($id);
    }

    /**
     * Registres où travailler, seulement ceux que la session peut ouvrir ; « count » est null quand il
     * n'y a rien à compter.
     *
     * @return list<array{label: string, icon: string, url: string, count: int|null}>
     */
    private static function resources(): array
    {
        $resources = [];
        if (RiskCatalog::canView()) {
            $keys = InfrastructureRiskCatalog::keysOf(InfrastructureRiskCatalog::GROUP_BRIBERY);
            $resources[] = [
                'label' => __('Typical corruption risks added to the risk register', 'grcmanager'),
                'icon'  => 'ti ti-alert-triangle',
                'url'   => RiskCatalog::getSearchURL() . '#grc-risk-group-' . InfrastructureRiskCatalog::GROUP_BRIBERY,
                'count' => count(array_intersect_key(RiskCatalog::importedRisks(), array_flip($keys))),
            ];
        }
        if (SupplierRisk::canView()) {
            $templateId = self::questionnaireId();
            $resources[] = [
                'label' => $templateId > 0
                    ? __('Integrity questionnaire for third parties', 'grcmanager')
                    : SupplierRisk::getTypeName(Session::getPluralNumber()),
                'icon'  => SupplierRisk::getIcon(),
                'url'   => $templateId > 0
                    ? SupplierQuestionnaireTemplate::getFormURLWithID($templateId) : SupplierRisk::getSearchURL(),
                'count' => null,
            ];
        }
        if (Training::canView()) {
            $resources[] = [
                'label' => Training::getTypeName(Session::getPluralNumber()),
                'icon'  => Training::getIcon(),
                'url'   => Training::getSearchURL(),
                'count' => null,
            ];
        }
        foreach (self::LINKED as $class) {
            if ((bool) $class::canView()) {
                $table = $class::getTable();
                $resources[] = [
                    'label' => $class::getTypeName(Session::getPluralNumber()),
                    'icon'  => $class::getIcon(),
                    'url'   => $class::getSearchURL(),
                    'count' => countElementsInTable($table, array_merge(
                        ItemStandard::perimeter($class, $table),
                        ItemStandard::linkedTo($class, $table, static::activeStandard())
                    )),
                ];
            }
        }

        return $resources;
    }

    private static function canCreateQuestionnaire(): bool
    {
        return static::canUpdate() && (bool) SupplierQuestionnaireTemplate::canCreate();
    }

    /** Modèle d'intégrité déjà créé et visible de la session, 0 sinon. */
    public static function questionnaireId(): int
    {
        global $DB;

        $table = Tables::TEMPLATES;
        $row = $DB->request([
            'SELECT'     => [$table . '.id'],
            'FROM'       => $table,
            'INNER JOIN' => [Tables::QUESTIONS => ['FKEY' => [
                Tables::QUESTIONS => Tables::TEMPLATE_FK,
                $table            => 'id',
            ]]],
            'WHERE'      => array_merge(
                [Tables::QUESTIONS . '.code' => IntegrityQuestionnaire::MARKER],
                EntityPerimeter::criteria($table)
            ),
            'ORDER'      => [$table . '.id'],
            'LIMIT'      => 1,
        ])->current();

        return (int) ($row['id'] ?? 0);
    }

    /**
     * Crée le modèle dans l'entité active, avec le droit des fournisseurs ; retourne celui qui existe
     * déjà le cas échéant, 0 en cas de refus.
     */
    public static function createQuestionnaire(): int
    {
        global $DB;

        if (!self::canCreateQuestionnaire()) {
            return 0;
        }
        $existing = self::questionnaireId();
        if ($existing > 0) {
            return $existing;
        }
        $templateId = (int) (new SupplierQuestionnaireTemplate())->add([
            'name'      => __('Integrity of a third party (anti-corruption)', 'grcmanager'),
            'domain'    => WeightedQuestionnaire::DOMAIN_OTHER,
            'is_active' => 1,
            'comment'   => __(
                'Starting point written by GRC Manager, to adapt to your risks. The score never decides for '
                    . 'you: a person examines the answers and concludes.',
                'grcmanager'
            ),
        ]);
        if ($templateId <= 0) {
            return 0;
        }
        $texts = self::questions();
        $now = date('Y-m-d H:i:s');
        $position = 0;
        foreach (IntegrityQuestionnaire::QUESTIONS as $code => [$expected, $weight, $evidence]) {
            $position += 10;
            $DB->insert(Tables::QUESTIONS, [
                Tables::TEMPLATE_FK => $templateId,
                'code'              => $code,
                'question'          => $texts[$code],
                'guidance'          => '',
                'answer_type'       => WeightedQuestionnaire::TYPE_YES_NO,
                'expected_answer'   => $expected,
                'weight'            => $weight,
                'requires_evidence' => $evidence ? 1 : 0,
                'position'          => $position,
                'date_creation'     => $now,
                'date_mod'          => $now,
            ]);
        }

        return $templateId;
    }

    /** @return array<string, string> */
    public static function questions(): array
    {
        return [
            IntegrityQuestionnaire::MARKER => __(
                'Do you have a code of conduct or an anti-corruption policy known to your staff?',
                'grcmanager'
            ),
            'INTEGRITY02'                  => __(
                'Can you name the people who ultimately own or control your company?',
                'grcmanager'
            ),
            'INTEGRITY03'                  => __(
                'In the last five years, has your company or one of its managers been sanctioned for '
                    . 'corruption, influence peddling or fraud?',
                'grcmanager'
            ),
            'INTEGRITY04'                  => __(
                'Is a public official, or someone close to one, among your owners or managers?',
                'grcmanager'
            ),
            'INTEGRITY05'                  => __(
                'Will you use an agent, an intermediary or a subcontractor for our contract?',
                'grcmanager'
            ),
            'INTEGRITY06'                  => __(
                'Do you train the staff most exposed to corruption risks?',
                'grcmanager'
            ),
            'INTEGRITY07'                  => __(
                'Can your staff report a concern in confidence, without fear of retaliation?',
                'grcmanager'
            ),
            'INTEGRITY08'                  => __(
                'Will all payments go to an account in the name of your company, in the country where it is '
                    . 'established or where the work is done?',
                'grcmanager'
            ),
            'INTEGRITY09'                  => __(
                'Do you accept an anti-corruption clause that allows the contract to be ended?',
                'grcmanager'
            ),
        ];
    }
}
