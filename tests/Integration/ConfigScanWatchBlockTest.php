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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\RedirectException;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\Block\ConfigScanImportBlock;
use GlpiPlugin\Grcmanager\Config\ConfigScanWatchSettings;
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanFolder;

/**
 * Issue #1513 : réglage du dossier surveillé de l'import des rapports de configuration (Lynis...).
 * Droits exigés (plugin, ordinateurs et configuration de GLPI), chemin qui sort du dossier des
 * fichiers de GLPI refusé, activation sans dossier refusée, changement tracé dans le journal
 * d'audit.
 */
final class ConfigScanWatchBlockTest extends GrcmanagerIntegrationTestCase
{
    use ValidLoginSession;

    /** @var array<string, mixed> */
    private array $savedProfile = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        $this->openValidLoginSession();
        $_POST = [];
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $this->restoreLoginSession();
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        $_POST = [];
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        parent::tearDown();
    }

    private static function submit(string $dir, bool $enabled): bool
    {
        $_POST = ['save_configscan_watch' => 1, 'configscan_watch_dir' => $dir];
        if ($enabled) {
            $_POST['configscan_watch_enabled'] = 1;
        }
        try {
            ConfigScanImportBlock::handle();
        } catch (RedirectException) {
            return true;
        }

        return false;
    }

    private static function configChanges(): int
    {
        return countElementsInTable(AuditLog::getTable(), ['action' => 'config_change', 'itemtype' => 'Config']);
    }

    public function testNothingHappensWithoutTheSaveButton(): void
    {
        $_POST = ['configscan_watch_dir' => '../../etc'];
        $this->assertFalse(ConfigScanImportBlock::handle());
    }

    public function testEachRequiredRightIsChecked(): void
    {
        $before = ConfigScanWatchSettings::relativeDir();
        $profile = $_SESSION['glpiactiveprofile'];
        foreach (['plugin_grcmanager' => READ, 'computer' => 0, 'config' => READ] as $right => $value) {
            $_SESSION['glpiactiveprofile'] = $profile;
            $_SESSION['glpiactiveprofile'][$right] = $value;
            try {
                self::submit(ConfigScanFolder::DEFAULT_RELATIVE, true);
                $this->fail('enregistré sans le droit ' . $right);
            } catch (AccessDeniedHttpException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($before, ConfigScanWatchSettings::relativeDir());
    }

    public function testAPathLeavingTheGlpiFilesFolderIsRefused(): void
    {
        $before = ConfigScanWatchSettings::relativeDir();
        $changes = self::configChanges();
        foreach (['../../etc', '/etc/passwd', 'a/../../b', 'dossier avec espace'] as $dir) {
            $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
            $this->assertTrue(self::submit($dir, true), $dir);
            $this->assertCount(1, $_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? [], $dir);
            $this->assertSame($before, ConfigScanWatchSettings::relativeDir(), $dir);
        }
        // Activation sans dossier : refusée aussi.
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $this->assertTrue(self::submit('', true));
        $this->assertCount(1, $_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
        $this->assertSame($changes, self::configChanges());
    }

    public function testAValidFolderIsSavedAndAudited(): void
    {
        // Point de départ connu : aucun dossier, import désactivé (réglage annulé avec la transaction).
        $this->assertTrue(ConfigScanWatchSettings::save('', false)['saved']);
        $changes = self::configChanges();
        $this->assertTrue(self::submit(ConfigScanFolder::DEFAULT_RELATIVE, true));
        $this->assertSame([], $_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
        $this->assertSame(ConfigScanFolder::DEFAULT_RELATIVE, ConfigScanWatchSettings::relativeDir());
        $this->assertTrue(ConfigScanWatchSettings::isEnabled());
        $data = ConfigScanImportBlock::data()['config_scan_watch'];
        $this->assertTrue($data['enabled']);
        $this->assertTrue($data['found']);
        $this->assertTrue($data['can_edit']);
        $this->assertGreaterThanOrEqual($changes + 1, self::configChanges());

        // Même réglage renvoyé : rien de nouveau dans le journal.
        $changes = self::configChanges();
        $this->assertTrue(self::submit(ConfigScanFolder::DEFAULT_RELATIVE, true));
        $this->assertSame($changes, self::configChanges());

        // Désactivation : le dossier reste noté.
        $this->assertTrue(self::submit(ConfigScanFolder::DEFAULT_RELATIVE, false));
        $this->assertFalse(ConfigScanWatchSettings::isEnabled());
        $this->assertSame(ConfigScanFolder::DEFAULT_RELATIVE, ConfigScanWatchSettings::relativeDir());
    }
}
