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

use Computer;
use GlpiPlugin\Grcmanager\AssetSecurity;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConnectorAddress;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationRules as Rules;
use GlpiPlugin\Grcmanager\Virtualization;
use Html;
use Session;

/**
 * Issue #840 : connexions en lecture seule à Proxmox VE (adresse, identifiant du jeton d'API, secret
 * chiffré jamais réaffiché, vérification du certificat) et à vCenter (adresse, compte en lecture
 * seule, mot de passe chiffré), entité des lectures et lecture automatique. Les résultats et le
 * bouton « Lire maintenant » sont dans Parc > Sécurité du parc. Droits : lecture du plugin et des
 * ordinateurs pour voir, modification du plugin pour enregistrer.
 */
final class VirtualizationConnectorBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-virtualization-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 55;
    }

    public static function after(): string
    {
        return 'UptimeKumaConnector';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_virtualization_connector.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return Virtualization::canView();
    }

    public static function data(): array
    {
        $sources = [];
        foreach (Rules::SOURCES as $source) {
            $last = VirtualizationConfig::lastRead($source);
            $raw = VirtualizationConfig::rawUrl($source);
            $sources[$source] = [
                'name'       => VirtualizationConfig::SOURCE_NAMES[$source],
                // Issue #1288 : adresse découpée pour le formulaire, jamais une adresse complète.
                'url_parts'  => ConnectorAddress::parts($raw),
                'identity'   => $source === Rules::SOURCE_VCENTER
                    ? VirtualizationConfig::vcenterUser() : VirtualizationConfig::proxmoxTokenId(),
                // Le secret n'est jamais renvoyé, seulement sa présence.
                'has_secret' => VirtualizationConfig::hasSecret($source),
                'verify_tls' => VirtualizationConfig::verifyTls($source),
                'configured' => VirtualizationConfig::isConfigured($source),
                'last_read'  => $last['date'] !== '' ? (string) Html::convDateTime($last['date']) : '',
                'last_error' => $last['error'] !== '' ? Virtualization::errorMessage($last['error'], $source) : '',
            ];
        }

        return [
            'virtualization_connector' => [
                'sources'       => $sources,
                'entity'        => VirtualizationConfig::entity(),
                'enabled'       => VirtualizationConfig::isEnabled(),
                'allow_private' => Http::allowsPrivateNetworks(),
                'page_path'     => AssetSecurity::menuPath(Virtualization::getTypeName(2)),
            ],
        ];
    }

    public static function handle(): bool
    {
        $source = match (true) {
            isset($_POST['save_proxmox']), isset($_POST['test_proxmox']) => Rules::SOURCE_PROXMOX,
            isset($_POST['save_vcenter']), isset($_POST['test_vcenter']) => Rules::SOURCE_VCENTER,
            isset($_POST['save_virtualization_reading'])                  => '',
            default                                                      => null,
        };
        if ($source === null) {
            return false;
        }
        Session::checkRight(Virtualization::RIGHTNAME, UPDATE);
        Session::checkRight(Computer::$rightname, READ);
        if ($source === '') {
            self::saveReading();
        } elseif (isset($_POST['test_' . $source])) {
            self::test($source);
        } else {
            self::saveConnection($source);
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function saveConnection(string $source): void
    {
        $saved = VirtualizationConfig::saveConnection(
            $source,
            ConnectorAddress::fromPost($_POST, $source . '_url'),
            (string) ($_POST[$source === Rules::SOURCE_VCENTER ? 'vcenter_user' : 'proxmox_token_id'] ?? ''),
            (string) ($_POST[$source === Rules::SOURCE_VCENTER ? 'vcenter_password' : 'proxmox_token_secret'] ?? ''),
            !empty($_POST[$source . '_clear_secret']),
            !empty($_POST[$source . '_verify_tls'])
        );
        if (!$saved['saved']) {
            Session::addMessageAfterRedirect(htmlescape($source === Rules::SOURCE_PROXMOX
                ? __(
                    'Not saved: the address must start with https:// (or http:// when internal addresses are '
                        . 'allowed), and the token ID must look like user@realm!name.',
                    'grcmanager'
                )
                : __(
                    'Not saved: the address must start with https:// (or http:// when internal addresses are '
                        . 'allowed), without user name, password or parameters.',
                    'grcmanager'
                )), false, ERROR);

            return;
        }
        if ($saved['changes'] !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $saved['changes']]);
        }
        Virtualization::reset();
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('%s settings saved.', 'grcmanager'),
            VirtualizationConfig::SOURCE_NAMES[$source]
        )));
    }

    private static function saveReading(): void
    {
        $entity = (int) ($_POST['virtualization_entities_id'] ?? VirtualizationConfig::entity());
        if (!Session::haveAccessToEntity($entity)) {
            $entity = (int) Session::getActiveEntity();
        }
        $changes = VirtualizationConfig::saveReading($entity, !empty($_POST['virtualization_enabled']));
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        }
        Virtualization::syncCronState(VirtualizationConfig::isEnabled());
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
    }

    /** Essai de la connexion enregistrée : rien n'est lu ni enregistré. */
    private static function test(string $source): void
    {
        $name = VirtualizationConfig::SOURCE_NAMES[$source];
        $result = $source === Rules::SOURCE_VCENTER
            ? VirtualizationConfig::vcenterClient()->test()
            : VirtualizationConfig::proxmoxClient()->test();
        if ($result['error'] !== '') {
            Session::addMessageAfterRedirect(
                htmlescape(Virtualization::errorMessage($result['error'], $source)),
                false,
                ERROR
            );

            return;
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(__('Connection to %s succeeded.', 'grcmanager'), $name)));
    }
}
