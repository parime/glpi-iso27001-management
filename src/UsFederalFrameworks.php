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

use GlpiPlugin\Grcmanager\Config\Block\UsFederalBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Config\Tab\FrameworksTab;
use GlpiPlugin\Grcmanager\Install\Installer;
use Session;

/** Issue #1885 : ce que partagent les écrans des référentiels américains (réglage, évaluation). */
final class UsFederalFrameworks
{
    /** @var list<class-string<UsFederalRegister>> */
    public const REGISTERS = [Nist80053Register::class, CmmcRegister::class];

    /** Réglage des référentiels ; '' pour qui ne peut pas le modifier. */
    public static function configUrl(): string
    {
        return (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)
            ? ConfigTabs::url(FrameworksTab::key()) . '#' . UsFederalBlock::ANCHOR : '';
    }

    /** Registre du référentiel, null pour un autre référentiel. */
    public static function registerUrl(string $framework): ?string
    {
        foreach (self::REGISTERS as $register) {
            if ($register::framework() === $framework) {
                return $register::getSearchURL();
            }
        }

        return null;
    }

    /**
     * Mesures de chaque registre que la session peut ouvrir, pour l'évaluation par référentiel.
     *
     * @return array<string, list<array<string, mixed>>> référentiel => mesures
     */
    public static function measures(): array
    {
        $measures = [];
        foreach (self::REGISTERS as $register) {
            $rows = $register::assessmentMeasures();
            if ($rows !== null) {
                $measures[$register::framework()] = $rows;
            }
        }

        return $measures;
    }
}
