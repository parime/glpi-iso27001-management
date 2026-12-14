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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\AssetSecurity;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Config\Tab\ConnectorsTab;
use GlpiPlugin\Grcmanager\DefenderVulnerability;
use GlpiPlugin\Grcmanager\EndpointCompliance;
use GlpiPlugin\Grcmanager\MfaCoverage;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig;
use GlpiPlugin\Grcmanager\Services\Access\MfaScheduleConfig;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceConfig;
use Session;
use User;

/**
 * Issue #1043 : application Microsoft Entra ID / Microsoft Graph (locataire, identifiant, secret
 * chiffré jamais réaffiché), déplacée de front/mfacoverage.php. Elle sert à la couverture MFA et aux
 * droits SharePoint, OneDrive et Teams (front/shareaccess.php), qui gardent leurs boutons de lecture.
 * Droits d'origine : lecture du plugin et des utilisateurs pour voir, modification du plugin pour
 * enregistrer ou tester. #917 : lecture planifiée des méthodes MFA (désactivée par défaut) et son entité.
 * #1086 : l'essai vérifie aussi chaque prérequis documenté (permissions d'application, licence
 * Microsoft Entra ID P1 ou P2 du rapport MFA) ; le résultat s'affiche dans le bloc, en clair.
 * #839 : interrupteurs de la lecture de Microsoft Intune et de Defender for Endpoint (conformité des
 * postes, même application) et de leur lecture automatique ; leurs prérequis s'ajoutent à la liste.
 * #1410 : interrupteur du versement des vulnérabilités Defender dans le suivi du parc.
 */
final class EntraGraphConnectorBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-entra-graph-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 80;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_entra_graph_connector.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return MfaCoverage::canView();
    }

    public static function data(): array
    {
        return [
            'entra_graph' => [
                // Le secret n'est jamais renvoyé, seulement sa présence.
                'tenant'     => EntraGraphConfig::tenant(),
                'client_id'  => EntraGraphConfig::clientId(),
                'has_secret' => EntraGraphConfig::hasSecret(),
                'configured' => EntraGraphConfig::isConfigured(),
                'last_read'  => MfaCoverage::lastRead('entra'),
                'schedule'   => MfaScheduleConfig::blockData('entra'),
                // #1544 : domaines UPN autorisés pour le suivi MFA (vide : tout le locataire).
                'upn_domains' => EntraGraphConfig::upnDomains(),
                'checks'     => EntraGraphConfig::checks(EndpointComplianceConfig::features()),
                // #839 : conformité des postes (Intune, Defender for Endpoint).
                'endpoints'  => [
                    'intune'    => EndpointComplianceConfig::isSourceEnabled(EndpointComplianceConfig::SOURCE_INTUNE),
                    'defender'  => EndpointComplianceConfig::isSourceEnabled(EndpointComplianceConfig::SOURCE_DEFENDER),
                    'auto'      => EndpointComplianceConfig::isAutoRead(),
                    // #1410 : vulnérabilités Defender versées dans le suivi des vulnérabilités du parc.
                    'park'      => EndpointComplianceConfig::isParkFeedChecked(),
                    'park_path' => AssetSecurity::menuPath(ParkVulnerability::getTypeName()),
                    'menu_path' => AssetSecurity::menuPath(EndpointCompliance::getTypeName()),
                ],
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_mfa_graph']) && !isset($_POST['test_mfa_graph'])) {
            return false;
        }
        Session::checkRight(MfaCoverage::RIGHTNAME, UPDATE);
        Session::checkRight(User::$rightname, READ);
        if (isset($_POST['save_mfa_graph'])) {
            self::save();
        } else {
            self::test();
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    /** Ancien envoi de front/mfacoverage.php, accepté pendant une version. */
    public static function handleLegacyPost(): void
    {
        if (isset($_POST['save_mfa_graph'])) {
            Session::checkRight(MfaCoverage::RIGHTNAME, UPDATE);
            MovedSettings::notice(ConnectorsTab::label());
            self::handle();
        }
    }

    private static function save(): void
    {
        // #1544 : domaines UPN autorisés, vérifiés avant tout enregistrement.
        $domains = ['saved' => true, 'invalid' => [], 'changes' => []];
        if (isset($_POST['mfa_graph_upn_domains'])) {
            $domains = EntraGraphConfig::saveUpnDomains((string) $_POST['mfa_graph_upn_domains']);
        }
        if (!$domains['saved']) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Not saved: these allowed UPN domains are not domain names: %s', 'grcmanager'),
                implode(', ', $domains['invalid'])
            )), false, ERROR);

            return;
        }
        $saved = EntraGraphConfig::save(
            (string) ($_POST['mfa_graph_tenant'] ?? ''),
            (string) ($_POST['mfa_graph_client_id'] ?? ''),
            (string) ($_POST['mfa_graph_secret'] ?? ''),
            !empty($_POST['mfa_graph_clear_secret'])
        );
        if (!$saved['saved']) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Not saved: the tenant must be a domain name or an ID, and the application ID an ID such as '
                    . '00000000-0000-0000-0000-000000000000.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        $changes = $saved['changes'] + $domains['changes'] + MfaScheduleConfig::saveFromPost('entra', $_POST)
            + EndpointComplianceConfig::saveFromPost($_POST);
        EndpointCompliance::syncCronState();
        if (!EndpointComplianceConfig::isParkFeedEnabled()) {
            // #1410 : réglage décoché, la source Defender est retirée du suivi des vulnérabilités du parc.
            DefenderVulnerability::withdraw();
        }
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Microsoft Graph settings saved.', 'grcmanager')));
    }

    /** Essai de la connexion enregistrée : demande d'un jeton, rien n'est lu ni enregistré. */
    private static function test(): void
    {
        $client = EntraGraphConfig::client();
        $error = $client->test();
        if ($error !== '') {
            Session::addMessageAfterRedirect(htmlescape(MfaCoverage::graphErrorMessage($error)), false, ERROR);

            return;
        }
        // #1086 : une page de chaque requête, pour dire quelle permission ou licence manque.
        $checks = $client->checkPrerequisites(EndpointComplianceConfig::features());
        EntraGraphConfig::saveChecks($checks, (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')));
        if (array_filter($checks) === []) {
            Session::addMessageAfterRedirect(htmlescape(__('Connection to Microsoft Graph succeeded.', 'grcmanager')));

            return;
        }
        Session::addMessageAfterRedirect(htmlescape(__(
            'Connection to Microsoft Graph succeeded, but some prerequisites are missing: see the list below.',
            'grcmanager'
        )), false, WARNING);
    }
}
