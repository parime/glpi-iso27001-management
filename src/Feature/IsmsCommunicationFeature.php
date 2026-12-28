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

use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\Delegation;
use GlpiPlugin\Grcmanager\IsmsCommunication;

/**
 * Issue #1866 : plan de communication (exigence 7.4). Sous-page de la rubrique « Organisation du
 * SMSI » (classe parente ContextItem), sous le même onglet replié que les contacts officiels : la barre
 * de la rubrique garde ses sept onglets. Aide des pages, carte du tableau de bord et cadre de preuve
 * de l'exigence 7.4, déclarés ici plutôt que dans les listes communes.
 */
final class IsmsCommunicationFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            ContextItem::class => [
                IsmsCommunication::class => [
                    'after'            => Delegation::class,
                    'tab_group'        => IsmsCommunication::tabGroup(),
                    'tab_group_icon'   => IsmsCommunication::getIcon(),
                    'card_title'       => IsmsCommunication::getTypeName(2),
                    'card_description' => __(
                        'What is communicated about security, to whom, how, by whom and when, with the proof of each '
                            . 'communication.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        $reference = __('ISO/IEC 27001, clause 7.4; ISO 9001, clause 7.4', 'grcmanager');

        return [
            'ismscommunication' => [
                'purpose'   => __(
                    'Decides on what to communicate about security, to whom, by which channel, who does it and how '
                        . 'often: security committee, management report, awareness, publication of the policies, '
                        . 'information of customers and authorities. The plan comes prefilled with usual '
                        . 'communications, inactive until you complete them.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Open each communication, choose the person who communicates and the first due date, then '
                        . 'activate it, or delete it if it does not concern you. At each due date, that person finds '
                        . 'the communication to make in "My GRC space", then records the real date and attaches a '
                        . 'proof. GRC Manager sends nothing to the audience.',
                    'grcmanager'
                ),
                'reference' => $reference,
            ],
            'ismscommunicationoccurrence' => [
                'purpose'   => __(
                    'One communication of the plan to make by its due date, then its proof.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Communicate with your usual tools (meeting, email, intranet), then record here the date on which '
                        . 'it really took place and attach a file that shows it: minutes, email sent, presentation.',
                    'grcmanager'
                ),
                'reference' => $reference,
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!IsmsCommunication::canView()) {
            return [];
        }

        return [
            'grcmanager_isms_communications_overdue' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Planned communications overdue', 'grcmanager'),
                'provider'   => IsmsCommunication::class . '::overdueCard',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return IsmsCommunication::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_isms_communication_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return IsmsCommunication::evidence($code);
    }
}
