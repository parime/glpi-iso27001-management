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

use Random\Engine\Mt19937;

/**
 * Issue #1183 : tirages aléatoires reproductibles de la simulation de Monte-Carlo.
 *
 * Générateur Mersenne Twister (MT19937, extension random de PHP 8.2 et suivants) initialisé par une
 * graine : la même graine redonne exactement les mêmes tirages, sur toutes les versions de PHP (la
 * suite de MT19937 est normalisée ; on lit ses sorties de 32 bits sans passer par les fonctions
 * d'intervalle de PHP). Lois classiques :
 * - uniforme sur ]0, 1[ ;
 * - normale centrée réduite (méthode de Box et Muller) ;
 * - gamma de forme >= 1 (méthode de Marsaglia et Tsang, 2000), puis bêta (rapport de deux gammas) ;
 * - Poisson (méthode de Knuth jusqu'à 30 événements par an en moyenne, approximation normale
 *   au-delà).
 */
final class SeededRandom
{
    /** Au-delà, la loi de Poisson est approchée par la loi normale de même moyenne et variance. */
    public const POISSON_DIRECT_MAX = 30.0;

    private Mt19937 $engine;

    private ?float $spareNormal = null;

    public function __construct(int $seed)
    {
        $this->engine = new Mt19937($seed);
    }

    /**
     * Graine propre à un risque : la même pour tous les calculs du risque (avant et après
     * traitement, tirages communs qui rendent la comparaison stable), différente d'un risque à
     * l'autre (risques simulés indépendamment).
     */
    public static function seedFor(int $seed, int $riskId): int
    {
        return (int) (crc32($seed . '/' . $riskId) & 0x7FFFFFFF);
    }

    public function uniform(): float
    {
        $value = unpack('V', $this->engine->generate());

        return (((int) ($value[1] ?? 0)) + 0.5) / 4294967296.0;
    }

    public function normal(): float
    {
        if ($this->spareNormal !== null) {
            $value = $this->spareNormal;
            $this->spareNormal = null;

            return $value;
        }
        $radius = sqrt(-2.0 * log($this->uniform()));
        $angle = 2.0 * M_PI * $this->uniform();
        $this->spareNormal = $radius * sin($angle);

        return $radius * cos($angle);
    }

    /**
     * Loi gamma de forme $shape >= 1 et d'échelle 1.
     */
    public function gamma(float $shape): float
    {
        $d = max(1.0, $shape) - 1.0 / 3.0;
        $c = 1.0 / sqrt(9.0 * $d);
        while (true) {
            $x = $this->normal();
            $v = 1.0 + $c * $x;
            if ($v <= 0.0) {
                continue;
            }
            $v = $v * $v * $v;
            $u = $this->uniform();
            if ($u < 1.0 - 0.0331 * $x * $x * $x * $x || log($u) < 0.5 * $x * $x + $d * (1.0 - $v + log($v))) {
                return $d * $v;
            }
        }
    }

    /**
     * Loi bêta de paramètres >= 1, sur [0, 1].
     */
    public function beta(float $alpha, float $beta): float
    {
        $x = $this->gamma($alpha);
        $y = $this->gamma($beta);

        return $x + $y > 0.0 ? $x / ($x + $y) : 0.5;
    }

    /**
     * Nombre d'événements dans l'année pour une fréquence annuelle moyenne $lambda.
     */
    public function poisson(float $lambda): int
    {
        if ($lambda <= 0.0) {
            return 0;
        }
        if ($lambda > self::POISSON_DIRECT_MAX) {
            return max(0, (int) round($lambda + sqrt($lambda) * $this->normal()));
        }
        $limit = exp(-$lambda);
        $count = 0;
        $product = $this->uniform();
        while ($product > $limit) {
            $count++;
            $product *= $this->uniform();
        }

        return $count;
    }
}
