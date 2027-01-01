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

use Dropdown;
use Entity;
use Group;
use GlpiPlugin\Grcmanager\Services\Settings\SettingsFile;
use Session;

/**
 * Nom et valeur d'un réglage écrits pour être lus, dans la comparaison d'un fichier de réglages (idée reprise de
 * Configuration GLPI Auto) : « Uptime Kuma : Adresse » au lieu de « uptimekuma_url », « Oui » au lieu de « 1 ».
 *
 * Un réglage est nommé par son module (début du nom technique) et par ce qu'il règle (fin du nom). Sans module
 * connu, le nom est tiré du nom technique, que la page montre toujours en dessous. Lecture seule : ce qui est
 * comparé, appliqué et journalisé reste la valeur enregistrée.
 */
final class SettingLabel
{
    /**
     * @param array<string, mixed> $line ligne de SettingsFile::compare()
     * @return array<string, mixed> la même, avec « label », « old_text » et « new_text »
     */
    public static function describe(array $line): array
    {
        $name = (string) ($line['name'] ?? '');
        $risk = ($line['section'] ?? '') === SettingsFile::SECTION_RISK;

        return $line + [
            'label'    => $risk ? self::riskLabel($name) : self::label($name),
            'old_text' => $risk ? (string) $line['old'] : self::value($name, (string) $line['old']),
            'new_text' => $risk ? (string) $line['new'] : self::value($name, (string) $line['new']),
        ];
    }

    private static function riskLabel(string $name): string
    {
        $part = match ($name) {
            'matrix' => __('Levels', 'grcmanager'),
            'labels' => __('Labels', 'grcmanager'),
            'size'   => __('Size', 'grcmanager'),
            default  => $name,
        };

        return self::joined(__('Risk matrix', 'grcmanager'), $part);
    }

    public static function label(string $key): string
    {
        $direct = self::direct()[$key] ?? '';
        if ($direct !== '') {
            return $direct;
        }
        foreach (self::modules() as $prefix => $module) {
            if (!str_starts_with($key, $prefix . '_')) {
                continue;
            }
            $rest = substr($key, strlen($prefix) + 1);
            $part = self::parts()[$rest] ?? '';
            if ($part !== '') {
                return self::joined($module, $part);
            }

            return self::joined($module, str_replace('_', ' ', $rest));
        }

        return ucfirst(str_replace('_', ' ', $key));
    }

    private static function joined(string $module, string $part): string
    {
        return sprintf(__('%1$s: %2$s', 'grcmanager'), $module, $part);
    }

    /** Oui ou non, nom du groupe ou de l'entité, liste ; toute autre valeur telle quelle. */
    public static function value(string $key, string $value): string
    {
        if (preg_match('/_(enabled|verify_tls|allow_http|auto_read|bypass_proxy|private_networks)$/', $key) === 1) {
            return match ($value) {
                '1'     => __('Yes'),
                '0', '' => __('No'),
                default => $value,
            };
        }
        if (preg_match('/^\d+$/', $value) === 1) {
            if (preg_match('/(entities_id|_entity)$/', $key) === 1) {
                return self::entity((int) $value);
            }
            if (str_ends_with($key, 'groups_id')) {
                return self::group((int) $value);
            }
        }
        $list = str_starts_with($value, '[') ? json_decode($value, true) : null;
        if (is_array($list) && $list !== [] && array_filter($list, 'is_scalar') === $list) {
            return implode(', ', array_map('strval', $list));
        }

        return $value;
    }

    private static function entity(int $id): string
    {
        return (new Entity())->getFromDB($id) && Session::haveAccessToEntity($id)
            ? (string) Dropdown::getDropdownName('glpi_entities', $id)
            : self::unnamed($id);
    }

    private static function group(int $id): string
    {
        if ($id === 0) {
            return '';
        }
        $group = new Group();

        return $group->can($id, READ) ? (string) $group->fields['completename'] : self::unnamed($id);
    }

    /** Élément absent, ou que la personne ne peut pas lire : son numéro seulement. */
    private static function unnamed(int $id): string
    {
        return sprintf(__('ID %d', 'grcmanager'), $id);
    }

    /** @return array<string, string> réglages dont le nom technique ne dit pas le module */
    private static function direct(): array
    {
        return [
            'active_standards'             => __('Active standards', 'grcmanager'),
            'ciso_groups_id'               => CisoGroupWording::notificationTarget(),
            'ciso_email'                   => CisoGroupWording::notificationAddress(),
            BackupAlert::CONFIG_KEY        => __('Alert when an expected backup has not arrived', 'grcmanager'),
            ConnectorAlert::CONFIG_KEY     => __('Be warned when a connector fails', 'grcmanager'),
            'notification_branding_color'  => __('Color of the notifications', 'grcmanager'),
        ];
    }

