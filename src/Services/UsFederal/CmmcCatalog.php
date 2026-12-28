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

namespace GlpiPlugin\Grcmanager\Services\UsFederal;

/**
 * Issue #1885 : exigences CMMC des niveaux 1 et 2 et leur valeur en points, PHP pur.
 *
 * Source lue : 32 CFR partie 170, texte en vigueur au 22 décembre 2026
 * (https://www.ecfr.gov/current/title-32/subtitle-A/chapter-I/subchapter-G/part-170) :
 * - § 170.14(c) : numérotation DD.L#-REQ ; niveau 1 = 48 CFR 52.204-21(b)(1)(i) à (xv), soit 15 exigences ;
 *   niveau 2 = exigences du NIST SP 800-171 révision 2, soit 110 (la révision 3 n'est pas celle du règlement) ;
 * - § 170.15(c)(1)(ii), tableau 2 : exigences du niveau 1 rapprochées du SP 800-171 ;
 * - § 170.24(c)(2) : 5, 3 ou 1 point ; 3 ou 5 selon la mise en place pour IA.L2-3.5.3 et SC.L2-3.13.11 ;
 *   CA.L2-3.12.4 (plan de sécurité du système) n'a pas de valeur : sans lui, pas d'évaluation.
 * Les numéros du niveau 2 et leur objet ont été lus dans le NIST SP 800-171r2
 * (https://nvlpubs.nist.gov/nistpubs/SpecialPublications/NIST.SP.800-171r2.pdf, non soumis au droit d'auteur
 * aux États-Unis) ; les libellés affichés (CmmcTitles) sont rédigés par le projet.
 *
 * Le niveau 3 n'est pas repris. Correspondances (Annexe A d'ISO/IEC 27001:2022, catégories de NIST CSF 2.0)
 * rédigées par le projet, à titre indicatif.
 */
final class CmmcCatalog
{
    public const RULE_URL = 'https://www.ecfr.gov/current/title-32/subtitle-A/chapter-I/subchapter-G/part-170';
    public const CLAUSE_URL = 'https://www.ecfr.gov/current/title-48/chapter-2/subchapter-A/part-204/subpart-204.75';

    public const LEVEL_1 = 1;
    public const LEVEL_2 = 2;

    /** Plan de sécurité du système : sans lui, aucune note (§ 170.24(c)(2)(i)(B)(5)). */
    public const PLAN = 'CA.L2-3.12.4';

    /** Mise en place partielle reconnue : 3 points retirés au lieu de 5 (§ 170.24(c)(2)(i)(B)(4)). */
    public const PARTIAL = ['IA.L2-3.5.3', 'SC.L2-3.13.11'];
    public const PARTIAL_POINTS = 3;

    /** Chiffrement employé mais non validé FIPS : admis dans un plan d'action (§ 170.21(a)(2)(ii)). */
    public const ENCRYPTION = 'SC.L2-3.13.11';

    /** Exigences jamais admises dans un plan d'action (§ 170.21(a)(2)(iii)). */
    public const NOT_IN_PLAN = [
        'AC.L2-3.1.20', 'AC.L2-3.1.22', self::PLAN, 'PE.L2-3.10.3', 'PE.L2-3.10.4', 'PE.L2-3.10.5',
    ];

    /**
     * Début de chaque phase : § 170.3(e) (la phase 1 commence à l'entrée en vigueur de la règle 48 CFR,
     * puis une phase par an), 90 FR 43560 (entrée en vigueur le 10 novembre 2025) et 48 CFR 204.7504
     * (généralisation au 10 novembre 2028).
     */
    public const PHASES = [1 => '2025-11-10', 2 => '2026-11-10', 3 => '2027-11-10', 4 => '2028-11-10'];

