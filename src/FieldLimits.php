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
use GlpiPlugin\Grcmanager\Services\Input\ColumnLimits;
use Session;

/**
 * Saisie qui ne tient pas dans sa colonne : sans ce contrôle, MariaDB refuse l'enregistrement et la personne
 * voit « Une erreur inattendue est survenue », toute sa saisie perdue. Contrôle commun à tous les types du
 * plugin, posé comme RequiredField sur les rappels de GLPI, après les règles propres au type.
 *
 * - Texte trop long (un paragraphe collé dans un titre) : coupé, avec un avertissement qui nomme le champ.
 * - Nombre hors des bornes de la colonne, ou date impossible (année à cinq chiffres) : refusé, avec un message.
 *   Un nombre ou une date modifiés en silence seraient faux.
 * - Tâche planifiée : personne ne lit le message. Le texte est coupé, la valeur impossible est retirée.
 */
final class FieldLimits
{
    /** Types sans titre à vérifier (absents de RequiredField), dont des textes sont saisis ou reçus. */
    public const OTHER_TYPES = [
        AiSystemImpact::class,
        ApplicationSecurity::class,
        AuditEvidenceRequest::class,
        BreachExposure::class,
        BusinessImpact::class,
        BusinessProcessRecovery::class,
        CanonicalProduct::class,
        CompetenceDeclaration::class,
        ConnectorAlert::class,
        ControlAutoTest::class,
        ControlTest::class,
        CpeReference::class,
        CrisisExercise::class,
        CrowdStrikeFalconAlert::class,
        CustomRequirement::class,
        DoraArrangement::class,
        DoraFunction::class,
        DoraProvider::class,
        Dpia::class,
        EsetProtectAlert::class,
        Evidence::class,
        EvidenceSource::class,
        IsmsCommunicationOccurrence::class,
        IsmsRequirement::class,
        LegitimateInterest::class,
        ObjectiveMeasurement::class,
        OfficialContactNotification::class,
        PersonnelCompliance::class,
        PhysicalSecurityAssessment::class,
        PolicyConsultation::class,
        PolicyVersion::class,
        ProductAlias::class,
        RecoveryResource::class,
        RegulatoryFeedItem::class,
        ReleaseValidation::class,
        RiskReview::class,
        SecurityIncidentAction::class,
        SecurityIncidentCve::class,
        SecurityIncidentIoc::class,
        SentinelOneAlert::class,
        ServiceStatus::class,
        SophosCentralAlert::class,
        SupplierCertification::class,
        SupplierQualityEvaluation::class,
        TrendVisionOneAlert::class,
    ];

    /**
     * @param array<string, mixed> $hooks $PLUGIN_HOOKS
     */
    public static function register(array &$hooks): void
    {
        foreach (self::types() as $itemtype) {
            $hooks[Hooks::POST_PREPAREADD]['grcmanager'][$itemtype] = [self::class, 'checkAdd'];
            $hooks[Hooks::POST_PREPAREUPDATE]['grcmanager'][$itemtype] = [self::class, 'checkUpdate'];
        }
    }

    /** @return list<class-string<CommonDBTM>> */
    public static function types(): array
    {
        return array_values(array_unique([
            ...array_keys(RequiredField::ENTERED), ...array_keys(RequiredField::COMPLETED), ...self::OTHER_TYPES,
        ]));
    }

    public static function checkAdd(CommonDBTM $item): void
    {
        // Un seul rappel par type et par moment : celui du titre obligatoire passe d'abord.
        if (isset(RequiredField::COMPLETED[$item::class])) {
            RequiredField::checkAdd($item);
        }
        self::check($item);
    }

    public static function checkUpdate(CommonDBTM $item): void
    {
        if (isset(RequiredField::COMPLETED[$item::class])) {
            RequiredField::checkUpdate($item);
        }
        self::check($item);
    }

    /**
     * Textes coupés à la longueur de leur colonne, avec un avertissement. À appeler avant une recherche de
     * doublon : faite sur le texte entier, elle ne retrouve pas la fiche enregistrée avec le texte coupé.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function cutTexts(CommonDBTM $item, array $input): array
    {
        global $DB;

        foreach ($DB->listFields($item::getTable()) ?: [] as $field => $column) {
            $length = ColumnLimits::textLength((string) $column['Type']);
            $value = $input[$field] ?? null;
            if ($length !== null && is_scalar($value) && mb_strlen((string) $value) > $length) {
                $input[$field] = mb_substr((string) $value, 0, $length);
                self::warn($item, $field, $length);
            }
        }

        return $input;
    }

    private static function check(CommonDBTM $item): void
    {
        global $DB;

        if (!is_array($item->input)) {
            return;
        }
        $item->input = self::cutTexts($item, $item->input);
        $refused = [];
        foreach ($DB->listFields($item::getTable()) ?: [] as $field => $column) {
            $value = $item->input[$field] ?? null;
            if (!is_scalar($value) || is_bool($value)) {
                continue;
            }
            $type = (string) $column['Type'];
            if (!ColumnLimits::fits($type, (string) $value, self::server($type))) {
                unset($item->input[$field]);
                $refused[] = self::label($item, $field);
            }
        }
        if ($refused === [] || Session::isCron()) {
            return;
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('%s: this number is too large or this date does not exist. Nothing was saved.', 'grcmanager'),
            implode(', ', $refused)
        )), false, ERROR);
        $item->input = false;
    }

    /** Version de la base, lue une seule fois et seulement pour une colonne dont les bornes en dépendent. */
    private static function server(string $type): string
    {
        global $DB;

        static $version = null;

        return $type === 'timestamp' ? $version ??= (string) $DB->getVersion() : '';
    }

    private static function warn(CommonDBTM $item, string $field, int $length): void
    {
        if (Session::isCron()) {
            return;
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('%1$s: %2$d characters at most, the end of the text was cut.', 'grcmanager'),
            self::label($item, $field),
            $length
        )), false, WARNING);
    }

    /** Libellé du champ dans les listes ; à défaut, le nom du type. */
    private static function label(CommonDBTM $item, string $field): string
    {
        $option = $item->getSearchOptionByField('field', $field, $item::getTable());

        return (string) ($option['name'] ?? $item::getTypeName(1));
    }
}
