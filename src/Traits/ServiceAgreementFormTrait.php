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

use Dropdown;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementRules as Rules;
use GlpiPlugin\Grcmanager\Services\Ui\Badge;
use Html;

/**
 * Issue #1901 : envois des fiches et options de recherche communes des accords, rapports et revues de
 * service.
 */
trait ServiceAgreementFormTrait
{
    /** @return array<string, string> statuts et leur libellé */
    abstract public static function statusLabels(): array;

    /**
     * Boutons propres à la fiche : nom du bouton => traitement. Le droit de modifier l'élément est déjà
     * vérifié.
     *
     * @return array<string, callable(self, array<string, mixed>): mixed>
     */
    abstract protected static function formActions(): array;

    /**
     * Envois de la fiche (front/<page>.form.php), sinon affichage. Droit ET entité de l'élément visé
     * (check) pour chaque écriture ; jeton CSRF vérifié par GLPI.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $displayOptions
     */
    public static function handleFormRequest(array $post, array $displayOptions): void
    {
        $item = new static();
        $id = (int) ($post['id'] ?? 0);
        if (isset($post['add'])) {
            $item->check(-1, CREATE, $post);
            if ($item->add($post)) {
                Html::redirect($item->getLinkURL());
            }
            Html::back();
        }
        if (isset($post['purge'])) {
            $item->check($id, PURGE);
            if ($item->delete(['id' => $id], true)) {
                Html::redirect(static::getSearchURL());
            }
            Html::back();
        }
        if (isset($post['update'])) {
            $item->check($id, UPDATE);
            $item->update($post);
            Html::back();
        }
        foreach (static::formActions() as $button => $action) {
            if (isset($post[$button])) {
                $item->check($id, UPDATE);
                $action($item, $post);
                Html::back();
            }
        }
        Menu::header(static::class, static::getTypeName(1));
        $item->display($displayOptions);
        Html::footer();
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;
        if ($field === 'status') {
            return self::statusBadge((string) $value);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if ($field === 'status') {
            $value = is_array($values) ? ($values[$field] ?? '') : $values;

            return Dropdown::showFromArray(
                $name,
                static::statusLabels(),
                ['display' => false, 'value' => $value] + $options
            );
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    private static function statusBadge(string $status): string
    {
        $style = Rules::statusStyle($status);

        return Badge::html(
            sprintf('bg-%1$s-subtle text-%1$s-emphasis', $style['color']),
            $style['icon'],
            static::statusLabels()[$status] ?? $status
        );
    }

    /**
     * Colonnes de la liste : nom, statut, puis $columns (numéro => [champ, libellé, type]), et l'entité
     * (celle du client, jamais modifiable en masse).
     *
     * @param array<int, array{0: string, 1: string, 2: string}> $columns
     * @return list<array<string, mixed>>
     */
    private static function listOptions(array $columns): array
    {
        $tab = [['id' => 'common', 'name' => static::getTypeName(1)]];
        $columns = [1 => ['name', __('Name'), 'itemlink'], 2 => ['status', __('Status'), 'specific']] + $columns;
        foreach ($columns as $id => [$field, $name, $datatype]) {
            $tab[] = [
                'id' => $id, 'table' => static::getTable(), 'field' => $field, 'name' => $name,
                'datatype' => $datatype, 'massiveaction' => false,
            ] + ($datatype === 'specific' ? ['searchtype' => ['equals', 'notequals']] : []);
        }
        $entity = EntityPerimeter::searchOptions(static::getTable())[0];
        $entity['massiveaction'] = false;
        $tab[] = $entity;

        return $tab;
    }

    /**
     * Textes libres de la saisie : espaces retirés, nom coupé à la taille de la colonne.
     *
     * @param array<string, mixed> $input
     * @param list<string> $fields
     * @return array<string, mixed>
     */
    private static function trimTexts(array $input, array $fields): array
    {
        foreach (['name', ...$fields] as $field) {
            if (array_key_exists($field, $input)) {
                $text = trim(is_scalar($input[$field]) ? (string) $input[$field] : '');
                $input[$field] = $field === 'name' ? mb_substr($text, 0, 255) : $text;
            }
        }

        return $input;
    }
}
