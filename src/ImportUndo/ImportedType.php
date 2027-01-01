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

namespace GlpiPlugin\Grcmanager\ImportUndo;

use CommonDBTM;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\PhishingCampaign;
use GlpiPlugin\Grcmanager\ProductSbom;
use GlpiPlugin\Grcmanager\Risk;
use PluginGrcmanagerSecurityIncident;

/**
 * Ce que l'annulation d'un import (ImportJournal) doit savoir d'un type d'élément importé : sa page, ses droits, ses
 * valeurs, comment le retirer ou lui rendre ses anciennes valeurs. Le reste (journal, comparaison, page) est commun.
 *
 * Par défaut, un type est une classe GLPI : can() sur chaque élément, update() et delete() de la classe, et pour
 * valeurs les colonnes de sa table.
 */
abstract class ImportedType
{
    /** Colonnes qui changent sans que personne ne modifie l'élément. */
    public const IGNORED_FIELDS = [
        'date_mod' => true, 'date_target_alert' => true, 'annual_loss_expectancy' => true,
    ];

    /** Droit de modifier l'élément retiré à la personne, ou jamais eu. */
    public const HELD_RIGHT = 'update_right';

    /** Champ modifié de nouveau depuis l'import. */
    public const HELD_TOUCHED = 'touched';

    /** Remettre ce champ effacerait une saisie faite depuis, ou laisserait l'élément incomplet. */
    public const HELD_DEPENDENT = 'dependent';

    /** Les règles du registre demandent une décision (signature, validation) prise depuis la fiche. */
    public const HELD_DECISION = 'decision';

    /** L'ancienne valeur désigne un élément supprimé, ou que la personne ne peut pas lire. */
    public const HELD_LINK = 'hidden_link';

    public static function get(string $key): ?self
    {
        return match ($key) {
            Risk::class                                  => new RiskType(),
            \GlpiPlugin\Grcmanager\Control::class        => new ControlType(),
            \GlpiPlugin\Grcmanager\CustomFramework::class => new FrameworkType(),
            \GlpiPlugin\Grcmanager\CustomRequirement::class => new RequirementType(),
            PluginGrcmanagerSecurityIncident::class      => new IncidentType(),
            PhishingCampaign::class                      => new PhishingType(),
            ProductSbom::class                           => new SbomType(),
            VexType::KEY                                 => new VexType(),
            default                                      => null,
        };
    }

    // ------------------------------------------------------------------ Page de l'import.

    /** @return class-string<CommonDBTM> */
    abstract protected function itemtype(): string;

    public function key(): string
    {
        return $this->itemtype();
    }

    /** Page de l'import, où mène le retour ; $owner : fiche à laquelle il appartient (campagne, application...). */
    abstract public function pageUrl(?CommonDBTM $owner): string;

    /** Page du menu qui reste active pendant l'annulation. */
    public function menuPage(): string
    {
        return $this->itemtype();
    }

    /** Droit d'ouvrir la page de cet import. */
    public function canOpen(?CommonDBTM $owner): bool
    {
        return (bool) $this->itemtype()::canView();
    }

    /** Droit d'annuler au moins une partie d'un import ; chaque élément est contrôlé ensuite par can(). */
    public function canUndo(?CommonDBTM $owner): bool
    {
        return $this->itemtype()::canPurge() || $this->itemtype()::canUpdate();
    }

    /** Ce que l'annulation ne remet pas, en clair ; vide pour un code inconnu. */
    public function noteLabel(string $note): string
    {
        return '';
    }

    /** Ce que l'annulation supprime sans que les listes le montrent, dit avant la question. */
    public function undoWarning(): string
    {
        return '';
    }

    // ------------------------------------------------------------------ Éléments.

    public function table(): string
    {
        return $this->itemtype()::getTable();
    }

    /** $right : READ pour le montrer, PURGE pour le retirer, UPDATE pour lui rendre ses valeurs. */
    public function can(int $id, int $right): bool
    {
        $itemtype = $this->itemtype();

        return (new $itemtype())->can($id, $right);
    }

    /**
     * @param array<string, mixed> $row ligne de la table
     * @return array{name: string, url: string}
     */
    public function describe(array $row): array
    {
        $itemtype = $this->itemtype();

        return [
            'name' => (string) $row[$itemtype::getNameField()],
            'url'  => $itemtype::getFormURLWithID((int) $row['id']),
        ];
    }

    /**
     * Valeurs que l'annulation sait remettre, par élément.
     *
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function values(array $ids): array
    {
        return array_map(
            static fn (array $row): array => array_diff_key(
                $row,
                self::IGNORED_FIELDS + ['id' => true, 'date_creation' => true]
            ),
            $this->rows($ids)
        );
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function rows(array $ids): array
    {
        global $DB;

        $rows = [];
        foreach ($ids !== [] ? $DB->request(['FROM' => $this->table(), 'WHERE' => ['id' => $ids]]) : [] as $row) {
            $rows[(int) $row['id']] = $row;
        }

        return $rows;
    }

    /**
     * Ce qui est rattaché aux éléments autrement que par une clé étrangère ou par « itemtype » et « items_id ».
     *
     * @param list<int> $ids
     * @return array<int, list<mixed>>
     */
    public function extraLinks(array $ids): array
    {
        return [];
    }

    /** Raison donnée quand quelque chose a été rattaché à un élément créé par l'import, ou en a été retiré. */
    public function linkedLabel(): string
    {
        return __('Something was added to it or removed from it since the import', 'grcmanager');
    }

    /**
     * Champs encore à la valeur de l'import, mais à garder quand même : champ => HELD_*.
     *
     * @param array<string, mixed> $row ligne de la table
     * @param array<string, mixed> $current valeurs actuelles (values())
     * @param array<string, mixed> $restore anciennes valeurs à remettre
     * @param list<string> $touched champs de cet import changés de nouveau depuis
     * @return array<string, string>
     */
    public function held(array $row, array $current, array $restore, array $touched): array
    {
        return [];
    }

    public function delete(int $id): bool
    {
        $itemtype = $this->itemtype();

        return (new $itemtype())->delete(['id' => $id], true);
    }

    /** @param array<string, mixed> $values */
    public function restore(int $id, array $values): bool
    {
        $itemtype = $this->itemtype();

        return (new $itemtype())->update(['id' => $id] + $values);
    }

    /** Libellé d'un champ ; vide : champ technique, remis sans être montré. */
    public function fieldLabel(string $field): string
    {
        return '';
    }

    public function fieldValue(string $field, mixed $value): string
    {
        return is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value;
    }

    /** En-tête de la page d'annulation, dans la rubrique de l'import. */
    public function header(string $title, string $url): void
    {
        Menu::header($this->menuPage(), $title, $url);
        Menu::showSection($this->menuPage());
    }

    protected static function front(string $page): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/' . $page;
    }
}
