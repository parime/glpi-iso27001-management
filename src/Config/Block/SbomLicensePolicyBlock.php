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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SbomLicense;
use GlpiPlugin\Grcmanager\Services\Sbom\LicensePolicyRules as Rules;
use GlpiPlugin\Grcmanager\Services\Sbom\SpdxLicenseList;
use Html;
use Session;

/**
 * Issue #1446 : règles de licence des composants des SBOM (Configuration > Plugins > GRC Manager,
 * onglet « Parc ») : licences SPDX autorisées, à examiner ou interdites, familles de copyleft
 * proposées (Blue Oak Council), statut des licences sans règle. Les constats sont dans l'onglet
 * « SBOM et VEX » des applications. Droits : lecture du plugin pour voir, modification pour
 * enregistrer.
 */
final class SbomLicensePolicyBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-sbom-license-policy';

    public static function tab(): string
    {
        return 'assets';
    }

    public static function order(): int
    {
        return 75;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_sbom_license_policy.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $policy = SbomLicense::getPolicy();
        $grouped = [Rules::FORBIDDEN => [], Rules::REVIEW => [], Rules::ALLOWED => []];
        foreach ($policy['rules'] as $key => $status) {
            $base = explode(' WITH ', $key)[0];
            $canonical = SpdxLicenseList::canonicalLicense($base);
            $grouped[$status][] = [
                'key'  => $key,
                'name' => $canonical !== null && $canonical === $key ? SpdxLicenseList::licenseName($canonical) : '',
                'url'  => $canonical !== null ? SpdxLicenseList::url($canonical) : '',
            ];
        }
        $families = [];
        foreach (SbomLicense::familyLabels() as $family => $label) {
            $families[$family] = ['label' => $label, 'ids' => SpdxLicenseList::FAMILIES[$family]];
        }

        return [
            'sbom_license' => [
                'policy'        => $policy,
                'grouped'       => $grouped,
                'count'         => count($policy['rules']),
                'families'      => $families,
                'licenses'      => array_keys(SpdxLicenseList::currentLicenses()),
                'can_manage'    => SbomLicense::canManagePolicy(),
                'spdx_version'  => SpdxLicenseList::version(),
                'spdx_date'     => SpdxLicenseList::releaseDate(),
                'spdx_url'      => SpdxLicenseList::LIST_URL,
                'spec_url'      => SbomLicense::SPEC_URL,
                'families_url'  => SpdxLicenseList::FAMILIES_SOURCE,
                'max_rules'     => Rules::MAX_RULES,
            ] + SbomLicense::labels(),
        ];
    }

    public static function handle(): bool
    {
        $actions = ['save_sbom_license_default', 'add_sbom_license_rules', 'apply_sbom_license_family',
            'delete_sbom_license_rule', 'reset_sbom_license_policy'];
        $action = '';
        foreach ($actions as $candidate) {
            if (isset($_POST[$candidate])) {
                $action = $candidate;
                break;
            }
        }
        if ($action === '') {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);

        $before = SbomLicense::getPolicy();
        $policy = $before;
        $status = is_string($_POST['sbom_license_status'] ?? null) ? $_POST['sbom_license_status'] : '';
        $valid = in_array($status, Rules::STATUSES, true);
        switch ($action) {
            case 'save_sbom_license_default':
                if ($valid) {
                    $policy['default'] = $status;
                }
                break;
            case 'add_sbom_license_rules':
                $ids = $_POST['sbom_license_ids'] ?? null;
                $parsed = Rules::parseKeys(is_string($ids) ? $ids : '');
                if ($valid) {
                    foreach ($parsed['keys'] as $key) {
                        $policy['rules'][$key] = $status;
                    }
                }
                if ($parsed['invalid'] !== []) {
                    Session::addMessageAfterRedirect(htmlescape(sprintf(
                        __('Not an identifier of the SPDX licence list (or a LicenseRef- reference): %s', 'grcmanager'),
                        implode(', ', $parsed['invalid'])
                    )), false, ERROR);
                }
                break;
            case 'apply_sbom_license_family':
                $family = is_string($_POST['sbom_license_family'] ?? null) ? $_POST['sbom_license_family'] : '';
                if ($valid && isset(SpdxLicenseList::FAMILIES[$family])) {
                    foreach (SpdxLicenseList::FAMILIES[$family] as $id) {
                        $policy['rules'][$id] = $status;
                    }
                }
                break;
            case 'delete_sbom_license_rule':
                $key = is_string($_POST['sbom_license_key'] ?? null) ? $_POST['sbom_license_key'] : '';
                unset($policy['rules'][$key]);
                break;
            default:
                $policy = null;
        }
        if ($action !== 'delete_sbom_license_rule' && $action !== 'reset_sbom_license_policy' && !$valid) {
            Session::addMessageAfterRedirect(htmlescape(__('Choose a status.', 'grcmanager')), false, ERROR);
        }
        $after = SbomLicense::setPolicy($policy);
        if ($after !== $before) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [SbomLicense::POLICY_KEY => $after],
            ]);
            Session::addMessageAfterRedirect(htmlescape(__('Licence rules saved.', 'grcmanager')));
        }
        Html::redirect(SbomLicense::settingsUrl());
    }
}
