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

use CommonGLPI;
use Document;
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\AiResourceTables as Tables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiResourceRules as Rules;
use Html;
use Session;

/**
 * Issue #1892 : onglet « Versions et validations » d'un modèle d'IA (AiModel), avec ses droits et son entité.
 *
 * Une vérification ou une validation s'ajoute et ne se modifie ni ne se supprime : aucune méthode ne le
 * fait, et les deux tables ne sont pas des objets GLPI (rien par l'API ni les actions en masse). Pour
 * corriger, on en ajoute une nouvelle : la plus récente compte. Dès la première, le nom et le contenu de
 * la version sont figés ; seules ses dates d'utilisation changent encore.
 */
final class AiModelVersion extends CommonGLPI
{
    private const MODEL_FK = 'plugin_grcmanager_aimodels_id';
    private const VERSION_FK = 'plugin_grcmanager_aimodelversions_id';

    public static function getTypeName($nb = 0)
    {
        return __('Versions and validations', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-versions';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/aimodelversion.form.php';
    }

    public static function tabURL(int $modelId): string
    {
        return TabLink::forItem(AiModel::class, $modelId, self::class);
    }

    /** @return string */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof AiModel || $item->isNewItem() || !AiModel::canView()) {
            return '';
        }
        $count = $_SESSION['glpishow_count_on_tabs'] ? count(self::versions([(int) $item->getID()])) : 0;

