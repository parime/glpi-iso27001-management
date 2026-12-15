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

namespace GlpiPlugin\Grcmanager\Services\PrivacyRegister;

use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\Privacy\LegacyRegisterMapper;
use GlpiPlugin\Grcmanager\Services\Privacy\RegisterActors;
use Session;
use Software;
use Supplier;
use User;

/**
 * Issue #1494 : reprise du registre tenu dans un autre plugin GLPI, dporegister (1.x) ou gdprropa
 * (1.0.3), en lecture seule : uniquement des SELECT sur leurs tables, jamais d'écriture. Le schéma
 * suivi est celui des CREATE TABLE de leur code officiel (dporegister : inc/*.class.php ; gdprropa :
 * hook.php de la version 1.0.3). Les tables absentes ou incomplètes sont ignorées.
 *
 * Seules les fiches de l'entité choisie (hors corbeille) sont lues, et seulement si la personne a
 * le droit de lecture du plugin source en plus du droit de modifier le registre de GRC. Le
 * résultat a la forme du registre lu dans un fichier CNIL : il passe par le même aperçu et la même
 * application (CnilRegisterImport).
 */
final class LegacyRegisterSource
{
    public const DPOREGISTER = 'dporegister';

    public const GDPRROPA = 'gdprropa';

    /** Préfixes des tables des plugins sources. */
    private const DPO = 'glpi_plugin_dporegister_';

    private const ROPA = 'glpi_plugin_gdprropa_';

    /** Tables des fiches et droits de lecture des plugins sources. */
    private const SOURCES = [
        self::DPOREGISTER => ['table' => self::DPO . 'processings', 'right' => 'plugin_dporegister_processing'],
        self::GDPRROPA    => ['table' => self::ROPA . 'records', 'right' => 'plugin_gdprropa_record'],
    ];

    /** dporegister : types d'acteurs (PluginDporegisterCommonProcessingActor). */
    private const DPO_JOINT_CONTROLLER = 2;

    /** gdprropa : types de durée de conservation (Record_Retention). */
    private const ROPA_RETENTION_CONTRACT = 1;

    private const ROPA_RETENTION_LEGALBASISACT = 2;

    private const ROPA_RETENTION_OTHER = 99;

    /**
     * Sources présentes (table des fiches installée) et lisibles par la personne.
     *
     * @return list<string>
     */
    public static function available(): array
    {
        global $DB;

        $sources = [];
        foreach (self::SOURCES as $source => $definition) {
            if ($DB->tableExists($definition['table']) && Session::haveRight($definition['right'], READ)) {
                $sources[] = $source;
            }
        }

        return $sources;
    }

    /**
     * Registre de l'entité lu dans la source, ou null s'il n'y a rien (source absente, non lisible,
     * vide).
     *
     * @return array{actors: array<string, array<string, string>>, records: list<array<string, mixed>>}|null
     */
    public static function read(string $source, int $entityId): ?array
    {
        if (!in_array($source, self::available(), true) || !Session::haveAccessToEntity($entityId)) {
            return null;
        }
        $labels = [
            'subjects'   => ProcessingActivity::getDataSubjects(),
            'categories' => ProcessingActivity::getDataCategories(),
            'sensitive'  => ProcessingActivity::getSensitiveData(),
        ];
        $raws = $source === self::DPOREGISTER ? self::dporegisterRecords($entityId) : self::gdprropaRecords($entityId);
        $records = [];
        foreach (array_slice($raws, 0, CnilRegisterImport::MAX_RECORDS) as $raw) {
            $record = LegacyRegisterMapper::record($raw, $labels);
            if (($record['name'] ?? '') !== '') {
                $records[] = $record;
            }
        }
        $actors = array_filter(
            $source === self::DPOREGISTER ? self::dporegisterActors($entityId) : self::gdprropaActors($entityId),
            static fn (array $actor): bool => !RegisterActors::isEmpty($actor)
        );

        return $actors === [] && $records === [] ? null : ['actors' => $actors, 'records' => $records];
    }

    /** Nom affiché d'une source (nom du plugin, non traduit). */
    public static function label(string $source): string
    {
        return $source === self::GDPRROPA
            ? 'GDPR Records of Processing Activities (gdprropa)'
            : 'DPO Register (dporegister)';
    }

    /**
     * Lignes d'une table, seulement si elle existe (SELECT).
     *
     * @param array<string, mixed> $criteria
     * @return list<array<string, mixed>>
     */
    private static function rows(string $table, array $criteria): array
    {
        global $DB;

        if (!$DB->tableExists($table)) {
            return [];
        }

        return iterator_to_array($DB->request(['FROM' => $table] + $criteria), false);
    }