    /** @return array<string, string> début du nom technique => module, du plus précis au plus court */
    private static function modules(): array
    {
        return [
            'codesecurity_forgejo' => 'Forgejo',
            'codesecurity_github'  => 'GitHub',
            'codesecurity_gitlab'  => 'GitLab',
            'codesecurity'         => CodeSecurity::getTypeName(),
            'endpoint_defender'    => 'Microsoft Defender',
            'endpoint_intune'      => 'Microsoft Intune',
            'endpoint'             => EndpointCompliance::getTypeName(),
            'vault_bitwarden'      => 'Bitwarden',
            'mfa_google'           => 'Google Workspace',
            'mfa_graph'            => 'Microsoft Entra ID',
            'mfa_okta'             => 'Okta',
            'backup_watch'         => __('Backup coverage: watched folder', 'grcmanager'),
            'configscan_watch'     => __('Configuration compliance: watched folder', 'grcmanager'),
            'attack_surface'       => ExternalAttackSurface::getTypeName(),
            'supplier_posture'     => SupplierPosture::getTypeName(),
            'service_status'       => ServiceStatus::getTypeName(),
            'trust_center'         => TrustCenter::getTypeName(),
            'crisis_alert'         => __('Crisis alert', 'grcmanager'),
            'policy_approval'      => __('Policy approval', 'grcmanager'),
            'virtualization'       => Virtualization::getTypeName(),
            'whistleblowing'       => __('Whistleblowing channel', 'grcmanager'),
            'endoflife'            => EndOfLife::getTypeName(),
            'uptimekuma'           => 'Uptime Kuma',
            'sentinelone'          => 'SentinelOne',
            'tenablesc'            => 'Tenable Security Center',
            'opmanager'            => 'OpManager',
            'librenms'             => 'LibreNMS',
            'centreon'             => 'Centreon',
            'trendv1'              => 'Trend Vision One',
            'proxmox'              => 'Proxmox VE',
            'vcenter'              => 'VMware vCenter',
            'channel'              => __('Team channel', 'grcmanager'),
            'zabbix'               => 'Zabbix',
            'sophos'               => 'Sophos Central',
            'falcon'               => 'CrowdStrike Falcon',
            'dtrack'               => 'Dependency-Track',
            'mantra'               => 'Mantra',
            'veeam'                => 'Veeam Backup & Replication',
            'hibp'                 => 'Have I Been Pwned',
            'eset'                 => 'ESET PROTECT',
            'prtg'                 => 'PRTG',
            'park'                 => ParkVulnerability::getTypeName(),
            'mcp'                  => __('MCP server', 'grcmanager'),
        ];
    }

    /** @return array<string, string> fin du nom technique => ce qui est réglé */
    private static function parts(): array
    {
        $entity = _n('Entity', 'Entities', 1);
        $address = __('Address', 'grcmanager');

        return [
            'enabled'          => __('Enabled', 'grcmanager'),
            'auto_read'        => __('Automatic reading', 'grcmanager'),
            'schedule_enabled' => __('Automatic reading', 'grcmanager'),
            'url'              => $address,
            'server'           => $address,
            'public_url'       => $address,
            'email'            => _n('Email', 'Emails', 1),
            'entities_id'      => $entity,
            'entity'           => $entity,
            'schedule_entity'  => $entity,
            'region'           => __('Region', 'grcmanager'),
            'cloud'            => __('Region', 'grcmanager'),
            'timeout'          => __('Maximum wait (seconds)', 'grcmanager'),
            'client_id'        => __('Client ID', 'grcmanager'),
            'username'         => __('Login', 'grcmanager'),
            'user'             => __('Login', 'grcmanager'),
            'verify_tls'       => __('Certificate check', 'grcmanager'),
            'allow_http'       => __('Unencrypted connection allowed', 'grcmanager'),
            'checks'           => __('Data read', 'grcmanager'),
            'dir'              => __('Folder', 'grcmanager'),
            'source'           => __('Source', 'grcmanager'),
            'title'            => __('Title', 'grcmanager'),
            'digest_frequency' => __('Report frequency', 'grcmanager'),
            'warning_days'     => __('Warning (days before)', 'grcmanager'),
            'token_days'       => __('Validity of a link (days)', 'grcmanager'),
        ];
    }
}