        return self::createTabEntry(self::getTypeName(), $count, $item::class, self::getIcon());
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof AiModel || !AiModel::canView() || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        PageHelp::show('aimodelversion');
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/ai_model_versions.html.twig', [
            'model'         => $item,
            'versions'      => self::describeAll([(int) $item->getID()]),
            'can_edit'      => (bool) $item->can((int) $item->getID(), UPDATE),
            'kinds'         => self::kindLabels(),
            'results'       => self::resultLabels(),
            'documents'     => [0 => Dropdown::EMPTY_VALUE] + self::documentsOf((int) $item->getID()),
            'documents_url' => TabLink::forItem(AiModel::class, (int) $item->getID(), Document_Item::class),
            'today'         => date('Y-m-d'),
            'action'        => self::getFormURL(),
        ]);

        return true;
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    public static function kindLabels(): array
    {
        return [
            Rules::KIND_VALIDATION   => __('Validation: fits the intended use', 'grcmanager'),
            Rules::KIND_VERIFICATION => __('Verification: matches the requirements', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function resultLabels(): array
    {
        return [
            Rules::RESULT_PASSED   => __('Favourable', 'grcmanager'),
            Rules::RESULT_RESERVED => __('Favourable with reservations', 'grcmanager'),
            Rules::RESULT_FAILED   => __('Unfavourable', 'grcmanager'),
        ];
    }

    /** @return array{label: string, class: string, icon: string} */
    public static function stateBadge(string $state): array
    {
        [$label, $color, $icon] = match ($state) {
            Rules::RESULT_PASSED   => [__('Validated', 'grcmanager'), 'green', 'ti-circle-check'],
            Rules::RESULT_RESERVED => [__('Validated with reservations', 'grcmanager'), 'yellow', 'ti-alert-circle'],
            Rules::RESULT_FAILED   => [__('Unfavourable result', 'grcmanager'), 'red', 'ti-circle-x'],
            default                => [__('Not validated', 'grcmanager'), 'orange', 'ti-hourglass'],
        };

        return ['label' => $label, 'class' => "bg-{$color}-subtle text-{$color}-emphasis", 'icon' => $icon];
    }

    /** @return array{label: string, class: string, icon: string} */
    public static function productionBadge(): array
    {
        return ['label' => __('In production', 'grcmanager'), 'class' => 'bg-blue-subtle text-blue-emphasis',
            'icon' => 'ti-player-play'];
    }

    private static function errorMessage(string $error): string
    {
        return match ($error) {
            Rules::ERROR_VERSION   => __('Give the name or number of the version.', 'grcmanager'),
            Rules::ERROR_DUPLICATE => __('This model already has this version.', 'grcmanager'),
            Rules::ERROR_DATE      => __('Give a valid date. A result cannot be dated in the future.', 'grcmanager'),
            Rules::ERROR_ORDER     => __('The end of use cannot come before the start of production.', 'grcmanager'),
            Rules::ERROR_CRITERIA  => __('Say what was checked: the criteria are required.', 'grcmanager'),
            Rules::ERROR_COMMENT   => __('Explain the reservations or the unfavourable result.', 'grcmanager'),
            default                => __('Choose the type and the result.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Versions des modèles donnés, les plus récentes d'abord. L'appelant a vérifié le droit de les lire.
     *
     * @param list<int> $modelIds
     * @return list<array<string, mixed>>
     */
    public static function versions(array $modelIds): array
    {
        global $DB;

        return $modelIds === [] ? [] : array_values(iterator_to_array($DB->request([
            'FROM'  => Tables::VERSIONS,
            'WHERE' => [self::MODEL_FK => $modelIds],
            'ORDER' => ['date_creation DESC', 'id DESC'],
        ]), false));
    }

    /**
     * Vérifications et validations des versions données, les plus récentes d'abord.
     *
     * @param list<int> $versionIds
     * @return array<int, list<array<string, mixed>>> version => lignes
     */
    private static function records(array $versionIds): array
    {
        global $DB;

        $records = [];
        if ($versionIds !== []) {
            foreach (
                $DB->request([
                    'FROM'  => Tables::RECORDS,
                    'WHERE' => [self::VERSION_FK => $versionIds],
                    'ORDER' => ['date_done DESC', 'id DESC'],
                ]) as $row
            ) {
                $records[(int) $row[self::VERSION_FK]][] = $row;
            }
        }

        return $records;
    }

    /**
     * Versions mises en forme : état, dates, vérifications et validations.
     *
     * @param list<int> $modelIds
     * @return list<array<string, mixed>>
     */
    public static function describeAll(array $modelIds): array
    {
        $today = date('Y-m-d');
        $versions = self::versions($modelIds);
        $records = self::records(array_map(static fn (array $row): int => (int) $row['id'], $versions));
        $list = [];
        foreach ($versions as $row) {
            $own = $records[(int) $row['id']] ?? [];
            $state = Rules::state($own);
            $list[] = [
                'id'              => (int) $row['id'],
                'model_id'        => (int) $row[self::MODEL_FK],
                'name'            => (string) $row['name'],
                'changes'         => (string) $row['changes'],
                'date_production' => Rules::date($row['date_production']),
                'date_end'        => Rules::date($row['date_end']),
                'in_production'   => Rules::isInProduction($row, $today),
                'retired'         => Rules::isRetired($row, $today),
                'state_key'       => $state,
                'state'           => self::stateBadge($state),
                'validated'       => Rules::isValidated($state),
                'records'         => array_map(self::describeRecord(...), $own),
            ];
        }

        return $list;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function describeRecord(array $row): array
    {
        $result = Rules::choice($row['result'], Rules::RESULTS, Rules::RESULT_FAILED);

        return [
            'kind'      => self::kindLabels()[Rules::choice($row['kind'], Rules::KINDS, Rules::KIND_VERIFICATION)],
            'criteria'  => (string) $row['criteria'],
            'result'    => ['label' => self::resultLabels()[$result]] + self::stateBadge($result),
            'comment'   => (string) $row['comment'],
            'signature' => sprintf(
                __('%1$s, on %2$s', 'grcmanager'),
                (int) $row['users_id'] > 0 ? (string) getUserName((int) $row['users_id']) : '-',
                (string) Html::convDate($row['date_done'])
            ),
            'recorded'  => (string) Html::convDateTime($row['date_creation']),
            'document'  => self::describeDocument((int) $row['documents_id'], (string) $row['document_sha1']),
        ];
    }

    /**
     * Preuve jointe, nommée seulement si la personne peut la lire ; « modifié » si le fichier n'est plus celui
     * de la date du résultat.
     *
     * @return array{state: string, name: string, url: string}|null
     */
    private static function describeDocument(int $id, string $sha1): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $document = new Document();
        if (!$document->getFromDB($id)) {
            return ['state' => 'deleted', 'name' => '', 'url' => ''];
        }
        if (!Document::canView() || !$document->can($id, READ)) {
            return ['state' => 'hidden', 'name' => '', 'url' => ''];
        }

        return [
            'state' => (string) $document->fields['sha1sum'] === $sha1 ? 'ok' : 'changed',
            'name'  => (string) $document->fields['name'],
            'url'   => Document::getFormURLWithID($id),
        ];
    }

    /**
     * Documents joints au modèle que la personne peut lire, proposés comme preuve.
     *
     * @return array<int, string>
     */
    private static function documentsOf(int $modelId): array
    {
        $documents = [];
        if (Document::canView()) {
            foreach ((new Document_Item())->find(['itemtype' => AiModel::class, 'items_id' => $modelId]) as $link) {
                $id = (int) $link['documents_id'];
                $document = new Document();
                if ($document->can($id, READ)) {
                    $documents[$id] = (string) $document->fields['name'];
                }
            }
        }
        asort($documents);

        return $documents;
    }

    public static function hasRecords(int $modelId): bool
    {
        return self::records(array_map(
            static fn (array $row): int => (int) $row['id'],
            self::versions([$modelId])
        )) !== [];
    }

    // ------------------------------------------------------------------ Écriture (droit vérifié par l'appelant).

    /**
     * Traite un envoi de l'onglet : le droit de modifier le modèle, entité comprise, est vérifié ici.
     *
     * @param array<string, mixed> $post
     */
    public static function handle(array $post): int
    {
        $model = new AiModel();
        $modelId = (int) ($post['models_id'] ?? 0);
        $model->check($modelId, UPDATE);
        $versionId = (int) ($post['versions_id'] ?? 0);
        $error = match (true) {
            isset($post['add_version'])    => self::saveVersion($model, 0, $post),
            isset($post['update_version']) => self::saveVersion($model, $versionId, $post),
            isset($post['delete_version']) => self::deleteVersion($model, $versionId),
            isset($post['add_validation']) => self::addRecord($model, $versionId, $post),
            default                        => null,
        };
        Session::addMessageAfterRedirect(
            htmlescape($error ?? __('Saved.', 'grcmanager')),
            false,
            $error === null ? INFO : ERROR
        );

        return $modelId;
    }

    /** @return array<string, mixed>|null version du modèle, null si elle n'est pas à lui */
    private static function versionOf(AiModel $model, int $versionId): ?array
    {
        foreach (self::versions([(int) $model->getID()]) as $row) {
            if ((int) $row['id'] === $versionId) {
                return $row;
            }
        }

        return null;
    }

    private static function notFound(): string
    {
        return __('This version no longer exists.', 'grcmanager');
    }

    private static function now(): string
    {
        return (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
    }

    /**
     * Ajoute ($versionId = 0) ou modifie une version. Null si c'est fait, sinon le message du refus.
     *
     * @param array<string, mixed> $input
     */
    public static function saveVersion(AiModel $model, int $versionId, array $input): ?string
    {
        global $DB;

        $current = $versionId > 0 ? self::versionOf($model, $versionId) : null;
        if ($versionId > 0 && $current === null) {
            return self::notFound();
        }
        $isFrozen = $current !== null && self::records([$versionId]) !== [];
        if ($isFrozen) {
            $input = ['name' => $current['name'], 'changes' => $current['changes']] + $input;
        }
        $others = [];
        foreach (self::versions([(int) $model->getID()]) as $row) {
            if ((int) $row['id'] !== $versionId) {
                $others[] = (string) $row['name'];
            }
        }
        $fields = Rules::version($input, $others);
        if (is_string($fields)) {
            return self::errorMessage($fields);
        }
        if ($current === null) {
            $DB->insert(Tables::VERSIONS, $fields + [
                self::MODEL_FK  => (int) $model->getID(),
                'date_creation' => self::now(),
                'date_mod'      => self::now(),
            ]);
        } else {
            $DB->update(Tables::VERSIONS, $fields + ['date_mod' => self::now()], ['id' => $versionId]);
        }
        $model->note(sprintf(
            __('Version %1$s: in production from %2$s, end of use %3$s', 'grcmanager'),
            $fields['name'],
            $fields['date_production'] ?? '-',
            $fields['date_end'] ?? '-'
        ));

        return null;
    }

    /** Supprime une version sans vérification ni validation ; les systèmes qui la citaient n'ont plus de version. */
    public static function deleteVersion(AiModel $model, int $versionId): ?string
    {
        global $DB;

        $current = self::versionOf($model, $versionId);
        if ($current === null) {
            return self::notFound();
        }
        if (self::records([$versionId]) !== []) {
            return __(
                'This version has recorded verifications or validations: they are kept. Give it an end of use date '
                    . 'instead.',
                'grcmanager'
            );
        }
        AiSystemResource::forgetVersion($versionId);
        $DB->delete(Tables::VERSIONS, ['id' => $versionId]);
        $model->note(sprintf(__('Version %s deleted', 'grcmanager'), (string) $current['name']));

        return null;
    }

    /**
     * Enregistre une vérification ou une validation au nom de la personne connectée. Null si c'est fait, sinon
     * le message du refus.
     *
     * @param array<string, mixed> $input
     */
    public static function addRecord(AiModel $model, int $versionId, array $input): ?string
    {
        global $DB;

        $version = self::versionOf($model, $versionId);
        if ($version === null) {
            return self::notFound();
        }
        $fields = Rules::record($input, date('Y-m-d'));
        if (is_string($fields)) {
            return self::errorMessage($fields);
        }
        $documentId = max(0, (int) ($input['documents_id'] ?? 0));
        $sha1 = '';
        if ($documentId > 0) {
            if (!isset(self::documentsOf((int) $model->getID())[$documentId])) {
                return __('Choose a document attached to this model.', 'grcmanager');
            }
            $sha1 = (string) (Document::getById($documentId)->fields['sha1sum'] ?? '');
        }
        $DB->insert(Tables::RECORDS, $fields + [
            self::VERSION_FK => $versionId,
            'documents_id'   => $documentId,
            'document_sha1'  => $sha1,
            'users_id'       => (int) Session::getLoginUserID(),
            'date_creation'  => self::now(),
        ]);
        $model->note(sprintf(
            __('Version %1$s: %2$s, %3$s', 'grcmanager'),
            (string) $version['name'],
            self::kindLabels()[$fields['kind']],
            self::resultLabels()[$fields['result']]
        ));
        AuditLog::record('update', AiModel::class, (int) $model->getID());

        return null;
    }

    /** Versions d'un modèle supprimé : AiModel refuse la suppression s'il a des vérifications ou validations. */
    public static function forgetModel(int $modelId): void
    {
        global $DB;

        $DB->delete(Tables::VERSIONS, [self::MODEL_FK => $modelId]);
    }
}
