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

/**
 * Issue #1478 : droits propres à une rubrique du menu, à la place du droit commun du SMSI
 * (« Gouvernance de la sécurité »), réglés par profil dans l'onglet GRC Manager des profils.
 *
 * Chaque droit ouvre les écrans d'une rubrique (lecture, création, modification, corbeille,
 * suppression) et rien d'autre : un profil qui n'a que ce droit ne voit aucune autre rubrique du
 * plugin. Les écrans de la rubrique déclarent ce droit dans leur constante RIGHTNAME ; le menu, la
 * page d'accueil de la rubrique, les onglets, les listes, les actions massives et l'API de GLPI
 * suivent ainsi le droit de chaque classe.
 *
 * À sa création (Install\SectionRightsTables), chaque droit reprend pour chaque profil la valeur
 * du droit commun : personne ne gagne ni ne perd un accès à la mise à jour. Une rubrique ajoutée
 * à cette liste plus tard est reprise de la même façon à la mise à jour qui l'apporte.
 */
final class SectionRights
{
    /** Rubrique « Personnes et sensibilisation » : formations, hameçonnage, compétences, conformité. */
    public const PEOPLE = 'plugin_grcmanager_people';

    /**
     * Droits par rubrique, dans l'ordre de la matrice des profils, avec leur libellé.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            self::PEOPLE => __(
                'People and awareness (training, phishing simulations, skills, staff compliance)',
                'grcmanager'
            ),
        ];
    }

    /**
     * Noms des droits par rubrique, sans libellé (installation, tests).
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return [self::PEOPLE];
    }
}
