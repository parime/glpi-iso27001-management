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

namespace GlpiPlugin\Grcmanager\Navigation\Section;

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\CustomerFeedback;
use GlpiPlugin\Grcmanager\DesignProject;
use GlpiPlugin\Grcmanager\EntrustedProperty;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\NonconformingOutput;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\SupplierQualityEvaluation;

/**
 * Issue #1507 : rubrique « Qualité (ISO 9001) » du menu GRC, sous son propre droit
 * (SectionRights::QUALITY). Elle n'apparaît que si ISO 9001 est active et que le profil y a accès
 * (canView() de ses écrans, Iso9001ScopedTrait).
 *
 * Lot 4 : équipements de surveillance et de mesure (page parente). Les lots suivants y ajoutent
 * leurs écrans (éléments de sortie non conformes, satisfaction du client) par pages() ou par leur
 * descripteur (MenuPagesProvider).
 *
 * Lot 5 : avec les éléments de sortie non conformes (NonconformingOutputFeature), la rubrique a
 * plusieurs écrans : page d'accueil (hub()) avec sa description.
 *
 * Issue #1690 : conception et développement (DesignProjectFeature).
 */
final class QualitySection extends AbstractSection
{
    public static function parent(): string
    {
        return CalibrationPlan::class;
    }

    public static function after(): string
    {
        return PrivacySection::parent();
    }

    public static function title(): string
    {
        return __('Quality (ISO 9001)', 'grcmanager');
    }

    public static function hub(): bool
    {
        return true;
    }

    public static function description(): string
    {
        return __(
            'Quality management (ISO 9001): measuring equipment and its calibration, nonconforming products '
                . 'and services and the decisions taken on them, customer satisfaction, design and development '
                . 'of products and services.',
            'grcmanager'
        );
    }

    /**
     * Norme inactive : la rubrique sort du menu (aucune entrée, aucune page proposée), au lieu d'une
     * entrée qui mènerait à un refus.
     */
    public static function enabled(): bool
    {
        return ActiveStandards::isActive(StandardRules::ISO9001);
    }

    /** Issue #1949 : la barre d'onglets tient sur une ligne à 1280 px de large. */
    public static function tabLabels(): array
    {
        return [
            CalibrationPlan::class           => _x('tab', 'Measuring equipment', 'grcmanager'),
            CustomerFeedback::class          => _x('tab', 'Customer satisfaction', 'grcmanager'),
            DesignProject::class             => _x('tab', 'Design', 'grcmanager'),
            EntrustedProperty::class         => _x('tab', 'Entrusted property', 'grcmanager'),
            NonconformingOutput::class       => _x('tab', 'Nonconforming outputs', 'grcmanager'),
            SupplierQualityEvaluation::class => _x('tab', 'Supplier quality', 'grcmanager'),
        ];
    }

    /** Issue #2058 : norme dont le responsable est affiché en tête de la rubrique. */
    public static function standards(): array
    {
        return [StandardRules::ISO9001];
    }
}
