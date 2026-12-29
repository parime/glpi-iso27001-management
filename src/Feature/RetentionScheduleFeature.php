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

namespace GlpiPlugin\Grcmanager\Feature;

use GlpiPlugin\Grcmanager\DataSubjectRequest;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\RetentionRule;

/**
 * Issue #1907 : durées de conservation et données GLPI à échéance, sous-page de la rubrique « Vie privée
 * (RGPD) », aide de la page et cadre de preuve sur la mesure A.5.34.
 */
final class RetentionScheduleFeature implements MenuPagesProvider, PageHelpProvider, ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            ProcessingActivity::class => [
                RetentionRule::class => [
                    'after'            => DataSubjectRequest::class,
                    'card_title'       => _n('Data retention period', 'Data retention periods', 2, 'grcmanager'),
                    'card_description' => __(
                        'How long each category of data is kept and why, and the GLPI data past its retention period.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'retentionrule' => [
                'purpose'   => __(
                    'Shows how long each category of personal data is kept, the text that justifies it, and the GLPI '
                        . 'data past this period: closed tickets, disabled accounts, documents of a heading.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Set and validate the periods in the plugin configuration, link them to the processing '
                        . 'activities, then open the list of each line. Record an exception for the data you must '
                        . 'keep longer. Nothing is erased automatically: a disposal is prepared, checked and '
                        . 'confirmed.',
                    'grcmanager'
                ),
                'reference' => __('GDPR, article 5.1.e; ISO/IEC 27001, control A.5.34', 'grcmanager'),
            ],
            // Lot 2.
            'retentiondisposal' => [
                'purpose'   => __(
                    'Preview, then report, of a disposal of data past their retention period: documents moved to '
                        . 'the trash, disabled accounts anonymized.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Check each item, its due date and the items kept with the reason, then confirm within the hour. '
                        . 'Only this exact list is handled: an item changed since the preview is left out. The report '
                        . 'keeps the technical identifiers, never the names. An account that approved or decided '
                        . 'is kept; one that only appears in acknowledgements or trainings is not: its lines stay, '
                        . 'its name disappears. The 90 days of the control measure are a choice of GRC Manager, '
                        . 'not a rule of the GDPR. Uninstalling the plugin deletes the reports: print them or save '
                        . 'them as PDF first.',
                    'grcmanager'
                ),
                'reference' => __('GDPR, article 5.1.e; ISO/IEC 27001, control A.5.34', 'grcmanager'),
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return _n('Data retention period', 'Data retention periods', 2, 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_retention_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return RetentionRule::evidence($code);
    }
}
