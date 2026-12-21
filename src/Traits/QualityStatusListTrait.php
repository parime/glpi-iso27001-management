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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\EntityPerimeter;

/**
 * Issue #1690 : liste par statut commune aux registres qualité à statut simple (éléments de sortie non
 * conformes, dossiers de conception) : options de recherche de tête, compteurs par statut des entités
 * de la session, adresse de la liste filtrée, encadré de compteurs et badge du statut.
 *
 * La classe fournit SEARCH_STATUS, statusLabels() (ordre d'affichage), statusOf() (valeur reçue remise
 * dans la liste) et statusStyleOf() (couleur et icône) ; badge() vient de QualityRegisterTrait.
 */
trait QualityStatusListTrait
{
    abstract protected static function statusOf(mixed $value): string;

    /** @return array{color: string, icon: string} */
    abstract protected static function statusStyleOf(string $status): array;

    /**
     * Options de recherche de tête : produit ou service, identifiant, statut.
     *
     * @return list<array<string, mixed>>
     */
    private static function statusSearchOptions(): array
    {
        $table = self::getTable();

        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            [
                'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Product or service', 'grcmanager'),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            [
                'id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number',
                'massiveaction' => false,
            ],
            [
                'id' => self::SEARCH_STATUS, 'table' => $table, 'field' => 'status', 'name' => __('Status'),
                'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
            ],
        ];
    }

    /** Badge du statut (liste de GLPI). */
    private static function statusBadge(mixed $value): string
    {
        $status = static::statusOf($value);

        return self::badge(self::statusLabels()[$status], static::statusStyleOf($status));
    }

    /**
     * Nombre d'éléments par statut, des entités de la session ; rien sans le droit de la page.
     *
     * @return array<string, int>
     */
    public static function counts(): array
    {
        global $DB;

        $counts = array_fill_keys(array_keys(self::statusLabels()), 0);
        if (!self::canView()) {
            return $counts;
        }
        foreach (
            $DB->request([
                'SELECT'  => ['status', 'COUNT' => 'id AS total'],
                'FROM'    => self::getTable(),
                'WHERE'   => EntityPerimeter::criteria(self::getTable()),
                'GROUPBY' => ['status'],
            ]) as $row
        ) {
            $counts[static::statusOf($row['status'])] += (int) $row['total'];
        }

        return $counts;
    }

    /** Adresse de la liste filtrée sur un statut ($operator 'equals' ou 'notequals'), ou de toute la liste. */
    public static function listUrl(string $status = '', string $operator = 'equals'): string
    {
        if ($status === '') {
            return self::getSearchURL();
        }

        return self::getSearchURL() . '?' . http_build_query([
            'criteria' => [['field' => self::SEARCH_STATUS, 'searchtype' => $operator, 'value' => $status]],
            'reset'    => 'reset',
        ]);
    }

    /** Encadré de la liste ($template) : un compteur par statut, chacun menant à la liste filtrée. */
    private static function displayStatusOverview(string $template): void
    {
        $counts = self::counts();
        $cards = [];
        foreach (self::statusLabels() as $status => $label) {
            $cards[] = [
                'label' => $label,
                'count' => $counts[$status],
                'style' => static::statusStyleOf($status),
                'url'   => self::listUrl($status),
            ];
        }
        TemplateRenderer::getInstance()->display($template, [
            'cards'   => $cards,
            'add_url' => self::canCreate() ? self::getFormURL() : '',
        ]);
    }
}
