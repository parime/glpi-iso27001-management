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
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\AiResourceTables as Tables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiResourceLists as Lists;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiResourceRules as Rules;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules;
use Html;
use Log;
use Session;

/**
 * Issue #1892 : modèles (et leur version) et jeux de données (et leur usage) d'un système d'IA. Cadre placé
 * sous la fiche du système, sans onglet : la fiche en a déjà jusqu'à sept avec les obligations, les
 * évaluations d'impact et la formation.
 *
 * Lecture avec les droits du système ; un modèle ou un jeu de données que la personne ne peut pas lire
 * n'est ni nommé ni compté : une phrase dit seulement qu'il y en a. Écriture avec le droit de modifier le
 * système et de lire l'élément lié.
 */
final class AiSystemResource extends CommonGLPI
{
    private const SYSTEM_FK = 'plugin_grcmanager_aisystems_id';
    private const MODEL_FK = 'plugin_grcmanager_aimodels_id';
    private const VERSION_FK = 'plugin_grcmanager_aimodelversions_id';
    private const DATASET_FK = 'plugin_grcmanager_aidatasets_id';

    /** Mesures qui montrent ces registres : inventaire, vie privée, tests. */
    public const CONTROLS = ['A.5.9', 'A.5.34', 'A.8.29'];

