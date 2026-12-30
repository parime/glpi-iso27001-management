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
use GlpiPlugin\Grcmanager\Compat\Base\BusinessDataProcessBase;
use GlpiPlugin\Grcmanager\Install\BusinessDataTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Continuity\BusinessDataRules as Rules;
use Log;
use Session;

/**
 * Issue #1329 : donnée métier utilisée par un processus métier, avec son usage (création,
 * modification, lecture). Le lien se gère des deux côtés : onglet « Processus métier » de la donnée,
 * onglet « Données métier » du processus.
 *
 * Ajouter ou retirer un lien exige de pouvoir modifier la donnée ou le processus (droit de la
 * continuité et entité) et de pouvoir lire l'autre. Une donnée ou un processus que la personne ne
 * peut pas lire n'est jamais nommé : il est seulement compté.
 */
class BusinessDataProcess extends BusinessDataProcessBase
{
    public const RIGHTNAME = Installer::CONTINUITY_RIGHT;

    public const DATA_FIELD = 'plugin_grcmanager_businessdatas_id';
    public const PROCESS_FIELD = 'plugin_grcmanager_businessprocesses_id';

    public static function getTable($classname = null)
    {
        return BusinessDataTables::PROCESSES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Business data usage', 'Business data usages', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return BusinessData::getIcon();
    }

    /**
     * @return array<string, string>
     */
    public static function getUsages(): array
    {
        return [
            Rules::USAGE_CREATE => __('Creates it', 'grcmanager'),
            Rules::USAGE_UPDATE => __('Updates it', 'grcmanager'),
            Rules::USAGE_READ   => __('Reads it', 'grcmanager'),
        ];
    }

    /**
     * Badge d'un usage : couleur et icône.
     *
     * @return array{label: string, class: string, icon: string}
     */
    public static function usageStyle(string $usage): array
    {
        $usage = Rules::normalizeUsage($usage);
        $label = self::getUsages()[$usage];

        [$class, $icon] = match ($usage) {
            Rules::USAGE_CREATE => ['bg-blue-subtle text-blue-emphasis', 'ti-plus'],
            Rules::USAGE_UPDATE => ['bg-orange-subtle text-orange-emphasis', 'ti-pencil'],
            default             => ['bg-secondary-subtle text-secondary-emphasis', 'ti-eye'],
        };

        return ['label' => $label, 'class' => $class, 'icon' => $icon];
    }

