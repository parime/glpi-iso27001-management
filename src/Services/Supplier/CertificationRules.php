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

namespace GlpiPlugin\Grcmanager\Services\Supplier;

use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;

/**
 * Issue #1867 : registre des certifications et pièces de sécurité d'un fournisseur, sans accès à la
 * base. La validité suit les règles des preuves (#145, EvidenceValidity) : mêmes états, même délai
 * d'alerte de 30 jours.
 *
 * La qualification SecNumCloud n'est pas un type de ce registre : elle a son propre cadre, avec sa
 * date de fin et son alerte (issue #1813). Quand ce cadre est installé, fromSecNumCloud() la reprend
 * en lecture seule pour que la pièce « certificat » soit reconnue sans double saisie.
 */
final class CertificationRules
{
    public const DOCUMENT_CERTIFICATE = 'certificate';
    public const DOCUMENT_SOC2 = 'soc2_report';
    public const DOCUMENT_SECURITY_PLAN = 'security_plan';
    public const DOCUMENT_INSURANCE = 'insurance';

    /** Pièces qu'un niveau de criticité peut exiger. */
    public const DOCUMENTS = [
        self::DOCUMENT_CERTIFICATE, self::DOCUMENT_SOC2, self::DOCUMENT_SECURITY_PLAN, self::DOCUMENT_INSURANCE,
    ];

    public const TYPE_OTHER = 'other';

    /** Type saisi au registre => pièce qu'il apporte. */
    public const TYPES = [
        'iso27001'                   => self::DOCUMENT_CERTIFICATE,
        'iso27701'                   => self::DOCUMENT_CERTIFICATE,
        'iso22301'                   => self::DOCUMENT_CERTIFICATE,
        'hds'                        => self::DOCUMENT_CERTIFICATE,
        'pci_dss'                    => self::DOCUMENT_CERTIFICATE,
        self::TYPE_OTHER             => self::DOCUMENT_CERTIFICATE,
        self::DOCUMENT_SOC2          => self::DOCUMENT_SOC2,
        self::DOCUMENT_SECURITY_PLAN => self::DOCUMENT_SECURITY_PLAN,
        self::DOCUMENT_INSURANCE     => self::DOCUMENT_INSURANCE,
    ];

    /** Type reconnu pour la reprise en lecture seule de la qualification SecNumCloud (#1813). */
    public const TYPE_SECNUMCLOUD = 'secnumcloud';

    public const COVERAGE_UNKNOWN = 'unknown';
    public const COVERAGE_FULL = 'full';
    public const COVERAGE_PARTIAL = 'partial';
    public const COVERAGE_NONE = 'none';

    /** Le périmètre du certificat couvre-t-il le service acheté ? */
    public const COVERAGES = [
        self::COVERAGE_UNKNOWN, self::COVERAGE_FULL, self::COVERAGE_PARTIAL, self::COVERAGE_NONE,
    ];

    /** États d'une pièce exigée, du meilleur au pire. */
    public const PIECE_OK = 'ok';
    public const PIECE_EXPIRING = 'expiring';
    public const PIECE_SCOPE_GAP = 'scope_gap';
    public const PIECE_EXPIRED = 'expired';
    public const PIECE_MISSING = 'missing';

    private const PIECE_ORDER = [
        self::PIECE_OK, self::PIECE_EXPIRING, self::PIECE_SCOPE_GAP, self::PIECE_EXPIRED, self::PIECE_MISSING,
    ];

    /** Type reçu s'il existe, chaîne vide sinon. */
    public static function type(mixed $value): string
    {
        return is_string($value) && isset(self::TYPES[$value]) ? $value : '';
    }

    public static function coverage(mixed $value): string
    {
        return is_string($value) && in_array($value, self::COVERAGES, true) ? $value : self::COVERAGE_UNKNOWN;
    }

    /** Écart : le périmètre ne couvre pas, ou pas entièrement, le service acheté. */
    public static function scopeGap(string $coverage): bool
    {
        return in_array($coverage, [self::COVERAGE_PARTIAL, self::COVERAGE_NONE], true);
    }