    /**
     * Lignes d'une table de liens jointe à la table de ses éléments, pour une fiche.
     *
     * @param list<string> $fields champs de l'élément lié
     * @return list<array<string, mixed>>
     */
    private static function linked(
        string $linkTable,
        string $recordKey,
        int $recordId,
        string $itemTable,
        string $itemKey,
        array $fields
    ): array {
        global $DB;

        if (
            !$DB->tableExists($linkTable) || !$DB->tableExists($itemTable)
            || !$DB->fieldExists($linkTable, $itemKey)
        ) {
            return [];
        }
        $select = [$linkTable . '.*'];
        foreach ($fields as $field) {
            $select[] = $itemTable . '.' . $field . ' AS item_' . $field;
        }

        return iterator_to_array($DB->request([
            'SELECT'    => $select,
            'FROM'      => $linkTable,
            'LEFT JOIN' => [$itemTable => ['ON' => [$linkTable => $itemKey, $itemTable => 'id']]],
            'WHERE'     => [$linkTable . '.' . $recordKey => $recordId],
            'ORDER'     => $linkTable . '.id',
        ]), false);
    }

    /**
     * @return array<string, string>
     */
    private static function units(): array
    {
        return [
            'y' => __('%d year(s)', 'grcmanager'),
            'm' => __('%d month(s)', 'grcmanager'),
            'd' => __('%d day(s)', 'grcmanager'),
        ];
    }

    /**
     * Éléments GLPI reliés (logiciels, fournisseurs), d'après une table de liens.
     *
     * @return list<array{itemtype: string, items_id: int}>
     */
    private static function items(
        string $table,
        string $recordKey,
        int $recordId,
        string $itemtype,
        string $itemKey
    ): array {
        global $DB;

        if (!$DB->tableExists($table) || !$DB->fieldExists($table, $itemKey)) {
            return [];
        }
        $items = [];
        foreach (self::rows($table, ['WHERE' => [$recordKey => $recordId]]) as $row) {
            $items[] = ['itemtype' => $itemtype, 'items_id' => (int) $row[$itemKey]];
        }

        return $items;
    }

    /**
     * Fiches brutes de dporegister (schéma de inc/processing*.class.php).
     *
     * @return list<array<string, mixed>>
     */
    private static function dporegisterRecords(int $entityId): array
    {
        $key = 'plugin_dporegister_processings_id';
        $lawfulKey = 'plugin_dporegister_lawfulbasismodels_id';
        $records = [];
        foreach (
            self::rows(self::DPO . 'processings', [
                'WHERE' => ['entities_id' => $entityId, 'is_deleted' => 0],
                'ORDER' => 'id',
                'LIMIT' => CnilRegisterImport::MAX_RECORDS,
            ]) as $row
        ) {
            $id = (int) $row['id'];
            $legal = [];
            if ((int) ($row[$lawfulKey] ?? 0) > 0) {
                $models = self::rows(self::DPO . 'lawfulbasismodels', ['WHERE' => ['id' => (int) $row[$lawfulKey]]]);
                $legal = array_column($models, 'name');
            }
            $legal[] = (string) ($row['standard'] ?? '');
            $categories = [];
            foreach (
                self::linked(
                    self::DPO . 'processings_personaldatacategories',
                    $key,
                    $id,
                    self::DPO . 'personaldatacategories',
                    'plugin_dporegister_personaldatacategories_id',
                    ['completename', 'is_sensible']
                ) as $link
            ) {
                $retention = LegacyRegisterMapper::retention(
                    (int) ($link['retentionschedule_value'] ?? 0),
                    (string) ($link['retentionschedule_scale'] ?? ''),
                    self::units()
                );
                if (!empty($link['retentionschedule_aftercontract'])) {
                    $retention = trim($retention . ' ' . __('after the end of the contract', 'grcmanager'));
                } elseif (!empty($link['retentionschedule_contract'])) {
                    $retention = trim(__('for the duration of the contract', 'grcmanager') . ' ' . $retention);
                }
                $categories[] = [
                    'name'      => (string) ($link['item_completename'] ?? ''),
                    'comment'   => (string) ($link['comment'] ?? ''),
                    'sensitive' => !empty($link['item_is_sensible']),
                    'retention' => $retention,
                    'recipient' => (string) ($link['destination'] ?? ''),
                    'transfer'  => !empty($link['thirdcountriestransfert']),
                    'countries' => (string) ($link['thirdcountriestransfert_value'] ?? ''),
                ];
            }
            $subjects = array_column(self::linked(
                self::DPO . 'processings_individualscategories',
                $key,
                $id,
                self::DPO . 'individualscategories',
                'plugin_dporegister_individualscategories_id',
                ['name']
            ), 'item_name');
            $security = [];
            foreach (
                self::linked(
                    self::DPO . 'processings_securitymesures',
                    $key,
                    $id,
                    self::DPO . 'securitymesures',
                    'plugin_dporegister_securitymesures_id',
                    ['name']
                ) as $link
            ) {
                $description = trim((string) ($link['description'] ?? ''));
                $security[] = self::withDetail((string) ($link['item_name'] ?? ''), $description);
            }
            $joint = [];
            $jointWhere = ['WHERE' => [$key => $id, 'type' => self::DPO_JOINT_CONTROLLER]];
            foreach (self::rows(self::DPO . 'processings_users', $jointWhere) as $link) {
                $joint[] = self::userName((int) ($link['users_id'] ?? 0));
            }
            foreach (self::rows(self::DPO . 'processings_suppliers', $jointWhere) as $link) {
                $joint[] = self::supplierName((int) ($link['suppliers_id'] ?? 0));
            }
            $records[] = [
                'name'       => (string) $row['name'],
                'purpose'    => (string) ($row['purpose'] ?? ''),
                'legal'      => $legal,
                'categories' => $categories,
                'subjects'   => $subjects,
                'security'   => $security,
                'joint'      => $joint,
                'items'      => array_merge(
                    self::items(self::DPO . 'processings_softwares', $key, $id, Software::class, 'softwares_id'),
                    self::items(self::DPO . 'processings_suppliers', $key, $id, Supplier::class, 'suppliers_id')
                ),
            ];
        }
        return $records;
    }

