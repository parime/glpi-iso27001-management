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

namespace GlpiPlugin\Grcmanager\Services\Notification;

use GlpiPlugin\Grcmanager\Services\Risk\RiskAppetiteRules;

/**
 * Issue #1906 : règles pures des messages vers un canal d'équipe (voir ChannelNotification), sans
 * GLPI : changements d'état qui déclenchent un événement, entité couverte, contenu gardé.
 */
final class ChannelRules
{
    /** Balises du message, toutes les autres sont vidées quand il part vers le canal. */
    public const TAGS = ['event', 'type', 'id', 'state', 'title', 'url'];

    /** Statuts d'un objet ITIL de GLPI (CommonITILObject) : nouveau, en cours (attribué, planifié), en attente. */
    private const STATUS_NEW = 1;
    private const STATUSES_IN_PROGRESS = [2, 3, 4];

    /**
     * Incident qualifié : il quitte l'état « Nouveau » pour être pris en charge. Un incident enregistré
     * déjà résolu ou clos (reprise d'historique) n'est pas concerné.
     */
    public static function isQualified(int $previousStatus, int $status): bool
    {
        return $previousStatus === self::STATUS_NEW && in_array($status, self::STATUSES_IN_PROGRESS, true);
    }

    /** Risque ouvert qui passe au-dessus de l'appétence (déjà au-dessus : rien de nouveau). */
    public static function crossesAppetite(string $previous, string $position, string $status): bool
    {
        return $status !== 'closed'
            && RiskAppetiteRules::isAboveAppetite($position)
            && !RiskAppetiteRules::isAboveAppetite($previous);
    }

    /** Non-conformité à traiter : ni une observation, ni une non-conformité close ou vérifiée. */
    public static function isOpenNonconformity(string $findingType, string $status): bool
    {
        return $findingType === 'nonconformity' && in_array($status, ['open', 'in_progress'], true);
    }

    /**
     * @param list<int> $subEntities sous-entités de l'entité réglée
     */
    public static function coversEntity(int $entity, int $scope, bool $recursive, array $subEntities): bool
    {
        return $entity === $scope || ($recursive && in_array($entity, $subEntities, true));
    }

    /**
     * Données d'un message vers le canal : les balises du canal et les libellés restent, toutes les
     * autres sont vidées (texte vide, liste vide), quel que soit le modèle choisi par l'administrateur.
     *
     * @param array<string, mixed>  $data    balises calculées pour le modèle
     * @param array<string, string> $content contenu du canal (clés de TAGS)
     * @return array<string, mixed>
     */
    public static function reduce(array $data, array $content): array
    {
        foreach ($data as $tag => $value) {
            if (!str_starts_with((string) $tag, '##lang.')) {
                $data[$tag] = is_array($value) ? [] : '';
            }
        }

        return array_merge($data, self::tags($content));
    }

    /**
     * @param array<string, string> $content
     * @return array<string, string>
     */
    public static function tags(array $content): array
    {
        $tags = [];
        foreach (self::TAGS as $tag) {
            $tags['##channel.' . $tag . '##'] = $content[$tag] ?? '';
        }

        return $tags;
    }
}
