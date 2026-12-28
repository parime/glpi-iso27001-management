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

use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ServiceAgreement;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementConfig;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementRules;
use Html;
use Session;

/**
 * Issue #1901 : fréquences et objectif proposés aux nouveaux accords de service, affichés quand le
 * référentiel ISO/IEC 20000-1 est actif.
 */
final class ServiceAgreementBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-service-agreement-config';

    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 82;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_service_agreement.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return ['service_agreement' => ServiceAgreementConfig::load() + [
            'enabled'    => ServiceAgreement::isModuleEnabled(),
            'max_months' => ServiceAgreementRules::MAX_MONTHS,
        ]];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_service_agreement_settings'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        ServiceAgreementConfig::save($_POST);
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        Html::back();
    }
}
