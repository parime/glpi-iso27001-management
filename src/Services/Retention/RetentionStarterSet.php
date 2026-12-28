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

namespace GlpiPlugin\Grcmanager\Services\Retention;

use GlpiPlugin\Grcmanager\Services\Privacy\RetentionPeriod;

/**
 * Issue #1907 : jeu de départ du référentiel des durées de conservation. Un point de départ à valider et
 * à modifier par l'organisme, pas un avis juridique.
 *
 * Seules les durées lues dans une source officielle sont proposées. Sources lues le 28/12/2026 :
 * - CNIL, référentiel « Les durées de conservation, gestion des ressources humaines », publié le
 *   02/04/2026, mis à jour le 20/05/2026 (SOURCE_HR) ;
 * - CNIL, recommandation sur la journalisation, délibération 2021-122 du 14/10/2021 (SOURCE_LOGS) ;
 * - CNIL, guide pratique « Les durées de conservation » (SOURCE_GUIDE) ;
 * - règlement (UE) 2021/1060, article 82, texte de l'Office des publications de l'Union (SOURCE_FUNDS).
 *
 * Aucune durée officielle n'a été trouvée pour les tickets et les comptes désactivés ; le guide de
 * lecture Qualiopi et Légifrance n'ont pas pu être lus. Ces lignes sont donc livrées sans durée : c'est à
 * l'organisme de la fixer. Les articles du code du travail et du code de commerce sont cités par la CNIL.
 */
final class RetentionStarterSet
{
    private const SOURCE_HR = 'https://www.cnil.fr/sites/default/files/2026-04/'
        . 'referentiel_durees_de_conservation_gestion_des_ressources_humaines.pdf';

    private const SOURCE_LOGS = 'https://www.cnil.fr/fr/'
        . 'la-cnil-publie-une-recommandation-relative-aux-mesures-de-journalisation';

    private const SOURCE_GUIDE = 'https://www.cnil.fr/sites/cnil/files/atoms/files/guide_durees_de_conservation.pdf';

    private const SOURCE_FUNDS = 'https://eur-lex.europa.eu/eli/reg/2021/1060/oj';

    /**
     * Lignes proposées, par clé stable.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function lines(): array
    {
        $gdpr = __(
            'GDPR, article 5.1.e: no official period found for these data. Your organisation sets it and justifies it.',
            'grcmanager'
        );

        return [
            'tickets'     => self::line(
                __('Support tickets', 'grcmanager'),
                $gdpr,
                '',
                __('Closing of the ticket', 'grcmanager'),
                null,
                RetentionPeriod::YEAR,
                'anonymize',
                'ticket'
            ),
            'accounts'    => self::line(
                __('Disabled user accounts', 'grcmanager'),
                $gdpr,
                '',
                __('Disabling of the account', 'grcmanager'),
                null,
                RetentionPeriod::YEAR,
                'anonymize',
                'user'
            ),
            'logs'        => self::line(
                __('Access and action logs (security)', 'grcmanager'),
                __(
                    'CNIL, deliberation 2021-122 of 14 October 2021 (recommendation): six months to one year, '
                        . 'longer only if justified and documented.',
                    'grcmanager'
                ),
                self::SOURCE_LOGS,
                __('Recording of the event', 'grcmanager'),
                1,
                RetentionPeriod::YEAR,
                'delete'
            ),
            'candidates'  => self::line(
                __('Unsuccessful job applicants (talent pool)', 'grcmanager'),
                __(
                    'CNIL, HR retention reference of 2 April 2026, updated on 20 May 2026 (recommendation): two '
                        . 'years at most.',
                    'grcmanager'
                ),
                self::SOURCE_HR,
                __('Last contact with the applicant', 'grcmanager'),
                2,
                RetentionPeriod::YEAR,
                'delete'
            ),
            'staff'       => self::line(
                __('Entries of the staff register', 'grcmanager'),
                __(
                    'French labour code, article R. 1221-26 (obligation), as cited by the CNIL HR retention reference.',
                    'grcmanager'
                ),
                self::SOURCE_HR,
                __('Departure of the employee', 'grcmanager'),
                5,
                RetentionPeriod::YEAR,
                'delete'
            ),
            'payslips'    => self::line(
                __('Payslips (copy kept by the employer)', 'grcmanager'),
                __(
                    'French labour code, article L. 3243-4 (obligation), as cited by the CNIL HR retention reference. '
                        . 'Electronic payslips have an additional availability rule.',
                    'grcmanager'
                ),
                self::SOURCE_HR,
                __('Delivery of the payslip to the employee', 'grcmanager'),
                5,
                RetentionPeriod::YEAR,
                'delete'
            ),
            'badges'      => self::line(
                __('Access logs of the premises (badges, without biometrics)', 'grcmanager'),
                __('CNIL, HR retention reference, access to the premises (recommendation).', 'grcmanager'),
                self::SOURCE_HR,
                __('Recording of the passage', 'grcmanager'),
                3,
                RetentionPeriod::MONTH,
                'delete'
            ),
            'video'       => self::line(
                __('Video surveillance images', 'grcmanager'),
                __(
                    'CNIL, HR retention reference, security of people and property: one month at most, a few days '
                        . 'are usually enough.',
                    'grcmanager'
                ),
                self::SOURCE_HR,
                __('Capture of the images', 'grcmanager'),
                1,
                RetentionPeriod::MONTH,
                'delete'
            ),
            'billing'     => self::line(
                __('Billing data', 'grcmanager'),
                __(
                    'French commercial code, as cited by the CNIL guide on retention periods (obligation). The guide '
                        . 'does not give the starting point: complete it.',
                    'grcmanager'
                ),
                self::SOURCE_GUIDE,
                '',
                10,
                RetentionPeriod::YEAR,
                'delete'
            ),
            'prospects'   => self::line(
                __('Prospects (commercial prospecting)', 'grcmanager'),
                __(
                    'CNIL guide on retention periods: until consent is withdrawn, or three years after the last '
                        . 'contact made by the prospect.',
                    'grcmanager'
                ),
                self::SOURCE_GUIDE,
                __('Last contact made by the prospect', 'grcmanager'),
                3,
                RetentionPeriod::YEAR,
                'delete'
            ),
            'training'    => self::line(
                __('Training records', 'grcmanager'),
                __(
                    'No period proposed: check the current Qualiopi reading guide, the labour code and the rules of '
                        . 'each funder, then set the longest applicable period.',
                    'grcmanager'
                ),
                '',
                '',
                null,
                RetentionPeriod::YEAR,
                'archive'
            ),
            'eu_training' => self::line(
                __('Supporting documents of operations financed by the EU funds (ESF+ training...)', 'grcmanager'),
                __(
                    'Regulation (EU) 2021/1060, article 82: five years. The period may be interrupted by legal '
                        . 'proceedings or at the request of the Commission.',
                    'grcmanager'
                ),
                self::SOURCE_FUNDS,
                __(
                    '31 December of the year of the last payment by the managing authority to the beneficiary',
                    'grcmanager'
                ),
                5,
                RetentionPeriod::YEAR,
                'archive'
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(
        string $name,
        string $reference,
        string $url,
        string $startPoint,
        ?int $value,
        string $unit,
        string $action,
        string $source = ''
    ): array {
        return [
            'name'           => $name,
            'reference'      => $reference,
            'reference_url'  => $url,
            'start_point'    => $startPoint,
            'duration_value' => $value,
            'duration_unit'  => $unit,
            'final_action'   => $action,
            'source'         => $source,
        ];
    }
}
