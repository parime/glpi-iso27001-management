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

use GlpiPlugin\Grcmanager\DataDisclosure;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\SubProcessor;

/**
 * Issue #1899 : registre des communications de données à des tiers et aux autorités, sous-page de la
 * rubrique « Vie privée (RGPD) » (la sixième, sept au plus), aide de la page et cadre de preuve sur la
 * mesure A.5.34.
 */
final class DataDisclosureFeature implements MenuPagesProvider, PageHelpProvider, ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            ProcessingActivity::class => [
                DataDisclosure::class => [
                    'after'            => SubProcessor::class,
                    'card_title'       => _n('Data disclosure', 'Data disclosures', 2, 'grcmanager'),
                    'card_description' => __(
                        'Personal data actually sent to a third party or an authority: to whom, when, why, and '
                            . 'who decided.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'datadisclosure' => [
                'purpose'   => __(
                    'Keeps a record of each one-off disclosure of personal data to a third party or an '
                        . 'authority: the recipient, the date, the data, the ground, the decision, and whether '
                        . 'the people concerned and the customer were informed. Usual recipients stay in the '
                        . 'record of processing activities.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Record the request when it arrives, even if you refuse it. Have it examined by the DPO, '
                        . 'enter the decision, then the date of the disclosure. Attach the request in the '
                        . 'Documents tab. The page reports what is missing; it never says whether a disclosure '
                        . 'is lawful.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO/IEC 27701, objectives A.1.5 and A.2.5; ISO/IEC 27001, control A.5.34',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return _n('Data disclosure', 'Data disclosures', 2, 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_data_disclosure_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return DataDisclosure::evidence($code);
    }
}
