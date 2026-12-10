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
use GlpiPlugin\Grcmanager\TrustCenter;
use GlpiPlugin\Grcmanager\WhistleblowChannel;
use GlpiPlugin\Grcmanager\WhistleblowReport;

/**
 * Issue #1441 : registre du canal d'alerte anonyme, onglet de la rubrique « Organisation du SMSI »
 * (gouvernance), après la page de confiance. Gouvernance plutôt qu'Assistance : le canal est une
 * obligation de l'organisation (directive (UE) 2019/1937) qui couvre aussi la fraude, le
 * harcèlement ou la corruption, et il reste joignable quand le module des incidents de sécurité est
 * désactivé ; un signalement qui relève de la sécurité devient un incident sur clic. L'onglet n'est
 * montré qu'avec le droit dédié, et seulement si le canal est ouvert ou a déjà reçu des signalements.
 */
final class WhistleblowingFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            ContextItem::class => [
                WhistleblowReport::class => [
                    'after'  => TrustCenter::class,
                    'active' => WhistleblowChannel::isEnabled() || WhistleblowChannel::hasReports(),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'whistleblowreport' => [
                'purpose'   => __(
                    'Register of the reports received by the anonymous alert channel: anyone can report a breach '
                        . '(security, fraud, harassment...) without an account and without giving their name, '
                        . 'then follow the answers with the code they received.',
                    'grcmanager'
                ) . ' ' . __(
                    'Dates written by the author keep only the day, never the time: an exact time could be '
                        . 'matched with the logs of the web server or of the network and point to the author.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Acknowledge each report within 7 days, then give the author feedback on the follow-up within '
                        . '3 months: the badges show the deadlines on time or overdue. If needed, create a '
                        . 'security incident or a risk from the report: you check the text before anything is '
                        . 'created. Only the people with the dedicated right see this register.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, control A.6.8; Directive (EU) 2019/1937, article 9', 'grcmanager'),
            ],
        ];
    }
}
