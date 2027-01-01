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

use Document;
use GlpiPlugin\Grcmanager\Install\NonconformityActionTables as Tables;
use GlpiPlugin\Grcmanager\Services\Capa\EffectivenessRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\ControlTestRules;
use GlpiPlugin\Grcmanager\Services\Control\EvidenceUploadRules;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use Log;
use Session;
use User;

/**
 * Issue #2060 : actions d'une non-conformité (correction, action corrective, action préventive), chacune
 * avec son responsable, son échéance, son statut et sa preuve (un document de la fiche).
 *
 * Une action n'a pas de droit propre : la lire demande de lire la fiche, l'écrire de pouvoir la modifier.
 * L'appelant a fait ce contrôle (can()). Les changements s'inscrivent dans l'historique de la fiche.
 *
 * Les trois textes de la fiche restent lus par les rapports, l'organisme de certification et les exports.
 * La première action de chaque type suit son texte (source_field) : modifier l'un modifie l'autre.
 */
final class NonconformityAction
{
    public const TABLE = Tables::ACTIONS;
    public const FK = Tables::FK;

    /** Mise à jour de la fiche faite par son action : le texte n'est pas recopié une seconde fois. */
    public const SYNC_INPUT = '_grcmanager_from_action';

    /** @return array<string, array{class: string, icon: string, label: string}> */
    public static function types(): array
    {
        return [
            Rules::TYPE_CORRECTION => [
                'class' => 'bg-orange-subtle text-orange-emphasis', 'icon' => 'ti-bandage',
                'label' => __('Correction', 'grcmanager'),
            ],
            Rules::TYPE_CORRECTIVE => [
                'class' => 'bg-blue-subtle text-blue-emphasis', 'icon' => 'ti-tool',
                'label' => __('Corrective action', 'grcmanager'),
            ],
            Rules::TYPE_PREVENTIVE => [
                'class' => 'bg-purple-subtle text-purple-emphasis', 'icon' => 'ti-shield-check',
                'label' => __('Preventive action', 'grcmanager'),
            ],
        ];
    }

    /**
     * @param list<int> $findingIds
     * @return array<int, list<array<string, mixed>>> par fiche, les plus proches échéances d'abord
     */
    public static function forFindings(array $findingIds): array
    {
        $grouped = LinkedItems::rowsBy(self::TABLE, self::FK, $findingIds, [], ['id ASC']);
        foreach ($grouped as &$rows) {
            usort($rows, static fn (array $a, array $b): int => [$a['due_date'] ?? '9999-12-31', (int) $a['id']]
                <=> [$b['due_date'] ?? '9999-12-31', (int) $b['id']]);
        }

        return $grouped;
    }

    /** @return list<array<string, mixed>> */
    public static function forFinding(int $findingId): array
    {
        return $findingId > 0 ? self::forFindings([$findingId])[$findingId] ?? [] : [];
    }

    /** @return array<string, mixed>|null */
    public static function get(int $id): ?array
    {
        global $DB;

        $row = $id > 0 ? $DB->request(['FROM' => self::TABLE, 'WHERE' => ['id' => $id]])->current() : null;

        return is_array($row) ? $row : null;
    }

    /**
     * Ajoute une action, ou modifie l'action $current de la même fiche.
     *
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $current
     * @return string message d'erreur, vide si l'action est enregistrée
     */
    public static function save(Nonconformity $finding, array $input, ?array $current = null): string
    {
        global $DB;

        $findingId = (int) $finding->getID();
        if (self::isLocked($finding)) {
            return self::lockedMessage();
        }
        $values = self::values($findingId, $input, $current);
        if (is_string($values)) {
            return $values;
        }
        $now = Session::getCurrentTime();
        if ($current === null) {
            $values['source_field'] = self::fieldToFollow($finding, $values['action_type']);
            $DB->insert(self::TABLE, [self::FK => $findingId, 'date_creation' => $now, 'date_mod' => $now] + $values);
            self::history($findingId, sprintf(__('Action added: %s', 'grcmanager'), self::summary($values)));
        } else {
            $values['source_field'] = $values['action_type'] === $current['action_type']
                ? (string) $current['source_field'] : '';
            if ($values['due_date'] !== $current['due_date'] || $values['users_id'] !== (int) $current['users_id']) {
                // Nouvelle échéance ou nouveau responsable : un nouveau rappel pourra partir.
                $values['reminder_date'] = null;
            }
            $DB->update(self::TABLE, ['date_mod' => $now] + $values, ['id' => (int) $current['id']]);
            self::history($findingId, sprintf(__('Action changed: %s', 'grcmanager'), self::summary($values)));
        }
        $field = $values['source_field'];
        if ($field !== '' && trim((string) ($finding->fields[$field] ?? '')) !== $values['description']) {
            $finding->update(['id' => $findingId, $field => $values['description'], self::SYNC_INPUT => true]);
        }
        MySpace::forgetCount();

        return '';
    }

