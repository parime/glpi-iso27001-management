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
use Glpi\Plugin\Hooks;
use PluginGrcmanagerSecurityIncident;
use Session;

/**
 * Information sans laquelle une fiche ne se retrouve plus (son titre, le plus souvent) : contrôle commun à
 * tous les types du plugin, posé sur les rappels de GLPI autour de add() et update(). Formulaire, action en
 * masse, import et API passent donc par la même règle.
 *
 * - Création sans cette information : refusée, avec un message et le champ en cause (FormErrors).
 * - Modification qui l'efface : refusée. Une fiche déjà enregistrée sans titre reste modifiable, et le contrôle
 *   de cohérence la signale (untitled()).
 * - Tâche planifiée : personne ne lit le message, et un refus perdrait l'information reçue. La fiche est
 *   créée avec un titre provisoire (placeholder()), et un titre existant n'est jamais effacé.
 *
 * Un type ajouté au plugin se range dans l'une des deux listes, ou dans celle des exceptions du test
 * RequiredFieldTest, avec sa raison.
 */
final class RequiredField
{
    /** Information saisie par la personne : vérifiée avant les règles propres au type. */
    public const ENTERED = [
        AccessReview::class => 'name',
        Accreditation::class => 'name',
        AiDataset::class => 'name',
        AiModel::class => 'name',
        AiSystem::class => 'name',
        Audit::class => 'title',
        BusinessData::class => 'name',
        BusinessProcess::class => 'name',
        BusinessProcessCategory::class => 'name',
        Competence::class => 'name',
        ComplianceObligation::class => 'title',
        ContinuityPlan::class => 'name',
        Control::class => 'code',
        CoverageRule::class => 'name',
        CraProduct::class => 'name',
        CrisisAlert::class => 'subject',
        CrisisCommunication::class => 'subject',
        CrisisMessageTemplate::class => 'name',
        CrisisScenario::class => 'name',
        CustomFramework::class => 'name',
        CustomerFeedback::class => 'name',
        CustomerQuestionnaire::class => 'name',
        DesignProject::class => 'name',
        DoraTest::class => 'name',
        DoraTlpt::class => 'name',
        EbiosFearedEvent::class => 'name',
        EbiosOperationalScenario::class => 'name',
        EbiosRiskSource::class => 'name',
        EbiosStrategicScenario::class => 'name',
        EbiosStudy::class => 'name',
        EbiosValue::class => 'name',
        EnergyAction::class => 'name',
        EnergyIndicator::class => 'name',
        EnergyUse::class => 'name',
        EntrustedProperty::class => 'name',
        EnvironmentalAspect::class => 'name',
        EnvironmentalEmergency::class => 'name',
        EnvironmentalIndicator::class => 'name',
        GrundschutzObject::class => 'name',
        Iec62443Zone::class => 'name',
        IsmsChange::class => 'name',
        IsmsCommunication::class => 'name',
        IsmsFunction::class => 'name',
        LossEvent::class => 'name',
        ManagementReview::class => 'title',
        ManagementReviewAction::class => 'description',
        NonconformingOutput::class => 'name',
        Nonconformity::class => 'title',
        Objective::class => 'title',
        OccupationalRisk::class => 'name',
        PhishingCampaign::class => 'name',
        Playbook::class => 'name',
        PlaybookStep::class => 'name',
        Policy::class => 'title',
        ProcessingActivity::class => 'name',
        QrqcBoard::class => 'name',
        QuestionnaireAnswer::class => 'name',
        RegulatoryChange::class => 'name',
        ReportedRisk::class => 'name',
        ResponsibilityActivity::class => 'name',
        RetentionRule::class => 'name',
        Risk::class => 'title',
        RiskCategory::class => 'name',
        RiskIndicator::class => 'name',
        ScanFolder::class => 'name',
        SecurityIncidentPlaybookTask::class => 'name',
        ServiceAgreement::class => 'name',
        SubProcessor::class => 'name',
        SupplierQuestionnaireTemplate::class => 'name',
        SupplierRisk::class => 'title',
        Training::class => 'title',
        TransferAssessment::class => 'name',
        TrustCenterToken::class => 'name',
        Waiver::class => 'name',
        WhistleblowReport::class => 'name',
        WorkIncident::class => 'name',
    ];

    /** Information que le type complète lui-même quand elle est vide : vérifiée après ses propres règles. */
    public const COMPLETED = [
        ComplianceEvent::class => 'name',
        ContextItem::class => 'name',
        DataBreach::class => 'name',
        DataDisclosure::class => 'name',
        DataSubjectRequest::class => 'name',
        EbiosStakeholder::class => 'name',
        EbiosSupport::class => 'name',
        EnergyConsumption::class => 'name',
        IsmsChangeTask::class => 'name',
        MaturityCampaign::class => 'name',
        NetworkFlow::class => 'name',
        PciTra::class => 'name',
        PluginGrcmanagerSecurityIncident::class => 'name',
        RegulatoryChangeTask::class => 'name',
        RiskTreatmentAction::class => 'description',
        ServiceReport::class => 'name',
        ServiceReview::class => 'name',
        SupplierEvaluation::class => 'name',
        TrustCenterItem::class => 'name',
    ];

    /** Types absents du contrôle de cohérence : leur existence même ne se lit que depuis leur écran. */
    private const DISCREET = [WhistleblowReport::class];

