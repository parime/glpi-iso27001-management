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

use GlpiPlugin\Grcmanager\AiSystemObligation;

/**
 * Issue #1890 : obligations AI Act des systèmes d'IA à haut risque. Aide de l'onglet de la fiche (aucune entrée
 * de menu) et cadre de preuve de la mesure A.5.31 (exigences légales et réglementaires).
 */
final class AiSystemObligationFeature implements PageHelpProvider, ControlEvidenceProvider
{
    public static function pageHelp(): array
    {
        return [
            'aisystemobligation' => [
                'purpose'   => __(
                    'Follows what the AI Act asks for this high-risk system, as a provider and as a deployer. For each '
                        . 'obligation: status, owner, due date, evidence and reasons. What GRC already follows '
                        . 'elsewhere (training, serious incidents, impact assessments, suppliers) is a link, not '
                        . 'a second entry.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Say why the system is high risk, check your roles, then handle the obligations one by one. You '
                        . 'decide each status and give your reasons: nothing is concluded for you and nothing is sent '
                        . 'to the authorities. An owner sees the open obligations in My GRC space.',
                    'grcmanager'
                ),
                'reference' => __(
                    'Regulation (EU) 2024/1689, articles 4, 9 to 20, 25 to 27, 43, 47 to 50, 72, 73 and 86',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return __('AI Act obligations of high-risk AI systems', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_ai_system_obligation_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return AiSystemObligation::evidence($code);
    }
}
