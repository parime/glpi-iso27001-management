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

use GlpiPlugin\Grcmanager\DataBreach;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\SubProcessor;
use GlpiPlugin\Grcmanager\TransferAssessment;

/**
 * Issue #615 : évaluations des transferts hors EEE et sous-traitants ultérieurs, sous-pages de la
 * rubrique « Vie privée (RGPD) », après le registre des violations ; aides des deux pages ; cadre
 * de preuve sur la mesure A.5.34 (vie privée et protection des données personnelles). Les
 * sous-traitants ultérieurs d'un fournisseur sont aussi dans l'onglet « Sécurité » de sa fiche.
 */
final class DataTransferFeature implements MenuPagesProvider, PageHelpProvider, ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            ProcessingActivity::class => [
                TransferAssessment::class => [
                    'after'            => DataBreach::class,
                    'card_title'       => __('Transfers outside the EEA', 'grcmanager'),
                    'card_description' => __(
                        'Transfer impact assessments: country, transfer tool, supplementary measures, conclusion '
                            . 'and review.',
                        'grcmanager'
                    ),
                ],
                SubProcessor::class => [
                    'after'            => TransferAssessment::class,
                    'card_title'       => _n('Sub-processor', 'Sub-processors', 2, 'grcmanager'),
                    'card_description' => __(
                        'The sub-processors of each supplier, their countries and the changes to examine.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'transferassessment' => [
                'purpose'   => __(
                    'Records the assessment of each transfer of personal data outside the European Economic Area: '
                        . 'the processing activity and the recipient, the country, the transfer tool (adequacy '
                        . 'decision, standard contractual clauses, binding corporate rules, derogation), the '
                        . 'laws and practices of the country, the supplementary measures and the conclusion.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Assess every transfer flagged below, attach the signed clauses and the legal analysis in '
                        . 'the Documents tab, and review each assessment at least once a year. The list of '
                        . 'adequacy decisions is dated: check it against the page of the European Commission.',
                    'grcmanager'
                ),
                'reference' => __('GDPR, articles 28 and 44 to 49; ISO/IEC 27001, control A.5.34', 'grcmanager'),
            ],
            'subprocessor' => [
                'purpose'   => __(
                    'Lists the sub-processors used by your suppliers (the processors), with the service, the '
                        . 'countries where the data are processed and stored, the authorisation given and the '
                        . 'date you were informed of the change.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Record each sub-processor announced by a supplier, decide whether you accept it, and '
                        . 'assess the transfer when it processes or stores data outside the EEA in a country '
                        . 'without an adequacy decision.',
                    'grcmanager'
                ),
                'reference' => __('GDPR, article 28.2 and 28.4', 'grcmanager'),
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return __('Transfers outside the EEA', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_data_transfer_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return TransferAssessment::evidence($code);
    }
}