    /**
     * Processus lisibles qui utilisent la donnée, avec le RPO qu'ils lui imposent.
     *
     * @return array{processes: list<array<string, mixed>>, required: array{rpo: int, from: string},
     *     hidden: int}
     */
    public static function processesForData(BusinessData $data): array
    {
        $durations = BusinessProcess::getDurationOptions();
        $process = new BusinessProcess();
        $rows = [];
        $hidden = 0;
        foreach ((new self())->find([self::DATA_FIELD => (int) $data->getID()]) as $link) {
            if (!$process->getFromDB((int) $link[self::PROCESS_FIELD]) || !$process->can($process->getID(), READ)) {
                $hidden++;
                continue;
            }
            $usage = Rules::normalizeUsage($link['data_usage']);
            $rows[(int) $link['id']] = [
                'link_id' => (int) $link['id'],
                'name'    => (string) $process->fields['name'],
                'url'     => $process->getLinkURL(),
                'usage'   => $usage,
                'style'   => self::usageStyle($usage),
                'comment' => (string) $link['comment'],
                'rpo'     => (int) $process->fields['rpo_hours'],
                'rto'     => (int) $process->fields['rto_hours'],
                'rpo_label' => $durations[(int) $process->fields['rpo_hours']] ?? '',
                'rto_label' => $durations[(int) $process->fields['rto_hours']] ?? '',
            ];
        }
        $required = Rules::requiredRpo($rows);
        usort($rows, static fn (array $a, array $b): int => [
            array_search($a['usage'], Rules::USAGES, true), $a['name'],
        ] <=> [array_search($b['usage'], Rules::USAGES, true), $b['name']]);

        return [
            'processes' => $rows,
            'required'  => [
                'rpo'  => $required['rpo'],
                'from' => $required['from'] !== null ? self::nameOf($rows, (int) $required['from']) : '',
            ],
            'hidden'    => $hidden,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private static function nameOf(array $rows, int $linkId): string
    {
        foreach ($rows as $row) {
            if ($row['link_id'] === $linkId) {
                return (string) $row['name'];
            }
        }

        return '';
    }

    /**
     * Données lisibles utilisées par le processus.
     *
     * @return array{data: list<array<string, mixed>>, hidden: int}
     */
    public static function dataForProcess(BusinessProcess $process): array
    {
        $durations = BusinessProcess::getDurationOptions();
        $data = new BusinessData();
        $rows = [];
        $hidden = 0;
        foreach ((new self())->find([self::PROCESS_FIELD => (int) $process->getID()]) as $link) {
            if (!$data->getFromDB((int) $link[self::DATA_FIELD]) || !$data->can($data->getID(), READ)) {
                $hidden++;
                continue;
            }
            $usage = Rules::normalizeUsage($link['data_usage']);
            $rpo = (int) $data->fields['rpo_hours'];
            $rows[] = [
                'link_id'  => (int) $link['id'],
                'name'     => (string) $data->fields['name'],
                'url'      => $data->getLinkURL(),
                'usage'    => $usage,
                'style'    => self::usageStyle($usage),
                'comment'  => (string) $link['comment'],
                'confidentiality' => (string) $data->fields['confidentiality'],
                'integrity'       => (string) $data->fields['integrity'],
                'availability'    => (string) $data->fields['availability'],
                'personal' => (int) $data->fields['is_personal_data'] === 1,
                'rpo_label' => $durations[$rpo] ?? '',
                // La donnée tolère plus de perte que ce processus qui l'écrit.
                'too_loose' => Rules::writes($usage)
                    && Rules::dataRpoTooLoose($rpo, (int) $process->fields['rpo_hours']),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return ['data' => $rows, 'hidden' => $hidden];
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || $item->isNewItem() || !BusinessData::canView()) {
            return '';
        }
        if ($item instanceof BusinessData) {
            return self::createTabEntry(
                BusinessProcess::getTypeName(Session::getPluralNumber()),
                countElementsInTable(self::getTable(), [self::DATA_FIELD => $item->getID()]),
                $item::class,
                BusinessProcess::getIcon()
            );
        }
        if ($item instanceof BusinessProcess) {
            return self::createTabEntry(
                BusinessData::getTypeName(Session::getPluralNumber()),
                countElementsInTable(self::getTable(), [self::PROCESS_FIELD => $item->getID()]),
                $item::class,
                BusinessData::getIcon()
            );
        }

        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : droits revérifiés.
        if (
            !$item instanceof CommonDBTM || $item->isNewItem() || !BusinessData::canView()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        $renderer = TemplateRenderer::getInstance();
        if ($item instanceof BusinessData) {
            $analysis = self::processesForData($item);
            $rpo = (int) $item->fields['rpo_hours'];
            $renderer->display('@grcmanager/tabs/business_data_processes.html.twig', [
                'item'      => $item,
                'analysis'  => $analysis,
                'usages'    => self::getUsages(),
                'durations' => BusinessProcess::getDurationOptions(),
                'too_loose' => Rules::dataRpoTooLoose($rpo, $analysis['required']['rpo']),
                'can_edit'  => $item->can($item->getID(), UPDATE),
                'form_url'  => self::getFormURL(),
                'used'      => array_map(
                    'intval',
                    array_column((new self())->find([self::DATA_FIELD => (int) $item->getID()]), self::PROCESS_FIELD)
                ),
            ]);

            return true;
        }
        if ($item instanceof BusinessProcess) {
            $renderer->display('@grcmanager/tabs/business_process_data.html.twig', [
                'item'     => $item,
                'analysis' => self::dataForProcess($item),
                'usages'   => self::getUsages(),
                'levels'   => AssetClassification::getLevels(),
                'can_edit' => $item->can($item->getID(), UPDATE),
                'form_url' => self::getFormURL(),
                'new_url'  => BusinessData::canCreate() ? BusinessData::getFormURL() : '',
                'used'     => array_map(
                    'intval',
                    array_column((new self())->find([self::PROCESS_FIELD => (int) $item->getID()]), self::DATA_FIELD)
                ),
            ]);

            return true;
        }

        return false;
    }

    /**
     * La personne peut-elle gérer ce lien ? Elle modifie la donnée ou le processus, et lit l'autre.
     */
    public static function canManage(int $dataId, int $processId): bool
    {
        $data = new BusinessData();
        $process = new BusinessProcess();
        if (
            !$data->getFromDB($dataId) || !$data->can($data->getID(), READ)
            || !$process->getFromDB($processId) || !$process->can($process->getID(), READ)
        ) {
            return false;
        }

        return (bool) $data->can($data->getID(), UPDATE) || (bool) $process->can($process->getID(), UPDATE);
    }

    public function prepareInputForAdd($input)
    {
        $dataId = (int) ($input[self::DATA_FIELD] ?? 0);
        $processId = (int) ($input[self::PROCESS_FIELD] ?? 0);
        if ($dataId <= 0 || $processId <= 0) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Choose the business data and the business process to link.', 'grcmanager')),
                false,
                ERROR
            );

            return false;
        }
        if (!self::canManage($dataId, $processId)) {
            return false;
        }
        $existing = [self::DATA_FIELD => $dataId, self::PROCESS_FIELD => $processId];
        if (countElementsInTable(self::getTable(), $existing) > 0) {
            Session::addMessageAfterRedirect(
                htmlescape(__('This business data is already linked to the process.', 'grcmanager')),
                false,
                WARNING
            );

            return false;
        }

        return $existing + [
            'data_usage' => Rules::normalizeUsage($input['data_usage'] ?? ''),
            'comment'    => mb_substr(trim((string) ($input['comment'] ?? '')), 0, 255),
        ];
    }

    public function prepareInputForUpdate($input)
    {
        // Seuls l'usage et le commentaire changent : la donnée et le processus restent ceux du lien.
        $clean = ['id' => (int) ($input['id'] ?? 0)];
        if (array_key_exists('data_usage', $input)) {
            $clean['data_usage'] = Rules::normalizeUsage($input['data_usage']);
        }
        if (array_key_exists('comment', $input)) {
            $clean['comment'] = mb_substr(trim((string) $input['comment']), 0, 255);
        }

        return $clean;
    }

    public function post_addItem()
    {
        $this->history(Log::HISTORY_ADD_SUBITEM);
    }

    public function post_purgeItem()
    {
        $this->history(Log::HISTORY_DELETE_SUBITEM);
    }

    /**
     * Historique des deux fiches : la donnée et le processus.
     */
    private function history(int $action): void
    {
        $sides = [
            [BusinessData::class, self::DATA_FIELD, BusinessProcess::getTypeName(1), self::PROCESS_FIELD],
            [BusinessProcess::class, self::PROCESS_FIELD, BusinessData::getTypeName(1), self::DATA_FIELD],
        ];
        foreach ($sides as [$itemtype, $field, $otherLabel, $otherField]) {
            $label = sprintf('%s #%d', $otherLabel, (int) $this->fields[$otherField]);
            Log::history(
                (int) $this->fields[$field],
                $itemtype,
                $action === Log::HISTORY_ADD_SUBITEM ? [0, '', $label] : [0, $label, ''],
                self::class,
                $action
            );
        }
    }

    /**
     * Un processus supprimé définitivement n'utilise plus aucune donnée.
     */
    public static function forgetProcess(int $processId): void
    {
        (new self())->deleteByCriteria([self::PROCESS_FIELD => $processId]);
    }
}
