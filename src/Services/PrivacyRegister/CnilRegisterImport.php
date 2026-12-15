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

use Dropdown;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\Privacy\CnilRegisterReader;
use GlpiPlugin\Grcmanager\Services\Privacy\ProcessingActivityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Privacy\RegisterActors;
use Session;

/**
 * Issue #1494 : import d'un registre au format du modèle de la CNIL (fichier de la CNIL rempli ou
 * export de GRC). Aperçu ligne par ligne (une ligne par traitement, une par acteur), puis
 * application des seules lignes cochées, comme l'import des réglages (#1450).
 *
 * Règles : une fiche existante de l'entité choisie (même référence, sinon même nom) n'est complétée
 * que pour les champs remplis dans le fichier, jamais vidée ; une fiche absente est créée. Il faut
 * le droit de modifier le registre (créer pour une nouvelle fiche, modifier la fiche pour une fiche
 * existante) et l'accès à l'entité. Chaque application est inscrite au journal d'audit.
 *
 * @phpstan-type Change array{field: string, old: string, new: string}
 * @phpstan-type PreviewLine array{key: string, kind: string, label: string, action: string, id: int,
 *     changes: list<Change>}
 */
final class CnilRegisterImport
{
    public const SESSION_KEY = 'grcmanager_cnil_register_import';

    /** Fiches lues au plus dans un fichier. */
    public const MAX_RECORDS = 500;

    public const ACTION_CREATE = 'create';

    public const ACTION_UPDATE = 'update';

    public const ACTION_UNCHANGED = 'unchanged';

    public const ACTION_REFUSED = 'refused';

    /** @var list<string> champs de la fiche repris du fichier */
    public const FIELDS = [
        'name', 'reference', 'role', 'controller_name', 'purpose', 'sub_purposes', 'data_subjects',
        'data_categories', 'sensitive_data', 'data_details', 'recipients', 'transfers_outside_eu',
        'transfer_countries', 'transfer_safeguards', 'transfer_documentation', 'retention_period',
        'security_measures', 'legal_basis_detail',
    ];

    /** Sources journalisées : fichier au modèle CNIL, plugins de registre repris (#1494). */
    public const SOURCE_FILE = 'cnil_register_ods';

    private const LIST_FIELDS = [
        'data_subjects'   => Rules::DATA_SUBJECTS,
        'data_categories' => Rules::DATA_CATEGORIES,
        'sensitive_data'  => Rules::SENSITIVE_DATA,
    ];

    /**
     * Registre lu dans les feuilles d'un classeur, ou null s'il n'y a rien à importer.
     *
     * @param array<string, list<list<string>>> $sheets
     * @return array{actors: array<string, array<string, string>>, records: list<array<string, mixed>>}|null
     */
    public static function read(array $sheets): ?array
    {
        $parsed = CnilRegisterReader::parse(
            $sheets,
            CnilRegisterExport::labels(),
            ProcessingActivity::getDataSubjects()
        );
        $parsed['actors'] = array_filter(
            $parsed['actors'],
            static fn (array $actor): bool => !RegisterActors::isEmpty($actor)
        );
        $parsed['records'] = array_slice($parsed['records'], 0, self::MAX_RECORDS);

        return $parsed['actors'] === [] && $parsed['records'] === [] ? null : $parsed;
    }

    /**
     * Libellés des champs dans l'aperçu.
     *
     * @return array<string, string>
     */
    public static function fieldLabels(): array
    {
        return [
            'name'                   => __('Name', 'grcmanager'),
            'reference'              => __('Reference', 'grcmanager'),
            'role'                   => __('Role of the organisation', 'grcmanager'),
            'controller_name'        => __('Controller or joint controller', 'grcmanager'),
            'purpose'                => __('Purpose', 'grcmanager'),
            'sub_purposes'           => __('Sub-purposes', 'grcmanager'),
            'data_subjects'          => __('Data subjects', 'grcmanager'),
            'data_categories'        => __('Categories of personal data', 'grcmanager'),
            'sensitive_data'         => __('Sensitive data', 'grcmanager'),
            'data_details'           => __('Details of the data', 'grcmanager'),
            'recipients'             => __('Recipients', 'grcmanager'),
            'transfers_outside_eu'   => __('Transfers outside the EU', 'grcmanager'),
            'transfer_countries'     => __('Destination countries', 'grcmanager'),
            'transfer_safeguards'    => __('Transfer safeguards', 'grcmanager'),
            'transfer_documentation' => __('Documentation of the transfer safeguards', 'grcmanager'),
            'retention_period'       => __('Retention period', 'grcmanager'),
            'security_measures'      => __('Security measures', 'grcmanager'),
            'legal_basis_detail'     => __('Legal basis details', 'grcmanager'),
            '_items'                 => __('Applications, assets and suppliers', 'grcmanager'),
        ];
    }