    /**
     * Acteurs de l'entité dans dporegister (table des représentants).
     *
     * @return array<string, array<string, string>>
     */
    private static function dporegisterActors(int $entityId): array
    {
        $rows = self::rows(self::DPO . 'representatives', ['WHERE' => ['entities_id' => $entityId], 'LIMIT' => 1]);

        return $rows === [] ? [] : self::actors($rows[0], 'corporatename');
    }

    /**
     * Fiches brutes de gdprropa 1.0.3 (schéma de hook.php).
     *
     * @return list<array<string, mixed>>
     */
    private static function gdprropaRecords(int $entityId): array
    {
        $key = 'plugin_gdprropa_records_id';
        $records = [];
        foreach (
            self::rows(self::ROPA . 'records', [
                'WHERE' => ['entities_id' => $entityId, 'is_deleted' => 0],
                'ORDER' => 'id',
                'LIMIT' => CnilRegisterImport::MAX_RECORDS,
            ]) as $row
        ) {
            $id = (int) $row['id'];
            $legal = [];
            foreach (
                self::linked(
                    self::ROPA . 'records_legalbasisacts',
                    $key,
                    $id,
                    self::ROPA . 'legalbasisacts',
                    'plugin_gdprropa_legalbasisacts_id',
                    ['name']
                ) as $link
            ) {
                $legal[] = (string) ($link['item_name'] ?? '');
            }
            $categories = [];
            foreach (
                self::linked(
                    self::ROPA . 'records_personaldatacategories',
                    $key,
                    $id,
                    self::ROPA . 'personaldatacategories',
                    'plugin_gdprropa_personaldatacategories_id',
                    ['completename', 'name', 'is_special_category']
                ) as $link
            ) {
                $categories[] = [
                    'name'      => (string) (($link['item_completename'] ?? '') ?: ($link['item_name'] ?? '')),
                    'sensitive' => !empty($link['item_is_special_category']),
                ];
            }
            $subjects = array_column(self::linked(
                self::ROPA . 'records_datasubjectscategories',
                $key,
                $id,
                self::ROPA . 'datasubjectscategories',
                'plugin_gdprropa_datasubjectscategories_id',
                ['name']
            ), 'item_name');
            $security = [];
            foreach (
                self::linked(
                    self::ROPA . 'records_securitymeasures',
                    $key,
                    $id,
                    self::ROPA . 'securitymeasures',
                    'plugin_gdprropa_securitymeasures_id',
                    ['name', 'content']
                ) as $link
            ) {
                $content = trim((string) ($link['item_content'] ?? ''));
                $security[] = self::withDetail((string) ($link['item_name'] ?? ''), $content);
            }
            $records[] = [
                'name'       => (string) $row['name'],
                'purpose'    => LegacyRegisterMapper::lines([$row['content'] ?? '', $row['additional_info'] ?? '']),
                'legal'      => $legal,
                'categories' => $categories,
                'subjects'   => $subjects,
                'security'   => $security,
                'retention'  => self::gdprropaRetention($id),
                'items'      => self::items(
                    self::ROPA . 'records_softwares',
                    $key,
                    $id,
                    Software::class,
                    'softwares_id'
                ),
            ];
        }

        return $records;
    }

