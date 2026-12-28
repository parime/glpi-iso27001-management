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

namespace GlpiPlugin\Grcmanager\Services\Standard;

/**
 * Issue #1880 : exigences d'une norme suivie (réglage « Normes actives »), évaluées par entité
 * (StandardRequirements, StandardAssessment). Une norme de plus fournit un catalogue et une page.
 *
 * Droit d'auteur : numéros seulement, vérifiés dans un sommaire public cité par le catalogue ; les
 * intitulés affichés sont des résumés rédigés par le projet, jamais le texte de la norme.
 */
interface RequirementCatalog
{
    /** Norme et édition, par exemple « ISO 37301:2021 ». */
    public static function edition(): string;

    /** Sommaire public où les numéros ont été vérifiés. */
    public static function sourceUrl(): string;

    /**
     * Exigences, dans l'ordre de la norme : écran du plugin qui aide à y répondre (nom de classe sans
     * espace de noms, vide si aucun) et correspondances indicatives.
     *
     * @return array<string, array{module: string, isms: list<string>, annex_a: list<string>, gdpr: list<string>}>
     */
    public static function requirements(): array;
}
