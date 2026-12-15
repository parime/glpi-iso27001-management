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

use GlpiPlugin\Grcmanager\Install\ParkCveExclusionTables;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveExclusionRules as Rules;
use Session;

/**
 * Issue #1621 : exclusions de CVE du parc (faux positifs) avec justification.
 *
 * Une CVE exclue pour un produit du catalogue ne compte plus dans les vulnérabilités du parc, les
 * indicateurs, le classement des machines, l'onglet « Vulnérabilités » des actifs ni les tickets
 * automatiques ; elle reste consultable avec le filtre « Exclues » de la page, avec son motif, sa
 * justification, son auteur et sa date. La synchronisation NVD n'y touche pas (table propre). À la
 * date de réexamen, l'exclusion cesse d'agir et la CVE revient. L'annulation est tracée, la ligne
 * gardée. Création et annulation : droit de modifier les vulnérabilités du parc, et entrée dans le
 * journal d'audit du plugin.
 *
 * NOTE : dépend du $DB et de la session de GLPI ; les règles (ParkCveExclusionRules) sont testées
 * seules.
 */
final class ParkCveExclusion
{
    public const TABLE = ParkCveExclusionTables::TABLE;

    /** Nom affiché dans le journal d'audit (« Exclusion d'une CVE #12 »). */
    public static function getTypeName(int $nb = 0): string
    {
        return __('CVE exclusion', 'grcmanager');
    }

    /**
     * @return array<string, string>
     */
    public static function reasonLabels(): array
    {
        return [
            Rules::REASON_VERSION       => __('False positive: version not affected', 'grcmanager'),
            Rules::REASON_PLATFORM      => __('False positive: other operating system or platform', 'grcmanager'),
            Rules::REASON_BACKPORT      => __('Fix backported by the vendor or the distribution', 'grcmanager'),
            Rules::REASON_ABSENT        => __('Affected component not installed or not used', 'grcmanager'),
            Rules::REASON_OTHER_PRODUCT => __('CVE about another product, or rejected', 'grcmanager'),
            Rules::REASON_ACCEPTED      => __('Risk accepted', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}> libellé, classes du badge
     */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_ACTIVE    => [__('In force', 'grcmanager'), 'bg-azure-subtle text-azure-emphasis'],
            Rules::STATUS_TO_REVIEW => [
                __('To review: counted again', 'grcmanager'),
                'bg-orange-subtle text-orange-emphasis',
            ],
            Rules::STATUS_CANCELLED => [
                __('Exclusion cancelled', 'grcmanager'),
                'bg-secondary-subtle text-secondary-emphasis',
            ],
        ];
    }

    public static function today(): string
    {
        return substr((string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')), 0, 10);
    }

    public static function canUpdate(): bool
    {
        return (bool) Session::haveRight(ParkVulnerability::RIGHTNAME, UPDATE);
    }

    /**
     * Crée une exclusion. Le droit est vérifié par l'appelant (page des vulnérabilités du parc).
     *
     * @param array<string, mixed> $input canonical_id, cve_id, reason, comment, review_date
     * @return array{id: int, errors: list<string>} errors : codes de ParkCveExclusionRules::validate(),
     *         ou « duplicate » si la CVE est déjà exclue pour ce produit.
     */
    public static function create(array $input): array
    {
        global $DB;

        $checked = Rules::validate($input, self::today());
        $values = $checked['values'];
        $errors = $checked['errors'];
        if ($values['canonical_id'] > 0 && !(new CanonicalProduct())->getFromDB($values['canonical_id'])) {
            $errors[] = 'product';
        }
        if ($errors === [] && isset(self::activeKeys()[Rules::key($values['canonical_id'], $values['cve_id'])])) {
            $errors[] = 'duplicate';
        }
        if ($errors !== []) {
            return ['id' => 0, 'errors' => array_values(array_unique($errors))];
        }
        $DB->insert(self::TABLE, [
            'plugin_grcmanager_canonicalproducts_id' => $values['canonical_id'],
            'cve_id'                                 => $values['cve_id'],
            'reason'                                 => $values['reason'],
            'comment'                                => $values['comment'],
            'users_id'                               => (int) Session::getLoginUserID(),
            'date_creation'                          => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
            'review_date'                            => $values['review_date'],
        ]);
        $id = (int) $DB->insertId();
        AuditLog::record('create', self::class, $id, 0, 'success', [
            'cve'         => $values['cve_id'],
            'product'     => $values['canonical_id'],
            'reason'      => $values['reason'],
            'comment'     => $values['comment'],
            'review_date' => $values['review_date'],
        ]);

        return ['id' => $id, 'errors' => []];
    }

    /**
     * Annule une exclusion encore en vigueur ou à réexaminer : la CVE compte de nouveau.
     */
    public static function cancel(int $id): bool
    {
        global $DB;

        $row = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['id' => $id]])->current();
        if (!is_array($row) || !empty($row['date_cancel'])) {
            return false;
        }
        $DB->update(self::TABLE, [
            'users_id_cancel' => (int) Session::getLoginUserID(),
            'date_cancel'     => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ], ['id' => $id]);
        AuditLog::record('update', self::class, $id, 0, 'success', [
            'cancelled' => true,
            'cve'       => (string) $row['cve_id'],
            'product'   => (int) $row['plugin_grcmanager_canonicalproducts_id'],
        ]);

        return true;
    }