    public static function getTypeName($nb = 0)
    {
        return __('AI models and datasets', 'grcmanager');
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/aisystemresource.form.php';
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * @param array<string, mixed> $where
     * @return list<array<string, mixed>>
     */
    private static function links(array $where): array
    {
        global $DB;

        return array_values(iterator_to_array(
            $DB->request(['FROM' => Tables::LINKS, 'WHERE' => $where, 'ORDER' => 'id']),
            false
        ));
    }

    /**
     * Modèles et jeux de données de chaque système, limités à ce que la personne peut lire.
     *
     * @param list<int> $systemIds
     * @return array<int, array{models: list<array<string, mixed>>, datasets: list<array<string, mixed>>,
     *     hidden_models: bool, hidden: bool}>
     */
    public static function forSystems(array $systemIds): array
    {
        $empty = ['models' => [], 'datasets' => [], 'hidden_models' => false, 'hidden' => false];
        $list = array_fill_keys($systemIds, $empty);
        $links = $systemIds === [] ? [] : self::links([self::SYSTEM_FK => $systemIds]);
        if ($links === []) {
            return $list;
        }
        $models = AiModel::rowsOf(['id' => self::idsOf($links, self::MODEL_FK)]);
        $datasets = AiDataset::rowsOf(['id' => self::idsOf($links, self::DATASET_FK)]);
        $gaps = AiDataset::gapTexts($datasets);
        $versions = array_column(AiModelVersion::describeAll(array_keys($models)), null, 'id');
        foreach ($links as $link) {
            $systemId = (int) $link[self::SYSTEM_FK];
            $modelId = (int) $link[self::MODEL_FK];
            $datasetId = (int) $link[self::DATASET_FK];
            if (isset($models[$modelId])) {
                $version = $versions[(int) $link[self::VERSION_FK]] ?? null;
                $list[$systemId]['models'][] = [
                    'link_id' => (int) $link['id'],
                    'name'    => (string) $models[$modelId]['name'],
                    'url'     => AiModelVersion::tabURL($modelId),
                    'version' => $version,
                ];
            } elseif (isset($datasets[$datasetId])) {
                $list[$systemId]['datasets'][] = [
                    'link_id' => (int) $link['id'],
                    'name'    => (string) $datasets[$datasetId]['name'],
                    'version' => (string) $datasets[$datasetId]['version'],
                    'url'     => AiDataset::getFormURLWithID($datasetId),
                    'purpose' => Lists::label(Lists::PURPOSES, (string) $link['purpose']),
                    'gaps'    => $gaps[$datasetId],
                ];
            } else {
                $list[$systemId]['hidden'] = true;
                $list[$systemId]['hidden_models'] = $list[$systemId]['hidden_models'] || $modelId > 0;
            }
        }

        return $list;
    }

    /**
     * @param list<array<string, mixed>> $links
     * @return list<int>
     */
    private static function idsOf(array $links, string $field): array
    {
        return array_values(array_unique(array_map(static fn (array $link): int => (int) $link[$field], $links)));
    }

    /** @return array<string, string> */
    private static function gapLabels(): array
    {
        return [
            Rules::GAP_NO_MODEL      => __('No model linked', 'grcmanager'),
            Rules::GAP_NO_VERSION    => __('Version of the model not stated', 'grcmanager'),
            Rules::GAP_NOT_VALIDATED => __('Version of the model not validated', 'grcmanager'),
        ];
    }

    /**
     * @param array{models: list<array<string, mixed>>, hidden_models: bool, ...} $resources
     * @return list<string>
     */
    private static function gapTexts(array $resources): array
    {
        $states = array_map(
            static fn (array $model): ?string => $model['version']['state_key'] ?? null,
            $resources['models']
        );

        return array_map(
            static fn (string $gap): string => self::gapLabels()[$gap],
            Rules::systemGaps($states, $resources['hidden_models'])
        );
    }

    /** Cadre sous la fiche d'un système (AiSystem::showForm()). */
    public static function showForSystem(AiSystem $system): void
    {
        $systemId = (int) $system->getID();
        if ($system->isNewItem() || !AiSystem::canView() || !$system->can($systemId, READ)) {
            return;
        }
        $resources = self::forSystems([$systemId])[$systemId];
        $canEdit = (bool) $system->can($systemId, UPDATE);
        $isRefused = $system->fields['status'] === AiSystemRules::STATUS_REFUSED;
        TemplateRenderer::getInstance()->display('@grcmanager/_ai_system_resources.html.twig', [
            'systems_id'    => $systemId,
            'resources'     => $resources,
            'gaps'          => $isRefused ? [] : self::gapTexts($resources),
            'can_edit'      => $canEdit,
            'action'        => self::getFormURL(),
            'model_choices' => $canEdit ? self::modelChoices() : [],
            'datasets'      => $canEdit ? array_map(
                static fn (array $row): string => trim($row['name'] . ' ' . $row['version']),
                AiDataset::rowsOf()
            ) : [],
            'purposes'      => $canEdit ? Lists::choices(Lists::PURPOSES) : [],
            'models_url'    => AiModel::getSearchURL(),
            'datasets_url'  => AiDataset::getSearchURL(),
        ]);
    }

    /**
     * Modèles lisibles et leurs versions en usage : « modèle:version », version 0 tant qu'elle n'est pas connue.
     *
     * @return array<string, array<string, string>> modèle => choix
     */
    private static function modelChoices(): array
    {
        $models = AiModel::rowsOf();
        $versions = [];
        foreach (AiModelVersion::describeAll(array_keys($models)) as $version) {
            if (!$version['retired']) {
                $versions[$version['model_id']][$version['model_id'] . ':' . $version['id']] = sprintf(
                    __('%1$s, version %2$s', 'grcmanager'),
                    (string) $models[$version['model_id']]['name'],
                    $version['name']
                );
            }
        }
        $choices = [];
        foreach ($models as $id => $model) {
            $choices[$model['name'] . ' (' . $id . ')'] = ($versions[$id] ?? []) + [
                $id . ':0' => sprintf(__('%s, version not known', 'grcmanager'), (string) $model['name']),
            ];
        }

        return $choices;
    }

    /**
     * Systèmes qui utilisent un modèle ou un jeu de données, limités à ceux que la personne peut lire.
     *
     * @param class-string $itemtype AiModel ou AiDataset
     * @return list<array{name: string, url: string, status: array<string, string>, detail: string}>
     */
    public static function usedBy(string $itemtype, int $id): array
    {
        $isModel = $itemtype === AiModel::class;
        $links = self::links([$isModel ? self::MODEL_FK : self::DATASET_FK => $id]);
        if ($links === []) {
            return [];
        }
        $systems = array_column(AiSystem::systems(['id' => self::idsOf($links, self::SYSTEM_FK)]), null, 'id');
        $versions = $isModel ? array_column(AiModelVersion::versions([$id]), 'name', 'id') : [];
        $rows = [];
        foreach ($links as $link) {
            $system = $systems[(int) $link[self::SYSTEM_FK]] ?? null;
            if ($system !== null) {
                $rows[] = [
                    'name'   => (string) $system['name'],
                    'url'    => AiSystem::getFormURLWithID((int) $system['id']),
                    'status' => AiSystem::statusBadge((string) $system['status']),
                    'detail' => $isModel
                        ? (string) ($versions[(int) $link[self::VERSION_FK]] ?? '')
                        : Lists::label(Lists::PURPOSES, (string) $link['purpose']),
                ];
            }
        }

        return $rows;
    }

    // ------------------------------------------------------------------ Écriture.

    /**
     * Traite un envoi du cadre : le droit de modifier le système, entité comprise, est vérifié ici.
     *
     * @param array<string, mixed> $post
     */
    public static function handle(array $post): int
    {
        $system = new AiSystem();
        $systemId = (int) ($post['systems_id'] ?? 0);
        $system->check($systemId, UPDATE);
        $done = match (true) {
            isset($post['add_model'])   => self::addModel($system, $post['model'] ?? ''),
            isset($post['add_dataset']) => self::addDataset(
                $system,
                (int) ($post['datasets_id'] ?? 0),
                $post['purpose'] ?? ''
            ),
            isset($post['remove'])      => self::remove($system, (int) ($post['links_id'] ?? 0)),
            default                     => false,
        };
        Session::addMessageAfterRedirect(
            htmlescape($done
                ? __('Saved.', 'grcmanager')
                : __('Nothing was changed: choose an item you can read that is not already linked.', 'grcmanager')),
            false,
            $done ? INFO : ERROR
        );

        return $systemId;
    }

    /** @param mixed $choice « modèle:version », version 0 si elle n'est pas connue */
    public static function addModel(AiSystem $system, mixed $choice): bool
    {
        if (!is_string($choice) || preg_match('/^(\d+):(\d+)$/', $choice, $match) !== 1) {
            return false;
        }
        [$modelId, $versionId] = [(int) $match[1], (int) $match[2]];
        $versions = array_column(AiModelVersion::versions([$modelId]), 'name', 'id');

        return ($versionId === 0 || isset($versions[$versionId]))
            && self::add($system, new AiModel(), $modelId, [
                self::MODEL_FK => $modelId, self::VERSION_FK => $versionId, self::DATASET_FK => 0, 'purpose' => '',
            ]);
    }

    public static function addDataset(AiSystem $system, int $datasetId, mixed $purpose): bool
    {
        $purpose = Lists::choose(Lists::PURPOSES, $purpose);

        return $purpose !== '' && self::add($system, new AiDataset(), $datasetId, [
            self::MODEL_FK => 0, self::VERSION_FK => 0, self::DATASET_FK => $datasetId, 'purpose' => $purpose,
        ]);
    }

    /** @param array<string, int|string> $fields */
    private static function add(AiSystem $system, CommonDBTM $item, int $id, array $fields): bool
    {
        global $DB;

        $fields[self::SYSTEM_FK] = (int) $system->getID();
        if ($id <= 0 || !$item->can($id, READ) || self::links($fields) !== []) {
            return false;
        }
        $DB->insert(Tables::LINKS, $fields + [
            'date_creation' => (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')),
        ]);
        self::note($system, $item instanceof AiModel
            ? __('AI model added', 'grcmanager') : __('AI dataset added', 'grcmanager'));

        return true;
    }

    /** Retire un lien du système, seulement si la personne peut lire l'élément lié. */
    public static function remove(AiSystem $system, int $linkId): bool
    {
        global $DB;

        $link = self::links(['id' => $linkId, self::SYSTEM_FK => (int) $system->getID()])[0] ?? null;
        if ($link === null) {
            return false;
        }
        $isModel = (int) $link[self::MODEL_FK] > 0;
        $item = $isModel ? new AiModel() : new AiDataset();
        if (!$item->can((int) $link[$isModel ? self::MODEL_FK : self::DATASET_FK], READ)) {
            return false;
        }
        $DB->delete(Tables::LINKS, ['id' => $linkId]);
        self::note($system, $isModel
            ? __('AI model removed', 'grcmanager') : __('AI dataset removed', 'grcmanager'));

        return true;
    }

    /** Historique du système, sans nommer l'élément : ses lecteurs ne peuvent pas tous le lire. */
    private static function note(AiSystem $system, string $message): void
    {
        Log::history((int) $system->getID(), AiSystem::class, [0, '', $message], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }

    /** Système supprimé définitivement : les modèles et jeux de données restent dans leur registre. */
    public static function forgetSystem(int $systemId): void
    {
        global $DB;

        $DB->delete(Tables::LINKS, [self::SYSTEM_FK => $systemId]);
    }

    /** Modèle ou jeu de données supprimé définitivement. */
    public static function forgetResource(string $itemtype, int $id): void
    {
        global $DB;

        $DB->delete(Tables::LINKS, [$itemtype === AiModel::class ? self::MODEL_FK : self::DATASET_FK => $id]);
    }

    /** Version supprimée : les systèmes gardent le modèle, sans version précisée. */
    public static function forgetVersion(int $versionId): void
    {
        global $DB;

        foreach (self::links([self::VERSION_FK => $versionId]) as $link) {
            $twin = self::links([
                self::SYSTEM_FK => $link[self::SYSTEM_FK], self::MODEL_FK => $link[self::MODEL_FK],
                self::VERSION_FK => 0,
            ]);
            if ($twin === []) {
                $DB->update(Tables::LINKS, [self::VERSION_FK => 0], ['id' => $link['id']]);
            } else {
                $DB->delete(Tables::LINKS, ['id' => $link['id']]);
            }
        }
    }

    // ------------------------------------------------------------------ Cohérence et preuve.

    /**
     * Contrôle de cohérence : systèmes approuvés sans modèle, sans version ou dont la version n'est pas validée ;
     * null sans le droit du registre.
     *
     * @return array{rows: list<array<string, mixed>>, details: array<int, string>}|null
     */
    public static function modelCheck(): ?array
    {
        if (!AiSystem::canView()) {
            return null;
        }
        $rows = AiSystem::systems(['status' => AiSystemRules::STATUS_APPROVED]);
        $details = [];
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        foreach (self::forSystems($ids) as $id => $resources) {
            $texts = self::gapTexts($resources);
            if ($texts !== []) {
                $details[$id] = implode(', ', $texts);
            }
        }

        return ['rows' => $rows, 'details' => $details];
    }

    /**
     * Preuve affichée sur une mesure : nombres seulement, sur ce que la personne peut lire. Null si la mesure n'est
     * pas concernée, sans droit, ou tant que rien n'est enregistré.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if (!in_array($code, self::CONTROLS, true) || !AiModel::canView()) {
            return null;
        }
        $models = AiModel::rowsOf();
        $datasets = AiDataset::rowsOf();
        if ($models === [] && $datasets === []) {
            return null;
        }
        $production = array_filter(
            AiModelVersion::describeAll(array_keys($models)),
            static fn (array $version): bool => $version['in_production']
        );

        return [
            'models'       => count($models),
            'production'   => count($production),
            'validated'    => count(array_filter($production, static fn (array $row): bool => $row['validated'])),
            'datasets'     => count($datasets),
            'complete'     => count(array_filter(
                AiDataset::gapsOf($datasets),
                static fn (array $gaps): bool => $gaps === []
            )),
            'date'         => (string) Html::convDate(date('Y-m-d')),
            'models_url'   => AiModel::getSearchURL(),
            'datasets_url' => AiDataset::getSearchURL(),
        ];
    }
}
