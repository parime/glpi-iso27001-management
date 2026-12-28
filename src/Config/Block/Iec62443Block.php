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
use GlpiPlugin\Grcmanager\Iec62443Requirement;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Iec62443\Iec62443Rules as Rules;
use Html;
use Session;

/**
 * Issue #1871 : volets de l'IEC 62443 suivis par chaque entité GLPI et niveau de sécurité visé. Affiché
 * quand le référentiel est coché.
 */
final class Iec62443Block extends ConfigBlock
{
    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 76;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_iec62443.html.twig';
    }

    public static function anchors(): array
    {
        return [Rules::CONFIG_ANCHOR];
    }

    public static function data(): array
    {
        $rows = Iec62443Requirement::isFrameworkEnabled() ? Iec62443Requirement::configRows() : null;

        return [
            'iec62443_rows'   => $rows === null ? null : array_map(static fn (array $row): array => $row + [
                'program' => Rules::hasProgram($row['category']),
                'target'  => Rules::targetOf($row['category']),
            ], $rows),
            'iec62443_levels' => Iec62443Requirement::levelLabels(),
        ];
    }

    /**
     * Volets et niveau visé de chaque entité, qui créent son registre. Seules les entités de la session
     * sont modifiables ; rien n'est supprimé.
     */
    public static function handle(): bool
    {
        if (!isset($_POST['update_iec62443_entities'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);

        $changes = self::save((array) ($_POST['iec62443_target'] ?? []), (array) ($_POST['iec62443_program'] ?? []));
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
            Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        }
        Html::back(); // never : redirige vers l'onglet
    }

    /**
     * @param array<mixed> $targets entité => niveau visé, 0 sans la 3-3 (une clé par entité affichée)
     * @param array<mixed> $programs entité => case cochée du programme (2-1)
     * @return array<string, string> réglages modifiés
     */
    public static function save(array $targets, array $programs): array
    {
        $changes = [];
        foreach ($targets as $entityId => $target) {
            $entityId = (int) $entityId;
            $scope = Rules::scope(!empty($programs[$entityId]), is_numeric($target) ? (int) $target : 0);
            if (
                Session::haveAccessToEntity($entityId)
                && $scope !== Iec62443Requirement::categoryOf($entityId)
            ) {
                Iec62443Requirement::setCategory($entityId, $scope);
                $changes['iec62443_' . $entityId] = $scope;
            }
        }

        return $changes;
    }
}
