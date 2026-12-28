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

use GlpiPlugin\Grcmanager\LegitimateInterest;

/**
 * Issue #1898 : analyses d'intérêt légitime. Aide de l'onglet de la fiche du traitement (aucune entrée de
 * menu) et cadre de preuve de la mesure A.5.34, à laquelle renvoie aussi le thème A.1.2 d'ISO/IEC 27701.
 */
final class LegitimateInterestFeature implements PageHelpProvider, ControlEvidenceProvider
{
    public static function pageHelp(): array
    {
        return [
            'legitimateinterest' => [
                'purpose'   => __(
                    'Justifies the legal basis "legitimate interests" of this processing activity: is the '
                        . 'interest legitimate, is the processing necessary, and do the rights of the people '
                        . 'concerned not outweigh it?',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Answer the questions before the processing starts, ask for the opinion of the DPO, choose '
                        . 'the conclusion yourself, then approve. If the answer to one step is no, choose '
                        . 'another legal basis or give up the processing. Go back to it at each review of the '
                        . 'processing activity.',
                    'grcmanager'
                ),
                'reference' => __('GDPR, articles 5.2, 6.1.f and 21; ISO/IEC 27701, A.1.2', 'grcmanager'),
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return LegitimateInterest::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_legitimate_interest_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return LegitimateInterest::evidence($code);
    }
}