    /**
     * Aperçu : une ligne par acteur différent de la fiche de l'entité, une ligne par traitement.
     *
     * @param array{actors: array<string, array<string, string>>, records: list<array<string, mixed>>} $document
     * @return list<PreviewLine>
     */
    public static function preview(array $document, int $entityId): array
    {
        $lines = [];
        $current = RegisterActorsStore::forEntity($entityId);
        $roles = RegisterActorsStore::roleLabels();
        $fieldLabels = RegisterActorsStore::fieldLabels();
        $canActors = (bool) Session::haveRight(ProcessingActivity::RIGHTNAME, UPDATE);
        foreach ($document['actors'] as $role => $actor) {
            if (!isset($current[$role])) {
                continue;
            }
            $changes = [];
            foreach (array_keys(RegisterActors::FIELDS) as $field) {
                $new = trim((string) ($actor[$field] ?? ''));
                if ($new !== '' && $new !== $current[$role][$field]) {
                    $changes[] = ['field' => $fieldLabels[$field], 'old' => $current[$role][$field], 'new' => $new];
                }
            }
            $lines[] = [
                'key'     => 'actor:' . $role,
                'kind'    => 'actor',
                'label'   => $roles[$role],
                'action'  => $changes === [] ? self::ACTION_UNCHANGED
                    : ($canActors ? self::ACTION_UPDATE : self::ACTION_REFUSED),
                'id'      => 0,
                'changes' => $changes,
            ];
        }
        foreach ($document['records'] as $record) {
            $lines[] = self::recordLine($record, $entityId);
        }

        return $lines;
    }

