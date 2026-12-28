<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Regulatory\RegulatoryFeedRules as Rules;
use GlpiPlugin\Grcmanager\Services\Regulatory\RegulatoryWatchConfig as Settings;
use Html;
use Session;

/** Issue #1869 : délai de qualification et sources publiques (aucune par défaut) de la veille réglementaire. */
final class RegulatoryWatchBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-regulatory-watch-config';

    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 110;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_regulatory_watch.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $enabled = Settings::sources();
        $state = Settings::state();
        $sources = [];
        foreach (Rules::SOURCES as $key => $source) {
            $sources[$key] = [
                'label'   => $source['label'],
                'url'     => $source['url'],
                'broad'   => $source['broad'],
                'enabled' => in_array($key, $enabled, true),
                'state'   => isset($state[$key])
                    ? ['date' => Html::convDateTime($state[$key]['date'])] + $state[$key] : null,
            ];
        }

        return [
            'regulatory_watch' => [
                'delay'     => Settings::delay(),
                'max_delay' => Settings::MAX_DELAY,
                'sources'   => $sources,
                'enabled'   => count($enabled),
                'keywords'  => implode("\n", Settings::keywords()),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_regulatory_watch'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Settings::save(
            (int) ($_POST['regulatory_delay'] ?? Settings::DEFAULT_DELAY),
            $_POST['regulatory_sources'] ?? [],
            (string) ($_POST['regulatory_keywords'] ?? '')
        );
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
