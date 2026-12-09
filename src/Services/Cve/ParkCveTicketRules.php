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

namespace GlpiPlugin\Grcmanager\Services\Cve;

/**
 * Issue #1266, étape 2 : règles pures des tickets par CVE (regroupement choisi, couples à créer,
 * éléments du titre), sans base ni GLPI.
 */
final class ParkCveTicketRules
{
    /** Un ticket par logiciel (comportement historique, par défaut). */
    public const GROUPING_SOFTWARE = 'software';

    /** Un ticket par CVE et par produit du catalogue. */
    public const GROUPING_CVE = 'cve';

    /** Regroupement enregistré, ramené au défaut s'il est inconnu. */
    public static function grouping(mixed $value): string
    {
        return $value === self::GROUPING_CVE ? self::GROUPING_CVE : self::GROUPING_SOFTWARE;
    }

    /** Clé d'un couple (produit du catalogue, CVE). */
    public static function pairKey(int $canonicalId, string $cveId): string
    {
        return $canonicalId . "\0" . $cveId;
    }

    /**
     * Couples au-delà des seuils qui reçoivent un ticket, dans l'ordre reçu (les plus graves
     * d'abord) et $limit au plus. Sont écartés :
     * - un couple qui a déjà un ticket par CVE ouvert ;
     * - une CVE déjà signalée sur le ticket par logiciel encore ouvert du même produit (pas deux
     *   tickets pour la même CVE quand le regroupement change) ; un ticket par logiciel d'avant la
     *   liste des CVE signalées (null) couvre toutes les CVE du produit.
     *
     * @param list<array{canonical_id: int, cve_id: string}> $dueRows
     * @param array<string, int> $openPairs Ticket par CVE ouvert, par pairKey().
     * @param array<int, list<string>|null> $softwareTickets CVE signalées sur le ticket par
     *        logiciel ouvert, par produit du catalogue.
     * @return list<array{canonical_id: int, cve_id: string}>
     */
    public static function pairsToCreate(array $dueRows, array $openPairs, array $softwareTickets, int $limit): array
    {
        $pairs = [];
        foreach ($dueRows as $row) {
            if (count($pairs) >= $limit) {
                break;
            }
            $canonicalId = (int) $row['canonical_id'];
            if (isset($openPairs[self::pairKey($canonicalId, (string) $row['cve_id'])])) {
                continue;
            }
            if (array_key_exists($canonicalId, $softwareTickets)) {
                $reported = $softwareTickets[$canonicalId];
                if ($reported === null || in_array($row['cve_id'], $reported, true)) {
                    continue;
                }
            }
            $pairs[] = $row;
        }

        return $pairs;
    }

    /**
     * Précisions du titre d'un ticket par CVE : « CVSS 9.8, KEV », « CVSS 7.5 », « KEV » ou vide.
     */
    public static function titleDetails(?float $cvss, bool $isKev): string
    {
        $parts = [];
        if ($cvss !== null) {
            $parts[] = 'CVSS ' . number_format($cvss, 1);
        }
        if ($isKev) {
            $parts[] = 'KEV';
        }

        return implode(', ', $parts);
    }
}
