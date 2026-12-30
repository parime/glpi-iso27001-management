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

use GlpiPlugin\Grcmanager\Compat\Base\RgsRequirementBase;
use GlpiPlugin\Grcmanager\Install\RgsTables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Rgs\RgsRules;
use GlpiPlugin\Grcmanager\Traits\AccreditedSystemRegisterTrait;

/**
 * Issue #1882 : registre du référentiel général de sécurité (RGS 2.0), par système homologué
 * (AccreditedSystemRegisterTrait). Le texte ne prévoit pas de profil : une règle sans objet pour le
 * système (pas de certificat, pas d'horodatage) est exclue sur sa fiche, avec une justification.
 *
 * La base légale du RGS a été abrogée fin 2026 : chaque écran et le PDF le disent (_rgs_warning.html.twig).
 */
class RgsRequirement extends RgsRequirementBase
{
    use AccreditedSystemRegisterTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    public static function getTable($classname = null)
    {
        return RgsTables::REQUIREMENTS;
    }

    protected static function systemsTable(): string
    {
        return RgsTables::SYSTEMS;
    }

    public static function framework(): string
    {
        return FrameworkSelection::RGS;
    }

    public static function rules(): string
    {
        return RgsRules::class;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('RGS requirement', 'RGS requirements', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-building-bank';
    }

    /** @return array<string, string> */
    public static function profileLabels(): array
    {
        return [
            RgsRules::PROFILE_ALL => __('All the chapters', 'grcmanager'),
        ];
    }
}
