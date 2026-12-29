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

/**
 * Chaque icône écrite dans le plugin (« ti-... ») existe dans la feuille de style de GLPI : une icône absente
 * n'affiche rien, sans erreur. Les versions de GLPI n'ont pas toutes les mêmes icônes (GLPI 11.0.12 n'a plus les
 * icônes « -filled ») : la CI passe ce test sur GLPI 11 et 12.
 */
final class IconAvailabilityTest extends GrcmanagerIntegrationTestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testEveryIconExistsInGlpi(): void
    {
        $available = self::glpiIcons();
        $this->assertGreaterThan(1000, count($available), 'Feuille de style des icônes de GLPI introuvable.');

        $missing = [];
        foreach (['src', 'inc', 'front', 'templates'] as $dir) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(self::ROOT . '/' . $dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($files as $file) {
                if (!in_array($file->getExtension(), ['php', 'twig'], true)) {
                    continue;
                }
                // Un nom terminé par un tiret est complété à l'exécution (« ti-circle-number- ») : non contrôlé.
                preg_match_all(
                    '/(?<![\w-])ti-[a-z0-9]+(?:-[a-z0-9]+)*(?![\w-])/',
                    (string) file_get_contents($file->getPathname()),
                    $matches
                );
                foreach (array_unique($matches[0]) as $icon) {
                    if (!isset($available[$icon])) {
                        $missing[$icon][] = $file->getFilename();
                    }
                }
            }
        }
        $this->assertSame([], $missing, 'Icônes absentes de cette version de GLPI.');
    }

    /** @return array<string, true> icônes définies par les feuilles de style livrées avec GLPI */
    private static function glpiIcons(): array
    {
        $icons = [];
        foreach (glob(GLPI_ROOT . '/public/lib/*.css') ?: [] as $path) {
            preg_match_all('/\.(ti-[a-z0-9-]+)::?before/', (string) file_get_contents($path), $matches);
            $icons += array_fill_keys($matches[1], true);
        }

        return $icons;
    }
}
