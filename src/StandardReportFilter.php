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

namespace GlpiPlugin\Grcmanager;

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\Services\Dashboard\StandardDashboardFilter;

/**
 * Issue #1505 (lot 3) : choix d'une norme pour un rapport (stock d'écarts, préparation, programme
 * d'audit). La personne choisit une norme active à laquelle elle a accès ; le rapport ne reprend
 * alors que les objets de cette norme et ceux sans rattachement (StandardRights::withinStandards(),
 * mêmes critères que le filtre « Norme » du lot 2). Sans choix, le rapport est inchangé. Le choix ne
 * fait que restreindre : entités, droits des rubriques et normes de la session s'appliquent toujours.
 */
final class StandardReportFilter
{
    /** Paramètre de la page (GET, et POST de l'archivage). */
    public const PARAM = 'standard';

    /**
     * Normes proposées : actives et accessibles à la session (clé => libellé).
     *
     * @return array<string, string>
     */
    public static function choices(): array
    {
        $choices = [];
        foreach (StandardRights::granted() as $standard) {
            $choices[$standard] = ActiveStandards::label($standard);
        }

        return $choices;
    }

    /**
     * Valeur reçue : '' sans choix, la norme si elle est proposée, null si elle ne l'est pas
     * (inactive, non accessible, inconnue).
     */
    public static function parse(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (!is_string($value) || !array_key_exists($value, self::choices())) {
            return null;
        }

        return $value;
    }

    /**
     * Norme demandée par la page : refusée (403, message qui le dit) si elle n'est pas proposée.
     *
     * @param array<string, mixed> $input
     * @throws AccessDeniedHttpException
     */
    public static function fromRequest(array $input): string
    {
        $standard = self::parse($input[self::PARAM] ?? '');
        if ($standard !== null) {
            return $standard;
        }
        $exception = new AccessDeniedHttpException();
        $exception->setMessageToDisplay(__(
            'This standard is not active or your profile has no access to it.',
            'grcmanager'
        ));

        throw $exception;
    }

    /**
     * Appelle $callback avec les normes de la session limitées à $standard ('' : sans changement).
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function within(string $standard, callable $callback): mixed
    {
        return StandardRights::withinStandards($standard === '' ? [] : [$standard], $callback);
    }

    /** Libellé de la norme choisie ('' sans choix). */
    public static function label(string $standard): string
    {
        return $standard === '' ? '' : ActiveStandards::label($standard);
    }

    /**
     * Variables du gabarit _standard_report_choice.html.twig. La liste n'est proposée qu'à partir
     * de deux normes : avec une seule, le rapport ne contient déjà qu'elle.
     *
     * @return array{name: string, label: string, all: string, selected: string, choices: array<string, string>}
     */
    public static function view(string $selected): array
    {
        $choices = self::choices();

        return [
            'name'     => self::PARAM,
            'label'    => StandardDashboardFilter::getName(),
            'all'      => __('All my standards', 'grcmanager'),
            'selected' => $selected,
            'choices'  => count($choices) > 1 ? $choices : [],
        ];
    }
}
