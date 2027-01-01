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

namespace GlpiPlugin\Grcmanager\Traits;

use GlpiPlugin\Grcmanager\FormPreset;
use GlpiPlugin\Grcmanager\Risk;
use Session;
use User;

/**
 * Fiche du plugin qui a un responsable et des risques liés dans le registre (zone IEC 62443, objet cible
 * d'IT-Grundschutz), par la table de liaison des risques.
 */
trait LinkedRisksTrait
{
    /**
     * Nom du responsable : droit de lire les comptes, puis entité. Pas de can() ici : sous GLPI 12, il
     * refuse aussi un compte tant que le mot de passe n'a pas été ressaisi.
     */
    public static function ownerName(int $userId): string
    {
        return match (true) {
            $userId <= 0                                            => '',
            FormPreset::readableId(User::class, $userId) === 0      => __('Item not visible', 'grcmanager'),
            default                                                 => (string) getUserName($userId),
        };
    }

    /**
     * Risques liés que la personne peut lire.
     *
     * @return list<array{name: string, url: string, level: array<string, mixed>}>
     */
    private function linkedRisks(): array
    {
        $risks = [];
        foreach (Risk::canView() ? Risk::getRisksLinkedToItem(self::class, (int) $this->getID()) : [] as $row) {
            if ((new Risk())->can((int) $row['id'], READ)) {
                $risks[] = [
                    'name'  => (string) $row['title'],
                    'url'   => Risk::getFormURLWithID((int) $row['id']),
                    'level' => Risk::riskLevelBadgeData($row['risk_level']),
                ];
            }
        }

        return $risks;
    }

    /**
     * Crée dans le registre un risque lié à la fiche, à apprécier par une personne. Le risque de même titre
     * déjà lié est repris.
     *
     * @return int identifiant du risque, 0 si la création est refusée
     */
    private function addLinkedRisk(string $title, string $description): int
    {
        foreach (Risk::canView() ? Risk::getRisksLinkedToItem(self::class, (int) $this->getID()) : [] as $risk) {
            if ($risk['title'] === $title) {
                return (int) $risk['id'];
            }
        }
        $input = [
            'entities_id' => (int) $this->fields['entities_id'],
            'title'       => $title,
            'description' => $description,
            'category'    => 'technical',
            'probability' => 'possible',
            'impact'      => 'high',
            'status'      => 'identified',
            'users_id'    => (int) Session::getLoginUserID(),
            'linked_items_' . str_replace('\\', '_', self::class) => [(int) $this->getID()],
        ];
        $risk = new Risk();

        return $risk->can(-1, CREATE, $input) ? (int) $risk->add($input) : 0;
    }
}
