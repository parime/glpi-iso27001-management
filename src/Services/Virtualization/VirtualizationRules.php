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

namespace GlpiPlugin\Grcmanager\Services\Virtualization;

/**
 * Issue #840 : logique pure des contrôles de sécurité de la virtualisation (A.5.9 inventaire,
 * A.8.13 / A.8.14 redondance), sans base de données ni réseau : adresse des serveurs, identifiant
 * SMBIOS d'une VM, instantanés anciens, haute disponibilité et concentration des VM critiques sur
 * un seul hôte.
 *
 * Le plugin lit seulement : rien n'est jamais lancé ni modifié dans Proxmox VE ou vCenter.
 */
final class VirtualizationRules
{
    public const SOURCE_PROXMOX = 'proxmox';
    public const SOURCE_VCENTER = 'vcenter';
    public const SOURCES = [self::SOURCE_PROXMOX, self::SOURCE_VCENTER];

    /** Âge maximal d'un instantané (jours), par défaut et au plus. */
    public const DEFAULT_SNAPSHOT_DAYS = 7;
    public const MAX_SNAPSHOT_DAYS = 365;

    /** État de haute disponibilité d'une VM. */
    public const HA_PROTECTED = 'protected';
    public const HA_NONE = 'none';
    /** Inconnu : l'API ne le dit pas (hôte vCenter hors cluster lu, droits insuffisants). */
    public const HA_UNKNOWN = 'unknown';

