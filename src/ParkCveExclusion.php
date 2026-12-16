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
use Dropdown;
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
 * Cadrage par entité, comme les objets de GLPI : chaque exclusion appartient à une entité (et à ses
 * sous-entités si elle est récursive) et ne retire la CVE que des machines de ce périmètre. On ne la
 * crée que dans une de ses entités actives, on ne la voit que si elle est dans ses entités (ou dans
 * une entité parente, récursive), on ne l'annule que si l'on a accès à son entité.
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
     * Entité : entities_id saisi (une des entités actives de la session), l'entité active sinon ;
     * is_recursive seulement si le profil donne accès aux sous-entités de cette entité.
     *
     * @param array<string, mixed> $input canonical_id, cve_id, reason, comment, review_date,
     *        entities_id, is_recursive
     * @return array{id: int, errors: list<string>} errors : codes de ParkCveExclusionRules::validate(),
     *         « entity » si l'entité n'est pas une des entités actives (ou la récursivité non permise),
     *         ou « duplicate » si la CVE est déjà exclue pour ce produit dans cette entité.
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
        $entityId = self::requestedEntity($input);
        $recursive = !empty($input['is_recursive']);
        if (!self::canCreateIn($entityId, $recursive)) {
            $errors[] = 'entity';
        }
        if ($errors === [] && self::isDuplicate($values['canonical_id'], $values['cve_id'], $entityId)) {
            $errors[] = 'duplicate';
        }
        if ($errors !== []) {
            return ['id' => 0, 'errors' => array_values(array_unique($errors))];
        }
        $DB->insert(self::TABLE, [
            'plugin_grcmanager_canonicalproducts_id' => $values['canonical_id'],
            'entities_id'                            => $entityId,
            'is_recursive'                           => $recursive ? 1 : 0,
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
            'entity'      => $entityId,
            'recursive'   => $recursive,
            'reason'      => $values['reason'],
            'comment'     => $values['comment'],
            'review_date' => $values['review_date'],
        ]);

        return ['id' => $id, 'errors' => []];
    }

    /**
     * Entité demandée pour une nouvelle exclusion : entities_id saisi, l'entité active sinon.
     *
     * @param array<string, mixed> $input
     */
    public static function requestedEntity(array $input): int
    {
        return isset($input['entities_id']) && $input['entities_id'] !== ''
            ? (int) $input['entities_id']
            : (int) Session::getActiveEntity();
    }

    /**
     * Création permise dans cette entité : une des entités actives de la session ; récursive
     * seulement si le profil donne accès à ses sous-entités (comme les objets de GLPI).
     */
    public static function canCreateIn(int $entityId, bool $recursive): bool
    {
        return Session::haveAccessToEntity($entityId)
            && (!$recursive || Session::haveRecursiveAccessToEntity($entityId));
    }

    /**
     * Annulation permise : l'exclusion existe et son entité est une des entités actives de la
     * session (une exclusion héritée d'une entité parente se lit, mais ne s'annule pas).
     */
    public static function canCancel(int $id): bool
    {
        global $DB;

        $row = $id > 0 ? $DB->request(['FROM' => self::TABLE, 'WHERE' => ['id' => $id]])->current() : null;

        return is_array($row) && Session::haveAccessToEntity((int) $row['entities_id']);
    }

    /**
     * Choix d'entité des formulaires d'exclusion : entité active, entités actives (liste de choix
     * quand il y en a plusieurs), récursivité proposée si le profil la permet sur l'entité active.
     *
     * @return array{entity: int, entity_name: string, entities: list<int>, can_recursive: bool,
     *     recursive: bool}
     */
    public static function formContext(): array
    {
        $entity = (int) Session::getActiveEntity();
        $canRecursive = (bool) Session::haveRecursiveAccessToEntity($entity);

        return [
            'entity'        => $entity,
            'entity_name'   => (string) Dropdown::getDropdownName('glpi_entities', $entity),
            'entities'      => array_values(array_map('intval', $_SESSION['glpiactiveentities'] ?? [])),
            'can_recursive' => $canRecursive,
            // Coché d'emblée quand la vue porte sur l'arborescence (sous-entités affichées).
            'recursive'     => $canRecursive && !empty($_SESSION['glpiactive_entity_recursive']),
        ];
    }

    /**
     * Exclusion en vigueur de cette CVE pour ce produit, posée dans cette même entité (le doublon
     * se juge par produit, CVE et entité ; une autre entité peut avoir la sienne).
     */
    private static function isDuplicate(int $canonicalId, string $cveId, int $entityId): bool
    {
        return countElementsInTable(self::TABLE, [
            'plugin_grcmanager_canonicalproducts_id' => $canonicalId,
            'cve_id'                                 => $cveId,
            'entities_id'                            => $entityId,
        ] + self::inForce()) > 0;
    }

    /**
     * Critère des exclusions en vigueur : ni annulées, ni arrivées à leur date de réexamen.
     *
     * @return array<string, mixed>
     */
    private static function inForce(): array
    {
        return [
            self::TABLE . '.date_cancel' => null,
            'OR'                         => [
                [self::TABLE . '.review_date' => null],
                [self::TABLE . '.review_date' => ['>', self::today()]],
            ],
        ];
    }

    /**
     * Annule une exclusion encore en vigueur ou à réexaminer : la CVE compte de nouveau. Seulement
     * si la personne a accès à l'entité de l'exclusion (le droit de modifier est vérifié par
     * l'appelant) : une exclusion d'une autre entité, même héritée d'une entité parente, n'est pas
     * annulable.
     */
    public static function cancel(int $id): bool
    {
        global $DB;

        $row = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['id' => $id]])->current();
        if (!is_array($row) || !empty($row['date_cancel']) || !self::canCancel($id)) {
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
            'entity'    => (int) $row['entities_id'],
        ]);

        return true;
    }

    /**
     * Exclusions en vigueur, toutes entités (elles s'appliquent aux machines, quel que soit le
     * lecteur) : clé « produit\0CVE » => entités couvertes (identifiants en clés), l'entité de
     * chaque exclusion et, si elle est récursive, ses sous-entités.
     *
     * @return array<string, array<int, int>>
     */
    public static function activeKeys(): array
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            return [];
        }
        $keys = [];
        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => self::inForce()]) as $row) {
            $entityId = (int) $row['entities_id'];
            $recursive = (bool) $row['is_recursive'];
            $key = Rules::key((int) $row['plugin_grcmanager_canonicalproducts_id'], (string) $row['cve_id']);
            $keys[$key] = ($keys[$key] ?? []) + Rules::coveredEntities(
                $entityId,
                $recursive,
                $recursive ? array_map('intval', array_values(getSonsOf('glpi_entities', $entityId))) : []
            );
        }

        return $keys;
    }

    /**
     * La CVE est-elle exclue pour ce produit sur une machine de cette entité ?
     *
     * @param array<string, array<int, int>>|null $activeKeys
     */
    public static function isExcluded(
        int $canonicalId,
        string $cveId,
        int $entityId,
        ?array $activeKeys = null
    ): bool {
        return Rules::covers($activeKeys ?? self::activeKeys(), $canonicalId, $cveId, $entityId);
    }

    /**
     * Exclusions en vigueur visibles dans les entités de la session (pastille du filtre « Exclues »).
     */
    public static function visibleActiveCount(): int
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            return 0;
        }

        return countElementsInTable(self::TABLE, [self::inForce(), self::visibleCriteria()]);
    }

    /**
     * Exclusions de l'entité de la session, ou d'une entité parente quand elles sont récursives
     * (celles qui s'appliquent aux machines visibles), comme getEntitiesRestrictCriteria pour les
     * objets de GLPI.
     *
     * @return array<string|int, mixed>
     */
    private static function visibleCriteria(): array
    {
        return getEntitiesRestrictCriteria(self::TABLE, '', '', true);
    }

    /**
     * Entités couvertes par chaque machine lue : itemtype:items_id => entities_id, pour les actifs
     * dont la table a une entité (les autres n'ont pas d'exclusion qui s'applique).
     *
     * @param list<array{0: string, 1: int}> $items itemtype, items_id
     * @return array<string, int>
     */
    public static function entitiesOf(array $items): array
    {
        global $DB;

        $ids = [];
        foreach ($items as [$itemtype, $itemsId]) {
            $ids[$itemtype][] = $itemsId;
        }
        $entities = [];
        foreach ($ids as $itemtype => $list) {
            if (!is_a($itemtype, \CommonDBTM::class, true)) {
                continue;
            }
            $table = $itemtype::getTable();
            if (!$DB->fieldExists($table, 'entities_id')) {
                continue;
            }
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'entities_id'],
                    'FROM'   => $table,
                    'WHERE'  => ['id' => array_values(array_unique($list))],
                ]) as $row
            ) {
                $entities[$itemtype . ':' . (int) $row['id']] = (int) $row['entities_id'];
            }
        }

        return $entities;
    }

    /**
     * Historique des exclusions pour la page (filtre « Exclues ») : en vigueur, à réexaminer, puis
     * annulées, les plus récentes d'abord. Seulement celles des entités de la session (et des
     * entités parentes, récursives) ; can_cancel : son entité est une des entités de la session.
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
                'WHERE'     => self::visibleCriteria(),
                'ORDER'     => [self::TABLE . '.date_creation DESC', self::TABLE . '.id DESC'],
                'LIMIT'     => $limit,
            ]) as $row
        ) {
            $status = Rules::status($row['review_date'], $row['date_cancel'], $today);
            $entityId = (int) $row['entities_id'];
            $rows[] = [
                'id'           => (int) $row['id'],
                'entity'       => (string) Dropdown::getDropdownName('glpi_entities', $entityId),
                'is_recursive' => (bool) $row['is_recursive'],
                'can_cancel'   => Session::haveAccessToEntity($entityId),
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
            'entity'      => __(
                'Choose one of your active entities; the sub-entities only with the right on them.',
                'grcmanager'
            ),
            'duplicate'   => __('This CVE is already excluded for this software in this entity.', 'grcmanager'),
        ];

        return array_values(array_map(static fn (string $code): string => $messages[$code] ?? $code, $errors));
    }
}
