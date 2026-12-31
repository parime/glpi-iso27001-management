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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\EvidencePack;
use GlpiPlugin\Grcmanager\EvidencePackRun;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidencePackScheduleRules as Rules;
use Html;
use Session;

/**
 * Issue #2013 : génération planifiée du dossier de preuves (désactivée par défaut), après la limite de
 * taille du dossier. Mêmes droits que ce bloc ; le réglage d'un périmètre hors des entités de la session
 * n'est ni montré ni modifiable. Issue #2021 : une planification par périmètre.
 */
final class EvidencePackScheduleBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-evidence-pack-schedule';

    public static function tab(): string
    {
        return 'controls';
    }

    public static function order(): int
    {
        return 61;
    }

    public static function after(): string
    {
        return 'EvidencePack';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_evidence_pack_schedule.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return EvidencePack::canView();
    }

    public static function data(): array
    {
        global $CFG_GLPI;

        $perimeters = EvidencePack::perimeterOptions();
        $schedules = array_map(
            static fn (array $schedule): array => $schedule + ['status' => EvidencePackRun::status($schedule)],
            EvidencePackRun::reachableSchedules()
        );

        return ['pack_schedule' => [
            'schedules'        => $schedules,
            'active_count'     => count(array_filter(array_column($schedules, 'is_active'))),
            'can_edit'         => EvidencePack::canGenerate(),
            'perimeters'       => $perimeters,
            'free_perimeters'  => array_diff_key($perimeters, array_column($schedules, 'id', 'entities_id')),
            'frequencies'      => EvidencePackRun::getFrequencies(),
            'default_frequency' => Rules::FREQUENCY_MONTHLY,
            'default_keep'     => Rules::DEFAULT_KEEP,
            'min_keep'         => Rules::MIN_KEEP,
            'max_keep'         => Rules::MAX_KEEP,
            'notifications_on' => (bool) ($CFG_GLPI['use_notifications'] ?? false),
        ]];
    }

    public static function handle(): bool
    {
        $delete = isset($_POST['delete_evidence_pack_schedule']);
        if (!$delete && !isset($_POST['save_evidence_pack_schedule'])) {
            return false;
        }
        Session::checkRight(EvidencePack::RIGHTNAME, UPDATE);
        $id = (int) ($_POST['pack_schedule_id'] ?? 0);
        $before = EvidencePackRun::reachableSchedule($id);
        if (!EvidencePack::canGenerate() || ($before === null && ($delete || $id !== 0))) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
        $error = '';
        if ($delete) {
            EvidencePackRun::deleteSchedule($id);
        } else {
            $error = EvidencePackRun::saveSchedule([
                'is_active'   => $_POST['pack_schedule_active'] ?? 0,
                'entities_id' => $_POST['pack_schedule_entity'] ?? -1,
                'users_id'    => $_POST['pack_schedule_user'] ?? 0,
                'frequency'   => $_POST['pack_schedule_frequency'] ?? null,
                'keep_count'  => $_POST['pack_schedule_keep'] ?? null,
            ], $id);
        }
        if ($error !== '') {
            Session::addMessageAfterRedirect(htmlescape(EvidencePackRun::errorMessage($error)), false, ERROR);
        } else {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => [
                'evidence_pack_schedule' => $delete
                    ? ['removed' => $before]
                    : EvidencePackRun::scheduleOf((int) ($_POST['pack_schedule_entity'] ?? -1)),
            ]]);
            Session::addMessageAfterRedirect(htmlescape($delete
                ? __('Perimeter removed from the scheduled generation. Its packs are kept.', 'grcmanager')
                : __('Scheduled generation of the evidence pack saved.', 'grcmanager')));
        }
        Html::redirect(ConfigTabs::url('controls', self::ANCHOR));
    }
}