    /** Niveau 1 : numéro officiel => exigence du niveau 2 de même objet (la neuvième en regroupe trois). */
    public const LEVEL_1_REQUIREMENTS = [
        'AC.L1-b.1.i' => 'AC.L2-3.1.1',
        'AC.L1-b.1.ii' => 'AC.L2-3.1.2',
        'AC.L1-b.1.iii' => 'AC.L2-3.1.20',
        'AC.L1-b.1.iv' => 'AC.L2-3.1.22',
        'IA.L1-b.1.v' => 'IA.L2-3.5.1',
        'IA.L1-b.1.vi' => 'IA.L2-3.5.2',
        'MP.L1-b.1.vii' => 'MP.L2-3.8.3',
        'PE.L1-b.1.viii' => 'PE.L2-3.10.1',
        'PE.L1-b.1.ix' => 'PE.L2-3.10.3',
        'SC.L1-b.1.x' => 'SC.L2-3.13.1',
        'SC.L1-b.1.xi' => 'SC.L2-3.13.5',
        'SI.L1-b.1.xii' => 'SI.L2-3.14.1',
        'SI.L1-b.1.xiii' => 'SI.L2-3.14.2',
        'SI.L1-b.1.xiv' => 'SI.L2-3.14.4',
        'SI.L1-b.1.xv' => 'SI.L2-3.14.5',
    ];

