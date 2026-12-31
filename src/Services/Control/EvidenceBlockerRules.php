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

namespace GlpiPlugin\Grcmanager\Services\Control;

use GlpiPlugin\Grcmanager\Services\Consistency\ConsistencyRules;

/**
 * Issue #2007 : ce qui bloque une mesure d'après les preuves des plugins Docker Inventory et
 * AssetSign. Règles pures : les preuves sont celles déjà affichées sur la fiche de la mesure
 * (DockerInventoryEvidence, DockerHardeningEvidence, AssetsignEvidence), rien n'est relu ici.
 *
 * Une preuve récente ou seulement en attente ne bloque pas : une fiche envoyée attend sa signature,
 * une campagne de charte a CHARTER_GRACE_DAYS jours pour être signée.
 */
final class EvidenceBlockerRules
{
    public const KIND_STALE_IMPORT = 'stale_import';
    public const KIND_VULNERABLE_IMAGES = 'vulnerable_images';
    public const KIND_RISKY_CONFIGURATION = 'risky_configuration';
    public const KIND_EXPIRED_EXCEPTIONS = 'expired_exceptions';
    public const KIND_EXPIRED_FORMS = 'expired_forms';
    public const KIND_CHARTER = 'charter';

    /** Délai laissé pour signer une charte avant de la compter comme un blocage (jours). */
    public const CHARTER_GRACE_DAYS = 30;

    /**
     * Connexions dont le dernier import réussi est ancien ou absent (A.5.9).
     *
     * @param array<string, mixed>|null $evidence DockerInventoryEvidence::build('A.5.9', ...)
     * @return list<array{kind: string, severity: string, name: string, date: string, url: string}>
     */
    public static function staleImports(?array $evidence): array
    {
        $blockers = [];
        foreach ($evidence[DockerInventoryEvidence::SECTION_INVENTORY]['connections'] ?? [] as $connection) {
            if ($connection['freshness'] !== DockerInventoryEvidence::FRESHNESS_FRESH) {
                $blockers[] = [
                    'kind'     => self::KIND_STALE_IMPORT,
                    'severity' => ConsistencyRules::SEVERITY_MEDIUM,
                    'name'     => (string) $connection['name'],
                    'date'     => (string) $connection['last_success_date'],
                    'url'      => (string) $connection['url'],
                ];
            }
        }

        return $blockers;
    }

    /**
     * Services dont l'image a des vulnérabilités critiques ou hautes (A.8.8).
     *
     * @param array<string, mixed>|null $evidence DockerInventoryEvidence::build('A.8.8', ...)
     * @return array{kind: string, severity: string, count: int, url: string}|null
     */
    public static function vulnerableImages(?array $evidence): ?array
    {
        $section = $evidence[DockerInventoryEvidence::SECTION_VULNERABILITIES] ?? null;
        if ($section === null || (int) $section['total'] <= 0) {
            return null;
        }

        return [
            'kind'     => self::KIND_VULNERABLE_IMAGES,
            // Les services aux vulnérabilités critiques viennent en premier.
            'severity' => (int) ($section['rows'][0]['critical'] ?? 0) > 0
                ? ConsistencyRules::SEVERITY_HIGH : ConsistencyRules::SEVERITY_MEDIUM,
            'count'    => (int) $section['total'],
            'url'      => (string) $section['page_url'],
        ];
    }

    /**
     * Écarts ouverts critiques ou hauts de la configuration des services, et exceptions expirées (A.8.9).
     *
     * @param array{by_severity: array<string, int>, expired: int, page_url: string, ...}|null $hardening
     * @return list<array{kind: string, severity: string, count: int, url: string}>
     */
    public static function hardening(?array $hardening): array
    {
        if ($hardening === null) {
            return [];
        }
        $critical = $hardening['by_severity']['critical'] ?? 0;
        $serious = $critical + ($hardening['by_severity']['high'] ?? 0);
        $blockers = [];
        if ($serious > 0) {
            $blockers[] = [
                'kind'     => self::KIND_RISKY_CONFIGURATION,
                'severity' => $critical > 0 ? ConsistencyRules::SEVERITY_HIGH : ConsistencyRules::SEVERITY_MEDIUM,
                'count'    => $serious,
                'url'      => $hardening['page_url'],
            ];
        }
        if ($hardening['expired'] > 0) {
            $blockers[] = [
                'kind'     => self::KIND_EXPIRED_EXCEPTIONS,
                'severity' => ConsistencyRules::SEVERITY_MEDIUM,
                'count'    => $hardening['expired'],
                'url'      => $hardening['page_url'],
            ];
        }

        return $blockers;
    }

    /**
     * Fiches de remise ou de restitution expirées sans signature, par mesure (A.5.9, A.5.10, A.5.11).
     *
     * @param array<int, array{signed: int, pending: int, expired: int}>|null $summary
     * @return list<array{kind: string, severity: string, type: int, count: int}>
     */
    public static function expiredForms(string $code, ?array $summary): array
    {
        $blockers = [];
        foreach (AssetsignEvidence::CONTROL_TYPES[$code] ?? [] as $type) {
            $expired = $summary[$type]['expired'] ?? 0;
            if ($expired > 0) {
                $blockers[] = [
                    'kind'     => self::KIND_EXPIRED_FORMS,
                    'severity' => ConsistencyRules::SEVERITY_MEDIUM,
                    'type'     => $type,
                    'count'    => $expired,
                ];
            }
        }

        return $blockers;
    }

    /**
     * Chartes pas encore signées par tous après le délai, une par entité (A.5.10, A.6.3). Même seuil
     * de gravité que les contrôles techniques.
     *
     * @param list<array{campaign: string, date: string|null, signed: int, total: int, ...}>|null $charters
     * @return list<array{kind: string, severity: string, name: string, signed: int, total: int}>
     */
    public static function charters(?array $charters, string $today): array
    {
        $limit = date('Y-m-d', (int) strtotime($today . ' -' . self::CHARTER_GRACE_DAYS . ' days'));
        $blockers = [];
        foreach ($charters ?? [] as $charter) {
            $date = substr((string) $charter['date'], 0, 10);
            $severity = ControlBlockerRules::technicalSeverity(
                ControlTestRules::resultFromTechnicalCheck($charter['total'] - $charter['signed'], $charter['total'])
            );
            if ($severity === null || $date === '' || $date > $limit) {
                continue;
            }
            $blockers[] = [
                'kind'     => self::KIND_CHARTER,
                'severity' => $severity,
                'name'     => $charter['campaign'],
                'signed'   => $charter['signed'],
                'total'    => $charter['total'],
            ];
        }

        return $blockers;
    }
}
