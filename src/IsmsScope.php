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

use CommonDBTM;
use Config;
use Dropdown;
use Entity;
use GlpiPlugin\Grcmanager\Install\IsmsScopeTables as Tables;
use GlpiPlugin\Grcmanager\Services\Control\SoaApprovalLogic as Approval;
use GlpiPlugin\Grcmanager\Services\Scope\IsmsScopeRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Session;

/**
 * Issue #1863 : périmètre du SMSI (exigence 4.3), un par entité, rangé dans la rubrique
 * « Organisation du SMSI », à côté des exigences des clauses 4 à 10.
 *
 * - Déclaration : résumé et limites organisationnelles, physiques et techniques.
 * - Éléments inclus (entités, lieux, processus métier, applicatifs, groupes, fournisseurs ou texte
 *   libre), exclus avec leur justification, interfaces et dépendances avec la nature de l'échange.
 * - Versions figées approuvées par la direction : IsmsScopeVersion.
 * - Contrôles de cohérence : fournisseurs à risque élevé absents des interfaces, processus exclus
 *   qui portent des risques du registre.
 *
 * Droits : rubrique « Organisation du SMSI » (lecture, modification) et accès au SMSI (norme ISO
 * 27001 active et accessible). Tout est limité à l'entité active. Aucune entrée publique : la page
 * n'est ouverte qu'avec une session GLPI.
 */
class IsmsScope extends CommonDBTM
{
    public const RIGHTNAME = SectionRights::ORGANISATION;

    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const CONFIG_REVIEW_MONTHS = 'isms_scope_review_months';
    public const CONFIG_APPROVERS = 'isms_scope_approvers';

    public static function getTable($classname = null)
    {
        return Tables::SCOPES;
    }

