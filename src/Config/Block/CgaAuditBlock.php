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
use GlpiPlugin\Grcmanager\CgaAuditEvidence;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Control\CgaAuditRules;
use Html;
use Session;

/**
 * Issue #1908 : audit de configuration de Configuration GLPI Auto comme preuve : activation, durée
 * de validité et correspondance entre ses contrôles et les mesures de l'Annexe A. Le cadre n'existe
 * que si le plugin est actif et garde ses audits.
 */
final class CgaAuditBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-cga-audit-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 89;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_cga_audit.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return parent::canView() && CgaAuditEvidence::isAvailable();
    }

    public static function data(): array
    {
        return ['cga' => CgaAuditEvidence::configData()];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_cga_audit']) && !isset($_POST['reset_cga_audit_mapping'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if (CgaAuditEvidence::isAvailable()) {
            $before = CgaAuditEvidence::settings();
            $after = CgaAuditEvidence::saveSettings(self::input($_POST, $before));
            if ($after !== $before) {
                AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                    'changes' => [CgaAuditEvidence::SETTINGS_KEY => $after],
                ]);
            }
            Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        }
        Html::redirect(ConfigTabs::url('connectors', self::ANCHOR));
    }

    /**
     * Réglages demandés par le formulaire. Un contrôle affiché dont toutes les mesures ont été
     * retirées n'envoie rien : « cga_checks » donne la liste des contrôles affichés.
     *
     * @param array<string, mixed> $post
     * @param array{enabled: bool, max_age_days: int, mapping: array<string, list<string>>} $before
     * @return array{enabled: bool, max_age_days: int, mapping: array<string, list<string>>}
     */
    public static function input(array $post, array $before): array
    {
        if (isset($post['reset_cga_audit_mapping'])) {
            return ['mapping' => []] + $before;
        }
        $sent = is_array($post['cga_mapping'] ?? null) ? $post['cga_mapping'] : [];
        $mapping = $before['mapping'];
        foreach (is_array($post['cga_checks'] ?? null) ? $post['cga_checks'] : [] as $key) {
            if (is_string($key)) {
                $mapping[$key] = $sent[$key] ?? [];
            }
        }

        return [
            'enabled'      => !empty($post['cga_enabled']),
            'max_age_days' => CgaAuditRules::maxAge($post['cga_max_age_days'] ?? null),
            'mapping'      => CgaAuditRules::cleanMapping($mapping),
        ];
    }
}
