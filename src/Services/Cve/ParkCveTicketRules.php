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
 * Issue #1266, étapes 2 et 3 : règles pures des tickets par CVE (regroupement choisi, couples à créer,
 * éléments du titre, identifiants saisis dans « Vérifier une CVE »), sans base ni GLPI.
 */
final class ParkCveTicketRules
{
    /** Un ticket par logiciel (comportement historique, par défaut). */
    public const GROUPING_SOFTWARE = 'software';

    /** Un ticket par CVE et par produit du catalogue. */
    public const GROUPING_CVE = 'cve';

    /** Issue #1963 : un ticket par CVE et par entité, tous logiciels confondus (ParkCveEntityTicket). */
    public const GROUPING_CVE_ENTITY = 'cve_entity';

    /** Étape 3 : identifiants vérifiés au plus par demande (« Vérifier une CVE »). */
    public const MAX_CHECK = 5;

    /** Issue #1492 : verdicts de « Vérifier une CVE » (checkVerdict()). */
    public const VERDICT_AFFECTED = 'affected';

    public const VERDICT_ASSETS = 'assets';

    public const VERDICT_CLEAR = 'clear';

    public const VERDICT_NO_VERSIONS = 'no_versions';

    public const VERDICT_ABSENT = 'absent';

    /** Ticket par CVE créé par la tâche planifiée. */
    public const ORIGIN_AUTO = 'auto';

    /** Étape 3 : ticket par CVE demandé depuis « Vérifier une CVE ». */
    public const ORIGIN_MANUAL = 'manual';

    /** Regroupement enregistré, ramené au défaut s'il est inconnu. */
    public static function grouping(mixed $value): string
    {
        return $value === self::GROUPING_CVE || $value === self::GROUPING_CVE_ENTITY
            ? $value
            : self::GROUPING_SOFTWARE;
    }

    /** Origine enregistrée, ramenée à « auto » si elle est inconnue (lignes d'avant la colonne). */
    public static function origin(mixed $value): string
    {
        return $value === self::ORIGIN_MANUAL ? self::ORIGIN_MANUAL : self::ORIGIN_AUTO;
    }

    /**
     * Le suivi « plus aucune machine vulnérable » est-il dû quand le couple n'est plus dans le parc ?
     * Toujours pour un ticket automatique ; pour un ticket demandé à la main, seulement une fois que
     * la tâche planifiée a vu la CVE au moins une fois : avant cela, son absence ne prouve pas une
     * correction (#1266, réponse du 6 décembre, point 4).
     */
    public static function resolvedNoticeDue(string $origin, bool $seenBySync): bool
    {
        return self::origin($origin) !== self::ORIGIN_MANUAL || $seenBySync;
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
            $cveId = (string) $row['cve_id'];
            if (isset($openPairs[self::pairKey($canonicalId, $cveId)])) {
                continue;
            }
            if (self::coveredBySoftwareTicket($softwareTickets, $canonicalId, $cveId)) {
                continue;
            }
            $pairs[] = $row;
        }

        return $pairs;
    }

    /**
     * Vrai si le ticket par logiciel ouvert du produit couvre déjà la CVE : elle figure dans ses
     * CVE signalées, ou le ticket date d'avant cette liste (null, il couvre tout le produit).
     *
     * @param array<int, list<string>|null> $softwareTickets
     */
    public static function coveredBySoftwareTicket(array $softwareTickets, int $canonicalId, string $cveId): bool
    {
        if (!array_key_exists($canonicalId, $softwareTickets)) {
            return false;
        }
        $reported = $softwareTickets[$canonicalId];

        return $reported === null || in_array($cveId, $reported, true);
    }

    /**
     * Étape 3 : identifiants CVE saisis (séparés par des espaces, virgules ou retours à la ligne),
     * en majuscules et sans doublon. Les identifiants mal formés sont rendus à part ; au-delà de
     * $max identifiants valides, le reste est ignoré et signalé.
     *
     * @return array{ids: list<string>, invalid: list<string>, truncated: bool}
     */
    public static function checkIdentifiers(string $raw, int $max): array
    {
        $ids = [];
        $invalid = [];
        $truncated = false;
        $tokens = preg_split('/[\s,;]+/', strtoupper(trim($raw)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($tokens as $token) {
            if (preg_match('/^CVE-\d{4}-\d{4,}$/', $token) !== 1) {
                $shown = substr($token, 0, 40);
                if (!in_array($shown, $invalid, true)) {
                    $invalid[] = $shown;
                }
                continue;
            }
            if (in_array($token, $ids, true)) {
                continue;
            }
            if (count($ids) >= $max) {
                $truncated = true;
                continue;
            }
            $ids[] = $token;
        }

        return ['ids' => $ids, 'invalid' => $invalid, 'truncated' => $truncated];
    }

    /**
     * Issue #1492 : verdict de « Vérifier une CVE ». « Aucun logiciel touché » (clear) seulement
     * si l'on a des versions touchées pour cette CVE (critères CPE de NVD, ou enregistrement du
     * CNA lu pour un logiciel de la liste fixe) ; sinon pas de conclusion rassurante : CVE connue
     * sans versions touchées (no_versions) ou absente des données (absent).
     *
     * @param bool $known Fiche NVD lue.
     */
    public static function checkVerdict(bool $hasProducts, bool $hasAssets, bool $known, bool $hasVersionData): string
    {
        if ($hasProducts) {
            return self::VERDICT_AFFECTED;
        }
        if ($hasAssets) {
            return self::VERDICT_ASSETS;
        }
        if ($hasVersionData) {
            return self::VERDICT_CLEAR;
        }

        return $known ? self::VERDICT_NO_VERSIONS : self::VERDICT_ABSENT;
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
