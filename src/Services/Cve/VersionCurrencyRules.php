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
 * Issues #1350, #1351 et #1352 (partie de #1292, points 2, 4 et 5) : statut d'une version
 * installée par rapport à une version de référence, avec sa raison. Règles pures.
 *
 * - Référence de l'éditeur (Chrome, Edge : VendorVersionRules) : une version plus ancienne reste
 *   « à mettre à jour » pendant le délai de déploiement (N jours après la publication de la
 *   référence, #1351), puis passe « action requise ». Le délai ne s'applique jamais quand une CVE
 *   exploitée (CISA KEV) ou une CVE de score CVSS ≥ 7 touche la version exacte.
 * - Référence faible (#1352) : la version la plus récente trouvée dans GLPI. Elle peut rendre
 *   une version « à mettre à jour », jamais « action requise ».
 *
 * Chaque statut porte un code de raison (REASON_*) affiché à l'écran (« pourquoi »).
 */
final class VersionCurrencyRules
{
    public const STATUS_CURRENT = 'current';

    public const STATUS_TO_UPDATE = 'to_update';

    public const STATUS_ACTION = 'action_required';

    public const STATUS_UNKNOWN = 'unknown';

    /** Ordre d'affichage : le plus urgent d'abord. */
    public const STATUSES = [self::STATUS_ACTION, self::STATUS_TO_UPDATE, self::STATUS_UNKNOWN, self::STATUS_CURRENT];

    public const STRENGTH_VENDOR = 'vendor';

    public const STRENGTH_WEAK = 'weak';

    /** Aucune référence (ni éditeur ni autre version comparable dans GLPI). */
    public const REASON_NO_REFERENCE = 'no_reference';

    /** Version installée ou référence qui ne sont pas des nombres séparés par des points. */
    public const REASON_NOT_COMPARABLE = 'not_comparable';

    /** Version égale ou plus récente que la référence de l'éditeur. */
    public const REASON_VENDOR_CURRENT = 'vendor_current';

    /** Version la plus récente du parc, sans référence de l'éditeur. */
    public const REASON_WEAK_CURRENT = 'weak_current';

    /** Version plus ancienne qu'une autre du parc : jamais « action requise ». */
    public const REASON_WEAK_OLDER = 'weak_older';

    /** Correctif de l'éditeur publié, délai de déploiement en cours. */
    public const REASON_WITHIN_DELAY = 'within_delay';

    /** Délai de déploiement écoulé. */
    public const REASON_DELAY_OVER = 'delay_over';

    /** CVE exploitée (CISA KEV) sur la version exacte : pas de délai. */
    public const REASON_KEV = 'kev';

    /** CVE de score CVSS ≥ 7 sur la version exacte : pas de délai. */
    public const REASON_HIGH_CVSS = 'high_cvss';

    public const DEFAULT_DELAY_DAYS = 7;

    public const MAX_DELAY_DAYS = 90;

    /** Score CVSS à partir duquel le délai ne s'applique pas (#1292, point 4). */
    public const HIGH_CVSS = 7.0;

    /**
     * Délai de déploiement saisi, ramené entre 0 et MAX_DELAY_DAYS (DEFAULT_DELAY_DAYS si vide).
     */
    public static function delayDays(mixed $value): int
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value === null || $value === '' || !is_numeric($value)) {
            return self::DEFAULT_DELAY_DAYS;
        }

        return max(0, min(self::MAX_DELAY_DAYS, (int) $value));
    }

    /**
     * Référence faible : la version la plus récente parmi celles du parc qui se comparent.
     *
     * @param list<string> $versions Versions installées du même logiciel.
     */
    public static function newestVersion(array $versions): ?string
    {
        $newest = null;
        foreach ($versions as $version) {
            $version = trim($version);
            if (VendorVersionRules::compare($version, $version) === null) {
                continue;
            }
            if ($newest === null || VendorVersionRules::compare($version, $newest) > 0) {
                $newest = $version;
            }
        }

        return $newest;
    }

    /**
     * Référence de l'éditeur pour des plateformes : la moins récente des versions publiées pour
     * les plateformes des machines (aucune version n'est exigée au-delà de ce qu'une plateforme
     * propose). Plateformes inconnues : toutes celles qui ont une référence.
     *
     * @param array<string, array{version: string, released: string}> $references Par plateforme.
     * @param list<string> $platforms Plateformes des machines, vide si aucune n'est connue.
     * @return array{version: string, released: string, platform: string}|null
     */
    public static function vendorReference(array $references, array $platforms): ?array
    {
        $candidates = $platforms === [] ? array_keys($references) : $platforms;
        $chosen = null;
        foreach ($candidates as $platform) {
            $reference = $references[$platform] ?? null;
            if ($reference === null) {
                continue;
            }
            if ($chosen === null || (VendorVersionRules::compare($reference['version'], $chosen['version']) ?? 0) < 0) {
                $chosen = $reference + ['platform' => $platform];
            }
        }

        return $chosen;
    }

    /**
     * Statut d'une version installée.
     *
     * @param array{version: string, released: string, strength: string}|null $reference
     *        released : date de publication (Y-m-d), utile seulement pour une référence de l'éditeur.
     * @param array{kev: bool, max_cvss: float|null} $signals CVE de la version exacte.
     * @return array{status: string, reason: string, until: string}
     *         until : fin du délai de déploiement (Y-m-d), vide sinon.
     */
    public static function evaluate(
        string $version,
        ?array $reference,
        array $signals,
        int $delayDays,
        string $today
    ): array {
        if ($reference === null) {
            return self::result(self::STATUS_UNKNOWN, self::REASON_NO_REFERENCE);
        }
        $order = VendorVersionRules::compare(trim($version), $reference['version']);
        if ($order === null) {
            return self::result(self::STATUS_UNKNOWN, self::REASON_NOT_COMPARABLE);
        }
        $vendor = $reference['strength'] === self::STRENGTH_VENDOR;
        if ($order >= 0) {
            $reason = $vendor ? self::REASON_VENDOR_CURRENT : self::REASON_WEAK_CURRENT;

            return self::result(self::STATUS_CURRENT, $reason);
        }
        if (!$vendor) {
            return self::result(self::STATUS_TO_UPDATE, self::REASON_WEAK_OLDER);
        }
        if ($signals['kev']) {
            return self::result(self::STATUS_ACTION, self::REASON_KEV);
        }
        if ($signals['max_cvss'] !== null && $signals['max_cvss'] >= self::HIGH_CVSS) {
            return self::result(self::STATUS_ACTION, self::REASON_HIGH_CVSS);
        }
        $until = self::addDays($reference['released'], $delayDays);
        if ($until === null || strcmp($today, $until) >= 0) {
            return self::result(self::STATUS_ACTION, self::REASON_DELAY_OVER);
        }

        return self::result(self::STATUS_TO_UPDATE, self::REASON_WITHIN_DELAY, $until);
    }

    /**
     * Tri : statut le plus urgent, puis nombre de machines, puis nom et version.
     *
     * @template T of array{status: string, machines: int, product: string, version: string}
     * @param list<T> $rows
     * @return list<T>
     */
    public static function sort(array $rows): array
    {
        $rank = array_flip(self::STATUSES);
        usort($rows, static fn (array $a, array $b): int => [
            $rank[$a['status']] ?? 99, $b['machines'], $a['product'], $a['version'],
        ] <=> [
            $rank[$b['status']] ?? 99, $a['machines'], $b['product'], $b['version'],
        ]);

        return $rows;
    }

    /**
     * @return array{status: string, reason: string, until: string}
     */
    private static function result(string $status, string $reason, string $until = ''): array
    {
        return ['status' => $status, 'reason' => $reason, 'until' => $until];
    }

    private static function addDays(string $date, int $days): ?string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            return null;
        }

        return $parsed->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }
}
