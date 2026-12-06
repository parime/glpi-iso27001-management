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
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SupplierPosture;
use Session;

/**
 * Issue #875 : activation de la posture externe passive des fournisseurs (désactivée par défaut :
 * requêtes DNS, poignée de main TLS et RDAP sortantes) et budget de la revue périodique. Le serveur
 * DNS est celui du bloc voisin (MailDnsConnectorBlock), les adresses internes suivent la politique
 * des connexions sortantes (OutgoingHttpBlock).
 */
final class SupplierPostureBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-supplier-posture-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 75;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_supplier_posture.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'supplier_posture' => [
                'enabled'     => SupplierPosture::isEnabled(),
                'budget'      => SupplierPosture::budget(),
                'max_budget'  => SupplierPosture::MAX_BUDGET,
                'review_days' => SupplierPosture::REVIEW_DAYS,
                'can_edit'    => (bool) Session::haveRight('config', UPDATE),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_supplier_posture'])) {
            return false;
        }
        // Connexions sortantes : même exigence que la politique des adresses internes (OutgoingHttpBlock).
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight('config', UPDATE);
        SupplierPosture::saveSettings(
            !empty($_POST['supplier_posture_enabled']),
            (int) ($_POST['supplier_posture_budget'] ?? SupplierPosture::DEFAULT_BUDGET)
        );
        Session::addMessageAfterRedirect(htmlescape(__('External posture settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
