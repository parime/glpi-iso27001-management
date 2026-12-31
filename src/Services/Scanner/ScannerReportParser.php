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

namespace GlpiPlugin\Grcmanager\Services\Scanner;

/**
 * Issue #543 : lecteur d'un format de rapport de scanner de vulnérabilités (cadre commun des imports
 * de Parc > Sécurité du parc > Vulnérabilités). Un nouveau format (Nessus, Qualys, Rapid7 : issue
 * #841) ajoute une classe qui implémente cette interface et se déclare dans ScannerReports::parsers().
 *
 * Chaque lecteur suit la documentation ou le schéma officiel de l'outil, cités en tête de sa classe ;
 * il lit le fichier sans réseau, sans DTD ni entité externe, et rend des constats normalisés :
 *
 * - report : { uuid, task, scan_start, scan_end } (dates au format de la base, '' si absentes) ;
 * - hosts : adresse (ou nom) => nom d'hôte, pour chaque hôte analysé, même sans constat (un constat
 *   absent d'un hôte analysé par une analyse plus récente est considéré corrigé) ;
 * - findings : liste de { host, hostname, port, test_id, name, family, severity (CVSS 0-10), qod,
 *   cves (liste), solution_type, solution }, plus score_source (ScannerReports::SCORE_*, issue #841,
 *   '' si absent : score CVSS donné par l'outil) ;
 * - skipped : résultats d'information (gravité nulle, faux positifs, erreurs) non gardés ;
 * - truncated : true si le fichier dépassait le nombre de constats lus ;
 * - cleared (facultatif, issue #2017) : liste de { host, port, test_id } que l'outil déclare corrigés ; un
 *   test_id terminé par « : » vaut pour tous les tests qui commencent ainsi.
 */
interface ScannerReportParser
{
    /** Identifiant court enregistré en base (« openvas »). */
    public static function scanner(): string;

    /** Nom de l'outil, non traduit (nom propre). */
    public static function label(): string;

    /**
     * Extensions de fichier acceptées à l'envoi, en minuscules et sans point (issue #841).
     *
     * @return list<string>
     */
    public static function extensions(): array;

    /** Vrai si le début du fichier ressemble à ce format. */
    public static function accepts(string $head): bool;

    /**
     * @return array{error: string, report: array{uuid: string, task: string, scan_start: string,
     *     scan_end: string}, hosts: array<string, string>, findings: list<array<string, mixed>>,
     *     skipped: int, truncated: bool}
     */
    public static function parseFile(string $path): array;
}