    /** Niveau 2 : points retirés si l'exigence n'est pas satisfaite, et correspondances. */
    public const REQUIREMENTS = [
        'AC.L2-3.1.1' => ['points' => 5, 'annex_a' => ['A.5.15', 'A.5.18'], 'csf' => ['PR.AA']],
        'AC.L2-3.1.2' => ['points' => 5, 'annex_a' => ['A.5.15', 'A.8.3'], 'csf' => ['PR.AA']],
        'AC.L2-3.1.3' => ['points' => 1, 'annex_a' => ['A.5.14', 'A.8.22'], 'csf' => ['PR.AA', 'PR.IR']],
        'AC.L2-3.1.4' => ['points' => 1, 'annex_a' => ['A.5.3'], 'csf' => ['PR.AA']],
        'AC.L2-3.1.5' => ['points' => 3, 'annex_a' => ['A.5.15', 'A.8.2'], 'csf' => ['PR.AA']],
        'AC.L2-3.1.6' => ['points' => 1, 'annex_a' => ['A.8.2'], 'csf' => ['PR.AA']],
        'AC.L2-3.1.7' => ['points' => 1, 'annex_a' => ['A.8.2', 'A.8.15'], 'csf' => ['PR.AA', 'PR.PS']],
        'AC.L2-3.1.8' => ['points' => 1, 'annex_a' => ['A.8.5'], 'csf' => ['PR.AA']],
        'AC.L2-3.1.9' => ['points' => 1, 'annex_a' => ['A.5.10'], 'csf' => ['PR.AT']],
        'AC.L2-3.1.10' => ['points' => 1, 'annex_a' => ['A.7.7', 'A.8.1'], 'csf' => ['PR.AA']],
        'AC.L2-3.1.11' => ['points' => 1, 'annex_a' => ['A.8.5'], 'csf' => ['PR.AA']],
        'AC.L2-3.1.12' => ['points' => 5, 'annex_a' => ['A.6.7', 'A.8.16'], 'csf' => ['PR.AA', 'DE.CM']],
        'AC.L2-3.1.13' => ['points' => 5, 'annex_a' => ['A.6.7', 'A.8.24'], 'csf' => ['PR.DS']],
        'AC.L2-3.1.14' => ['points' => 1, 'annex_a' => ['A.6.7', 'A.8.20'], 'csf' => ['PR.IR']],
        'AC.L2-3.1.15' => ['points' => 1, 'annex_a' => ['A.6.7', 'A.8.2'], 'csf' => ['PR.AA']],
        'AC.L2-3.1.16' => ['points' => 5, 'annex_a' => ['A.8.20'], 'csf' => ['PR.AA']],
        'AC.L2-3.1.17' => ['points' => 5, 'annex_a' => ['A.8.20', 'A.8.24'], 'csf' => ['PR.AA', 'PR.DS']],
        'AC.L2-3.1.18' => ['points' => 5, 'annex_a' => ['A.8.1'], 'csf' => ['PR.AA']],
        'AC.L2-3.1.19' => ['points' => 3, 'annex_a' => ['A.8.1', 'A.8.24'], 'csf' => ['PR.DS']],
        'AC.L2-3.1.20' => ['points' => 1, 'annex_a' => ['A.5.14', 'A.5.23'], 'csf' => ['PR.AA', 'ID.AM']],
        'AC.L2-3.1.21' => ['points' => 1, 'annex_a' => ['A.7.10'], 'csf' => ['PR.DS']],
        'AC.L2-3.1.22' => ['points' => 1, 'annex_a' => ['A.5.14', 'A.8.3'], 'csf' => ['PR.DS']],
        'AT.L2-3.2.1' => ['points' => 5, 'annex_a' => ['A.6.3'], 'csf' => ['PR.AT']],
        'AT.L2-3.2.2' => ['points' => 5, 'annex_a' => ['A.6.3', 'A.5.2'], 'csf' => ['PR.AT']],
        'AT.L2-3.2.3' => ['points' => 1, 'annex_a' => ['A.6.3', 'A.6.8'], 'csf' => ['PR.AT']],
        'AU.L2-3.3.1' => ['points' => 5, 'annex_a' => ['A.8.15'], 'csf' => ['PR.PS', 'DE.CM']],
        'AU.L2-3.3.2' => ['points' => 3, 'annex_a' => ['A.8.15', 'A.5.16'], 'csf' => ['PR.PS']],
        'AU.L2-3.3.3' => ['points' => 1, 'annex_a' => ['A.8.15'], 'csf' => ['PR.PS']],
        'AU.L2-3.3.4' => ['points' => 1, 'annex_a' => ['A.8.15', 'A.8.16'], 'csf' => ['DE.CM']],
        'AU.L2-3.3.5' => ['points' => 5, 'annex_a' => ['A.8.15', 'A.8.16'], 'csf' => ['DE.AE']],
        'AU.L2-3.3.6' => ['points' => 1, 'annex_a' => ['A.8.15'], 'csf' => ['DE.AE']],
        'AU.L2-3.3.7' => ['points' => 1, 'annex_a' => ['A.8.17'], 'csf' => ['PR.PS']],
        'AU.L2-3.3.8' => ['points' => 1, 'annex_a' => ['A.8.15'], 'csf' => ['PR.DS']],
        'AU.L2-3.3.9' => ['points' => 1, 'annex_a' => ['A.8.15', 'A.8.2'], 'csf' => ['PR.AA']],
        'CM.L2-3.4.1' => ['points' => 5, 'annex_a' => ['A.5.9', 'A.8.9'], 'csf' => ['ID.AM', 'PR.PS']],
        'CM.L2-3.4.2' => ['points' => 5, 'annex_a' => ['A.8.9'], 'csf' => ['PR.PS']],
        'CM.L2-3.4.3' => ['points' => 1, 'annex_a' => ['A.8.32'], 'csf' => ['ID.RA', 'PR.PS']],
        'CM.L2-3.4.4' => ['points' => 1, 'annex_a' => ['A.8.32'], 'csf' => ['ID.RA']],
        'CM.L2-3.4.5' => ['points' => 5, 'annex_a' => ['A.8.32', 'A.8.4'], 'csf' => ['PR.AA', 'PR.PS']],
        'CM.L2-3.4.6' => ['points' => 5, 'annex_a' => ['A.8.9'], 'csf' => ['PR.PS']],
        'CM.L2-3.4.7' => ['points' => 5, 'annex_a' => ['A.8.9', 'A.8.20'], 'csf' => ['PR.PS']],
        'CM.L2-3.4.8' => ['points' => 5, 'annex_a' => ['A.8.19'], 'csf' => ['PR.PS']],
        'CM.L2-3.4.9' => ['points' => 1, 'annex_a' => ['A.8.19'], 'csf' => ['PR.PS', 'DE.CM']],
        'IA.L2-3.5.1' => ['points' => 5, 'annex_a' => ['A.5.16'], 'csf' => ['PR.AA']],
        'IA.L2-3.5.2' => ['points' => 5, 'annex_a' => ['A.5.17', 'A.8.5'], 'csf' => ['PR.AA']],
        'IA.L2-3.5.3' => ['points' => 5, 'annex_a' => ['A.8.5'], 'csf' => ['PR.AA']],
        'IA.L2-3.5.4' => ['points' => 1, 'annex_a' => ['A.8.5'], 'csf' => ['PR.AA']],
        'IA.L2-3.5.5' => ['points' => 1, 'annex_a' => ['A.5.16'], 'csf' => ['PR.AA']],
        'IA.L2-3.5.6' => ['points' => 1, 'annex_a' => ['A.5.16', 'A.5.18'], 'csf' => ['PR.AA']],
        'IA.L2-3.5.7' => ['points' => 1, 'annex_a' => ['A.5.17'], 'csf' => ['PR.AA']],
        'IA.L2-3.5.8' => ['points' => 1, 'annex_a' => ['A.5.17'], 'csf' => ['PR.AA']],
        'IA.L2-3.5.9' => ['points' => 1, 'annex_a' => ['A.5.17'], 'csf' => ['PR.AA']],
        'IA.L2-3.5.10' => ['points' => 5, 'annex_a' => ['A.5.17', 'A.8.24'], 'csf' => ['PR.AA', 'PR.DS']],
        'IA.L2-3.5.11' => ['points' => 1, 'annex_a' => ['A.8.5'], 'csf' => ['PR.AA']],
        'IR.L2-3.6.1' => ['points' => 5, 'annex_a' => ['A.5.24', 'A.5.26'], 'csf' => ['RS.MA', 'RC.RP']],
        'IR.L2-3.6.2' => ['points' => 5, 'annex_a' => ['A.5.24', 'A.6.8'], 'csf' => ['RS.CO']],
        'IR.L2-3.6.3' => ['points' => 1, 'annex_a' => ['A.5.24'], 'csf' => ['ID.IM']],
        'MA.L2-3.7.1' => ['points' => 3, 'annex_a' => ['A.7.13'], 'csf' => ['PR.PS']],
        'MA.L2-3.7.2' => ['points' => 5, 'annex_a' => ['A.7.13', 'A.8.18'], 'csf' => ['PR.PS']],
        'MA.L2-3.7.3' => ['points' => 1, 'annex_a' => ['A.7.9', 'A.8.10'], 'csf' => ['PR.DS']],
        'MA.L2-3.7.4' => ['points' => 3, 'annex_a' => ['A.8.7'], 'csf' => ['DE.CM']],
        'MA.L2-3.7.5' => ['points' => 5, 'annex_a' => ['A.8.5', 'A.6.7'], 'csf' => ['PR.AA']],
        'MA.L2-3.7.6' => ['points' => 1, 'annex_a' => ['A.7.13', 'A.7.2'], 'csf' => ['PR.AA']],
        'MP.L2-3.8.1' => ['points' => 3, 'annex_a' => ['A.7.10'], 'csf' => ['PR.DS']],
        'MP.L2-3.8.2' => ['points' => 3, 'annex_a' => ['A.7.10', 'A.8.3'], 'csf' => ['PR.AA', 'PR.DS']],
        'MP.L2-3.8.3' => ['points' => 5, 'annex_a' => ['A.7.14', 'A.8.10'], 'csf' => ['ID.AM', 'PR.DS']],
        'MP.L2-3.8.4' => ['points' => 1, 'annex_a' => ['A.5.13'], 'csf' => ['ID.AM']],
        'MP.L2-3.8.5' => ['points' => 1, 'annex_a' => ['A.7.10', 'A.7.9'], 'csf' => ['PR.DS']],
        'MP.L2-3.8.6' => ['points' => 1, 'annex_a' => ['A.7.10', 'A.8.24'], 'csf' => ['PR.DS']],
        'MP.L2-3.8.7' => ['points' => 5, 'annex_a' => ['A.7.10'], 'csf' => ['PR.DS']],
        'MP.L2-3.8.8' => ['points' => 3, 'annex_a' => ['A.7.10'], 'csf' => ['PR.DS']],
        'MP.L2-3.8.9' => ['points' => 1, 'annex_a' => ['A.8.13'], 'csf' => ['PR.DS']],
        'PS.L2-3.9.1' => ['points' => 3, 'annex_a' => ['A.6.1'], 'csf' => ['GV.RR']],
        'PS.L2-3.9.2' => ['points' => 5, 'annex_a' => ['A.6.5', 'A.5.18'], 'csf' => ['GV.RR', 'PR.AA']],
        'PE.L2-3.10.1' => ['points' => 5, 'annex_a' => ['A.7.2'], 'csf' => ['PR.AA']],
        'PE.L2-3.10.2' => ['points' => 5, 'annex_a' => ['A.7.3', 'A.7.4'], 'csf' => ['PR.AA', 'DE.CM']],
        'PE.L2-3.10.3' => ['points' => 1, 'annex_a' => ['A.7.2'], 'csf' => ['PR.AA']],
        'PE.L2-3.10.4' => ['points' => 1, 'annex_a' => ['A.7.2'], 'csf' => ['PR.AA', 'DE.CM']],
        'PE.L2-3.10.5' => ['points' => 1, 'annex_a' => ['A.7.2'], 'csf' => ['PR.AA']],
        'PE.L2-3.10.6' => ['points' => 1, 'annex_a' => ['A.6.7', 'A.7.9'], 'csf' => ['PR.AA']],
        'RA.L2-3.11.1' => ['points' => 3, 'annex_a' => ['A.5.7', 'A.8.8'], 'csf' => ['ID.RA']],
        'RA.L2-3.11.2' => ['points' => 5, 'annex_a' => ['A.8.8'], 'csf' => ['ID.RA']],
        'RA.L2-3.11.3' => ['points' => 1, 'annex_a' => ['A.8.8'], 'csf' => ['ID.RA', 'PR.PS']],
        'CA.L2-3.12.1' => ['points' => 5, 'annex_a' => ['A.5.35', 'A.5.36'], 'csf' => ['ID.IM']],
        'CA.L2-3.12.2' => ['points' => 3, 'annex_a' => ['A.5.36'], 'csf' => ['ID.IM']],
        'CA.L2-3.12.3' => ['points' => 5, 'annex_a' => ['A.5.36', 'A.8.16'], 'csf' => ['DE.CM']],
        'CA.L2-3.12.4' => ['points' => 0, 'annex_a' => ['A.5.1', 'A.5.8'], 'csf' => ['GV.PO']],
        'SC.L2-3.13.1' => ['points' => 5, 'annex_a' => ['A.8.20', 'A.8.22'], 'csf' => ['PR.IR', 'DE.CM']],
        'SC.L2-3.13.2' => ['points' => 5, 'annex_a' => ['A.8.27', 'A.8.25'], 'csf' => ['PR.PS']],
        'SC.L2-3.13.3' => ['points' => 1, 'annex_a' => ['A.8.18', 'A.8.22'], 'csf' => ['PR.IR']],
        'SC.L2-3.13.4' => ['points' => 1, 'annex_a' => ['A.8.12'], 'csf' => ['PR.DS']],
        'SC.L2-3.13.5' => ['points' => 5, 'annex_a' => ['A.8.22'], 'csf' => ['PR.IR']],
        'SC.L2-3.13.6' => ['points' => 5, 'annex_a' => ['A.8.20', 'A.8.21'], 'csf' => ['PR.IR']],
        'SC.L2-3.13.7' => ['points' => 1, 'annex_a' => ['A.8.20', 'A.6.7'], 'csf' => ['PR.IR']],
        'SC.L2-3.13.8' => ['points' => 3, 'annex_a' => ['A.5.14', 'A.8.24'], 'csf' => ['PR.DS']],
        'SC.L2-3.13.9' => ['points' => 1, 'annex_a' => ['A.8.20'], 'csf' => ['PR.IR']],
        'SC.L2-3.13.10' => ['points' => 1, 'annex_a' => ['A.8.24'], 'csf' => ['PR.DS']],
        'SC.L2-3.13.11' => ['points' => 5, 'annex_a' => ['A.8.24'], 'csf' => ['PR.DS']],
        'SC.L2-3.13.12' => ['points' => 1, 'annex_a' => ['A.7.7', 'A.8.1'], 'csf' => ['PR.AA']],
        'SC.L2-3.13.13' => ['points' => 1, 'annex_a' => ['A.8.7', 'A.8.19'], 'csf' => ['PR.PS']],
        'SC.L2-3.13.14' => ['points' => 1, 'annex_a' => ['A.8.20', 'A.8.21'], 'csf' => ['PR.IR']],
        'SC.L2-3.13.15' => ['points' => 5, 'annex_a' => ['A.8.20', 'A.8.5'], 'csf' => ['PR.DS']],
        'SC.L2-3.13.16' => ['points' => 1, 'annex_a' => ['A.8.24'], 'csf' => ['PR.DS']],
        'SI.L2-3.14.1' => ['points' => 5, 'annex_a' => ['A.8.8'], 'csf' => ['ID.RA', 'PR.PS']],
        'SI.L2-3.14.2' => ['points' => 5, 'annex_a' => ['A.8.7'], 'csf' => ['DE.CM', 'PR.PS']],
        'SI.L2-3.14.3' => ['points' => 5, 'annex_a' => ['A.5.7', 'A.8.8'], 'csf' => ['ID.RA']],
        'SI.L2-3.14.4' => ['points' => 5, 'annex_a' => ['A.8.7'], 'csf' => ['PR.PS']],
        'SI.L2-3.14.5' => ['points' => 3, 'annex_a' => ['A.8.7'], 'csf' => ['DE.CM']],
        'SI.L2-3.14.6' => ['points' => 5, 'annex_a' => ['A.8.16'], 'csf' => ['DE.CM']],
        'SI.L2-3.14.7' => ['points' => 3, 'annex_a' => ['A.8.16'], 'csf' => ['DE.CM', 'DE.AE']],
    ];

