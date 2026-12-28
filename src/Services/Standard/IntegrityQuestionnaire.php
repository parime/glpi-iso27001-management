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
 * Issue #1881 : questionnaire d'intégrité d'un tiers (client, fournisseur, intermédiaire), créé à la
 * demande parmi les modèles de questionnaire fournisseur (issue #864). Données stables seulement : le
 * code reconnaît le modèle, les textes sont dans AntiBriberyRequirements. PHP pur.
 */
final class IntegrityQuestionnaire
{
    /** Code de la première question, qui sert à retrouver un modèle déjà créé. */
    public const MARKER = 'INTEGRITY01';

    /**
     * Code => réponse attendue, poids, preuve demandée. Une réponse n'écarte jamais un tiers : elle
     * attire l'attention de la personne qui décide.
     *
     * @var array<string, array{0: string, 1: int, 2: bool}>
     */
    public const QUESTIONS = [
        self::MARKER  => ['yes', 3, true],
        'INTEGRITY02' => ['yes', 3, true],
        'INTEGRITY03' => ['no', 5, false],
        'INTEGRITY04' => ['no', 3, false],
        'INTEGRITY05' => ['no', 2, false],
        'INTEGRITY06' => ['yes', 2, false],
        'INTEGRITY07' => ['yes', 2, false],
        'INTEGRITY08' => ['yes', 4, false],
        'INTEGRITY09' => ['yes', 2, false],
    ];
}
