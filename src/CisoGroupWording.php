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

namespace GlpiPlugin\Grcmanager;

/**
 * Issue #1567, lot 4 : textes qui citent le groupe RSSI (configuré dans les rôles, lu par
 * AuditTeam::getCisoGroupId()). Avec ISO 27001 active, comme avant ; sinon, le même groupe s'appelle
 * « groupe d'accès à tous les audits », nom donné par le lot des audits, et les textes communs
 * parlent du système de management. Règle commune : IsmsWording::pick().
 *
 * Dans un gabarit Twig : call('GlpiPlugin\\Grcmanager\\CisoGroupWording::kriHelp').
 */
final class CisoGroupWording
{
    /** Nom du rôle dans le bloc des rôles et sur la matrice des responsabilités. */
    public static function roleLabel(): string
    {
        return IsmsWording::pick(
            __('Chief information security officer (CISO)', 'grcmanager'),
            __('Group with access to all audits', 'grcmanager')
        );
    }

    /** Destinataire « groupe RSSI » des notifications de GRC Manager. */
    public static function notificationTarget(): string
    {
        return IsmsWording::pick(
            __('CISO group (GRC Manager)', 'grcmanager'),
            __('Group with access to all audits (GRC Manager)', 'grcmanager')
        );
    }

    /** Destinataire « adresse générique du RSSI » des notifications. */
    public static function notificationAddress(): string
    {
        return IsmsWording::pick(
            __('CISO generic address (GRC Manager)', 'grcmanager'),
            __('Generic address of the group with access to all audits (GRC Manager)', 'grcmanager')
        );
    }

    /** Destinataires de l'alerte de sauvegarde attendue (configuration). */
    public static function backupRecipients(): string
    {
        return IsmsWording::pick(
            __(
                'Recipients: by default the CISO group of GRC Manager; add profiles, groups or users in the GLPI '
                    . 'notification. Each recipient must be able to read the asset security section and the '
                    . 'computers of the entity.',
                'grcmanager'
            ),
            __(
                'Recipients: by default the group with access to all audits of GRC Manager; add profiles, groups or '
                    . 'users in the GLPI notification. Each recipient must be able to read the asset security '
                    . 'section and the computers of the entity.',
                'grcmanager'
            )
        );
    }

    /** Destinataires de l'alerte d'un connecteur en échec (configuration). */
    public static function connectorRecipients(): string
    {
        return IsmsWording::pick(
            __(
                'Recipients: by default the CISO group of GRC Manager; add profiles, groups or users in the GLPI '
                    . 'notification. Each recipient must be able to read the page of the connector in its entity.',
                'grcmanager'
            ),
            __(
                'Recipients: by default the group with access to all audits of GRC Manager; add profiles, groups or '
                    . 'users in the GLPI notification. Each recipient must be able to read the page of the '
                    . 'connector in its entity.',
                'grcmanager'
            )
        );
    }

    /** Destinataires de l'alerte des licences logicielles arrivant à échéance (configuration). */
    public static function licenseRecipients(): string
    {
        return IsmsWording::pick(
            __(
                'Recipients: by default the CISO group of GRC Manager; the technician in charge of the license, '
                    . 'profiles, groups or users can be added in the GLPI notification. Each recipient must be '
                    . 'able to read the software licenses page in the entity.',
                'grcmanager'
            ),
            __(
                'Recipients: by default the group with access to all audits of GRC Manager; the technician in '
                    . 'charge of the license, profiles, groups or users can be added in the GLPI notification. '
                    . 'Each recipient must be able to read the software licenses page in the entity.',
                'grcmanager'
            )
        );
    }

