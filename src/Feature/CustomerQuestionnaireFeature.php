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

use GlpiPlugin\Grcmanager\ApprovedApplication;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\QuestionnaireAnswer;

/**
 * Issue #544 : réponses aux questionnaires de sécurité des clients. Une seule sous-page de la
 * rubrique « Politiques et procédures » (classe parente Policy), après les applications approuvées :
 * la bibliothèque des réponses, d'où l'on passe aux questionnaires des clients (même onglet).
 * Aide des trois écrans : bibliothèque, questionnaires des clients, réponses d'un questionnaire.
 */
final class CustomerQuestionnaireFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            Policy::class => [
                QuestionnaireAnswer::class => [
                    'after'            => ApprovedApplication::class,
                    'card_title'       => __('Questionnaire answers', 'grcmanager'),
                    'card_description' => __(
                        'Validated answers to the security questionnaires sent by your customers, linked to '
                            . 'controls, policies and evidence; import a customer questionnaire and export it filled '
                            . 'in.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        $reference = __('ISO/IEC 27001, controls A.5.31 and A.5.37; ISO/IEC 27001, clause 7.5', 'grcmanager');

        return [
            'questionnaireanswer'         => [
                'purpose'   => __(
                    'Keeps the answers you give to the security questionnaires of your customers: one validated '
                        . 'text per subject, with its owner, its version and its next review, linked to the '
                        . 'controls of the SoA, the policies and the evidence that support it. An answer whose '
                        . 'evidence has expired is flagged.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Write each answer once, add keywords (for example "encryption, TLS, at rest"), link the '
                        . 'controls, policies and evidence, then validate it. Changing the text creates a new '
                        . 'version that must be validated again. To answer a customer, open "Customer '
                        . 'questionnaires".',
                    'grcmanager'
                ),
                'reference' => $reference,
            ],
            'customerquestionnaire'       => [
                'purpose'   => __(
                    'Lists the security questionnaires received from your customers (a supplier or an entity of '
                        . 'GLPI), with their status and dates. The questionnaires you send to your own suppliers '
                        . 'are in "Supplier security".',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Create a questionnaire for the customer, import its CSV file in the Questions tab, answer '
                        . 'each question (the plugin suggests answers from the library), then export the file '
                        . 'filled in and send it. The history of a customer is shown on its supplier or entity sheet.',
                    'grcmanager'
                ),
                'reference' => $reference,
            ],
            'customerquestionnaireanswer' => [
                'purpose'   => __(
                    'Shows each question of the customer with the validated answers of the library that match '
                        . 'its words, best first, and the state of their evidence.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Choose an answer of the library (its text is copied, then you can complete it) or write '
                        . 'your own, save each page, then export the questionnaire filled in. Nothing is sent to '
                        . 'the customer by the plugin.',
                    'grcmanager'
                ),
                'reference' => $reference,
            ],
            'customerquestionnairefile'   => [
                'purpose'   => __(
                    'Shows what was found in the file of the customer: the columns used and the first questions.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Check the column of the questions (and of the codes, sections and answers if any), then '
                        . 'import. Importing the same file again updates the questions without duplicates and '
                        . 'keeps the answers already given.',
                    'grcmanager'
                ),
                'reference' => $reference,
            ],
        ];
    }
}