    /**
     * Supprime une action ; le texte de la fiche qu'elle suivait est gardé.
     *
     * @param array<string, mixed> $action
     * @return string message d'erreur, vide si l'action est supprimée
     */
    public static function delete(Nonconformity $finding, array $action): string
    {
        global $DB;

        if (self::isLocked($finding)) {
            return self::lockedMessage();
        }
        $DB->delete(self::TABLE, ['id' => (int) $action['id']]);
        self::history(
            (int) $finding->getID(),
            sprintf(__('Action deleted: %s', 'grcmanager'), self::summary($action))
        );
        MySpace::forgetCount();

        return '';
    }

    /**
     * Textes de la fiche enregistrés par un formulaire, un import, l'API ou une création automatique :
     * l'action qui suit un texte prend sa nouvelle valeur ; un premier texte crée son action.
     *
     * @param list<string> $changed champs modifiés
     */
    public static function followTexts(Nonconformity $finding, array $changed): void
    {
        global $DB;

        $fields = array_intersect(array_keys(Rules::SOURCES), $changed);
        if ($fields === [] || !empty($finding->input[self::SYNC_INPUT])) {
            return;
        }
        $findingId = (int) $finding->getID();
        $actions = self::forFinding($findingId);
        $followed = array_column($actions, 'id', 'source_field');
        $types = array_column($actions, 'action_type');
        $now = Session::getCurrentTime();
        foreach ($fields as $field) {
            $text = trim((string) ($finding->fields[$field] ?? ''));
            if ($text === '') {
                continue;
            }
            if (isset($followed[$field])) {
                $DB->update(
                    self::TABLE,
                    ['description' => $text, 'date_mod' => $now],
                    ['id' => (int) $followed[$field]]
                );
                continue;
            }
            if (in_array(Rules::SOURCES[$field], $types, true)) {
                continue;
            }
            $status = Rules::statusFrom((string) ($finding->fields['status'] ?? ''));
            $DB->insert(self::TABLE, [
                self::FK          => $findingId,
                'action_type'     => Rules::SOURCES[$field],
                'description'     => $text,
                'users_id'        => (int) ($finding->fields['users_id'] ?? 0),
                'due_date'        => ($finding->fields['due_date'] ?? null) ?: null,
                'action_status'   => $status,
                'completion_date' => $status === TreatmentPlanRules::STATUS_DONE ? substr($now, 0, 10) : null,
                'source_field'    => $field,
                'date_creation'   => $now,
                'date_mod'        => $now,
            ]);
        }
    }

    /** Une fiche vérifiée ne change plus d'actions : la vérification porte sur celles qu'on a jugées. */
    public static function isLocked(Nonconformity $finding): bool
    {
        return ($finding->fields['status'] ?? '') === 'verified';
    }

    public static function hasCorrective(int $findingId): bool
    {
        return $findingId > 0 && countElementsInTable(
            self::TABLE,
            [self::FK => $findingId, 'action_type' => Rules::TYPE_CORRECTIVE]
        ) > 0;
    }

    public static function forget(int $findingId): void
    {
        global $DB;

        $DB->delete(self::TABLE, [self::FK => $findingId]);
    }

