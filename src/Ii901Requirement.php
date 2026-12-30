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

use GlpiPlugin\Grcmanager\Compat\Base\Ii901RequirementBase;
use GlpiPlugin\Grcmanager\Install\Ii901Tables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Ii901\Ii901Rules;
use GlpiPlugin\Grcmanager\Traits\AccreditedSystemRegisterTrait;

/**
 * Issue #1882 : registre II 901 (systèmes sensibles et Diffusion Restreinte), par système homologué
 * (AccreditedSystemRegisterTrait). Le profil suit l'article 4 du texte.
 *
 * Aucune information Diffusion Restreinte ne doit être saisie ici : l'avertissement est affiché sur
 * chaque écran et dans le PDF (_ii901_warning.html.twig).
 */
class Ii901Requirement extends Ii901RequirementBase
{
    use AccreditedSystemRegisterTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    public static function getTable($classname = null)
    {
        return Ii901Tables::REQUIREMENTS;
    }

    protected static function systemsTable(): string
    {
        return Ii901Tables::SYSTEMS;
    }

    public static function framework(): string
    {
        return FrameworkSelection::II901;
    }

    public static function rules(): string
    {
        return Ii901Rules::class;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('II 901 rule', 'II 901 rules', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-lock-access';
    }

    /** @return array<string, string> */
    public static function profileLabels(): array
    {
        return [
            Ii901Rules::PROFILE_RESTRICTED       => __('Restricted information, outside the State', 'grcmanager'),
            Ii901Rules::PROFILE_SENSITIVE        => __('Sensitive information, outside the State', 'grcmanager'),
            Ii901Rules::PROFILE_STATE_RESTRICTED => __('Restricted information, State administration', 'grcmanager'),
        ];
    }
}
