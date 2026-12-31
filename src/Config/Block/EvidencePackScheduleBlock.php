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
 * n'est ni montré ni modifiable.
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

        $status = EvidencePackRun::status();

        return ['pack_schedule' => [
            'reachable'        => $status !== null,
            'status'           => $status,
            'values'           => $status !== null ? EvidencePackRun::schedule() : [],
            'can_edit'         => $status !== null && EvidencePack::canGenerate(),
            'perimeters'       => EvidencePack::perimeterOptions(),
            'frequencies'      => EvidencePackRun::getFrequencies(),
            'min_keep'         => Rules::MIN_KEEP,
            'max_keep'         => Rules::MAX_KEEP,
            'notifications_on' => (bool) ($CFG_GLPI['use_notifications'] ?? false),
            'page_url'         => EvidencePack::getSearchURL(),
        ]];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_evidence_pack_schedule'])) {
            return false;
        }
        Session::checkRight(EvidencePack::RIGHTNAME, UPDATE);
        if (!EvidencePack::canGenerate() || !EvidencePackRun::scheduleIsReachable()) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
        $error = EvidencePackRun::saveSchedule([
            'is_active'   => $_POST['pack_schedule_active'] ?? 0,
            'entities_id' => $_POST['pack_schedule_entity'] ?? -1,
            'users_id'    => $_POST['pack_schedule_user'] ?? 0,
            'frequency'   => $_POST['pack_schedule_frequency'] ?? null,
            'keep_count'  => $_POST['pack_schedule_keep'] ?? null,
        ]);
        if ($error !== '') {
            Session::addMessageAfterRedirect(htmlescape(EvidencePackRun::errorMessage($error)), false, ERROR);
        } else {
            $schedule = EvidencePackRun::schedule();
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => ['evidence_pack_schedule' => $schedule],
            ]);
            Session::addMessageAfterRedirect(
                htmlescape(__('Scheduled generation of the evidence pack saved.', 'grcmanager'))
            );
        }
        Html::redirect(ConfigTabs::url('controls', self::ANCHOR));
    }
}