    /** Aide de la surveillance des fuites de données (configuration). */
    public static function breachHelp(): string
    {
        return IsmsWording::pick(
            __(
                'Every day, the work email addresses of active users are sent to the chosen provider to find known '
                    . 'data breaches; each exposure is recorded in a sensitive register and the CISO group is '
                    . 'notified. Personal addresses are never sent. A verified domain needs a single request; '
                    . 'otherwise addresses are checked one by one, within the rate limit of the provider.',
                'grcmanager'
            ),
            __(
                'Every day, the work email addresses of active users are sent to the chosen provider to find known '
                    . 'data breaches; each exposure is recorded in a sensitive register and the group with access '
                    . 'to all audits is notified. Personal addresses are never sent. A verified domain needs a '
                    . 'single request; otherwise addresses are checked one by one, within the rate limit of the '
                    . 'provider.',
                'grcmanager'
            )
        );
    }

    /** Destinataires du rapport des vulnérabilités du parc (configuration). */
    public static function fleetRecipients(): string
    {
        return IsmsWording::pick(
            __(
                'Recipients: the CISO group, and anyone added to the notification who can read the vulnerabilities '
                    . 'of the whole fleet.',
                'grcmanager'
            ),
            __(
                'Recipients: the group with access to all audits, and anyone added to the notification who can read '
                    . 'the vulnerabilities of the whole fleet.',
                'grcmanager'
            )
        );
    }

    /** Rapport des vulnérabilités du parc sans groupe RSSI. */
    public static function fleetNoGroup(): string
    {
        return IsmsWording::pick(
            __(
                'No CISO group is set (Audit team section above): add recipients to the notification, or the report '
                    . 'will reach nobody.',
                'grcmanager'
            ),
            __(
                'No group with access to all audits is set (Internal audits block, Controls, audits and evidence '
                    . 'tab): add recipients to the notification, or the report will reach nobody.',
                'grcmanager'
            )
        );
    }

    /** Aide de l'alerte des indicateurs de risque (configuration). */
    public static function kriHelp(): string
    {
        return IsmsWording::pick(
            __(
                'The owner of the indicator and the CISO group are notified once when an indicator reaches the alert '
                    . 'level, then when it is back to green. Only recipients who can read the indicator and the '
                    . 'data it measures receive it.',
                'grcmanager'
            ),
            __(
                'The owner of the indicator and the group with access to all audits are notified once when an '
                    . 'indicator reaches the alert level, then when it is back to green. Only recipients who can '
                    . 'read the indicator and the data it measures receive it.',
                'grcmanager'
            )
        );
    }

    /** Test de reprise en retard d'un processus métier (onglet du processus). */
    public static function recoveryHint(): string
    {
        return IsmsWording::pick(
            __(
                'A process that is not tested in time is reported to its owner and to the CISO group by an automatic '
                    . 'action; nothing is changed automatically.',
                'grcmanager'
            ),
            __(
                'A process that is not tested in time is reported to its owner and to the group with access to all '
                    . 'audits by an automatic action; nothing is changed automatically.',
                'grcmanager'
            )
        );
    }

    /** Copies d'un quiz de formation (onglet de la session). */
    public static function quizCopies(): string
    {
        return IsmsWording::pick(
            __(
                'Each copy can only be read by its participant, the session\'s trainer and the CISO group.',
                'grcmanager'
            ),
            __(
                'Each copy can only be read by its participant, the session\'s trainer and the group with access to '
                    . 'all audits.',
                'grcmanager'
            )
        );
    }

    /** Page des compétences sans fonction. */
    public static function noFunction(): string
    {
        return IsmsWording::pick(
            __(
                'No function yet. Add the default functions (CISO, DPO, administrator...), then say who holds each '
                    . 'one.',
                'grcmanager'
            ),
            __('No function yet. Add the default functions, then say who holds each one.', 'grcmanager')
        );
    }

    /** Profil prêt à l'emploi « audit interne ». */
    public static function internalAuditProfile(): string
    {
        return IsmsWording::pick(
            __(
                'Reads the risk register, its reviews and the ISMS to audit them. Read only, without any access to '
                    . 'the assets.',
                'grcmanager'
            ),
            __(
                'Reads the risk register, its reviews and the management system to audit them. Read only, without '
                    . 'any access to the assets.',
                'grcmanager'
            )
        );
    }
}
