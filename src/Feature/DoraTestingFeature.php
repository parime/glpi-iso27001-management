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

use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\DoraTest;
use GlpiPlugin\Grcmanager\DoraTestingOverview;

/**
 * Issue #1893 : tests de résilience opérationnelle numérique (DORA, articles 24 à 27) : aides des pages, cartes
 * du tableau de bord et preuves de la SoA.
 */
final class DoraTestingFeature implements PageHelpProvider, DashboardCardsProvider, ControlEvidenceProvider
{
    public static function pageHelp(): array
    {
        return [
            'doratest' => [
                'purpose'   => __(
                    'Plans and follows the yearly programme of digital operational resilience tests that DORA asks '
                        . 'of financial entities: which systems are tested, how, by whom, with what result, and '
                        . 'whether each critical or important function is tested at least once a year.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Plan one test per line for the year, link the functions it covers (they come from the business '
                        . 'processes and the DORA register), and choose internal or external testers whose '
                        . 'independence you have checked. Once the test is performed, record its date and result, '
                        . 'then add each weakness in the Findings tab with its severity, person in charge and due '
                        . 'date. The next year, copy the programme and adjust it.',
                    'grcmanager'
                ),
                'reference' => __(
                    'Regulation (EU) 2022/2554 (DORA), articles 24 and 25: yearly tests by independent testers, '
                        . 'types of tests, prioritised remediation of the weaknesses. Microenterprises plan their '
                        . 'tests according to their risks.',
                    'grcmanager'
                ),
            ],
            'doratlpt' => [
                'purpose'   => __(
                    'Follows the threat-led penetration tests (TLPT) of the entities designated by their authority: '
                        . 'phases, deadlines of the regulation, attestation and due date of the next test.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Create the test under a code name when the authority notifies it, then record each step. '
                        . 'Only the control team should be able to open this page: the teams that defend the '
                        . 'systems must not know that the test is taking place. The findings can be recorded from '
                        . 'the closure phase. Attach the attestation in the Documents tab.',
                    'grcmanager'
                ),
                'reference' => __(
                    'Regulation (EU) 2022/2554 (DORA), articles 26 and 27; Delegated Regulation (EU) 2025/1190 '
                        . '(phases and deadlines of a TLPT)',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!DoraTest::canView()) {
            return [];
        }
        $cards = [
            'grcmanager_dora_tests_rate' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('DORA tests performed this year (%)', 'grcmanager'),
                'provider'   => DoraTestingOverview::class . '::completionCard',
            ],
        ];
        if (BusinessProcess::canView()) {
            $cards['grcmanager_dora_untested_functions'] = [
                'widgettype' => ['bigNumber'],
                'label'      => __('Critical functions without a DORA test this year', 'grcmanager'),
                'provider'   => DoraTestingOverview::class . '::untestedCard',
            ];
        }

        return $cards;
    }

    public static function controlEvidenceTitle(): string
    {
        return __('Digital resilience tests (DORA)', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/dora/_testing_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return DoraTestingOverview::evidence($code);
    }
}