    /**
     * Erreurs de saisie : type, name (nom exigé pour « autre »), date (illisible), period (fin avant
     * le début).
     *
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    public static function errors(array $fields): array
    {
        $errors = [];
        $type = self::type($fields['type'] ?? null);
        if ($type === '') {
            $errors[] = 'type';
        }
        if ($type === self::TYPE_OTHER && trim((string) ($fields['name'] ?? '')) === '') {
            $errors[] = 'name';
        }
        $dates = [];
        foreach (['issue_date', 'valid_until'] as $field) {
            $raw = trim((string) ($fields[$field] ?? ''));
            $dates[$field] = CriticalityRules::date($raw);
            if ($raw !== '' && $dates[$field] === null) {
                $errors[] = 'date';
            }
        }
        if (
            $dates['issue_date'] !== null && $dates['valid_until'] !== null
            && $dates['valid_until'] < $dates['issue_date']
        ) {
            $errors[] = 'period';
        }

        return array_values(array_unique($errors));
    }

    /**
     * État d'une ligne au regard de la pièce qu'elle apporte.
     *
     * @param array<string, mixed> $row
     */
    public static function rowState(array $row, string $today): string
    {
        $validity = EvidenceValidity::status(CriticalityRules::date($row['valid_until'] ?? null), $today);
        if ($validity === EvidenceValidity::STATUS_EXPIRED) {
            return self::PIECE_EXPIRED;
        }
        if (self::scopeGap(self::coverage($row['scope_coverage'] ?? null))) {
            return self::PIECE_SCOPE_GAP;
        }

        return $validity === EvidenceValidity::STATUS_EXPIRING ? self::PIECE_EXPIRING : self::PIECE_OK;
    }

    /**
     * État de chaque pièce exigée, d'après la meilleure ligne du registre.
     *
     * @param list<string> $required
     * @param list<array<string, mixed>> $rows
     * @return array<string, string>
     */
    public static function pieces(array $required, array $rows, string $today): array
    {
        $order = array_flip(self::PIECE_ORDER);
        $pieces = array_fill_keys(array_values(array_intersect(self::DOCUMENTS, $required)), self::PIECE_MISSING);
        foreach ($rows as $row) {
            $type = (string) ($row['type'] ?? '');
            $document = $type === self::TYPE_SECNUMCLOUD ? self::DOCUMENT_CERTIFICATE : (self::TYPES[$type] ?? '');
            if (!isset($pieces[$document])) {
                continue;
            }
            $state = self::rowState($row, $today);
            if ($order[$state] < $order[$pieces[$document]]) {
                $pieces[$document] = $state;
            }
        }

        return $pieces;
    }

    /**
     * Pièces à demander au fournisseur : absentes, expirées ou de périmètre insuffisant.
     *
     * @param array<string, string> $pieces
     * @return list<string>
     */
    public static function toRequest(array $pieces): array
    {
        return array_keys(array_filter(
            $pieces,
            static fn (string $state): bool => !in_array($state, [self::PIECE_OK, self::PIECE_EXPIRING], true)
        ));
    }

    /**
     * Rappel : une seule fois par échéance, dès l'entrée dans le délai d'alerte des preuves (#145).
     * Changer la date réarme le rappel (SupplierCertification).
     */
    public static function reminderDue(?string $validUntil, int $ticketsId, string $today): bool
    {
        return $ticketsId === 0 && in_array(
            EvidenceValidity::status($validUntil, $today),
            [EvidenceValidity::STATUS_EXPIRING, EvidenceValidity::STATUS_EXPIRED],
            true
        );
    }

    /**
     * Qualification SecNumCloud (table de l'issue #1813) sous la forme d'une ligne du registre, null
     * si le prestataire n'est pas qualifié.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    public static function fromSecNumCloud(array $row): ?array
    {
        if ((int) ($row['is_qualified'] ?? 0) !== 1) {
            return null;
        }

        return [
            'suppliers_id'   => (int) ($row['suppliers_id'] ?? 0),
            'type'           => self::TYPE_SECNUMCLOUD,
            'service'        => (string) ($row['service'] ?? ''),
            'valid_until'    => CriticalityRules::date($row['qualification_end'] ?? null),
            'scope_coverage' => self::COVERAGE_UNKNOWN,
        ];
    }
}
