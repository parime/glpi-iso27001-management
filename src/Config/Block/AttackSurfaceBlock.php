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

use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\ExternalAttackSurface;
use GlpiPlugin\Grcmanager\Install\Installer;
use Session;

/**
 * Issue #856 : surface d'attaque externe passive. Interrupteur de la recherche dans les journaux de
 * transparence des certificats (désactivée par défaut : requêtes HTTPS sortantes vers crt.sh),
 * budget de la tâche automatique et domaines surveillés, activés un par un. Les adresses internes
 * suivent la politique des connexions sortantes (OutgoingHttpBlock).
 */
final class AttackSurfaceBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-attack-surface-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 76;
    }

    public static function after(): string
    {
        return 'SupplierPosture';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_attack_surface.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'attack_surface_settings' => [
                'enabled'      => ExternalAttackSurface::isEnabled(),
                'budget'       => ExternalAttackSurface::budget(),
                'max_budget'   => ExternalAttackSurface::MAX_BUDGET,
                'review_days'  => ExternalAttackSurface::REVIEW_DAYS,
                'service_name' => ExternalAttackSurface::SERVICE_NAME,
                'service_url'  => ExternalAttackSurface::SERVICE_URL,
                'domains'      => ExternalAttackSurface::domainRows(),
                'can_edit'     => (bool) Session::haveRight('config', UPDATE),
                // Issue #1444 : page des résultats, ouverte d'ici même quand le menu la masque.
                'page_url'     => ExternalAttackSurface::canView() ? ExternalAttackSurface::getSearchURL() : '',
            ],
        ];
    }

    public static function handle(): bool
    {
        $actions = [
            'save_attack_surface', 'add_attack_surface_domain', 'enable_attack_surface_domain',
            'disable_attack_surface_domain', 'delete_attack_surface_domain',
        ];
        $action = null;
        foreach ($actions as $name) {
            if (isset($_POST[$name])) {
                $action = $name;
                break;
            }
        }
        if ($action === null) {
            return false;
        }
        // Connexions sortantes : même exigence que la politique des adresses internes (OutgoingHttpBlock).
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight('config', UPDATE);
        $id = (int) ($_POST['id'] ?? 0);
        switch ($action) {
            case 'save_attack_surface':
                ExternalAttackSurface::saveSettings(
                    !empty($_POST['attack_surface_enabled']),
                    (int) ($_POST['attack_surface_budget'] ?? ExternalAttackSurface::DEFAULT_BUDGET)
                );
                self::message(__('External attack surface settings saved.', 'grcmanager'));
                break;
            case 'add_attack_surface_domain':
                $error = ExternalAttackSurface::addDomain((string) ($_POST['attack_surface_domain'] ?? ''));
                if ($error !== '') {
                    self::message(ExternalAttackSurface::errorMessage($error), ERROR);
                } else {
                    self::message(__('Domain added, not enabled yet: enable it to allow the search.', 'grcmanager'));
                }
                break;
            case 'enable_attack_surface_domain':
            case 'disable_attack_surface_domain':
                if (!ExternalAttackSurface::setDomainActive($id, $action === 'enable_attack_surface_domain')) {
                    self::message(ExternalAttackSurface::errorMessage('not_found'), ERROR);
                }
                break;
            default:
                if (!ExternalAttackSurface::deleteDomain($id)) {
                    self::message(ExternalAttackSurface::errorMessage('not_found'), ERROR);
                } else {
                    self::message(__('Domain removed from the watch list.', 'grcmanager'));
                }
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function message(string $text, int $type = INFO): void
    {
        Session::addMessageAfterRedirect(htmlescape($text), false, $type);
    }
}
