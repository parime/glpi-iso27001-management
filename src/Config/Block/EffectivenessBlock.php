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
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\EffectivenessReview;
use GlpiPlugin\Grcmanager\Install\Installer;
use Html;
use Session;

/**
 * Issue #2060 : le responsable d'une action peut-il vérifier seul son efficacité ?
 */
final class EffectivenessBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-effectiveness-config';

    public static function tab(): string
    {
        return 'controls';
    }

    public static function order(): int
    {
        return 16;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_effectiveness.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return ['effectiveness_separation' => EffectivenessReview::separationRequired()];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_effectiveness'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $needed = !empty($_POST[EffectivenessReview::SEPARATION_KEY]);
        if ($needed !== EffectivenessReview::separationRequired()) {
            EffectivenessReview::setSeparationRequired($needed);
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [EffectivenessReview::SEPARATION_KEY => $needed],
            ]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        Html::redirect(ConfigTabs::url('controls', self::ANCHOR));
    }
}
