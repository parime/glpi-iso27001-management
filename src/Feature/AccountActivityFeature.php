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

use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\AccountActivity;
use GlpiPlugin\Grcmanager\AccountHygiene;
use GlpiPlugin\Grcmanager\Navigation\Section\AccessReviewSection;

/**
 * Issue #1823 : activité d'un compte dans GLPI. Onglet de la rubrique « Accès et comptes », replié
 * avec l'hygiène des comptes sous « Comptes », et aide de la page, déclarés ici plutôt que dans les
 * listes communes (voir FeatureRegistry).
 */
final class AccountActivityFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            AccessReview::class => [
                AccountActivity::class => [
                    'after'            => AccountHygiene::class,
                    // Onglet replié « Comptes » avec l'hygiène des comptes : 7 onglets au plus.
                    'tab_group'        => AccessReviewSection::accountsTabGroup()['label'],
                    'tab_group_icon'   => AccessReviewSection::accountsTabGroup()['icon'],
                    'card_title'       => AccountActivity::getTypeName(),
                    'card_description' => __(
                        'What an account did in GLPI over a period: items created, modified or deleted, logins and '
                            . 'downloaded documents, for an investigation or a review of the logs.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'accountactivity' => [
                'purpose'   => __(
                    'Shows what an account did in GLPI over a period, from the traces GLPI already keeps: the '
                        . 'history of the items (created, modified, moved to the trash, links), the logins '
                        . '(successful, failed, denied) and the impersonations of the GLPI event log, and the '
                        . 'downloaded documents. Useful for a security incident, a compromised account, a '
                        . 'contentious departure, or to check that the logging works.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Choose the account and the period, filter by type of item or of action if needed, then '
                        . 'export the list (CSV or PDF) or attach it to a security incident as sealed evidence. '
                        . 'Only the items you can read are detailed; the others are only counted. Each '
                        . 'consultation is recorded in the security audit log. The downloads of all documents '
                        . 'are recorded only if you enable it in the plugin configuration (People and policies '
                        . 'tab). Nothing is changed.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, controls A.8.15 and A.5.28', 'grcmanager'),
            ],
        ];
    }
}
