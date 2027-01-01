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
use Computer;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConnectorAddress;
use GlpiPlugin\Grcmanager\Config\ConnectorDraft;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Services\Monitoring\CentreonDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\LibreNmsDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\OpManagerDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\PrtgDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixDriver;
use GlpiPlugin\Grcmanager\ZabbixMonitoring;
use Html;
use Session;

/**
 * Issue #1254 : outil de supervision (NMS) choisi, Zabbix par défaut ou ManageEngine OpManager, avec
 * les champs propres à chacun. Issue #1284 : LibreNMS et PRTG. Issue #1969 : Centreon.
 * Issue #1042 : connexion à Zabbix (adresse, jeton chiffré jamais réaffiché, entité, lecture
 * automatique) et actifs à superviser, déplacés de front/zabbixmonitoring.php. La page d'exploitation
 * garde les résultats et le bouton « Lire maintenant ». Droits d'origine : lecture du plugin et des
 * ordinateurs pour voir, modification du plugin pour enregistrer.
 */
final class ZabbixConnectorBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-zabbix-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 40;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_zabbix_connector.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return ZabbixMonitoring::canView();
    }

    public static function data(): array
    {
        $lastRead = ZabbixConfig::lastRead();

        return [
            'zabbix' => ConnectorDraft::apply(self::ANCHOR, [
                // Le jeton n'est jamais renvoyé, seulement sa présence.
                'url'           => ZabbixConfig::rawUrl(),
                // Issue #1288 : adresse découpée pour le formulaire, jamais une adresse complète.
                'url_parts'     => ConnectorAddress::parts(ZabbixConfig::rawUrl()),
                'has_token'     => ZabbixConfig::hasToken(),
                // Issue #1254 : outil choisi et champs propres à OpManager (clé jamais renvoyée).
                'type'          => ZabbixConfig::type(),
                'types'         => ZabbixConfig::TYPES,
                'nms_name'      => ZabbixConfig::typeName(),
                'opm_url'       => ZabbixConfig::opManagerRawUrl(),
                'opm_url_parts' => ConnectorAddress::parts(ZabbixConfig::opManagerRawUrl()),
                'opm_has_key'   => ZabbixConfig::hasOpManagerKey(),
                // Issue #1284 : champs propres à LibreNMS (jeton jamais renvoyé).
                'lnms_parts'    => ConnectorAddress::parts(ZabbixConfig::libreNmsRawUrl()),
                'lnms_token'    => ZabbixConfig::hasLibreNmsToken(),
                'prtg_parts'    => ConnectorAddress::parts(ZabbixConfig::prtgRawUrl()),
                'prtg_key'      => ZabbixConfig::hasPrtgKey(),
                // Issue #1969 : champs propres à Centreon (jeton jamais renvoyé).
                'centreon_parts' => ConnectorAddress::parts(ZabbixConfig::centreonRawUrl()),
                'centreon_token' => ZabbixConfig::hasCentreonToken(),
                'configured'    => ZabbixConfig::isConfigured(),
                'entity'        => ZabbixConfig::entity(),
                'enabled'       => ZabbixConfig::isEnabled(),
                'task_label'    => ZabbixMonitoring::cronInfo(ZabbixMonitoring::CRON_NAME)['description'] ?? '',
                'allow_private' => Http::allowsPrivateNetworks(),
                'settings'      => ZabbixConfig::settings(),
                'scopes'        => ZabbixMonitoring::scopeLabels(),
                'last_read'     => $lastRead['date'] !== '' ? (string) Html::convDateTime($lastRead['date']) : '',
                'last_error'    => $lastRead['error'] !== ''
                    ? ZabbixMonitoring::errorMessage($lastRead['error'], ZabbixConfig::type()) : '',
                'page_path'     => AssetSecurity::menuPath(ZabbixMonitoring::getTypeName(2)),
            ]),
        ];
    }

    private static function posted(): bool
    {
        return isset($_POST['save_zabbix']) || isset($_POST['save_zabbix_settings']) || isset($_POST['test_zabbix']);
    }

    public static function handle(): bool
    {
        if (!self::posted()) {
            return false;
        }
        Session::checkRight(ZabbixMonitoring::RIGHTNAME, UPDATE);
        Session::checkRight(Computer::$rightname, READ);
        if (isset($_POST['save_zabbix'])) {
            self::saveConnection();
        } elseif (isset($_POST['save_zabbix_settings'])) {
            self::saveSettings();
        } else {
            self::test();
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    /** Ancien envoi de front/zabbixmonitoring.php, accepté pendant une version. */
    public static function handleLegacyPost(): void
    {
        if (isset($_POST['save_zabbix']) || isset($_POST['save_zabbix_settings'])) {
            Session::checkRight(ZabbixMonitoring::RIGHTNAME, UPDATE);
            MovedSettings::notice(\GlpiPlugin\Grcmanager\Config\Tab\ConnectorsTab::label());
            self::handle();
        }
    }

    private static function saveConnection(): void
    {
        $entity = (int) ($_POST['zabbix_entities_id'] ?? ZabbixConfig::entity());
        if (!Session::haveAccessToEntity($entity)) {
            $entity = (int) Session::getActiveEntity();
        }
        $type = (string) ($_POST['zabbix_nms_type'] ?? ZabbixConfig::type());
        // Champs propres à chaque outil : adresse, jeton ou clé, case d'effacement, adresse du gabarit.
        [$urlField, $tokenField, $clearField, $partsKey] = match ($type) {
            OpManagerDriver::SOURCE => ['opmanager_url', 'opmanager_api_key', 'opmanager_clear_key', 'opm_url_parts'],
            LibreNmsDriver::SOURCE  => ['librenms_url', 'librenms_api_token', 'librenms_clear_token', 'lnms_parts'],
            PrtgDriver::SOURCE      => ['prtg_url', 'prtg_api_key', 'prtg_clear_key', 'prtg_parts'],
            CentreonDriver::SOURCE  => [
                'centreon_url', 'centreon_api_token', 'centreon_clear_token', 'centreon_parts',
            ],
            default                 => ['zabbix_url', 'zabbix_api_token', 'zabbix_clear_token', 'url_parts'],
        };
        $saved = ZabbixConfig::save(
            ConnectorAddress::fromPost($_POST, $urlField),
            (string) ($_POST[$tokenField] ?? ''),
            !empty($_POST[$clearField]),
            $entity,
            !empty($_POST['zabbix_enabled']),
            $type
        );
        $typed = [
            'type'    => $type,
            $partsKey => ConnectorAddress::partsFromPost($_POST, $urlField),
            'entity'  => $entity,
            'enabled' => !empty($_POST['zabbix_enabled']),
        ];
        if (ConnectorDraft::refused($saved['error'] ?? '', self::ANCHOR, $typed)) {
            return;
        }
        if (!$saved['saved']) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Not saved: the address must start with https:// (or http:// when internal addresses are allowed), '
                    . 'without user name, password or parameters.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        if ($saved['changes'] !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $saved['changes']]);
        }
        ZabbixMonitoring::syncCronState(ZabbixConfig::isEnabled());
        Session::addMessageAfterRedirect(htmlescape(__('Monitoring (NMS) settings saved.', 'grcmanager')));
    }

    private static function saveSettings(): void
    {
        $before = ZabbixConfig::settings();
        $after = ZabbixConfig::saveSettings([
            'scope'       => $_POST['zabbix_scope'] ?? '',
            'period_days' => $_POST['zabbix_period_days'] ?? '',
        ]);
        if ($after !== $before) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => ['zabbix_settings' => $after]]);
        }
        ZabbixMonitoring::reset();
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
    }

    /** Essai de la connexion enregistrée : rien n'est lu ni enregistré. */
    private static function test(): void
    {
        $driver = ZabbixConfig::driver();
        $result = $driver->test();
        if ($result['error'] !== '') {
            Session::addMessageAfterRedirect(
                htmlescape(ZabbixMonitoring::errorMessage($result['error'], $driver->source())),
                false,
                ERROR
            );

            return;
        }
        Session::addMessageAfterRedirect(htmlescape($driver->source() !== ZabbixDriver::SOURCE
            ? sprintf(__('Connection to %s succeeded.', 'grcmanager'), ZabbixConfig::typeName())
            : sprintf(__('Connection to Zabbix %s succeeded.', 'grcmanager'), $result['version'])));
    }
}
