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

use Config;
use GlpiPlugin\Grcmanager\Config\Block\ActiveStandardsBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use Session;

/**
 * Issue #2057 : ligne « Autres normes disponibles » du tableau de bord et de la page des référentiels. Une
 * norme inactive n'a plus de menu : sans cette ligne, rien ne disait qu'elle existe ni où l'activer.
 *
 * Chacun peut la masquer sur son navigateur ; l'encadré « Normes actives » la masque pour tout le monde.
 */
final class AvailableStandards
{
    public const HIDDEN_KEY = 'available_standards_hidden';

    /** Réglage créé s'il manque (installation et mise à jour, rejouable) : ligne affichée. */
    public static function createMissingSetting(): void
    {
        $known = Config::getConfigurationValues(ActiveStandards::CONFIG_CONTEXT, [self::HIDDEN_KEY]);
        if (!isset($known[self::HIDDEN_KEY])) {
            self::hide(false);
        }
    }

    public static function isHidden(): bool
    {
        $values = Config::getConfigurationValues(ActiveStandards::CONFIG_CONTEXT, [self::HIDDEN_KEY]);

        return (string) ($values[self::HIDDEN_KEY] ?? '0') === '1';
    }

    public static function hide(bool $hidden): void
    {
        Config::setConfigurationValues(ActiveStandards::CONFIG_CONTEXT, [self::HIDDEN_KEY => $hidden ? '1' : '0']);
    }

    /**
     * Données de _available_standards.html.twig, ou null s'il n'y a rien à montrer.
     *
     * @return array{keys: list<string>, names: list<string>, can_edit: bool, config_url: string}|null
     */
    public static function data(): ?array
    {
        $inactive = array_filter(ActiveStandards::describe(), static fn (array $row): bool => !$row['active']);
        if ($inactive === [] || self::isHidden()) {
            return null;
        }

        return [
            'keys'       => array_column($inactive, 'key'),
            'names'      => array_values(array_map(
                static fn (array $row): string => self::shortName($row['label']),
                $inactive
            )),
            'can_edit'   => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE),
            'config_url' => ConfigTabs::anchorUrl(ActiveStandardsBlock::ANCHOR),
        ];
    }

    /** « ISO 9001 : qualité » devient « ISO 9001 (qualité) », lisible dans une liste. */
    public static function shortName(string $label): string
    {
        $parts = preg_split('/\s*:\s*/u', $label, 2);

        // « Loi Sapin II : mesures anticorruption (France) » : pas de parenthèses imbriquées.
        return is_array($parts) && count($parts) === 2
            ? $parts[0] . ' (' . strtr($parts[1], [' (' => ', ', ')' => '']) . ')'
            : $label;
    }
}
