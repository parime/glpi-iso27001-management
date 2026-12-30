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

use DateTimeImmutable;
use Glpi\Error\ErrorHandler;
use Plugin;
use Throwable;

/**
 * Issue #1992 : coûts cloud du plugin FinOps (optionnel), sur l'onglet Sécurité d'un fournisseur et sur
 * les dépendances d'un processus métier. Seul point de passage de GRC vers FinOps.
 *
 * Lit seulement GlpiPlugin\Finops\CostApi (contrat stable, version 1, docs/cost-api.md de FinOps), avec
 * les droits et les entités de la session : ne pas appeler depuis une tâche automatique. Rien n'est
 * copié ni enregistré. Plugin absent, inactif ou trop ancien, droit manquant, aucun coût ou erreur de
 * FinOps : null, et rien n'est affiché. Deux monnaies ne sont jamais additionnées.
 */
final class FinopsCosts
{
    public const PLUGIN = 'finops';
    public const API = 'GlpiPlugin\\Finops\\CostApi';
    /** Mois terminés lus ; le mois en cours, incomplet, est écarté. */
    public const MONTHS = 12;

    /**
     * Paramètres remplacés dans les tests seulement.
     */
    public function __construct(private readonly string $api = self::API, private readonly ?bool $active = null)
    {
    }

    /**
     * Coût d'un fournisseur de GLPI et part dans la dépense importée, par monnaie.
     *
     * @return array<string, mixed>|null
     */
    public function forSupplier(int $suppliersId, string $today): ?array
    {
        return $this->read(function (string $from, string $to) use ($suppliersId): ?array {
            $rows = $this->rows('forSupplier', $suppliersId, $from, $to);
            if ($rows === []) {
                return null;
            }
            $spending = self::sums($this->rows('byProvider', $from, $to));
            $totals = [];
            $names = [];
            foreach (self::sums($rows) as $currency => $providers) {
                $cost = array_sum($providers);
                // Même règle que FinOps : un fournisseur dont les avoirs dépassent les coûts ne compte pas.
                $base = array_sum(array_map(
                    static fn (float $sum): float => max(0.0, $sum),
                    $spending[$currency] ?? []
                ));
                $totals[] = [
                    'currency' => (string) $currency,
                    'cost'     => $cost,
                    'share'    => $cost > 0 && $base > 0 ? 100 * $cost / $base : null,
                ];
                $names += $providers;
            }
            ksort($names);

            return [
                'months'    => count(array_unique(array_column($rows, 'month'))),
                'totals'    => $totals,
                'providers' => array_map('strval', array_keys($names)),
            ];
        }, $today);
    }

    /**
     * Coût des éléments dont dépend un processus, par monnaie et par fournisseur cloud : éléments liés
     * directement (même calcul que FinOps), puis avec les dépendances indirectes.
     *
     * @param list<array<string, mixed>> $dependencies Éléments lisibles (BusinessProcess::analyze()).
     * @return array<string, mixed>|null
     */
    public function forDependencies(array $dependencies, string $today): ?array
    {
        if ($dependencies === []) {
            return null;
        }

        return $this->read(function (string $from, string $to) use ($dependencies): ?array {
            $direct = [];
            foreach ($dependencies as $item) {
                $direct[(string) $item['itemtype']][(int) $item['items_id']] = (int) $item['depth'] === 0;
            }
            // Un appel par type, seulement pour les types qui peuvent porter un coût.
            $rows = [];
            $linked = [];
            foreach (array_intersect_key($direct, array_flip($this->rows('itemtypes'))) as $itemtype => $ids) {
                foreach ($this->rows('forItems', $itemtype, array_keys($ids), $from, $to) as $row) {
                    $rows[] = $row;
                    if ($ids[(int) $row['items_id']] ?? false) {
                        $linked[] = $row;
                    }
                }
            }
            if ($rows === []) {
                return null;
            }
            $linkedSums = self::sums($linked);
            $totals = [];
            $lines = [];
            foreach (self::sums($rows) as $currency => $providers) {
                $totals[] = [
                    'currency' => (string) $currency,
                    'cost'     => array_sum($linkedSums[$currency] ?? []),
                    'all'      => array_sum($providers),
                ];
                arsort($providers);
                foreach ($providers as $provider => $cost) {
                    $lines[] = [
                        'provider' => (string) $provider,
                        'currency' => (string) $currency,
                        'cost'     => $linkedSums[$currency][$provider] ?? 0.0,
                        'all'      => $cost,
                    ];
                }
            }

            return [
                'months'       => count(array_unique(array_column($rows, 'month'))),
                'totals'       => $totals,
                'lines'        => $lines,
                'has_indirect' => count($linked) < count($rows),
            ];
        }, $today);
    }

    /**
     * Vérifie que FinOps est lisible, puis complète le résultat de $reader par la période et le lien. Une
     * erreur de FinOps est journalisée et ne casse jamais la page de GRC.
     *
     * @param callable(string, string): (array<string, mixed>|null) $reader
     * @return array<string, mixed>|null
     */
    private function read(callable $reader, string $today): ?array
    {
        global $CFG_GLPI;

        try {
            if (!$this->isAvailable()) {
                return null;
            }
            $first = new DateTimeImmutable(substr($today, 0, 7) . '-01');
            $from = $first->modify('-' . self::MONTHS . ' months')->format('Y-m');
            $to = $first->modify('-1 month')->format('Y-m');
            $view = $reader($from, $to);

            return $view === null ? null : $view + [
                'from'       => $from,
                'to'         => $to,
                'max_months' => self::MONTHS,
                'url'        => $CFG_GLPI['root_doc'] . '/plugins/' . self::PLUGIN . '/front/dependency.php?months='
                    . self::MONTHS,
            ];
        } catch (Throwable $e) {
            ErrorHandler::logCaughtException($e);

            return null;
        }
    }

    private function isAvailable(): bool
    {
        return ($this->active ?? Plugin::isPluginActive(self::PLUGIN))
            && class_exists($this->api)
            && (int) constant($this->api . '::VERSION') >= 1
            && (bool) call_user_func([$this->api, 'isAvailable']);
    }

    /**
     * @return array<int, mixed>
     */
    private function rows(string $method, mixed ...$arguments): array
    {
        return call_user_func([$this->api, $method], ...$arguments);
    }

    /**
     * @param array<int, mixed> $rows
     * @return array<string, array<string, float>> Somme par monnaie, puis par fournisseur cloud.
     */
    private static function sums(array $rows): array
    {
        $sums = [];
        foreach ($rows as $row) {
            $sums[$row['currency']][$row['provider']] = ($sums[$row['currency']][$row['provider']] ?? 0.0)
                + (float) $row['cost'];
        }
        ksort($sums);

        return $sums;
    }
}
