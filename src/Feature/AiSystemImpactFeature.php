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

use GlpiPlugin\Grcmanager\AiSystemImpact;

/**
 * Issue #1889 : évaluations d'impact des systèmes d'IA. Aide des deux onglets de la fiche (aucune entrée de
 * menu) et cadre de preuve de la mesure A.5.34, à laquelle le plugin relie l'article 27 de l'AI Act et le
 * groupe A.5 d'ISO/IEC 42001.
 */
final class AiSystemImpactFeature implements PageHelpProvider, ControlEvidenceProvider
{
    public static function pageHelp(): array
    {
        $expected = __(
            'Answer the questions before the first use, choose the conclusion yourself, then approve: a PDF of the '
                . 'version is kept with its fingerprint. Go back to it when the use of the system changes, and at '
                . 'each review. Nothing is computed from the answers and nothing is sent to anyone.',
            'grcmanager'
        );

        return [
            'aisystemimpactfria' => [
                'purpose'   => __(
                    'Describes how the AI system may affect the fundamental rights of people. The AI Act requires '
                        . 'it from public bodies, from private entities providing public services and from the '
                        . 'deployers of credit scoring or life and health insurance pricing systems, when the '
                        . 'system is at high risk under Annex III. If you are not concerned, record it here with '
                        . 'your reasons.',
                    'grcmanager'
                ),
                'expected'  => $expected,
                'reference' => __('Regulation (EU) 2024/1689, article 27', 'grcmanager'),
            ],
            'aisystemimpactiso'  => [
                'purpose'   => __(
                    'Describes the effects the AI system may have on people, groups and society, and what you do '
                        . 'about them. It concerns every AI system of the management system, high risk or not.',
                    'grcmanager'
                ),
                'expected'  => $expected,
                'reference' => 'ISO/IEC 42001, 6.1.4, 8.4, A.5',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return AiSystemImpact::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_ai_system_impact_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return AiSystemImpact::evidence($code);
    }
}
