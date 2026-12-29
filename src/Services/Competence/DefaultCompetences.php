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

namespace GlpiPlugin\Grcmanager\Services\Competence;

use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #774 : fonctions du SMSI et compétences proposées par défaut (bouton de la page des
 * compétences, jamais à l'installation). Elles sont enregistrées avec leur clé et leur nom dans la
 * langue de la personne qui les ajoute, pour rester lisibles dans les listes de GLPI. Un ajout ne
 * reprend que ce qui manque (clé déjà présente dans les entités visibles) et ne modifie jamais
 * l'existant.
 */
final class DefaultCompetences
{
    /** @var list<string> */
    public const COMPETENCES = [
        'awareness', 'isms_governance', 'risk_management', 'incident_response', 'access_management',
        'secure_administration', 'secure_development', 'data_protection', 'business_continuity',
        'internal_audit',
    ];

    /**
     * Fonction => compétence => [niveau exigé, façon de l'acquérir].
     *
     * @var array<string, array<string, array{0: int, 1: string}>>
     */
    public const FUNCTIONS = [
        'ciso' => [
            'isms_governance'   => [3, 'certification'],
            'risk_management'   => [3, 'training'],
            'incident_response' => [2, 'training'],
            'internal_audit'    => [2, 'training'],
            'awareness'         => [3, 'experience'],
        ],
        'dpo' => [
            'data_protection' => [3, 'certification'],
            'risk_management' => [2, 'training'],
            'awareness'       => [2, 'training'],
        ],
        'top_management' => [
            'isms_governance' => [1, 'training'],
            'risk_management' => [1, 'training'],
            'awareness'       => [1, 'training'],
        ],
        'sysadmin' => [
            'secure_administration' => [3, 'experience'],
            'access_management'     => [2, 'training'],
            'incident_response'     => [2, 'training'],
            'business_continuity'   => [2, 'training'],
            'awareness'             => [2, 'training'],
        ],
        'developer' => [
            'secure_development' => [2, 'training'],
            'awareness'          => [1, 'training'],
        ],
        'technician' => [
            'access_management' => [1, 'training'],
            'incident_response' => [1, 'training'],
            'awareness'         => [2, 'training'],
        ],
        'all_staff' => [
            'awareness' => [1, 'training'],
        ],
        // Issue #1565 : fonction générique des autres normes (ISO 9001, 14001, 45001, TAPA).
        'system_manager' => [
            'isms_governance' => [3, 'training'],
            'risk_management' => [2, 'training'],
            'internal_audit'  => [2, 'training'],
            'awareness'       => [2, 'training'],
        ],
    ];

    /**
     * Issue #1565 : fonctions et rôles propres à des normes, proposés seulement si l'une d'elles est
     * active (RSSI : ISO 27001 ; DPO : RGPD ; responsable du système de management : les autres).
     * Les autres fonctions sont communes.
     *
     * @var array<string, list<string>>
     */
    public const STANDARDS = [
        'ciso'           => [StandardRules::ISO27001],
        'dpo'            => [StandardRules::GDPR],
        'system_manager' => [
            StandardRules::ISO9001, StandardRules::ISO14001, StandardRules::ISO45001, StandardRules::TAPA,
            // Issue #1812 : management de l'énergie.
            StandardRules::ISO50001,
            // Issue #1880 : management de la conformité.
            StandardRules::ISO37301,
            // Issue #1881 : management anticorruption.
            StandardRules::ISO37001,
        ],
    ];

    /**
     * La fonction ou le rôle $key est-il proposé avec les normes actives $active ?
     *
     * @param list<string> $active
     */
    public static function offered(string $key, array $active): bool
    {
        $standards = self::STANDARDS[$key] ?? null;

        return $standards === null || array_intersect($standards, $active) !== [];
    }

    public static function competenceExists(string $key): bool
    {
        return in_array($key, self::COMPETENCES, true);
    }

    public static function functionExists(string $key): bool
    {
        return isset(self::FUNCTIONS[$key]);
    }
}
