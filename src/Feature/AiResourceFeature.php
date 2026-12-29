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

use GlpiPlugin\Grcmanager\AiDataset;
use GlpiPlugin\Grcmanager\AiModel;
use GlpiPlugin\Grcmanager\AiSystemResource;
use GlpiPlugin\Grcmanager\AiToolUsage;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1892 : modèles et jeux de données des systèmes d'IA. Deux vues du groupe d'onglets « Intelligence
 * artificielle » de la rubrique « Réglementations » (aucune entrée de menu de plus), absentes quand le
 * registre des systèmes d'IA l'est ; aides ; preuve en nombres sur trois mesures.
 *
 * Numéros de mesures de l'ISO/IEC 42001 lus sur deux pages publiques, sans rien reprendre de la norme :
 * https://docs.modulos.ai/frameworks/iso-42001/annexes-a-d et
 * https://riskprofs.com/iso-42001-annex-a-controls-list/.
 */
final class AiResourceFeature implements MenuPagesProvider, PageHelpProvider, ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        $group = [
            'tab_group'      => AiSystemFeature::aiGroup()['label'],
            'tab_group_icon' => AiSystemFeature::aiGroup()['icon'],
        ];

        return [
            Referentials::class => [
                AiModel::class   => $group + [
                    'after'            => AiToolUsage::class,
                    'card_title'       => AiModel::getTypeName(2),
                    'card_description' => __(
                        'The models behind your AI systems: origin, licence, versions, verification and validation.',
                        'grcmanager'
                    ),
                ],
                AiDataset::class => $group + [
                    'after'            => AiModel::class,
                    'card_title'       => AiDataset::getTypeName(2),
                    'card_description' => __(
                        'The data your AI systems learn from or work on: provenance, personal data, quality and '
                            . 'bias checks.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'aimodel'        => [
                'purpose'   => __(
                    'Lists the models behind your AI systems: bought, developed in house or published by a third '
                        . 'party. The same model can serve several systems. The box at the top shows the versions '
                        . 'that have no favourable validation yet.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Add each model with its origin and licence, attach its documents, then record its versions and '
                        . 'their validation in the "Versions and validations" tab. Link it to a system from the '
                        . 'sheet of the AI system.',
                    'grcmanager'
                ),
                'reference' => 'ISO/IEC 42001, A.4.4, A.6.2.4',
            ],
            'aimodelversion' => [
                'purpose'   => __(
                    'Keeps the versions of the model and the proof that each one was checked. A verification '
                        . 'compares the model with what was asked; a validation says whether it fits the intended '
                        . 'use.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Add a version, then record its verification and its validation with the criteria and the result. '
                        . 'A result is signed with your name and can no longer be changed or deleted: to correct '
                        . 'it, record a new one, the most recent counts.',
                    'grcmanager'
                ),
                'reference' => 'ISO/IEC 42001, A.6.2.4',
            ],
            'aidataset'      => [
                'purpose'   => __(
                    'Lists the data used to train, test or run your AI systems: where it comes from, whether it '
                        . 'contains personal data, and the quality and bias checks done. The same dataset can serve '
                        . 'several systems.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Add each dataset, describe its provenance and write down only the checks really done, with '
                        . 'their date. With personal data, link it to the record of processing, which holds the '
                        . 'legal basis. Link it to a system from the sheet of the AI system.',
                    'grcmanager'
                ),
                'reference' => 'ISO/IEC 42001, A.4.3, A.7.4, A.7.5',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return AiSystemResource::getTypeName();
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_ai_resource_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return AiSystemResource::evidence($code);
    }
}