    /** Niveau enregistré ; une valeur inconnue vaut 1, celui qu'on peut déclarer soi-même. */
    public static function normalizeLevel(mixed $value): int
    {
        return (int) (is_scalar($value) ? $value : 0) === self::LEVEL_2 ? self::LEVEL_2 : self::LEVEL_1;
    }

    /**
     * Exigences du niveau, par numéro officiel, avec leur domaine et le numéro du SP 800-171 dont le
     * libellé est repris.
     *
     * @return array<string, array{family: string, source: string, points: int, annex_a: list<string>,
     *     csf: list<string>}>
     */
    public static function requirements(int $level): array
    {
        $rows = [];
        $codes = $level === self::LEVEL_2
            ? array_combine(array_keys(self::REQUIREMENTS), array_keys(self::REQUIREMENTS))
            : self::LEVEL_1_REQUIREMENTS;
        foreach ($codes as $code => $source) {
            $rows[$code] = [
                'family' => strtolower(substr($code, 0, 2)),
                'source' => substr($source, 6),
            ] + self::REQUIREMENTS[$source];
        }

        return $rows;
    }

    /** Phase en cours à la date donnée (AAAA-MM-JJ) ; 0 avant la première. */
    public static function phase(string $date): int
    {
        return count(array_filter(self::PHASES, static fn (string $start): bool => $start <= $date));
    }
}