    /** Durée de conservation d'une fiche gdprropa (table records_retentions, une ligne par fiche). */
    private static function gdprropaRetention(int $recordId): string
    {
        $where = ['WHERE' => ['plugin_gdprropa_records_id' => $recordId], 'LIMIT' => 1];
        foreach (self::rows(self::ROPA . 'records_retentions', $where) as $row) {
            $type = (int) ($row['type'] ?? 0);
            $info = trim((string) ($row['additional_info'] ?? ''));
            if ($type === self::ROPA_RETENTION_CONTRACT) {
                $text = LegacyRegisterMapper::retention(
                    (int) ($row['contract_retention_value'] ?? 0),
                    (string) ($row['contract_retention_scale'] ?? ''),
                    self::units()
                );
                $text = !empty($row['contract_after_end_of'])
                    ? trim($text . ' ' . __('after the end of the contract', 'grcmanager'))
                    : trim(__('for the duration of the contract', 'grcmanager') . ' ' . $text);

                return LegacyRegisterMapper::lines([$text, $info]);
            }
            if ($type === self::ROPA_RETENTION_LEGALBASISACT) {
                $acts = self::rows(self::ROPA . 'legalbasisacts', [
                    'WHERE' => ['id' => (int) ($row['plugin_gdprropa_legalbasisacts_id'] ?? 0)],
                ]);

                return LegacyRegisterMapper::lines([(string) ($acts[0]['name'] ?? ''), $info]);
            }

            return $type === self::ROPA_RETENTION_OTHER ? $info : '';
        }

        return '';
    }

    /**
     * Acteurs de l'entité dans gdprropa (table controllerinfos).
     *
     * @return array<string, array<string, string>>
     */
    private static function gdprropaActors(int $entityId): array
    {
        $rows = self::rows(self::ROPA . 'controllerinfos', ['WHERE' => ['entities_id' => $entityId], 'LIMIT' => 1]);

        return $rows === [] ? [] : self::actors($rows[0], 'controllername');
    }

    /**
     * Acteurs d'une ligne de configuration : société du responsable, représentant et DPO (utilisateurs).
     *
     * @param array<string, mixed> $row
     * @return array<string, array<string, string>>
     */
    private static function actors(array $row, string $companyField): array
    {
        $controller = RegisterActors::blank();
        $controller['company'] = trim((string) ($row[$companyField] ?? ''));

        return [
            RegisterActors::ROLE_CONTROLLER     => $controller,
            RegisterActors::ROLE_REPRESENTATIVE => self::userActor((int) ($row['users_id_representative'] ?? 0)),
            RegisterActors::ROLE_DPO            => self::userActor((int) ($row['users_id_dpo'] ?? 0)),
        ];
    }

    private static function withDetail(string $name, string $detail): string
    {
        $name = trim($name);
        $detail = trim($detail);

        return $detail !== '' ? trim($name . ' : ' . $detail) : $name;
    }

    /**
     * Coordonnées d'un utilisateur GLPI (nom, prénom, téléphone, adresse e-mail par défaut).
     *
     * @return array<string, string>
     */
    private static function userActor(int $userId): array
    {
        $actor = RegisterActors::blank();
        $user = new User();
        if ($userId <= 0 || !$user->getFromDB($userId)) {
            return $actor;
        }
        $actor['lastname'] = trim((string) ($user->fields['realname'] ?? ''));
        $actor['firstname'] = trim((string) ($user->fields['firstname'] ?? ''));
        $actor['phone'] = trim((string) ($user->fields['phone'] ?? ''));
        $actor['email'] = trim((string) $user->getDefaultEmail());
        if ($actor['lastname'] === '' && $actor['firstname'] === '') {
            $actor['lastname'] = trim((string) ($user->fields['name'] ?? ''));
        }

        return $actor;
    }

    private static function userName(int $userId): string
    {
        $actor = self::userActor($userId);

        return trim($actor['firstname'] . ' ' . $actor['lastname']);
    }

    private static function supplierName(int $supplierId): string
    {
        $supplier = new Supplier();

        return $supplierId > 0 && $supplier->getFromDB($supplierId) ? trim((string) $supplier->fields['name']) : '';
    }
}
