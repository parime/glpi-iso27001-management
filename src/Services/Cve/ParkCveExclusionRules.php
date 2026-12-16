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
 * Issue #1621 : exclusion d'une CVE du parc (faux positif), par produit du catalogue, CVE et entité.
 *
 * Une exclusion porte un motif choisi dans une liste, une justification écrite obligatoire, son
 * auteur et sa date, et une date de réexamen facultative : à cette date l'exclusion cesse d'agir et
 * la CVE revient dans le parc jusqu'à ce que quelqu'un la réexamine. Une exclusion annulée reste
 * dans l'historique (auteur et date de l'annulation) : rien n'est effacé, l'auditeur voit tout.
 *
 * Chaque exclusion appartient à une entité (et à ses sous-entités si elle est récursive) : elle ne
 * retire la CVE que des machines de ce périmètre, comme les autres objets de GLPI.
 *
 * Différence avec une dérogation (Waiver) : la dérogation accepte un risque réel pour un temps ; ici,
 * la CVE ne concerne pas le parc (version, système, correctif rétroporté, composant absent...).
 *
 * Règles pures, sans base ni réseau, testées seules.
 */
final class ParkCveExclusionRules
{
    public const REASON_VERSION = 'false_positive_version';

    public const REASON_PLATFORM = 'false_positive_platform';

    public const REASON_BACKPORT = 'backported_fix';

    public const REASON_ABSENT = 'component_absent';

    public const REASON_OTHER_PRODUCT = 'other_product';

    public const REASON_ACCEPTED = 'accepted_risk';

    public const REASONS = [
        self::REASON_VERSION,
        self::REASON_PLATFORM,
        self::REASON_BACKPORT,
        self::REASON_ABSENT,
        self::REASON_OTHER_PRODUCT,
        self::REASON_ACCEPTED,
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_TO_REVIEW = 'to_review';

    public const STATUS_CANCELLED = 'cancelled';

    public const COMMENT_MAX = 2000;

    private const CVE_PATTERN = '/^CVE-\d{4}-\d{4,}$/';

    /**
     * Saisie normalisée, ou liste des erreurs (codes) : cve, product, reason, comment, review_date.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors: list<string>, values: array{canonical_id: int, cve_id: string,
     *     reason: string, comment: string, review_date: ?string}}
     */
    public static function validate(array $input, string $today): array
    {
        $cveId = strtoupper(trim((string) ($input['cve_id'] ?? '')));
        $reason = (string) ($input['reason'] ?? '');
        $comment = trim((string) ($input['comment'] ?? ''));
        $review = trim((string) ($input['review_date'] ?? ''));
        $canonicalId = (int) ($input['canonical_id'] ?? 0);
        $errors = [];
        if (preg_match(self::CVE_PATTERN, $cveId) !== 1) {
            $errors[] = 'cve';
        }
        if ($canonicalId <= 0) {
            $errors[] = 'product';
        }
        if (!in_array($reason, self::REASONS, true)) {
            $errors[] = 'reason';
        }
        if ($comment === '') {
            $errors[] = 'comment';
        }
        $reviewDate = null;
        if ($review !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $review);
            if ($date === false || $date->format('Y-m-d') !== $review || $review <= $today) {
                $errors[] = 'review_date';
            } else {
                $reviewDate = $review;
            }
        }

        return [
            'ok'     => $errors === [],
            'errors' => $errors,
            'values' => [
                'canonical_id' => $canonicalId,
                'cve_id'       => $cveId,
                'reason'       => $reason,
                'comment'      => mb_substr($comment, 0, self::COMMENT_MAX),
                'review_date'  => $reviewDate,
            ],
        ];
    }

    /**
     * État d'une exclusion : active, à réexaminer (date de réexamen atteinte, elle n'agit plus) ou
     * annulée.
     */
    public static function status(?string $reviewDate, ?string $cancelledAt, string $today): string
    {
        if ($cancelledAt !== null && $cancelledAt !== '') {
            return self::STATUS_CANCELLED;
        }
        if ($reviewDate !== null && $reviewDate !== '' && substr($reviewDate, 0, 10) <= $today) {
            return self::STATUS_TO_REVIEW;
        }

        return self::STATUS_ACTIVE;
    }

    public static function key(int $canonicalId, string $cveId): string
    {
        return $canonicalId . "\0" . strtoupper($cveId);
    }

    /**
     * Issue #1621 (cadrage par entité) : l'exclusion de cette CVE pour ce produit couvre-t-elle
     * l'entité de la machine ?
     *
     * @param array<string, array<int, int>> $activeKeys clé « produit\0CVE » => entités couvertes
     *        (identifiants en clés), comme ParkCveExclusion::activeKeys()
     */
    public static function covers(array $activeKeys, int $canonicalId, string $cveId, int $entityId): bool
    {
        return isset($activeKeys[self::key($canonicalId, $cveId)][$entityId]);
    }

    /**
     * Machines qui portent encore au moins une des CVE données : celles dont l'entité n'est pas
     * couverte par l'exclusion de chacune.
     *
     * @template T of array{entities_id: int}
     * @param list<T> $machines
     * @param list<string> $cveIds
     * @param array<string, array<int, int>> $activeKeys
     * @return list<T>
     */
    public static function uncoveredMachines(array $machines, int $canonicalId, array $cveIds, array $activeKeys): array
    {
        if ($activeKeys === []) {
            return $machines;
        }

        return array_values(array_filter(
            $machines,
            static function (array $machine) use ($canonicalId, $cveIds, $activeKeys): bool {
                foreach ($cveIds as $cveId) {
                    if (!self::covers($activeKeys, $canonicalId, $cveId, (int) $machine['entities_id'])) {
                        return true;
                    }
                }

                return false;
            }
        ));
    }

    /**
     * Entités couvertes par une exclusion : la sienne, et ses sous-entités si elle est récursive.
     *
     * @param list<int> $sons sous-entités de l'entité (elle comprise), lues par l'appelant
     * @return array<int, int> identifiants en clés et en valeurs
     */
    public static function coveredEntities(int $entityId, bool $recursive, array $sons): array
    {
        $covered = [$entityId => $entityId];
        if ($recursive) {
            foreach ($sons as $son) {
                $covered[(int) $son] = (int) $son;
            }
        }

        return $covered;
    }
}
