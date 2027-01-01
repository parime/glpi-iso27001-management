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

use GlpiPlugin\Grcmanager\DataBreach;
use GlpiPlugin\Grcmanager\DataDisclosure;
use GlpiPlugin\Grcmanager\DataSubjectRequest;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Referentials;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\SubProcessor;
use GlpiPlugin\Grcmanager\TransferAssessment;

/**
 * Issue #1038 : la vie privée (RGPD), rubrique du DPO : registre des traitements, demandes
 * d'exercice des droits et violations de données (droit dédié plugin_grcmanager_gdpr).
 */
final class PrivacySection extends AbstractSection
{
    public static function parent(): string
    {
        return ProcessingActivity::class;
    }

    public static function after(): string
    {
        return Referentials::class;
    }

    public static function title(): string
    {
        return __('Privacy (GDPR)', 'grcmanager');
    }

    public static function hub(): bool
    {
        return true;
    }

    public static function description(): string
    {
        return __(
            'Personal data: the record of processing activities, the requests from the people concerned and the '
                . 'data breaches.',
            'grcmanager'
        );
    }

    public static function todoSources(): array
    {
        return ['data_subject_request', 'data_breach', 'dpo_opinion'];
    }

    public static function pages(): array
    {
        return [
            DataSubjectRequest::class,
            // Issue #620 : registre des violations de données personnelles.
            DataBreach::class,
        ];
    }

    /** Issue #1949 : la barre d'onglets tient sur une ligne à 1280 px de large. */
    public static function tabLabels(): array
    {
        return [
            ProcessingActivity::class => _x('tab', 'Processing', 'grcmanager'),
            DataSubjectRequest::class => _x('tab', 'Rights requests', 'grcmanager'),
            RetentionRule::class      => _x('tab', 'Retention', 'grcmanager'),
            DataBreach::class         => _x('tab', 'Breaches', 'grcmanager'),
            TransferAssessment::class => _x('tab', 'Transfers', 'grcmanager'),
            SubProcessor::class       => _x('tab', 'Sub-processors', 'grcmanager'),
            DataDisclosure::class     => _x('tab', 'Data disclosures', 'grcmanager'),
        ];
    }

    /** Issue #2058 : norme dont le responsable est affiché en tête de la rubrique. */
    public static function standards(): array
    {
        return [StandardRules::GDPR];
    }
}