    /**
     * Documents de la fiche que la personne peut lire, proposés comme preuve.
     *
     * @return array<int, string>
     */
    public static function documentChoices(Nonconformity $finding): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request(['SELECT' => 'documents_id', 'FROM' => 'glpi_documents_items', 'WHERE' => [
                'itemtype' => Nonconformity::class, 'items_id' => (int) $finding->getID(),
            ]]) as $row
        ) {
            $ids[] = (int) $row['documents_id'];
        }
        $linked = (new LinkedItems())->load(Document::class, $ids);
        $choices = [];
        foreach ($ids as $id) {
            if ($linked->canRead(Document::class, $id)) {
                $choices[$id] = $linked->linkName(Document::class, $id) ?: '#' . $id;
            }
        }
        asort($choices);

        return $choices;
    }

    /**
     * Fichier envoyé comme preuve : il devient un document de la fiche, avec les contrôles communs des
     * preuves (taille, types de GLPI, type réel du contenu). L'appelant a contrôlé les droits.
     *
     * @param array<mixed> $file entrée de $_FILES
     * @return int document créé, 0 en cas de refus (message en session)
     */
    public static function storeEvidence(Nonconformity $finding, array $file): int
    {
        global $CFG_GLPI;

        $path = $file['tmp_name'] ?? null;
        $error = EvidenceUploadRules::uploadError(
            is_int($file['error'] ?? null) ? $file['error'] : UPLOAD_ERR_NO_FILE,
            is_int($file['size'] ?? null) ? $file['size'] : 0,
            (int) $CFG_GLPI['document_max_size'] * 1024 * 1024
        );
        if ($error === null && (!is_string($path) || !is_uploaded_file($path))) {
            $error = EvidenceUploadRules::ERROR_FAILED;
        }
        if ($error !== null) {
            Session::addMessageAfterRedirect(htmlescape(ControlTest::uploadErrorMessage($error)), false, ERROR);

            return 0;
        }

        return ControlTest::createEvidenceDocument((string) $path, (string) ($file['name'] ?? ''), [
            'itemtype' => Nonconformity::class, 'items_id' => (int) $finding->getID(),
        ]);
    }

    /**
     * Lignes de l'onglet, avec les noms et les preuves lus par lots.
     *
     * @param list<array<string, mixed>> $actions
     * @return list<array<string, mixed>>
     */
    public static function decorate(array $actions, bool $findingOpen, string $today): array
    {
        $linked = (new LinkedItems())
            ->load(User::class, array_column($actions, 'users_id'))
            ->load(Document::class, array_column($actions, 'documents_id'));
        $types = self::types();
        $rows = [];
        foreach ($actions as $action) {
            $documentId = (int) $action['documents_id'];
            $document = null;
            if ($documentId > 0) {
                $readable = $linked->canRead(Document::class, $documentId);
                $document = [
                    'name' => $linked->linkName(Document::class, $documentId) ?: '#' . $documentId,
                    'url'  => $readable ? Document::getFormURLWithID($documentId) : '',
                ];
            }
            $rows[] = $action + [
                'type'     => $types[$action['action_type']] ?? $types[Rules::TYPE_CORRECTIVE],
                'status'   => RiskTreatmentAction::statusBadgeParts((string) $action['action_status']),
                'owner'    => $linked->userName((int) $action['users_id']),
                'document' => $document,
                'overdue'  => $findingOpen && $action['due_date'] !== null && $action['due_date'] < $today
                    && $action['action_status'] !== TreatmentPlanRules::STATUS_DONE,
            ];
        }

        return $rows;
    }

    /** Texte ramené à une ligne courte. */
    public static function excerpt(string $text, int $length = 120): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 3) . '...' : $text;
    }

    public static function history(int $findingId, string $message): void
    {
        Log::history(
            $findingId,
            Nonconformity::class,
            [0, '', mb_substr($message, 0, 255)],
            '',
            Log::HISTORY_LOG_SIMPLE_MESSAGE
        );
    }

    /**
     * Valeurs contrôlées, ou le message de refus. Un champ absent garde sa valeur.
     *
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $current
     * @return array<string, mixed>|string
     */
    private static function values(int $findingId, array $input, ?array $current): array|string
    {
        $read = static function (string $field, mixed $default = '') use ($input, $current): mixed {
            $value = $input[$field] ?? $current[$field] ?? $default;

            return is_scalar($value) ? $value : $default;
        };
        $description = trim((string) $read('description'));
        if ($description === '') {
            FormErrors::add('description', __('This field is required.', 'grcmanager'));

            return __('Describe the action. Nothing was saved.', 'grcmanager');
        }
        $due = trim((string) $read('due_date'));
        if ($due !== '' && ControlTestRules::normalizeDate($due) === null) {
            return __('The due date is not valid. Nothing was saved.', 'grcmanager');
        }
        $documentId = max(0, (int) $read('documents_id', 0));
        if (
            $documentId > 0 && $documentId !== (int) ($current['documents_id'] ?? 0)
            && (!Evidence::isDocumentLinked(Nonconformity::class, $findingId, $documentId)
                || !Evidence::canReadDocument($documentId))
        ) {
            return __('The evidence must be a document of this non-conformity. Nothing was saved.', 'grcmanager');
        }
        $status = TreatmentPlanRules::normalizeStatus((string) $read('action_status'));
        $completed = (string) ($current['completion_date'] ?? '');

        return [
            'action_type'     => Rules::normalizeType($read('action_type')),
            'description'     => $description,
            'users_id'        => max(0, (int) $read('users_id', 0)),
            'due_date'        => $due === '' ? null : $due,
            'action_status'   => $status,
            'completion_date' => $status === TreatmentPlanRules::STATUS_DONE
                ? ($completed ?: substr(Session::getCurrentTime(), 0, 10)) : null,
            'documents_id'    => $documentId,
        ];
    }

    /** Texte encore vide de la fiche que la nouvelle action de ce type va renseigner. */
    private static function fieldToFollow(Nonconformity $finding, string $type): string
    {
        $field = (string) array_search($type, Rules::SOURCES, true);
        $empty = trim((string) ($finding->fields[$field] ?? '')) === '';
        $followed = array_column(self::forFinding((int) $finding->getID()), 'source_field');

        return $empty && !in_array($field, $followed, true) ? $field : '';
    }

    /** @param array<string, mixed> $action */
    private static function summary(array $action): string
    {
        $owner = (int) $action['users_id'];

        return implode(', ', array_filter([
            self::excerpt((string) $action['description'], 100),
            self::types()[$action['action_type']]['label'] ?? '',
            RiskTreatmentAction::getStatuses()[$action['action_status']] ?? '',
            $owner > 0 ? (string) getUserName($owner) : '',
            (string) ($action['due_date'] ?? ''),
        ]));
    }

    private static function lockedMessage(): string
    {
        return __(
            'This non-conformity is verified: its actions no longer change. Reopen it first (status "In treatment").',
            'grcmanager'
        );
    }
}
