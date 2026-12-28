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
use GlpiPlugin\Grcmanager\CmmcRegister;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Nist80053Register;
use GlpiPlugin\Grcmanager\Services\UsFederal\Nist80053Catalog;
use GlpiPlugin\Grcmanager\UsFederalConfig;
use Html;
use Session;

/**
 * Issue #1885 : réglages des référentiels américains : fichier SP 800-53 importé, ligne de base, niveau
 * CMMC. Affiché quand l'un des deux référentiels est coché.
 */
final class UsFederalBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-us-federal';

    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 79;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_us_federal.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $nist = Nist80053Register::isFrameworkEnabled();
        $cmmc = CmmcRegister::isFrameworkEnabled();
        if (!$nist && !$cmmc) {
            return ['us_federal' => null];
        }
        $framework = UsFederalConfig::framework();
        $baselines = Nist80053Register::baselineLabels();
        if ($framework['profile'] === '' && UsFederalConfig::baseline() !== Nist80053Catalog::PROFILE) {
            unset($baselines[Nist80053Catalog::PROFILE]);
        }

        return ['us_federal' => [
            'nist'       => !$nist ? null : [
                'framework'  => $framework['id'],
                'candidates' => UsFederalConfig::candidates(),
                'baseline'   => UsFederalConfig::baseline(),
                'baselines'  => $baselines,
                'files_url'  => Nist80053Catalog::FILES_URL,
                'file'       => Nist80053Catalog::CATALOG_FILE,
                'import_url' => (bool) Session::haveRight(CustomFramework::RIGHTNAME, CREATE)
                    ? CustomFrameworkImportBlock::url() : '',
                'url'        => Nist80053Register::canView() ? Nist80053Register::getSearchURL() : '',
            ],
            'cmmc'       => !$cmmc ? null : [
                'level'  => UsFederalConfig::level(),
                'levels' => CmmcRegister::levelLabels(),
                'url'    => CmmcRegister::canView() ? CmmcRegister::getSearchURL() : '',
            ],
        ]];
    }

    /** Un réglage absent du formulaire (référentiel non coché) garde sa valeur. */
    public static function handle(): bool
    {
        if (!isset($_POST['update_us_federal'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $nist = Nist80053Register::isFrameworkEnabled();
        $changes = UsFederalConfig::save(
            $nist ? (int) ($_POST['nist80053_framework'] ?? 0) : UsFederalConfig::framework()['id'],
            $nist ? ($_POST['nist80053_baseline'] ?? null) : UsFederalConfig::baseline(),
            CmmcRegister::isFrameworkEnabled() ? ($_POST['cmmc_level'] ?? null) : UsFederalConfig::level()
        );
        if ($changes === null) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'This framework is not NIST SP 800-53 Rev. 5: import the official OSCAL file, then choose it.',
                'grcmanager'
            )), false, ERROR);
            Html::back(); // never : redirige vers l'onglet
        }
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('US frameworks: settings saved.', 'grcmanager')));
        Html::back(); // never : redirige vers l'onglet
    }
}
