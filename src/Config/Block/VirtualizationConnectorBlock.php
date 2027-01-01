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
use Dropdown;
use GlpiPlugin\Grcmanager\AssetSecurity;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConnectorAddress;
use GlpiPlugin\Grcmanager\Config\ConnectorDraft;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConnections;
use GlpiPlugin\Grcmanager\Virtualization;
use Html;
use Session;

/**
 * Issue #840 : connexions en lecture seule à Proxmox VE (adresse, identifiant du jeton d'API, secret
 * chiffré jamais réaffiché, vérification du certificat) et à vCenter (adresse, compte en lecture
 * seule, mot de passe chiffré), entité des lectures et lecture automatique. Les résultats et le
 * bouton « Lire maintenant » sont dans Parc > Sécurité du parc. Droits : lecture du plugin et des
 * ordinateurs pour voir, modification du plugin pour enregistrer.
 *
 * Issue #1635 : plusieurs connexions, chacune avec son nom, son entité de rangement facultative, son
 * bouton « Tester la connexion », son bilan de dernière lecture et sa suppression (confirmée, avec ses
 * lectures). Chaque ajout, modification ou suppression est tracé dans le journal d'audit, sans le secret.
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
        $connections = [];
        foreach (VirtualizationConnections::all() as $connection) {
            $last = VirtualizationConnections::lastRead($connection['id']);
            $connections[] = ConnectorDraft::apply(self::ANCHOR . '-' . $connection['id'], [
                'id'                => $connection['id'],
                'name'              => $connection['name'],
                'source'            => $connection['source'],
                'product'           => VirtualizationConnections::productName($connection['source']),
                // Issue #1288 : adresse découpée pour le formulaire, jamais une adresse complète.
                'url_parts'         => ConnectorAddress::parts($connection['url']),
                'identity'          => $connection['identity'],
                // Le secret n'est jamais renvoyé, seulement sa présence.
                'has_secret'        => $connection['has_secret'],
                'verify_tls'        => $connection['verify_tls'],
                'configured'        => VirtualizationConnections::isConfigured($connection),
                'use_common_entity' => $connection['use_common_entity'],
                'entities_id'       => $connection['entities_id'],
                'entity_name'       => $connection['use_common_entity']
                    ? '' : (string) Dropdown::getDropdownName('glpi_entities', $connection['entities_id']),
                'last_read'         => $last['date'] !== '' ? (string) Html::convDateTime($last['date']) : '',
                'last_hosts'        => $last['hosts'],
                'last_vms'          => $last['vms'],
                'last_error'        => $last['error'] !== ''
                    ? Virtualization::errorMessage($last['error'], $connection['source']) : '',
            ]);
        }

        return [
            'virtualization_connector' => [
                'connections'   => $connections,
                'can_add'       => count($connections) < VirtualizationConnections::MAX,
                'max'           => VirtualizationConnections::MAX,
                'entity'        => VirtualizationConfig::entity(),
                'entity_name'   => (string) Dropdown::getDropdownName('glpi_entities', VirtualizationConfig::entity()),
                'enabled'       => VirtualizationConfig::isEnabled(),
                'task_label'    => Virtualization::cronInfo(Virtualization::CRON_NAME)['description'] ?? '',
                'allow_private' => Http::allowsPrivateNetworks(),
                'page_path'     => AssetSecurity::menuPath(Virtualization::getTypeName(2)),
            ],
        ];
    }

    public static function handle(): bool
    {
        $action = match (true) {
            isset($_POST['add_virt_connection'])         => 'add',
            isset($_POST['save_virt_connection'])        => 'save',
            isset($_POST['test_virt_connection'])        => 'test',
            isset($_POST['delete_virt_connection'])      => 'delete',
            isset($_POST['save_virtualization_reading']) => 'reading',
            default                                      => null,
        };
        if ($action === null) {
            return false;
        }
        Session::checkRight(Virtualization::RIGHTNAME, UPDATE);
        Session::checkRight(Computer::$rightname, READ);
        $id = (int) ($_POST['virt_connection_id'] ?? 0);
        if ($action === 'reading') {
            self::saveReading();
        } elseif ($action === 'test') {
            self::test($id);
        } elseif ($action === 'delete') {
            self::delete($id);
        } else {
            self::saveConnection($action === 'add' ? 0 : $id);
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function saveConnection(int $id): void
    {
        $ownEntity = !empty($_POST['virt_own_entity']);
        $entity = (int) ($_POST['virt_entities_id'] ?? 0);
        if ($ownEntity && !Session::haveAccessToEntity($entity)) {
            Session::addMessageAfterRedirect(htmlescape(
                __('Not saved: choose an entity you have access to.', 'grcmanager')
            ), false, ERROR);

            return;
        }
        $source = (string) ($_POST['virt_source'] ?? '');
        $saved = VirtualizationConnections::save($id, [
            'name'              => (string) ($_POST['virt_name'] ?? ''),
            'source'            => $source,
            'url'               => ConnectorAddress::fromPost($_POST, 'virt_url'),
            'identity'          => (string) ($_POST['virt_identity'] ?? ''),
            'secret'            => (string) ($_POST['virt_secret'] ?? ''),
            'clear_secret'      => !empty($_POST['virt_clear_secret']),
            'verify_tls'        => !empty($_POST['virt_verify_tls']),
            'use_common_entity' => !$ownEntity,
            'entities_id'       => $entity,
        ]);
        $typed = [
            'name'              => (string) ($_POST['virt_name'] ?? ''),
            'url_parts'         => ConnectorAddress::partsFromPost($_POST, 'virt_url'),
            'identity'          => (string) ($_POST['virt_identity'] ?? ''),
            'verify_tls'        => !empty($_POST['virt_verify_tls']),
            'use_common_entity' => !$ownEntity,
            'entities_id'       => $entity,
        ];
        if (ConnectorDraft::refused($saved['error'], self::ANCHOR . '-' . $id, $typed)) {
            return;
        }
        if (!$saved['saved']) {
            Session::addMessageAfterRedirect(htmlescape(match ($saved['error']) {
                VirtualizationConnections::ERROR_IDENTITY => __(
                    'Not saved: the address must start with https:// (or http:// when internal addresses are '
                        . 'allowed), and the token ID must look like user@realm!name.',
                    'grcmanager'
                ),
                VirtualizationConnections::ERROR_LIMIT => sprintf(
                    __('Maximum of %d connections reached: delete one to add another.', 'grcmanager'),
                    VirtualizationConnections::MAX
                ),
                VirtualizationConnections::ERROR_URL => __(
                    'Not saved: the address must start with https:// (or http:// when internal addresses are '
                        . 'allowed), without user name, password or parameters.',
                    'grcmanager'
                ),
                default => __('You are not allowed to do this.', 'grcmanager'),
            }), false, ERROR);

            return;
        }
        if ($saved['changes'] !== []) {
            // Jamais le secret : seulement « changed » quand il a changé.
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'virtualization_connection' => $saved['id'],
                'changes'                   => $saved['changes'],
            ]);
        }
        Virtualization::reset();
        $connection = VirtualizationConnections::get($saved['id']);
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('%s settings saved.', 'grcmanager'),
            $connection['name'] ?? ''
        )));
    }

    private static function delete(int $id): void
    {
        $deleted = VirtualizationConnections::delete($id);
        if (!$deleted['deleted']) {
            return;
        }
        AuditLog::record('config_change', 'Config', 0, 0, 'success', [
            'virtualization_connection' => $id,
            'changes'                   => ['deleted' => $deleted['name'], 'source' => $deleted['source']],
            'purged'                    => ['hosts' => $deleted['hosts'], 'vms' => $deleted['vms']],
        ]);
        Virtualization::reset();
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Connection %1$s deleted, with its readings (%2$d host(s), %3$d VM(s)).', 'grcmanager'),
            $deleted['name'],
            $deleted['hosts'],
            $deleted['vms']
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
    private static function test(int $id): void
    {
        $connection = VirtualizationConnections::get($id);
        if ($connection === null) {
            return;
        }
        $result = VirtualizationConnections::client($connection)->test();
        if ($result['error'] !== '') {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('%1$s: %2$s', 'grcmanager'),
                $connection['name'],
                Virtualization::errorMessage($result['error'], $connection['source'])
            )), false, ERROR);

            return;
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Connection to %s succeeded.', 'grcmanager'),
            $connection['name']
        )));
    }
}
