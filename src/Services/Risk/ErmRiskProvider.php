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

namespace GlpiPlugin\Grcmanager\Services\Risk;

/**
 * Issue #1198 : lecture seule des risques d'entreprise du plugin ERM (daniellopez6/glpi-plugin-erm),
 * pour le rapport au comité des risques.
 *
 * - Uniquement si le plugin est actif et que sa classe de risque existe ; la classe est appelée par
 *   son nom (chaîne) : GRC ne dépend pas du plugin pour se charger.
 * - Par la classe du plugin et ses droits, dans la session : canView() de la classe, puis
 *   canViewItem() de chaque risque (entités, et « ses propres risques » quand le profil n'a que ce
 *   droit dans le plugin ERM).
 * - Lecture seule : GRC n'écrit rien chez le plugin ERM, et le plugin ERM n'a aucune entrée pour
 *   écrire dans GRC.
 *
 * Toute absence (plugin inactif, classe absente, droit manquant, erreur de lecture) donne null :
 * le rapport n'affiche pas la partie.
 */
final class ErmRiskProvider
{
    public const PLUGIN_KEY = 'erm';

    public const RISK_CLASS = 'GlpiPlugin\\Erm\\Risk';

    /** Tests : classe de risque à lire à la place de celle du plugin ERM. */
    public static ?string $riskClass = null;

    /** Tests : état du plugin à la place de Plugin::isPluginActive(). */
    public static ?bool $forceActive = null;

    /**
     * Classe de risque du plugin ERM lisible par la personne connectée, ou null.
     *
     * @return class-string<\CommonDBTM>|null
     */
    public static function riskClass(): ?string
    {
        $class = self::$riskClass ?? self::RISK_CLASS;
        if (
            !(self::$forceActive ?? \Plugin::isPluginActive(self::PLUGIN_KEY))
            || !class_exists($class)
            || !is_subclass_of($class, \CommonDBTM::class)
        ) {
            return null;
        }
        try {
            return $class::canView() ? $class : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Risques ERM non supprimés du périmètre que la personne connectée peut voir dans le plugin ERM,
     * réduits aux champs du rapport (ErmRiskSummary::FIELDS), ou null.
     *
     * @param list<int> $perimeter entités du rapport
     * @return list<array<string, mixed>>|null
     */
    public static function visibleRisks(array $perimeter): ?array
    {
        $class = self::riskClass();
        if ($class === null || $perimeter === []) {
            return null;
        }
        $keep = array_flip(ErmRiskSummary::FIELDS);
        try {
            $item = new $class();
            $rows = [];
            foreach ($item->find(['entities_id' => $perimeter, 'is_deleted' => 0]) as $row) {
                $item->fields = $row;
                if ($item->can($item->getID(), READ)) {
                    $rows[] = array_intersect_key($row, $keep);
                }
            }

            return $rows;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Partie « risques d'entreprise » du rapport au comité, ou null.
     *
     * @param list<int> $perimeter
     * @param array{start: string, end: string}|null $bounds
     * @return array<string, mixed>|null
     */
    public static function report(array $perimeter, string $today, ?array $bounds): ?array
    {
        $rows = self::visibleRisks($perimeter);
        $class = self::riskClass();
        if ($rows === null || $class === null) {
            return null;
        }
        $summary = ErmRiskSummary::summarize($rows, $today, $bounds);
        foreach ($summary['top'] as $i => $risk) {
            $summary['top'][$i]['url'] = (string) $class::getFormURLWithID($risk['id']);
        }

        return $summary + ['list_url' => (string) $class::getSearchURL()];
    }
}
