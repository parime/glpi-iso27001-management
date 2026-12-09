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

namespace GlpiPlugin\Grcmanager\Services\Responsibility;

/**
 * Issue #612 : activités du SMSI proposées par défaut dans la matrice des responsabilités.
 *
 * Une activité par défaut est enregistrée avec sa clé et un nom vide : son libellé est traduit à
 * l'affichage, dans la langue de chaque personne. Dès que quelqu'un lui donne un nom, ce nom est
 * conservé tel quel ; une mise à jour du plugin n'ajoute que les activités qui n'ont jamais été
 * proposées (création de la table, puis suivi des clés proposées depuis #1413) et ne touche jamais
 * aux activités existantes.
 */
final class DefaultActivities
{
    /**
     * Clé => références (exigences des articles 4 à 10, mesures de l'Annexe A, articles du RGPD ;
     * voir ResponsibilityRules::normalizeCodes) et activité sensible (séparation des tâches).
     *
     * Issue #1413 : les nouvelles activités s'ajoutent à la fin, dans l'ordre d'affichage (le rang
     * d'une activité suit sa position). Les références des activités existantes ne valent que pour
     * les nouvelles installations : une mise à jour ne modifie jamais une activité déjà présente.
     *
     * @var array<string, array{codes: list<string>, sensitive: bool}>
     */
    public const CATALOG = [
        'risk_assessment'            => ['codes' => ['6.1.2', '8.2'], 'sensitive' => false],
        'risk_acceptance'            => ['codes' => ['6.1.3', '8.3'], 'sensitive' => true],
        'policy_approval'            => ['codes' => ['5.2', 'A.5.1'], 'sensitive' => false],
        'asset_inventory'            => ['codes' => ['A.5.9'], 'sensitive' => false],
        'access_rights'              => ['codes' => ['A.5.15', 'A.5.18'], 'sensitive' => true],
        'access_review'              => ['codes' => ['A.5.18'], 'sensitive' => true],
        'privileged_access'          => ['codes' => ['A.8.2'], 'sensitive' => true],
        'change_management'          => ['codes' => ['A.8.32'], 'sensitive' => true],
        'backups'                    => ['codes' => ['A.8.13'], 'sensitive' => false],
        'log_review'                 => ['codes' => ['A.8.15', 'A.8.16'], 'sensitive' => true],
        'vulnerability_management'   => ['codes' => ['A.8.8'], 'sensitive' => false],
        'incident_management'        => ['codes' => ['A.5.24', 'A.5.26'], 'sensitive' => false],
        'supplier_security'          => ['codes' => ['A.5.19', 'A.5.20'], 'sensitive' => false],
        'awareness_training'         => ['codes' => ['7.2', '7.3', 'A.6.3'], 'sensitive' => false],
        'business_continuity'        => ['codes' => ['A.5.29', 'A.5.30'], 'sensitive' => false],
        'internal_audit'             => ['codes' => ['9.2.1'], 'sensitive' => true],
        'management_review'          => ['codes' => ['9.3.1', '9.3.2', '9.3.3'], 'sensitive' => false],
        // Issue #1413 : matrice SMSI type complétée.
        'isms_scope'                 => ['codes' => ['4.3'], 'sensitive' => false],
        'statement_of_applicability' => ['codes' => ['6.1.3'], 'sensitive' => true],
        'audit_programme'            => ['codes' => ['9.2.2'], 'sensitive' => false],
        'document_control'           => ['codes' => ['7.5.1', '7.5.2', '7.5.3'], 'sensitive' => false],
        'corrective_actions'         => ['codes' => ['10.1', '10.2'], 'sensitive' => true],
        'regulatory_watch'           => ['codes' => ['4.1', '4.2', 'A.5.31'], 'sensitive' => false],
        'joiners_leavers'            => ['codes' => ['A.6.1', 'A.6.5'], 'sensitive' => false],
        'information_classification' => ['codes' => ['A.5.12', 'A.5.13'], 'sensitive' => false],
        'breach_notification'        => ['codes' => ['A.5.34', 'GDPR.33', 'GDPR.34'], 'sensitive' => false],
        'isms_communication'         => ['codes' => ['7.4'], 'sensitive' => false],
        'security_testing'           => ['codes' => ['A.5.36', 'A.8.8'], 'sensitive' => true],
        'physical_incidents'         => ['codes' => ['A.7.1', 'A.7.2', 'A.7.4'], 'sensitive' => false],
    ];

    /**
     * Issue #1413 : activités proposées à la création de la table depuis #612. Une installation
     * antérieure au suivi des clés proposées les a toutes reçues (même si certaines ont été
     * supprimées depuis).
     *
     * @var list<string>
     */
    public const FIRST_KEYS = [
        'risk_assessment', 'risk_acceptance', 'policy_approval', 'asset_inventory', 'access_rights',
        'access_review', 'privileged_access', 'change_management', 'backups', 'log_review',
        'vulnerability_management', 'incident_management', 'supplier_security', 'awareness_training',
        'business_continuity', 'internal_audit', 'management_review',
    ];

    public static function exists(string $key): bool
    {
        return isset(self::CATALOG[$key]);
    }

    /**
     * Issue #1413 : activités du catalogue à proposer lors d'une mise à jour : jamais proposées
     * (une activité supprimée ne revient pas) et absentes de la table (pas de doublon).
     *
     * @param list<string>|null $offered clés déjà proposées (null : suivi absent, FIRST_KEYS)
     * @param list<string> $present clés des activités présentes, toutes entités confondues
     * @return list<string>
     */
    public static function toOffer(?array $offered, array $present): array
    {
        $skip = array_flip(array_merge($offered ?? self::FIRST_KEYS, $present));

        return array_values(array_filter(
            array_keys(self::CATALOG),
            static fn (string $key): bool => !isset($skip[$key])
        ));
    }

    /**
     * Suivi des clés proposées, enregistré dans la configuration du plugin (JSON) : null s'il est
     * absent ou illisible.
     *
     * @return list<string>|null
     */
    public static function decodeOffered(mixed $value): ?array
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $keys = json_decode($value, true);
        if (!is_array($keys)) {
            return null;
        }

        return array_values(array_filter($keys, 'is_string'));
    }

    /**
     * Suivi mis à jour : clés déjà proposées et clés du catalogue actuel.
     *
     * @param list<string>|null $offered
     */
    public static function encodeOffered(?array $offered): string
    {
        $keys = array_values(array_unique(array_merge($offered ?? self::FIRST_KEYS, array_keys(self::CATALOG))));

        return (string) json_encode($keys);
    }
}
