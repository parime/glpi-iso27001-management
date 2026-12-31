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

namespace GlpiPlugin\Grcmanager\Tests\InstallCycle;

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDisposal;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use PHPUnit\Framework\TestCase;

/**
 * Issues #1501 et #1513 : désinstallation puis installation complètes par les fonctions que GLPI appelle
 * (hook.php), sur une vraie instance, puis seconde installation sur un schéma à jour.
 *
 * Suite à part (testsuite « install-cycle »), lancée APRÈS la suite d'intégration : elle vide puis
 * recrée toutes les tables du plugin. Hors transaction (les ordres DDL valident d'eux-mêmes), sans
 * session, comme bin/console plugin:install.
 */
final class InstallCycleTest extends TestCase
{
    private const TABLE_PATTERN = 'glpi\_plugin\_grcmanager\_%';

    /**
     * Tables gardées à la désinstallation : journal d'audit chaîné des incidents (valeur probante,
     * Installer::AUDIT_LOGS_TABLE) et registre des empreintes de leurs preuves.
     */
    private const KEPT_TABLES = [
        'glpi_plugin_grcmanager_auditlogs',
        'glpi_plugin_grcmanager_securityincidentevidences',
    ];

    /** Droits du plugin dans les profils (Installer::uninstall() les retire). */
    private const RIGHTS = [
        Installer::RIGHT_NAME,
        Installer::SENSITIVE_RIGHT,
        Installer::CONTINUITY_RIGHT,
        Installer::GDPR_RIGHT,
        RetentionDisposal::RIGHT,
        Installer::SECURITY_INCIDENT_RIGHT,
        Installer::SECURITY_INCIDENT_RULE_RIGHT,
    ];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/hook.php';
    }

    /** @return list<string> */
    private static function tables(): array
    {
        global $DB;

        $tables = [];
        foreach ($DB->listTables(self::TABLE_PATTERN) as $row) {
            $tables[] = (string) $row['TABLE_NAME'];
        }
        sort($tables);

        return $tables;
    }

    /** @return list<string> Noms des droits du plugin présents dans au moins un profil. */
    private static function rightNames(): array
    {
        global $DB;

        $names = [];
        foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => self::RIGHTS]]) as $row) {
            $names[(string) $row['name']] = true;
        }
        $names = array_keys($names);
        sort($names);

        return $names;
    }

    private static function cronTasks(): int
    {
        global $DB;

        return $DB->request([
            'FROM'  => 'glpi_crontasks',
            'WHERE' => ['itemtype' => ['LIKE', 'GlpiPlugin\\\\Grcmanager\\\\%']],
        ])->count();
    }

    /** @return list<string> types d'éléments du plugin qui ont encore une notification ou un modèle */
    private static function notificationTypes(): array
    {
        global $DB;

        $types = [];
        foreach (['glpi_notifications', 'glpi_notificationtemplates'] as $table) {
            $rows = $DB->request([
                'FROM' => $table, 'WHERE' => ['itemtype' => ['LIKE', 'GlpiPlugin\\\\Grcmanager\\\\%']],
            ]);
            foreach ($rows as $row) {
                $types[(string) $row['itemtype']] = true;
            }
        }

        return array_keys($types);
    }

    public function testUninstallKeepsOnlyProbativeTablesAndInstallRestoresTheSchema(): void
    {
        $tables = self::tables();
        $rights = self::rightNames();
        $this->assertNotEmpty($tables);
        $this->assertContains(Installer::RIGHT_NAME, $rights);
        $this->assertGreaterThan(0, self::cronTasks());
        $this->assertNotSame([], self::notificationTypes());

        $this->assertTrue(plugin_grcmanager_uninstall());
        $this->assertSame(self::KEPT_TABLES, self::tables(), 'Tables laissées par la désinstallation');
        $this->assertSame([], self::rightNames(), 'Droits laissés dans les profils');
        $this->assertSame(0, self::cronTasks(), 'Tâches automatiques laissées');
        $this->assertSame([], self::notificationTypes(), 'Notifications laissées par la désinstallation');

        // GLPI garde en mémoire la liste des tables (DBmysql::tableExists()) : désinstallation et
        // installation sont d'ordinaire deux requêtes, ici un seul processus.
        global $DB;
        $DB->clearSchemaCache();

        // Une requête qui démarre entre la désinstallation et la réinstallation (tâche planifiée de
        // GLPI) initialise le plugin sans ses tables : une exception ferait désactiver le plugin.
        $this->assertSame(SecurityIncidentModuleConfig::DEFAULTS, SecurityIncidentModuleConfig::load());
        plugin_init_grcmanager();

        $this->assertTrue(plugin_grcmanager_install());
        $this->assertSame($tables, self::tables());
        $this->assertSame($rights, self::rightNames());
        $this->assertGreaterThan(0, self::cronTasks());
    }

    public function testSecondInstallOnAnUpToDateSchemaChangesNothing(): void
    {
        $tables = self::tables();
        $crons = self::cronTasks();

        $this->assertTrue(plugin_grcmanager_install());
        $this->assertSame($tables, self::tables());
        $this->assertSame($crons, self::cronTasks());
    }
}