    /**
     * @param array<string, mixed> $hooks $PLUGIN_HOOKS
     */
    public static function register(array &$hooks): void
    {
        foreach (array_keys(self::ENTERED) as $itemtype) {
            $hooks[Hooks::PRE_ITEM_ADD]['grcmanager'][$itemtype] = [self::class, 'checkAdd'];
            $hooks[Hooks::PRE_ITEM_UPDATE]['grcmanager'][$itemtype] = [self::class, 'checkUpdate'];
        }
        foreach (array_keys(self::COMPLETED) as $itemtype) {
            $hooks[Hooks::POST_PREPAREADD]['grcmanager'][$itemtype] = [self::class, 'checkAdd'];
            $hooks[Hooks::POST_PREPAREUPDATE]['grcmanager'][$itemtype] = [self::class, 'checkUpdate'];
        }
    }

    public static function fieldOf(string $itemtype): ?string
    {
        return self::ENTERED[$itemtype] ?? self::COMPLETED[$itemtype] ?? null;
    }

    public static function checkAdd(CommonDBTM $item): void
    {
        $field = self::fieldOf($item::class);
        if (
            $field === null
            || !is_array($item->input)
            || !self::isBlank($item->input[$field] ?? null)
            || self::isNamedOtherwise($item->input)
        ) {
            return;
        }
        if (Session::isCron()) {
            $item->input[$field] = self::placeholder($item::class);

            return;
        }
        self::refuse($item, $field);
    }

    public static function checkUpdate(CommonDBTM $item): void
    {
        $field = self::fieldOf($item::class);
        if (
            $field === null
            || !is_array($item->input)
            || !array_key_exists($field, $item->input)
            || !self::isBlank($item->input[$field])
            || self::isBlank($item->fields[$field] ?? null)
            || self::isNamedOtherwise($item->fields)
        ) {
            return;
        }
        if (Session::isCron()) {
            unset($item->input[$field]);

            return;
        }
        self::refuse($item, $field);
    }

    /**
     * Titre repris d'un autre objet (ticket, signalement, projet...) par une création automatique : le texte
     * reçu ou, s'il est vide, un titre provisoire. La création n'échoue pas à cause de l'objet d'origine.
     */
    public static function orPlaceholder(string $text, string $itemtype): string
    {
        return self::isBlank($text) ? self::placeholder($itemtype) : $text;
    }

    /**
     * Fiches sans titre que la personne peut lire, pour le contrôle de cohérence.
     *
     * @return list<array{itemtype: class-string<CommonDBTM>, id: int}>|null null si aucun registre n'est lisible
     */
    public static function untitled(): ?array
    {
        global $DB;

        $found = null;
        foreach (self::ENTERED + self::COMPLETED as $itemtype => $field) {
            if (in_array($itemtype, self::DISCREET, true) || !$itemtype::canView()) {
                continue;
            }
            $found ??= [];
            $table = $itemtype::getTable();
            $rows = [];
            $empty = ['OR' => [[$field => ''], [$field => null]]];
            foreach ($DB->request(['FROM' => $table, 'WHERE' => $empty]) as $row) {
                if (!self::isNamedOtherwise($row) && (int) ($row['is_deleted'] ?? 0) === 0) {
                    $rows[] = $row;
                }
            }
            $item = $rows === [] ? null : getItemForItemtype($itemtype);
            if (!$item instanceof CommonDBTM) {
                continue;
            }
            foreach (EntityPerimeter::readableRows($item, $rows) as $row) {
                $found[] = ['itemtype' => $itemtype, 'id' => (int) $row['id']];
            }
        }

        return $found;
    }

    private static function placeholder(string $itemtype): string
    {
        return sprintf(__('%s without a title', 'grcmanager'), $itemtype::getTypeName(1));
    }

    private static function isBlank(mixed $value): bool
    {
        // Espaces insécables et caractères sans largeur compris : ils ne se voient pas davantage.
        return !is_scalar($value) || preg_replace('/[\s\p{Z}\p{Cf}]+/u', '', (string) $value) === '';
    }

    /**
     * Fiche fournie par le plugin : son libellé traduit s'affiche tant que la personne n'en saisit pas un.
     *
     * @param array<string, mixed> $values
     */
    private static function isNamedOtherwise(array $values): bool
    {
        return !self::isBlank($values['default_key'] ?? '');
    }

    private static function refuse(CommonDBTM $item, string $field): void
    {
        // Bouton du formulaire, transmis par GLPI ou lu dans l'envoi quand la page choisit elle-même les champs.
        $fromForm = isset($item->input['_add']) || isset($item->input['_update'])
            || isset($_POST['add']) || isset($_POST['update']);
        $message = sprintf(
            __('%1$s: the field "%2$s" is required. Nothing was saved.', 'grcmanager'),
            $item::getTypeName(1),
            self::label($field)
        );
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
        if ($fromForm) {
            FormErrors::add($field, __('This field is required.', 'grcmanager'));
        }
        // GLPI proposerait sinon la saisie refusée d'une fiche existante dans le prochain formulaire de création.
        if (isset($item->input['_update'])) {
            unset($_SESSION['saveInput'][$item::class]);
        }
        $item->input = false;
    }

    private static function label(string $field): string
    {
        return match ($field) {
            'title'       => __('Title', 'grcmanager'),
            'code'        => __('Code', 'grcmanager'),
            'subject'     => __('Subject', 'grcmanager'),
            'description' => __('Description'),
            default       => __('Name'),
        };
    }
}
