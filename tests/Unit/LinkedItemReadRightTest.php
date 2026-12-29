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

namespace GlpiPlugin\Grcmanager\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * canViewItem() ne contrôle que l'entité des objets de GLPI ci-dessous : une fonction qui en charge un par
 * son numéro contrôle aussi le droit de lire son type, avec can($id, READ), FormPreset::readableId() ou
 * canView(). Contrôle limité à une même fonction : un objet reçu en paramètre n'est pas suivi.
 */
final class LinkedItemReadRightTest extends TestCase
{
    private const ITEMTYPES = 'Appliance|Certificate|Computer|Contract|Document|Domain'
        . '|NetworkEquipment|Software|Supplier';

    /** Fonctions réservées, chez leurs appelants, à canView() ou canManage() de la classe, qui exige Computer. */
    private const GUARDED_BY_THE_CLASS = [
        'ConfigurationCompliance.php:Computer', 'DiskEncryption.php:Computer', 'EndpointVulnerability.php:Computer',
        'PentestFindings.php:Computer', 'ScannerImport.php:Computer',
    ];

    public function testALoadedItemIsCheckedWithTheRightOfItsType(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];
        $scanned = 0;
        foreach (['front', 'src', 'ajax', 'inc'] as $dir) {
            if (!is_dir($root . '/' . $dir)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir));
            foreach ($files as $file) {
                if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                    continue;
                }
                $scanned++;
                foreach (self::unchecked((string) file_get_contents($file->getPathname())) as $itemtype) {
                    if (!in_array($file->getFilename() . ':' . $itemtype, self::GUARDED_BY_THE_CLASS, true)) {
                        $found[] = $file->getFilename() . ' : ' . $itemtype;
                    }
                }
            }
        }

        self::assertGreaterThan(100, $scanned);
        self::assertSame([], $found);
    }

    public function testThePatternIsRecognised(): void
    {
        $code = static fn (string $check): string => "class A\n{\n    public static function f(int \$id): bool\n    {\n"
            . "        \$item = new Supplier();\n\n        return " . $check . ";\n    }\n}\n";

        self::assertSame(['Supplier'], self::unchecked($code('$item->getFromDB($id) && $item->canViewItem()')));
        self::assertSame([], self::unchecked($code('$item->can($id, READ)')));
        self::assertSame([], self::unchecked(
            $code('Supplier::canView() && $item->getFromDB($id) && $item->canViewItem()')
        ));
    }

    /** @return list<string> */
    private static function unchecked(string $code): array
    {
        $found = [];
        $functions = preg_split('/^    (?=(?:final |abstract )?(?:public|protected|private) )/m', $code) ?: [];
        foreach ($functions as $function) {
            preg_match_all('/\$(\w+) = new \\\\?(' . self::ITEMTYPES . ')\(\)/', $function, $matches, PREG_SET_ORDER);
            foreach ($matches as [, $variable, $itemtype]) {
                if (
                    str_contains($function, '$' . $variable . '->canViewItem()')
                    && !str_contains($function, '$' . $variable . '->can(')
                    && !str_contains($function, $itemtype . '::canView()')
                    && !str_contains($function, $itemtype . '::$rightname')
                ) {
                    $found[] = $itemtype;
                }
            }
        }

        return $found;
    }
}
