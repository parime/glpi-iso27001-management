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
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\UsFederal\CmmcCatalog;
use GlpiPlugin\Grcmanager\Services\UsFederal\Nist80053Catalog;

/**
 * Issue #1885 : réglages des référentiels américains (configuration du plugin, onglet Référentiels) :
 * référentiel personnalisé qui contient le catalogue SP 800-53 importé, ligne de base et niveau CMMC. Le
 * contexte de configuration du plugin est supprimé en entier à la désinstallation.
 */
final class UsFederalConfig
{
    public const FRAMEWORK_KEY = 'nist80053_framework';
    public const BASELINE_KEY = 'nist80053_baseline';
    public const LEVEL_KEY = 'cmmc_level';

    /** @var array<string, mixed>|null lu une fois par requête */
    private static ?array $values = null;

    /** @var array{items: array<string, array<string, mixed>>, missing: list<string>}|null */
    private static ?array $selection = null;

    public static function reset(): void
    {
        self::$values = null;
        self::$selection = null;
    }

    private static function value(string $key): mixed
    {
        self::$values ??= Config::getConfigurationValues(
            FrameworkConfig::CONFIG_CONTEXT,
            [self::FRAMEWORK_KEY, self::BASELINE_KEY, self::LEVEL_KEY]
        );

        return self::$values[$key] ?? null;
    }

    public static function baseline(): string
    {
        return Nist80053Catalog::normalizeBaseline(self::value(self::BASELINE_KEY));
    }

    public static function level(): int
    {
        return CmmcCatalog::normalizeLevel(self::value(self::LEVEL_KEY));
    }

    /**
     * Référentiel personnalisé choisi ; id 0 si aucun n'est choisi ou s'il a été supprimé.
     *
     * @return array{id: int, name: string, version: string, profile: string}
     */
    public static function framework(): array
    {
        $id = (int) self::value(self::FRAMEWORK_KEY);
        $framework = new CustomFramework();
        $found = $id > 0 && $framework->getFromDB($id);

        return [
            'id'      => $found ? $id : 0,
            'name'    => $found ? (string) $framework->fields['name'] : '',
            'version' => $found ? (string) $framework->fields['version'] : '',
            'profile' => $found ? (string) ($framework->fields['profile_title'] ?? '') : '',
        ];
    }

    /**
     * Mesures du SP 800-53 retenues par la ligne de base, et celles absentes du fichier importé.
     *
     * @return array{items: array<string, array<string, mixed>>, missing: list<string>}
     */
    public static function selection(): array
    {
        if (self::$selection === null) {
            $id = self::framework()['id'];
            self::$selection = $id > 0
                ? Nist80053Catalog::select(CustomFramework::getRequirements($id), self::baseline())
                : ['items' => [], 'missing' => []];
        }

        return self::$selection;
    }

    /**
     * Référentiels importés qui sont le SP 800-53 rév. 5 ; celui déjà choisi reste proposé, sinon
     * enregistrer un autre réglage l'effacerait.
     *
     * @return array<int, string> id => nom et version
     */
    public static function candidates(): array
    {
        $current = self::framework()['id'];
        $candidates = [];
        foreach (CustomFramework::getList() as $row) {
            $id = (int) $row['id'];
            if ($id === $current || Nist80053Catalog::isCatalog(CustomFramework::getRequirements($id))) {
                $candidates[$id] = trim($row['name'] . ' ' . $row['version']);
            }
        }

        return $candidates;
    }

    /**
     * Enregistre les réglages. Rien n'est supprimé des évaluations. Un référentiel qui n'est pas le
     * SP 800-53 est refusé.
     *
     * @return array<string, int|string>|null réglages changés, null si le référentiel est refusé
     */
    public static function save(int $frameworkId, mixed $baseline, mixed $level): ?array
    {
        $frameworkId = max(0, $frameworkId);
        if ($frameworkId > 0 && !isset(self::candidates()[$frameworkId])) {
            return null;
        }
        $wanted = [
            self::FRAMEWORK_KEY => $frameworkId,
            self::BASELINE_KEY  => Nist80053Catalog::normalizeBaseline($baseline),
            self::LEVEL_KEY     => CmmcCatalog::normalizeLevel($level),
        ];
        $before = [
            self::FRAMEWORK_KEY => self::framework()['id'],
            self::BASELINE_KEY  => self::baseline(),
            self::LEVEL_KEY     => self::level(),
        ];
        Config::setConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, $wanted);
        self::reset();

        return array_diff_assoc($wanted, $before);
    }
}
