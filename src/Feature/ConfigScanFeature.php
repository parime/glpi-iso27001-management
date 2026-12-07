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

namespace GlpiPlugin\Grcmanager\Feature;

use GlpiPlugin\Grcmanager\ConfigurationCompliance;

/**
 * Issue #933 : aide de la page et carte du tableau de bord de la conformité de configuration (OpenSCAP, Lynis) :
 * ordinateurs dont la dernière analyse a une règle de gravité haute en échec. Le fournisseur refuse
 * lui-même sans le droit du plugin et la lecture des ordinateurs (aucun nombre, aucun lien).
 */
final class ConfigScanFeature implements DashboardCardsProvider, PageHelpProvider
{
    /** Aide de la page, déplacée de PageHelp.php (issue #781) et complétée pour Lynis. */
    public static function pageHelp(): array
    {
        return [
            'configcompliance' => [
                'purpose'   => __(
                    'Measures how well the configuration of the computers follows a hardening guide (CIS, ANSSI, '
                        . 'DISA STIG...), from the results files of OpenSCAP and Lynis: rate of rules passed per '
                        . 'computer, change since the previous scan, most frequent failed rules and history.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Scan the machines with OpenSCAP or Lynis, import the results file here or drop it in the '
                        . 'watched folder, match the results that are not matched to a computer, then fix the failed '
                        . 'rules, starting with the high severity ones. A remediation ticket can be proposed for a '
                        . 'computer: it is created only when you click. Nothing is changed on the machines.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, control A.8.9', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return [
            'grcmanager_config_high_failures' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Computers with a high severity configuration rule failed', 'grcmanager'),
                'provider'   => ConfigurationCompliance::class . '::highFailComputersCard',
                'after'      => 'grcmanager_wazuh_critical_computers',
            ],
        ];
    }
}
