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

use GlpiPlugin\Grcmanager\AuditLog;

/**
 * Issue #1873 : le journal d'audit et son export nomment les actions et les objets, sans code interne.
 */
final class AuditLogLabelsTest extends GrcmanagerIntegrationTestCase
{
    /**
     * @return list<array{file: string, action: string, class: string}>
     */
    private static function writtenEntries(): array
    {
        $root = dirname(__DIR__, 2);
        $entries = [];
        foreach (['src', 'front'] as $folder) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$folder"));
            foreach ($files as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                preg_match_all(
                    "/AuditLog::record\(\s*(?:\\$\w+(?: === null)? \? )?('\w+'(?: : '\w+')?|\\$\w+|[\w:]+)"
                        . "(?:,\s*([\\\\\w]+)::class)?/",
                    $code,
                    $calls,
                    PREG_SET_ORDER
                );
                foreach ($calls as $call) {
                    preg_match_all("/'(\w+)'/", $call[1], $actions);
                    foreach ($actions[1] === [] ? [''] : $actions[1] as $action) {
                        $entries[] = [
                            'file'   => substr($file->getPathname(), strlen($root) + 1),
                            'action' => $action,
                            'class'  => self::resolve($call[2] ?? '', $code),
                        ];
                    }
                }
            }
        }

        return $entries;
    }

    /** Nom complet d'une classe citée dans un fichier (self, import, même espace de noms). */
    private static function resolve(string $name, string $code): string
    {
        if ($name === '' || $name === 'static') {
            return '';
        }
        if ($name[0] === '\\') {
            return substr($name, 1);
        }
        if ($name !== 'self') {
            $short = preg_quote($name, '/');
            $import = '/^use ([\\\\\w]+) as ' . $short . ';|^use ((?:[\\\\\w]+\\\\)?' . $short . ');/m';
            if (preg_match($import, $code, $use)) {
                return $use[1] !== '' ? $use[1] : $use[2];
            }
        } elseif (preg_match('/^(?:(?:final|abstract|readonly) )*class (\w+)/m', $code, $class)) {
            $name = $class[1];
        } else {
            return '';
        }

        return preg_match('/^namespace ([\\\\\w]+);/m', $code, $namespace) ? $namespace[1] . '\\' . $name : $name;
    }

    public function testEveryActionWrittenToTheLogHasALabel(): void
    {
        $known = AuditLog::getActions();
        $written = self::writtenEntries();
        $this->assertGreaterThan(200, count($written), 'Les écritures au journal sont bien lues.');
        $missing = [];
        foreach ($written as $entry) {
            if ($entry['action'] !== '' && !isset($known[$entry['action']])) {
                $missing[$entry['action']] = $entry['file'];
            }
        }
        $this->assertSame([], $missing, 'Actions à nommer dans AuditLog::getActions().');
        foreach ($known as $action => $label) {
            $this->assertNotSame($action, $label);
        }
    }

    public function testEveryObjectWrittenToTheLogHasAName(): void
    {
        $missing = [];
        foreach (self::writtenEntries() as $entry) {
            if ($entry['class'] === '') {
                continue;
            }
            $label = class_exists($entry['class']) ? AuditLog::objectLabel($entry['class'], 0) : '';
            if ($label === '' || !method_exists($entry['class'], 'getTypeName')) {
                $missing[$entry['class']] = $entry['file'];
            }
        }
        $this->assertSame([], $missing, 'Objets du journal sans getTypeName().');
    }

    public function testTheExportNamesEverythingAndEndsWithTheCodes(): void
    {
        $line = AuditLog::csvRow([
            'id' => 1, 'date' => '2026-01-02 03:04:05', 'users_id' => 0, 'users_id_real' => 0, 'profiles_id' => 0,
            'action' => 'config_change', 'itemtype' => \GlpiPlugin\Grcmanager\AdAttackPath::class, 'items_id' => 7,
            'plugin_grcmanager_securityincidents_id' => 0, 'ip' => 'cli', 'result' => 'denied', 'details' => '',
            'prev_hash' => '', 'hash' => '',
        ], false);
        $codes = ['config_change', \GlpiPlugin\Grcmanager\AdAttackPath::class, 'denied'];
        $this->assertSame($codes, array_splice($line, -3), 'Codes enregistrés, sans traduction, en fin de ligne.');
        $this->assertSame('7', $line[7]);
        foreach (['config_change', 'denied', 'cli'] as $code) {
            $this->assertNotContains($code, $line);
        }
        $this->assertStringNotContainsString('\\', implode(' ', $line));
        foreach (AuditLog::csvHeaders() as $header) {
            $this->assertDoesNotMatchRegularExpression('/^(itemtype|items_id|prev_hash|hash)$/', $header);
        }
    }
}
