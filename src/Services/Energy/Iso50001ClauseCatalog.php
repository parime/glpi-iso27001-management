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

namespace GlpiPlugin\Grcmanager\Services\Energy;

/**
 * Issue #1812 : exigences d'ISO 50001:2018 (articles 4 à 10), numéros seulement, et l'écran du
 * plugin qui aide à y répondre. Les intitulés affichés sont des résumés courts rédigés par ce
 * projet (Iso50001Requirements::titles()), JAMAIS le texte de la norme : même règle que pour les
 * exigences d'ISO/IEC 27001 (IsmsClauseCatalog).
 *
 * Numéros relevés sur le sommaire public de la norme publié par DIN Media (ISO 50001:2018 (E),
 * « Contents ») : https://www.din.de/de/mitwirken/normenausschuesse/nagus/veroeffentlichungen/wdc-beuth:din21:295345795/toc-2887301/download
 * Structure harmonisée des normes de systèmes de management (articles 4 à 10, comme ISO 14001 et
 * ISO 45001) ; propres à ISO 50001 : 6.3 à 6.6 et 8.2, 8.3. Granularité : le niveau le plus fin
 * numéroté au sommaire (7.5.1 à 7.5.3, 9.1.1, 9.1.2), soit 29 exigences.
 *
 * `module` : classe de l'écran du plugin (null si aucun écran n'y répond encore). Clé `own` : écran
 * propre à ISO 50001 (rubrique « Énergie »), sinon écran commun aux normes.
 */
final class Iso50001ClauseCatalog
{
    /** @var list<string> Articles de premier niveau. */
    public const CLAUSES = ['4', '5', '6', '7', '8', '9', '10'];

    /** @var array<string, array{clause: string, module: string|null}> */
    public const SUBCLAUSES = [
        '4.1'   => ['clause' => '4', 'module' => 'GlpiPlugin\\Grcmanager\\ContextItem'],
        '4.2'   => ['clause' => '4', 'module' => 'GlpiPlugin\\Grcmanager\\ContextItem'],
        '4.3'   => ['clause' => '4', 'module' => null],
        '4.4'   => ['clause' => '4', 'module' => null],
        '5.1'   => ['clause' => '5', 'module' => 'GlpiPlugin\\Grcmanager\\ManagementReview'],
        '5.2'   => ['clause' => '5', 'module' => 'GlpiPlugin\\Grcmanager\\Policy'],
        '5.3'   => ['clause' => '5', 'module' => 'GlpiPlugin\\Grcmanager\\ResponsibilityActivity'],
        '6.1'   => ['clause' => '6', 'module' => null],
        '6.2'   => ['clause' => '6', 'module' => 'GlpiPlugin\\Grcmanager\\EnergyAction'],
        '6.3'   => ['clause' => '6', 'module' => 'GlpiPlugin\\Grcmanager\\EnergyUse'],
        '6.4'   => ['clause' => '6', 'module' => 'GlpiPlugin\\Grcmanager\\EnergyIndicator'],
        '6.5'   => ['clause' => '6', 'module' => 'GlpiPlugin\\Grcmanager\\EnergyIndicator'],
        '6.6'   => ['clause' => '6', 'module' => 'GlpiPlugin\\Grcmanager\\EnergyConsumption'],
        '7.1'   => ['clause' => '7', 'module' => null],
        '7.2'   => ['clause' => '7', 'module' => 'GlpiPlugin\\Grcmanager\\Training'],
        '7.3'   => ['clause' => '7', 'module' => 'GlpiPlugin\\Grcmanager\\Training'],
        '7.4'   => ['clause' => '7', 'module' => null],
        '7.5.1' => ['clause' => '7', 'module' => 'GlpiPlugin\\Grcmanager\\Policy'],
        '7.5.2' => ['clause' => '7', 'module' => 'GlpiPlugin\\Grcmanager\\Policy'],
        '7.5.3' => ['clause' => '7', 'module' => 'GlpiPlugin\\Grcmanager\\Policy'],
        '8.1'   => ['clause' => '8', 'module' => 'GlpiPlugin\\Grcmanager\\EnergyUse'],
        '8.2'   => ['clause' => '8', 'module' => null],
        '8.3'   => ['clause' => '8', 'module' => null],
        '9.1.1' => ['clause' => '9', 'module' => 'GlpiPlugin\\Grcmanager\\EnergyIndicator'],
        '9.1.2' => ['clause' => '9', 'module' => 'GlpiPlugin\\Grcmanager\\ComplianceObligation'],
        '9.2'   => ['clause' => '9', 'module' => 'GlpiPlugin\\Grcmanager\\Audit'],
        '9.3'   => ['clause' => '9', 'module' => 'GlpiPlugin\\Grcmanager\\ManagementReview'],
        '10.1'  => ['clause' => '10', 'module' => 'GlpiPlugin\\Grcmanager\\Nonconformity'],
        '10.2'  => ['clause' => '10', 'module' => 'GlpiPlugin\\Grcmanager\\EnergyAction'],
    ];

    /**
     * Directive (UE) 2023/1791 relative à l'efficacité énergétique, article 11, paragraphes 1 et 2
     * (texte officiel : https://eur-lex.europa.eu/eli/dir/2023/1791/oj) : système de management de
     * l'énergie, certifié par un organisme indépendant, au-delà de 85 TJ de consommation annuelle
     * moyenne sur les trois années précédentes, au plus tard le 11 octobre 2027 ; au-delà de 10 TJ
     * sans un tel système, audit énergétique, le premier au plus tard le 11 octobre 2026, puis tous
     * les quatre ans au moins. Obligations transposées en droit national par chaque État membre.
     */
    public const EU_EMS_THRESHOLD_TJ = 85;
    public const EU_AUDIT_THRESHOLD_TJ = 10;
    public const EU_EMS_DEADLINE = '2027-10-11';
    public const EU_AUDIT_DEADLINE = '2026-10-11';
    public const EU_DIRECTIVE_URL = 'https://eur-lex.europa.eu/eli/dir/2023/1791/oj';

    /** 1 TJ = 1 000 000 MJ = 277 777,8 kWh (1 kWh = 3,6 MJ). */
    public const KWH_PER_TJ = 1000000 / 3.6;

    /**
     * Exigences groupées par article, dans l'ordre.
     *
     * @return array<int, list<string>> article (clé entière, PHP convertit '4' en 4) => numéros
     */
    public static function grouped(): array
    {
        $groups = [];
        foreach (self::CLAUSES as $clause) {
            $groups[(int) $clause] = [];
        }
        foreach (self::SUBCLAUSES as $code => $row) {
            $groups[(int) $row['clause']][] = (string) $code;
        }

        return $groups;
    }

    /** Consommation annuelle en TJ, à partir de kWh (arrondie au dixième). */
    public static function kwhToTj(float $kwh): float
    {
        return round($kwh / self::KWH_PER_TJ, 1);
    }
}