    public static function getTypeName($nb = 0)
    {
        // Un périmètre par entité : le même libellé au singulier et au pluriel (chaîne déjà traduite).
        return __('ISMS scope', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-focus-2';
    }

    public static function canView(): bool
    {
        return StandardRights::has(StandardRules::ISO27001) && (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canUpdate(): bool
    {
        return StandardRights::has(StandardRules::ISO27001) && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function canCreate(): bool
    {
        return self::canUpdate();
    }

    // Une déclaration n'est jamais supprimée depuis l'interface : on la vide ou on la révise.
    public static function canDelete(): bool
    {
        return false;
    }

    public static function canPurge(): bool
    {
        return false;
    }

    public static function getSearchURL($full = true)
    {
        return self::getPageURL((bool) $full);
    }

    public static function getFormURL($full = true)
    {
        return self::getPageURL((bool) $full);
    }

    public static function getPageURL(bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/ismsscope.php';
    }

    /**
     * Sous-page de la rubrique « Organisation du SMSI » (IsmsScopeFeature), jamais une entrée de
     * menu à part.
     *
     * @return array<string, mixed>|false
     */
    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(1),
            'page'  => self::getPageURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    /**
     * Onglet replié de la rubrique qui regroupe les exigences des clauses 4 à 10 et le périmètre
     * (barre de 7 onglets au plus).
     */
    public static function tabGroup(): string
    {
        return __('Requirements and scope', 'grcmanager');
    }

    // ---------------------------------------------------------------------------------------------
    // Libellés
    // ---------------------------------------------------------------------------------------------

    /** @return array<string, string> */
    public static function getKinds(): array
    {
        return [
            Rules::KIND_INCLUDED  => __('Included in the scope', 'grcmanager'),
            Rules::KIND_EXCLUDED  => __('Excluded from the scope', 'grcmanager'),
            Rules::KIND_INTERFACE => __('Interface or dependency', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function getTextLabels(): array
    {
        return [
            'statement'            => __('Scope statement', 'grcmanager'),
            'boundaries_org'       => __('Organisational boundaries', 'grcmanager'),
            'boundaries_physical'  => __('Physical boundaries (sites)', 'grcmanager'),
            'boundaries_technical' => __('Technical boundaries (information systems, hosting)', 'grcmanager'),
        ];
    }

    /**
     * Types d'objets GLPI proposés, avec leur nom ; les classes absentes sont ignorées.
     *
     * @return array<string, string>
     */
    public static function getItemtypes(): array
    {
        $types = [];
        foreach (Rules::ITEMTYPES as $itemtype) {
            if (class_exists($itemtype)) {
                $types[$itemtype] = (string) $itemtype::getTypeName(1);
            }
        }

        return $types;
    }

    // ---------------------------------------------------------------------------------------------
    // Réglages (page de configuration du plugin)
    // ---------------------------------------------------------------------------------------------

    public static function reviewMonths(): int
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_REVIEW_MONTHS]);

        return Rules::normalizeReviewMonths($values[self::CONFIG_REVIEW_MONTHS] ?? null);
    }

    /** @return list<int> */
    public static function defaultApprovers(): array
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_APPROVERS]);
        $ids = json_decode((string) ($values[self::CONFIG_APPROVERS] ?? '[]'), true);

        return is_array($ids)
            ? array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)))
            : [];
    }

    /**
     * @param list<int|string> $approvers
     */
    public static function saveConfig(mixed $months, array $approvers): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $approvers),
            static fn (int $id): bool => $id > 0
        )));
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [
            self::CONFIG_REVIEW_MONTHS => Rules::normalizeReviewMonths($months),
            self::CONFIG_APPROVERS     => (string) json_encode($ids),
        ]);
    }

    // ---------------------------------------------------------------------------------------------
    // Déclaration et éléments de l'entité active
    // ---------------------------------------------------------------------------------------------

    public static function activeEntity(): int
    {
        return (int) Session::getActiveEntity();
    }

    /**
     * Déclaration de l'entité (textes vides si elle n'existe pas encore).
     *
     * @return array<string, mixed>
     */
    public static function draft(?int $entityId = null): array
    {
        global $DB;

        $entityId ??= self::activeEntity();
        $draft = array_fill_keys(Rules::TEXT_FIELDS, '') + ['id' => 0, 'date_mod' => null, 'users_id_lastupdater' => 0];
        $rows = $DB->request(['FROM' => Tables::SCOPES, 'WHERE' => ['entities_id' => $entityId], 'LIMIT' => 1]);
        foreach ($rows as $row) {
            foreach (Rules::TEXT_FIELDS as $field) {
                $draft[$field] = (string) ($row[$field] ?? '');
            }
            $draft['id'] = (int) $row['id'];
            $draft['date_mod'] = $row['date_mod'];
            $draft['users_id_lastupdater'] = (int) $row['users_id_lastupdater'];
        }

        return $draft;
    }

    /**
     * Enregistre la déclaration de l'entité active (création à la première saisie).
     *
     * @param array<string, mixed> $input
     */
    public static function saveStatement(array $input): bool
    {
        global $DB;

        $entityId = self::activeEntity();
        $values = [];
        foreach (Rules::TEXT_FIELDS as $field) {
            $values[$field] = trim((string) ($input[$field] ?? ''));
        }
        $now = date('Y-m-d H:i:s');
        $values += ['users_id_lastupdater' => (int) Session::getLoginUserID(), 'date_mod' => $now];
        $draft = self::draft($entityId);
        if ($draft['id'] > 0) {
            return (bool) $DB->update(Tables::SCOPES, $values, ['id' => $draft['id']]);
        }

        return (bool) $DB->insert(Tables::SCOPES, $values + [
            'entities_id'   => $entityId,
            'is_recursive'  => 1,
            'date_creation' => $now,
        ]);
    }

    /**
     * Objet GLPI d'un élément, s'il existe et si la personne peut le lire.
     */
    private static function readableObject(string $itemtype, int $itemsId, ?LinkedItems $linked = null): ?CommonDBTM
    {
        if (!in_array($itemtype, Rules::ITEMTYPES, true) || $itemsId <= 0 || !class_exists($itemtype)) {
            return null;
        }
        $linked ??= new LinkedItems();
        $object = is_a($itemtype, CommonDBTM::class, true) ? $linked->get($itemtype, $itemsId) : null;
        if ($object === null) {
            return null;
        }
        // Le nom d'une entité de la session est connu de tous (sélecteur d'entité de GLPI). Pour le
        // reste, droit de lecture du type puis entité, sans can() : sous GLPI 12 il refuse les groupes
        // tant que le mot de passe n'a pas été ressaisi.
        $readable = $object instanceof Entity
            // nosemgrep: glpi-item-method-without-can, glpi-item-right-without-can
            ? $object->canViewItem()
            : $linked->canRead($itemtype, $itemsId);
        if (!$readable) {
            return null;
        }

        return $object;
    }

    /**
     * Ajoute un élément au périmètre de l'entité active. Message d'erreur ajouté en cas de refus.
     *
     * @param array<string, mixed> $input
     */
    public static function addItem(array $input): bool
    {
        global $DB;

        $kind = (string) ($input['kind'] ?? '');
        $itemtype = (string) ($input['itemtype'] ?? '');
        $itemsId = (int) ($input['items_id'] ?? 0);
        $label = trim((string) ($input['label'] ?? ''));
        $justification = trim((string) ($input['justification'] ?? ''));
        $nature = trim((string) ($input['nature'] ?? ''));
        if ($itemsId > 0 && self::readableObject($itemtype, $itemsId) === null) {
            // Objet inconnu, hors des entités de la personne ou sans droit de lecture : jamais enregistré.
            $itemtype = '';
            $itemsId = 0;
        }
        if (!in_array($itemtype, Rules::ITEMTYPES, true) || $itemsId <= 0) {
            $itemtype = '';
            $itemsId = 0;
        }
        $error = Rules::validateItem($kind, $itemtype, $itemsId, $label, $justification, $nature);
        if ($error !== Rules::ERROR_NONE) {
            Session::addMessageAfterRedirect(self::errorMessage($error), false, ERROR);

            return false;
        }
        $now = date('Y-m-d H:i:s');

        return (bool) $DB->insert(Tables::ITEMS, [
            'entities_id'   => self::activeEntity(),
            'kind'          => $kind,
            'itemtype'      => $itemtype,
            'items_id'      => $itemsId,
            'label'         => mb_substr($label, 0, 255),
            'justification' => $kind === Rules::KIND_EXCLUDED ? $justification : '',
            'nature'        => $kind === Rules::KIND_INTERFACE ? $nature : '',
            'date_creation' => $now,
            'date_mod'      => $now,
        ]);
    }

    /** Retire un élément, seulement s'il appartient au périmètre de l'entité active. */
    public static function removeItem(int $id): bool
    {
        global $DB;

        if ($id <= 0) {
            return false;
        }
        $DB->delete(Tables::ITEMS, ['id' => $id, 'entities_id' => self::activeEntity()]);

        return $DB->affectedRows() > 0;
    }

    public static function errorMessage(string $error): string
    {
        return match ($error) {
            Rules::ERROR_TARGET        => __(
                'Choose a GLPI object or describe the element in the text field.',
                'grcmanager'
            ),
            Rules::ERROR_JUSTIFICATION => __('An exclusion must be justified.', 'grcmanager'),
            Rules::ERROR_NATURE        => __('Describe the nature of the exchange or dependency.', 'grcmanager'),
            default                    => __('Invalid element type.', 'grcmanager'),
        };
    }

    /**
     * Éléments de l'entité, avec le nom et le lien de l'objet GLPI quand la personne peut le lire ;
     * sinon le nom figé par la version approuvée, ou « élément non visible » et son numéro.
     *
     * @return list<array<string, mixed>>
     */
    public static function items(?int $entityId = null): array
    {
        global $DB;

        $entityId ??= self::activeEntity();
        $types = self::getItemtypes();
        $items = [];
        $approved = null;
        $rows = iterator_to_array($DB->request([
            'FROM'  => Tables::ITEMS,
            'WHERE' => ['entities_id' => $entityId],
            'ORDER' => ['kind', 'id'],
        ]), false);
        // Issue 2042 : objets du périmètre lus par type.
        $linked = new LinkedItems();
        foreach (array_unique(array_column($rows, 'itemtype')) as $itemtype) {
            if (in_array($itemtype, Rules::ITEMTYPES, true) && is_a($itemtype, CommonDBTM::class, true)) {
                $linked->load($itemtype, array_column(array_filter(
                    $rows,
                    static fn (array $row): bool => $row['itemtype'] === $itemtype
                ), 'items_id'));
            }
        }
        foreach ($rows as $row) {
            $itemtype = (string) $row['itemtype'];
            $itemsId = (int) $row['items_id'];
            $object = $itemtype !== '' ? self::readableObject($itemtype, $itemsId, $linked) : null;
            $storedName = '';
            if ($object === null && $itemtype !== '') {
                $approved ??= self::approvedNames($entityId);
                $storedName = $approved[$itemtype . ':' . $itemsId] ?? sprintf(
                    __('%1$s (%2$s)'),
                    __('Item not visible', 'grcmanager'),
                    '#' . $itemsId
                );
            }
            $items[] = [
                'id'            => (int) $row['id'],
                'kind'          => (string) $row['kind'],
                'itemtype'      => $itemtype,
                'items_id'      => $itemsId,
                'type_label'    => $itemtype !== '' ? ($types[$itemtype] ?? $itemtype) : '',
                'name'          => $object !== null
                    ? (string) $object->getName()
                    : $storedName,
                'url'           => $object !== null ? (string) $object->getLinkURL() : '',
                'label'         => (string) $row['label'],
                'justification' => (string) ($row['justification'] ?? ''),
                'nature'        => (string) ($row['nature'] ?? ''),
            ];
        }

        return $items;
    }

    /**
     * Noms figés par la dernière version approuvée de l'entité (trace du document).
     *
     * @return array<string, string> « itemtype:id » => nom
     */
    private static function approvedNames(int $entityId): array
    {
        $version = IsmsScopeVersion::latest(Approval::VERSION_APPROVED, $entityId);
        $names = [];
        $snapshot = $version === null ? [] : IsmsScopeVersion::decode($version, 'snapshot');
        foreach ((array) ($snapshot['items'] ?? []) as $item) {
            $name = is_array($item) ? trim((string) ($item['name'] ?? '')) : '';
            if ($name !== '') {
                $names[($item['itemtype'] ?? '') . ':' . (int) ($item['items_id'] ?? 0)] = $name;
            }
        }

        return $names;
    }

    /**
     * Copie du périmètre de l'entité (déclaration et éléments), base des versions figées.
     *
     * @return array<string, mixed>
     */
    public static function currentSnapshot(?int $entityId = null): array
    {
        $entityId ??= self::activeEntity();
        $draft = self::draft($entityId);
        $snapshot = [];
        foreach (Rules::TEXT_FIELDS as $field) {
            $snapshot[$field] = (string) $draft[$field];
        }
        $snapshot['items'] = array_map(static fn (array $item): array => [
            'kind'          => $item['kind'],
            'itemtype'      => $item['itemtype'],
            'items_id'      => $item['items_id'],
            'name'          => $item['name'],
            'label'         => $item['label'],
            'justification' => $item['justification'],
            'nature'        => $item['nature'],
        ], self::items($entityId));

        return $snapshot;
    }

    /**
     * Éléments d'une copie regroupés par sorte, prêts à afficher (page, PDF).
     *
     * @param array<string, mixed> $snapshot
     * @return array<string, list<array<string, mixed>>>
     */
    public static function groupedItems(array $snapshot): array
    {
        $types = self::getItemtypes();
        $groups = array_fill_keys(Rules::KINDS, []);
        foreach ((array) ($snapshot['items'] ?? []) as $item) {
            $item = (array) $item;
            $kind = (string) ($item['kind'] ?? '');
            if (!isset($groups[$kind])) {
                continue;
            }
            $itemtype = (string) ($item['itemtype'] ?? '');
            $groups[$kind][] = $item + [
                'type_label' => $itemtype !== '' ? ($types[$itemtype] ?? $itemtype) : '',
            ];
        }

        return $groups;
    }

    // ---------------------------------------------------------------------------------------------
    // Contrôles de cohérence
    // ---------------------------------------------------------------------------------------------

    /**
     * Écarts entre le périmètre et les registres : fournisseurs à risque élevé ou critique absents
     * des interfaces, processus exclus qui portent des risques du registre. Seulement ce que la
     * personne peut lire.
     *
     * @param array<string, mixed> $snapshot
     * @return list<array{type: string, name: string, url: string, count: int}>
     */
    public static function consistency(array $snapshot): array
    {
        global $DB;

        $warnings = [];
        if (SupplierRisk::canView()) {
            $critical = [];
            foreach (
                $DB->request([
                    'SELECT'   => ['suppliers_id'],
                    'DISTINCT' => true,
                    'FROM'     => SupplierRisk::getTable(),
                    'WHERE'    => [
                        'risk_level'   => ['high', 'critical'],
                        'suppliers_id' => ['>', 0],
                        'NOT'          => ['status' => 'closed'],
                    ],
                ]) as $row
            ) {
                $critical[] = (int) $row['suppliers_id'];
            }
            $missing = Rules::missingSuppliers(
                $critical,
                Rules::objectIds($snapshot, Rules::KIND_INTERFACE, 'Supplier')
            );
            $linked = (new LinkedItems())->load(\Supplier::class, $missing);
            foreach ($missing as $supplierId) {
                $supplier = self::readableObject('Supplier', $supplierId, $linked);
                if ($supplier !== null) {
                    $warnings[] = [
                        'type'  => 'supplier',
                        'name'  => (string) $supplier->getName(),
                        'url'   => (string) $supplier->getLinkURL(),
                        'count' => 0,
                    ];
                }
            }
        }
        $excluded = Rules::objectIds($snapshot, Rules::KIND_EXCLUDED, BusinessProcess::class);
        if ($excluded !== [] && BusinessProcess::canView() && Risk::canView()) {
            $counts = [];
            foreach (
                $DB->request([
                    'SELECT' => ['plugin_grcmanager_businessprocesses_id'],
                    'FROM'   => BusinessProcessRisk::getTable(),
                    'WHERE'  => ['plugin_grcmanager_businessprocesses_id' => $excluded],
                ]) as $row
            ) {
                $processId = (int) $row['plugin_grcmanager_businessprocesses_id'];
                $counts[$processId] = ($counts[$processId] ?? 0) + 1;
            }
            $linked = (new LinkedItems())->load(BusinessProcess::class, array_keys($counts));
            foreach ($counts as $processId => $count) {
                $process = self::readableObject(BusinessProcess::class, $processId, $linked);
                if ($process !== null) {
                    $warnings[] = [
                        'type'  => 'excluded_process',
                        'name'  => (string) $process->getName(),
                        'url'   => (string) $process->getLinkURL(),
                        'count' => $count,
                    ];
                }
            }
        }

        return $warnings;
    }

    // ---------------------------------------------------------------------------------------------
    // Preuve sur l'exigence 4.3
    // ---------------------------------------------------------------------------------------------

    /**
     * Cadre de preuve de l'exigence 4.3 : version approuvée, changements depuis, revue, éléments.
     * Null pour les autres exigences ou sans droit.
     *
     * @return array<string, mixed>|null
     */
    public static function clauseEvidence(string $code): ?array
    {
        if ($code !== '4.3' || !self::canView()) {
            return null;
        }
        $status = IsmsScopeVersion::status();

        return $status + ['entity' => (string) Dropdown::getDropdownName(Entity::getTable(), self::activeEntity())];
    }
}
