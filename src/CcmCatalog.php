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
use GlpiPlugin\Grcmanager\Services\Ccm\CcmRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;

/**
 * Issue #1875 : catalogue CCM / CAIQ de l'organisation, c'est-à-dire le référentiel personnalisé qu'elle
 * a créé en important elle-même le fichier OSCAL officiel (lecture, contrôles et simulation :
 * CustomFrameworkImportBlock). Le plugin ne livre rien de la CCM (voir la licence dans CcmRules) ; seul
 * le numéro du référentiel choisi est enregistré ici.
 */
final class CcmCatalog
{
    public const CONFIG_KEY = 'ccm_custom_framework';

    /** Choix refusé : fichier absent ou sans la structure attendue. */
    public const ERROR_STRUCTURE = 'structure';
    /** Choix refusé : droit d'utiliser le fichier non confirmé. */
    public const ERROR_LICENCE = 'licence';

    /** @var array{id: int, name: string, version: string, date: string}|null lu une fois par requête */
    private static ?array $framework = null;

    /** @var array<string, array<string, string>>|null */
    private static ?array $items = null;

    public static function reset(): void
    {
        self::$framework = null;
        self::$items = null;
    }

    /**
     * Référentiel personnalisé choisi ; id 0 si aucun n'est choisi ou s'il a été supprimé.
     *
     * @return array{id: int, name: string, version: string, date: string}
     */
    public static function framework(): array
    {
        if (self::$framework === null) {
            self::$framework = ['id' => 0, 'name' => '', 'version' => '', 'date' => ''];
            $values = Config::getConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [self::CONFIG_KEY]);
            $id = (int) ($values[self::CONFIG_KEY] ?? 0);
            $framework = new CustomFramework();
            if ($id > 0 && $framework->getFromDB($id)) {
                self::$framework = [
                    'id'      => $id,
                    'name'    => (string) $framework->fields['name'],
                    'version' => (string) $framework->fields['version'],
                    'date'    => (string) ($framework->fields['date_import'] ?? ''),
                ];
            }
        }

        return self::$framework;
    }

    /**
     * Questions du catalogue choisi, dans son ordre (voir CcmRules::items()).
     *
     * @return array<string, array<string, string>>
     */
    public static function items(): array
    {
        if (self::$items === null) {
            $id = self::framework()['id'];
            self::$items = $id > 0 ? CcmRules::items(CustomFramework::getRequirements($id)) : [];
        }

        return self::$items;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map('strval', array_keys(self::items()));
    }

    /**
     * Référentiels importés qui ont la structure de la CCM ; celui déjà choisi reste proposé, sinon
     * enregistrer les entités l'effacerait.
     *
     * @return array<int, string> id => nom et version
     */
    public static function candidates(): array
    {
        $current = self::framework()['id'];
        $candidates = [];
        foreach (CustomFramework::getList() as $row) {
            $id = (int) $row['id'];
            if ($id === $current || CcmRules::isCcm(CustomFramework::getRequirements($id))) {
                $candidates[$id] = trim($row['name'] . ' ' . $row['version']);
            }
        }

        return $candidates;
    }

    /**
     * Choisit le référentiel (0 : aucun). $allowed : la personne confirme que son organisation peut
     * utiliser ce fichier, demandé à chaque nouveau choix.
     *
     * @return string '' si le choix est enregistré, sinon ERROR_*
     */
    public static function choose(int $frameworkId, bool $allowed): string
    {
        if ($frameworkId > 0) {
            if (!$allowed) {
                return self::ERROR_LICENCE;
            }
            if (!isset(self::candidates()[$frameworkId])) {
                return self::ERROR_STRUCTURE;
            }
        }
        Config::setConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [self::CONFIG_KEY => max(0, $frameworkId)]);
        self::reset();

        return '';
    }
}