    /**
     * @param array<string, mixed> $record
     * @return PreviewLine
     */
    private static function recordLine(array $record, int $entityId): array
    {
        $existing = self::findExisting($record, $entityId);
        $id = (int) ($existing['id'] ?? 0);
        $labels = self::fieldLabels();
        $changes = [];
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $record)) {
                continue;
            }
            $new = self::comparable($field, $record[$field]);
            $old = $existing === null ? '' : self::comparable($field, $existing[$field] ?? '');
            if ($new !== '' && $new !== $old) {
                $changes[] = [
                    'field' => $labels[$field],
                    'old'   => self::display($field, $old),
                    'new'   => self::display($field, $new),
                ];
            }
        }
        $newItems = self::newItems($record, $id);
        if ($newItems !== []) {
            $changes[] = [
                'field' => $labels['_items'],
                'old'   => '',
                'new'   => implode(', ', array_column($newItems, 'name')),
            ];
        }
        if ($existing === null) {
            $action = ProcessingActivity::canCreate() ? self::ACTION_CREATE : self::ACTION_REFUSED;
        } elseif ($changes === []) {
            $action = self::ACTION_UNCHANGED;
        } else {
            $action = (new ProcessingActivity())->can($id, UPDATE) ? self::ACTION_UPDATE : self::ACTION_REFUSED;
        }
        $reference = (string) ($record['reference'] ?? '');

        return [
            'key'     => CnilRegisterReader::recordKey($record),
            'kind'    => 'record',
            'label'   => ($reference !== '' ? $reference . ' - ' : '') . (string) ($record['name'] ?? ''),
            'action'  => $action,
            'id'      => $id,
            'changes' => $changes,
        ];
    }

    /**
     * Fiche de l'entité choisie (hors corbeille) : même référence si le fichier en donne une, sinon
     * même nom.
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>|null
     */
    private static function findExisting(array $record, int $entityId): ?array
    {
        global $DB;

        $reference = trim((string) ($record['reference'] ?? ''));
        $criteria = $reference !== ''
            ? ['reference' => $reference]
            : ['name' => trim((string) ($record['name'] ?? ''))];
        foreach (
            $DB->request([
                'FROM'  => ProcessingActivity::getTable(),
                'WHERE' => $criteria + ['entities_id' => $entityId, 'is_deleted' => 0],
                'ORDER' => 'id',
                'LIMIT' => 1,
            ]) as $row
        ) {
            return $row;
        }

        return null;
    }

    /**
     * Valeur comparable d'un champ : listes triées (clés connues seulement), textes sans espaces de
     * bord, oui ou non en 1 ou ''.
     */
    private static function comparable(string $field, mixed $value): string
    {
        if (isset(self::LIST_FIELDS[$field])) {
            $keys = is_array($value)
                ? array_map('strval', $value)
                : Rules::decodeList($value, self::LIST_FIELDS[$field]);
            $keys = array_values(array_intersect(self::LIST_FIELDS[$field], $keys));

            return $keys === [] ? '' : implode(',', $keys);
        }
        if ($field === 'transfers_outside_eu') {
            return (int) $value === 1 ? '1' : '';
        }

        return is_scalar($value) ? trim(str_replace("\r\n", "\n", (string) $value)) : '';
    }

    /** Valeur affichée dans l'aperçu (libellés des listes et des choix). */
    private static function display(string $field, string $value): string
    {
        if ($value === '') {
            return '';
        }

        return match ($field) {
            'data_subjects', 'data_categories', 'sensitive_data' => implode(', ', ProcessingActivity::listLabels(
                $field,
                json_encode(explode(',', $value))
            )),
            'transfers_outside_eu' => __('Yes'),
            'transfer_safeguards'  => ProcessingActivity::getSafeguards()[$value] ?? $value,
            'role'                 => ProcessingActivity::getRoles()[$value] ?? $value,
            default                => $value,
        };
    }

    /**
     * Applique les lignes cochées (aperçu recalculé : l'état de la base fait foi). Renvoie le nombre
     * de fiches créées, de fiches mises à jour et d'acteurs enregistrés.
     *
     * @param array{actors: array<string, array<string, string>>, records: list<array<string, mixed>>} $document
     * @param list<string> $keys
     * @return array{created: int, updated: int, actors: int}
     */
    public static function apply(array $document, int $entityId, array $keys, string $source = self::SOURCE_FILE): array
    {
        $done = ['created' => 0, 'updated' => 0, 'actors' => 0];
        $records = [];
        foreach ($document['records'] as $record) {
            $records[CnilRegisterReader::recordKey($record)] = $record;
        }
        $actors = RegisterActorsStore::forEntity($entityId);
        $actorsChanged = false;
        foreach (self::preview($document, $entityId) as $line) {
            $selectable = in_array($line['action'], [self::ACTION_CREATE, self::ACTION_UPDATE], true);
            if (!$selectable || !in_array($line['key'], $keys, true)) {
                continue;
            }
            if ($line['kind'] === 'actor') {
                $role = substr($line['key'], 6);
                foreach ($document['actors'][$role] ?? [] as $field => $value) {
                    if (isset(RegisterActors::FIELDS[$field]) && trim((string) $value) !== '') {
                        $actors[$role][$field] = mb_substr(trim((string) $value), 0, RegisterActors::FIELDS[$field]);
                    }
                }
                $actorsChanged = true;
                $done['actors']++;
                continue;
            }
            $record = $records[$line['key']] ?? [];
            $input = self::input($record);
            $activity = new ProcessingActivity();
            $id = $line['id'];
            if ($line['action'] === self::ACTION_CREATE) {
                $id = (int) $activity->add($input + ['entities_id' => $entityId]);
                $done['created'] += (int) ($id > 0);
            } elseif ($activity->update(['id' => $id] + $input)) {
                $done['updated']++;
            }
            if ($id > 0) {
                ProcessingActivity::addLinkedItems($id, self::newItems($record, $id));
            }
        }
        if ($actorsChanged) {
            RegisterActorsStore::save($entityId, RegisterActors::sanitize($actors)['values']);
        }
        AuditLog::record('import', ProcessingActivity::class, 0, 0, 'success', $done + [
            'entities_id' => $entityId,
            'source'      => $source,
        ]);

        return $done;
    }

    /**
     * Champs du fichier à enregistrer : remplis seulement (un champ vide du fichier ne vide jamais la
     * fiche), listes passées en clés.
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    private static function input(array $record): array
    {
        $input = [];
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $record) || self::comparable($field, $record[$field]) === '') {
                continue;
            }
            $input[$field] = isset(self::LIST_FIELDS[$field])
                ? explode(',', self::comparable($field, $record[$field]))
                : $record[$field];
        }

        return $input;
    }

    /**
     * Éléments GLPI cités par la fiche lue (logiciels, fournisseurs d'un plugin repris), lisibles par
     * la personne et pas encore reliés à la fiche GRC.
     *
     * @param array<string, mixed> $record
     * @return list<array{itemtype: string, items_id: int, name: string}>
     */
    private static function newItems(array $record, int $activityId): array
    {
        $items = is_array($record['_items'] ?? null) ? $record['_items'] : [];
        if ($items === []) {
            return [];
        }
        $linked = [];
        foreach ($activityId > 0 ? ProcessingActivity::getLinks($activityId) : [] as $link) {
            $linked[$link['itemtype'] . ':' . $link['items_id']] = true;
        }
        $new = [];
        foreach ($items as $item) {
            $itemtype = is_array($item) ? (string) ($item['itemtype'] ?? '') : '';
            $itemsId = is_array($item) ? (int) ($item['items_id'] ?? 0) : 0;
            if (
                isset($linked[$itemtype . ':' . $itemsId])
                || !in_array($itemtype, ProcessingActivity::getLinkableItemtypes(), true)
                || !ProcessingActivity::canSeeLinkedItem($itemtype, $itemsId)
            ) {
                continue;
            }
            $new[] = [
                'itemtype' => $itemtype,
                'items_id' => $itemsId,
                'name'     => Dropdown::getDropdownName(getTableForItemType($itemtype), $itemsId),
            ];
        }

        return $new;
    }

    /** Nom de l'entité choisie, pour l'aperçu. */
    public static function entityName(int $entityId): string
    {
        return Dropdown::getDropdownName('glpi_entities', $entityId);
    }
}
