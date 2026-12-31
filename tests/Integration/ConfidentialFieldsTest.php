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

use CommonDBTM;
use GlpiPlugin\Grcmanager\Services\TrustCenter\TrustCenterRules;
use GlpiPlugin\Grcmanager\TrustCenterToken;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Champs confidentiels des objets du plugin : absents de l'API de GLPI et de la saisie que GLPI garde après un
 * refus. Un nouvel objet dont la table a une telle colonne, ou qui chiffre une valeur, doit suivre la règle.
 */
final class ConfidentialFieldsTest extends TestCase
{
    private const COLUMN = '/token|secret|passw|passphrase|credential|private_key|api_?key|code_hash/';

    protected function tearDown(): void
    {
        unset($_SESSION['saveInput']);
    }

    /** @return array<class-string<CommonDBTM>, list<string>> type => colonnes confidentielles */
    private static function types(): array
    {
        global $DB;

        $root = dirname(__DIR__, 2) . '/src/';
        $types = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
            $path = (string) $file;
            if (!str_ends_with($path, '.php') || str_contains($path, '/Compat/')) {
                continue;
            }
            $class = 'GlpiPlugin\\Grcmanager\\' . str_replace('/', '\\', substr($path, strlen($root), -4));
            if (
                !class_exists($class) || !is_subclass_of($class, CommonDBTM::class)
                || (new ReflectionClass($class))->isAbstract()
            ) {
                continue;
            }
            $table = $class::getTable();
            $columns = $table !== '' && $DB->tableExists($table) ? array_keys($DB->listFields($table)) : [];
            $columns = array_values(preg_grep(self::COLUMN, $columns) ?: []);
            if ($columns !== [] || str_contains((string) file_get_contents($path), 'GLPIKey')) {
                $types[$class] = $columns;
            }
        }
        ksort($types);

        return $types;
    }

    public function testConfidentialColumnsStayOutOfTheApiAndOfTheKeptInput(): void
    {
        $types = self::types();
        self::assertArrayHasKey(TrustCenterToken::class, $types);
        foreach ($types as $class => $columns) {
            self::assertNotSame([], $class::$undisclosedFields, $class);
            $value = 'valeur-' . 'fictive';
            $fields = ['name' => 'x'] + array_fill_keys([...$columns, ...$class::$undisclosedFields], $value);
            $item = new $class();
            $item->input = $fields;
            (new ReflectionMethod($item, 'saveInput'))->invoke($item);
            self::assertSame(['name' => 'x'], $_SESSION['saveInput'][$class] ?? null, $class);
            self::assertSame($fields, $item->input, $class . ' : la saisie en cours reste entière');
            $class::unsetUndisclosedFields($fields);
            self::assertSame(['name' => 'x'], $fields, $class);
        }
    }

    public function testRefusedAccessLinkKeepsOnlyOrdinaryFields(): void
    {
        $hash = TrustCenterRules::hashToken(TrustCenterRules::generateToken());
        self::assertFalse((new TrustCenterToken())->add([
            'add' => '1', 'name' => '', 'nda_reference' => 'NDA-1', 'token_hash' => $hash, 'entities_id' => 0,
        ]));
        $kept = $_SESSION['saveInput'][TrustCenterToken::class] ?? [];
        self::assertSame('NDA-1', $kept['nda_reference'] ?? null);
        self::assertArrayNotHasKey('token_hash', $kept);
    }
}
