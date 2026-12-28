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

namespace GlpiPlugin\Grcmanager\Services\Incident;

/**
 * Issue #1947 : champs qu'une copie d'incident (action « Dupliquer » de GLPI) ne reprend pas. Une copie
 * est un nouvel incident ouvert : ni référence, ni date, ni notification, ni décision de l'original. Ce qui
 * décrit l'incident (titre, description, type, gravité, risque lié, régimes auxquels il est soumis,
 * exercice...) est gardé.
 *
 * Les dates viennent de RegulatoryDeadlines et d'IncidentPhases : une échéance, un point de départ ou une
 * phase ajoutés là-bas sont écartés ici sans rien changer. IncidentCopyTest exige un choix pour toute autre
 * colonne ajoutée à la table. Logique pure, sans base ni session.
 */
final class IncidentCopy
{
    /** Champs propres à l'original, hors dates des échéances et des phases. */
    private const OWN_FIELDS = [
        // Identité : numérotée à la création ; l'identifiant EDR ou SIEM désigne l'alerte d'origine.
        'reference',
        'external_id',
        // Vie de l'incident : statut, clôture, attente et durées calculées par GLPI, corbeille, auteurs.
        'status',
        'is_deleted',
        'solvedate',
        'time_to_resolve',
        'begin_waiting_date',
        'waiting_duration',
        'close_delay_stat',
        'solve_delay_stat',
        'actiontime',
        'users_id_recipient',
        'users_id_lastupdater',
        // Conclusions exigées à la clôture (ISO 27001, A.5.27) : à établir pour chaque incident.
        'root_cause',
        'lessons_learned',
        // Alertes d'échéance déjà envoyées : gardées, elles feraient taire celles de la copie.
        'regulatory_alerts',
        // Classement DORA « majeur » : décision datée et motivée (DoraClassification), non copiée.
        'dora_major',
        // Démarche faite pour l'original : le fournisseur du système d'IA n'a pas pu être joint.
        'ai_act_provider_unreachable',
    ];

    /**
     * Colonnes remises à leur valeur par défaut sur la copie.
     *
     * @return list<string>
     */
    public static function resetFields(): array
    {
        return array_values(array_unique(array_merge(
            self::OWN_FIELDS,
            // Dates « notifié le » et points de départ saisis (NIS2, RGPD, DORA, CRA, AI Act).
            array_column(RegulatoryDeadlines::DEADLINES, 2),
            RegulatoryDeadlines::START_FIELDS,
            // Phases, dont la détection, point de départ des délais (GLPI y met l'heure de la copie),
            // et la clôture.
            array_values(IncidentPhases::PHASES)
        )));
    }

    /**
     * @param array<string, mixed> $input champs de l'original
     * @return array<string, mixed>
     */
    public static function prepare(array $input): array
    {
        return array_diff_key($input, array_flip(self::resetFields()));
    }
}