    /**
     * Exclusions en vigueur : clé « produit\0CVE » => identifiant de l'exclusion.
     *
     * @return array<string, int>
     */
    public static function activeKeys(): array
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            return [];
        }
        $today = self::today();
        $keys = [];
        foreach (
            $DB->request([
                'FROM'  => self::TABLE,
                'WHERE' => [
                    'date_cancel' => null,
                    'OR'          => [['review_date' => null], ['review_date' => ['>', $today]]],
                ],
            ]) as $row
        ) {
            $keys[Rules::key((int) $row['plugin_grcmanager_canonicalproducts_id'], (string) $row['cve_id'])]
                = (int) $row['id'];
        }

        return $keys;
    }

    public static function isExcluded(int $canonicalId, string $cveId, ?array $activeKeys = null): bool
    {
        return isset(($activeKeys ?? self::activeKeys())[Rules::key($canonicalId, $cveId)]);
    }

    /**
     * Historique des exclusions pour la page (filtre « Exclues ») : en vigueur, à réexaminer, puis
     * annulées, les plus récentes d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function listing(int $limit = 500): array
    {
        global $DB;

        $products = CanonicalProduct::getTable();
        $today = self::today();
        $reasons = self::reasonLabels();
        $statuses = self::statusLabels();
        $rows = [];
        foreach (
            $DB->request([
                'SELECT'    => [self::TABLE . '.*', "$products.manufacturer", "$products.product"],
                'FROM'      => self::TABLE,
                'LEFT JOIN' => [
                    $products => ['FKEY' => [
                        self::TABLE => 'plugin_grcmanager_canonicalproducts_id',
                        $products   => 'id',
                    ]],
                ],
                'ORDER'     => [self::TABLE . '.date_creation DESC', self::TABLE . '.id DESC'],
                'LIMIT'     => $limit,
            ]) as $row
        ) {
            $status = Rules::status($row['review_date'], $row['date_cancel'], $today);
            $rows[] = [
                'id'           => (int) $row['id'],
                'canonical_id' => (int) $row['plugin_grcmanager_canonicalproducts_id'],
                'cve_id'       => (string) $row['cve_id'],
                'product'      => ParkVulnerability::productLabel(
                    (string) $row['manufacturer'],
                    (string) $row['product']
                ),
                'reason'       => $reasons[(string) $row['reason']] ?? (string) $row['reason'],
                'comment'      => (string) $row['comment'],
                'author'       => getUserName((int) $row['users_id']),
                'date'         => substr((string) $row['date_creation'], 0, 16),
                'review_date'  => (string) ($row['review_date'] ?? ''),
                'status'       => $status,
                'status_label' => $statuses[$status][0],
                'status_class' => $statuses[$status][1],
                'cancelled_by' => (int) $row['users_id_cancel'] > 0 ? getUserName((int) $row['users_id_cancel']) : '',
                'cancelled_at' => substr((string) ($row['date_cancel'] ?? ''), 0, 16),
            ];
        }
        $order = [Rules::STATUS_ACTIVE => 0, Rules::STATUS_TO_REVIEW => 1, Rules::STATUS_CANCELLED => 2];
        usort($rows, static fn (array $a, array $b): int => $order[$a['status']] <=> $order[$b['status']]);

        return $rows;
    }

    /**
     * Messages des erreurs de saisie, pour la page.
     *
     * @param list<string> $errors
     * @return list<string>
     */
    public static function errorMessages(array $errors): array
    {
        $messages = [
            'cve'         => __('The CVE identifier is not valid.', 'grcmanager'),
            'product'     => __('The software was not found in the catalog.', 'grcmanager'),
            'reason'      => __('Choose the reason for the exclusion.', 'grcmanager'),
            'comment'     => __('Write the justification: it is required.', 'grcmanager'),
            'review_date' => __('The review date must be a valid date in the future.', 'grcmanager'),
            'duplicate'   => __('This CVE is already excluded for this software.', 'grcmanager'),
        ];

        return array_values(array_map(static fn (string $code): string => $messages[$code] ?? $code, $errors));
    }
}
