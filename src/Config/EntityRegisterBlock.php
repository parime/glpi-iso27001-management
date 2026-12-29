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

namespace GlpiPlugin\Grcmanager\Config;

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Install\Installer;
use Html;
use Session;

/**
 * Bloc de l'onglet Référentiels qui règle, entité par entité, un registre national (BSI C5 #1872,
 * Cyber Essentials #1884). Enregistrement commun : seules les entités de la session sont modifiables,
 * choisir une valeur crée le registre, rien n'est supprimé.
 */
abstract class EntityRegisterBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'frameworks';
    }

    /**
     * Registre réglé par le bloc (NationalRegisterTrait).
     *
     * @return class-string
     */
    abstract protected static function register(): string;

    /** Champ du formulaire : entité => valeur choisie. */
    abstract protected static function field(): string;

    /** Bouton d'enregistrement du formulaire. */
    abstract protected static function action(): string;

    /** Message après l'enregistrement. */
    abstract protected static function savedMessage(int $created): string;

    public static function handle(): bool
    {
        if (!isset($_POST[static::action()])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);

        $register = static::register();
        $changes = [];
        $created = 0;
        foreach ((array) ($_POST[static::field()] ?? []) as $entityId => $category) {
            $entityId = (int) $entityId;
            if (!Session::haveAccessToEntity($entityId)) {
                continue;
            }
            $category = $register::normalizeCategory($category);
            if ($category === $register::categoryOf($entityId)) {
                continue;
            }
            $created += $register::setCategory($entityId, $category);
            $changes[static::field() . '_' . $entityId] = $category;
        }
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
            Session::addMessageAfterRedirect(htmlescape(static::savedMessage($created)));
        }
        Html::back(); // never : redirige vers l'onglet
    }
}
