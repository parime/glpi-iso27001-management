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

namespace GlpiPlugin\Grcmanager\Tests\Integration\Coverage;

use ReflectionClass;
use ReflectionMethod;

/**
 * Issue « Couverture des tests » : inventaire des classes du plugin (src/, PSR-4) et lecture des
 * codes cités par une méthode (branches d'un match ou clés d'un tableau), pour les tests qui
 * parcourent toutes les classes.
 */
final class PluginClasses
{
    private const PREFIX = 'GlpiPlugin\\Grcmanager\\';

    /** @return list<class-string> classes concrètes (ni interfaces, ni traits, ni abstraites) */
    public static function all(): array
    {
        $root = dirname(__DIR__, 3) . '/src/';
        $classes = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($root), -4);
            $class = self::PREFIX . str_replace(['/', '\\'], '\\', $relative);
            if (!class_exists($class)) {
                continue;
            }
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || $reflection->isInterface() || $reflection->isTrait()) {
                continue;
            }
            $classes[] = $class;
        }
        // Classes historiques de inc/ (incident de sécurité, sur le modèle des objets ITIL de GLPI).
        foreach (glob(dirname(__DIR__, 3) . '/inc/*.class.php') ?: [] as $file) {
            preg_match_all('/^class\s+(\w+)/m', (string) file_get_contents($file), $matches);
            foreach ($matches[1] as $class) {
                if (class_exists($class) && !(new ReflectionClass($class))->isAbstract()) {
                    $classes[] = $class;
                }
            }
        }
        sort($classes);

        return $classes;
    }

    /**
     * Valeurs citées par la méthode : chaînes et constantes de classe placées avant « => » ou dans
     * une liste de branches d'un match (« 'a', 'b' => »).
     *
     * @return list<int|string>
     */
    public static function citedCodes(ReflectionMethod $method): array
    {
        $file = (string) $method->getFileName();
        $lines = file($file) ?: [];
        $start = $method->getStartLine() - 1;
        $source = implode('', array_slice($lines, $start, $method->getEndLine() - $start));
        $uses = self::uses(implode('', $lines), $method->getDeclaringClass());
        $codes = [];
        foreach (preg_split('/\R/', $source) ?: [] as $line) {
            if (!str_contains($line, '=>')) {
                continue;
            }
            $head = substr($line, 0, (int) strpos($line, '=>'));
            preg_match_all(
                "/'([^'\\\\]{1,80})'|([A-Za-z_][\\w\\\\]*)::([A-Z][A-Z0-9_]*)/",
                $head,
                $matches,
                PREG_SET_ORDER
            );
            foreach ($matches as $match) {
                if (($match[1] ?? '') !== '') {
                    $codes[] = $match[1];
                    continue;
                }
                $class = $match[2] === 'self' || $match[2] === 'static'
                    ? $method->getDeclaringClass()->getName()
                    : ($uses[$match[2]] ?? $match[2]);
                $name = $class . '::' . $match[3];
                if (defined($name)) {
                    $value = constant($name);
                    if (is_string($value) || is_int($value)) {
                        $codes[] = $value;
                    }
                }
            }
        }

        return array_values(array_unique($codes, SORT_REGULAR));
    }

    /** @return array<string, string> nom court vers nom complet */
    private static function uses(string $source, ReflectionClass $class): array
    {
        $uses = [];
        preg_match_all('/^use\s+([\w\\\\]+)(?:\s+as\s+(\w+))?;/m', $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $short = ($match[2] ?? '') !== '' ? $match[2] : substr((string) strrchr('\\' . $match[1], '\\'), 1);
            $uses[$short] = $match[1];
        }
        // Classe du même espace de noms citée sans use.
        $namespace = $class->getNamespaceName();
        preg_match_all('/\b([A-Z]\w*)::[A-Z]/', $source, $short);
        foreach ($short[1] as $name) {
            if (!isset($uses[$name]) && class_exists($namespace . '\\' . $name)) {
                $uses[$name] = $namespace . '\\' . $name;
            }
        }

        return $uses;
    }
}