    /**
     * Adresse d'un serveur (Proxmox VE ou vCenter) saisie par l'administrateur : schéma https, ou
     * http si les adresses internes sont autorisées ; sans identifiants, requête ni fragment. Un
     * chemin d'API collé par erreur (« /api2/json », « /api », « /ui ») est retiré. null si refusée.
     */
    public static function normalizeBaseUrl(string $url, bool $allowHttp = false): ?string
    {
        $parts = parse_url(trim($url));
        if (
            !is_array($parts) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
        ) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || !($scheme === 'https' || ($scheme === 'http' && $allowHttp))) {
            return null;
        }
        if (preg_match('/^[a-z0-9.\-]+$|^\[[0-9a-f:.]+\]$/', $host) !== 1) {
            return null;
        }
        $path = (string) ($parts['path'] ?? '');
        if ($path !== '' && (preg_match('#^[A-Za-z0-9/_.\-~]*$#', $path) !== 1 || str_contains($path, '..'))) {
            return null;
        }
        $path = rtrim($path, '/');
        $path = preg_replace('#/(api2/json|api2|api|ui|rest)$#i', '', $path) ?? '';

        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . (int) $parts['port'] : '') . $path;
    }

    /**
     * Identifiant d'un jeton d'API Proxmox VE, de la forme « utilisateur@domaine!nom »
     * (https://pve.proxmox.com/wiki/Proxmox_VE_API#API_Tokens). Chaîne vide s'il est refusé.
     */
    public static function normalizeTokenId(string $tokenId): string
    {
        $tokenId = trim($tokenId);

        return preg_match('/^[A-Za-z0-9._\-]+@[A-Za-z0-9._\-]+![A-Za-z][A-Za-z0-9._\-]*$/', $tokenId) === 1
            ? $tokenId : '';
    }

    /**
     * Identifiant SMBIOS (UUID) lu dans la propriété « smbios1 » de la configuration d'une VM
     * Proxmox VE : « [base64=<1|0>] [,family=...] [,uuid=<UUID>] ... »
     * (https://pve.proxmox.com/pve-docs/qm.conf.5.html). Chaîne vide s'il est absent.
     */
    public static function smbiosUuid(string $smbios1): string
    {
        foreach (explode(',', $smbios1) as $pair) {
            [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            if (strtolower(trim($key)) === 'uuid') {
                return self::normalizeUuid($value);
            }
        }

        return '';
    }

    /**
     * UUID comparable (minuscules, avec tirets), ou chaîne vide s'il n'en est pas un ou s'il est nul.
     */
    public static function normalizeUuid(string $uuid): string
    {
        $hex = strtolower(preg_replace('/[^0-9a-fA-F]/', '', $uuid) ?? '');
        if (strlen($hex) !== 32 || trim($hex, '0') === '' || trim($hex, 'f') === '') {
            return '';
        }

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-'
            . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    /**
     * @return array{snapshot_days: int}
     */
    public static function normalizeSettings(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $days = $raw['snapshot_days'] ?? null;

        return [
            'snapshot_days' => is_numeric($days)
                ? max(1, min(self::MAX_SNAPSHOT_DAYS, (int) $days)) : self::DEFAULT_SNAPSHOT_DAYS,
        ];
    }

    /**
     * Instantané plus ancien que le seuil : un instantané n'est pas une sauvegarde, et un ancien
     * instantané grossit, ralentit la VM et garde des données qui devraient avoir disparu.
     */
    public static function isSnapshotOld(?int $oldest, int $now, int $maxDays): bool
    {
        return $oldest !== null && $oldest > 0 && ($now - $oldest) > $maxDays * 86400;
    }

    /**
     * État de haute disponibilité d'une VM Proxmox VE : la propriété « hastate » de
     * /cluster/resources n'est renseignée que pour les VM gérées par le gestionnaire HA.
     */
    public static function proxmoxHa(string $hastate): string
    {
        return trim($hastate) !== '' ? self::HA_PROTECTED : self::HA_NONE;
    }

    /**
     * État de haute disponibilité d'une VM vCenter : vSphere HA activé sur le cluster de son hôte
     * (Cluster.Summary.ha_enabled). Hôte hors cluster : pas de haute disponibilité ; cluster sans
     * réponse : inconnu.
     */
    public static function vcenterHa(string $cluster, ?bool $haEnabled): string
    {
        if ($cluster === '') {
            return self::HA_NONE;
        }
        if ($haEnabled === null) {
            return self::HA_UNKNOWN;
        }

        return $haEnabled ? self::HA_PROTECTED : self::HA_NONE;
    }

    /**
     * Concentration des VM critiques (A.8.14) : groupes (processus métier, ou l'ensemble des VM
     * critiques d'une source) dont au moins deux VM tournent toutes sur un seul hôte. Une panne de
     * cet hôte arrête tout le groupe, même quand la haute disponibilité redémarre les VM ailleurs.
     *
     * @param array<string, list<array{key: string, host: string}>> $groups libellé du groupe => VM
     * @return list<array{group: string, host: string, vms: list<string>}>
     */
    public static function concentrations(array $groups): array
    {
        $alerts = [];
        foreach ($groups as $group => $vms) {
            $keys = [];
            $hosts = [];
            foreach ($vms as $vm) {
                $keys[$vm['key']] = true;
                if ($vm['host'] !== '') {
                    $hosts[$vm['host']] = true;
                }
            }
            if (count($keys) >= 2 && count($hosts) === 1) {
                $alerts[] = [
                    'group' => (string) $group,
                    'host'  => (string) array_key_first($hosts),
                    'vms'   => array_map('strval', array_keys($keys)),
                ];
            }
        }

        return $alerts;
    }

    /**
     * Nom du système invité d'une VM Proxmox VE d'après « ostype » (valeurs documentées de
     * /nodes/{node}/qemu/{vmid}/config et /nodes/{node}/lxc/{vmid}/config) ; non traduit (noms de
     * produits), la valeur brute pour une valeur inconnue.
     */
    public static function proxmoxOsLabel(string $ostype): string
    {
        $labels = [
            'other'  => '',
            'wxp'    => 'Windows XP',
            'w2k'    => 'Windows 2000',
            'w2k3'   => 'Windows 2003',
            'w2k8'   => 'Windows 2008',
            'wvista' => 'Windows Vista',
            'win7'   => 'Windows 7',
            'win8'   => 'Windows 8/2012/2012r2',
            'win10'  => 'Windows 10/2016/2019',
            'win11'  => 'Windows 11/2022/2025',
            'l24'    => 'Linux 2.4',
            'l26'    => 'Linux',
            'solaris' => 'Solaris',
            'debian' => 'Debian',
            'devuan' => 'Devuan',
            'ubuntu' => 'Ubuntu',
            'centos' => 'CentOS',
            'fedora' => 'Fedora',
            'opensuse' => 'openSUSE',
            'archlinux' => 'Arch Linux',
            'alpine' => 'Alpine',
            'gentoo' => 'Gentoo',
            'nixos'  => 'NixOS',
            'unmanaged' => '',
        ];
        $ostype = strtolower(trim($ostype));

        return $labels[$ostype] ?? $ostype;
    }

    /**
     * État de marche normalisé : « running », « stopped », « suspended » ou la valeur brute.
     * Proxmox VE : « running », « stopped » (/cluster/resources) ; vCenter : POWERED_ON,
     * POWERED_OFF, SUSPENDED (Power.State).
     */
    public static function powerState(string $state): string
    {
        return match (strtoupper(trim($state))) {
            'RUNNING', 'POWERED_ON'   => 'running',
            'STOPPED', 'POWERED_OFF'  => 'stopped',
            'SUSPENDED', 'PAUSED'     => 'suspended',
            default                   => strtolower(trim($state)),
        };
    }
}
