<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Contraste en palette sombre (« midnight ») : un fond clair de Bootstrap employé par un gabarit doit être
 * repris par grcmanager-a11y.css, sinon son texte clair devient illisible. Lecture de fichiers seulement.
 */
final class DarkSurfaceContrastTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testLightSurfacesOfTheTemplatesFollowTheDarkPalettes(): void
    {
        $css = (string) file_get_contents(self::ROOT . '/public/css/grcmanager-a11y.css');
        preg_match('/\[data-glpi-theme-dark="1"\][^{}]*:is\((\.bg-light[^)]*)\) \{/', $css, $rule);
        self::assertNotEmpty($rule, 'Règle des fonds clairs introuvable dans grcmanager-a11y.css.');
        $covered = array_map('trim', explode(',', $rule[1]));

        $missing = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::ROOT . '/templates', \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', (string) $file);
            if (!str_ends_with($path, '.twig') || preg_match('#/(notifications|pdf)/#', $path) === 1) {
                continue;
            }
            preg_match_all(
                '/(?<![\w-])(?:bg-light|bg-body-tertiary|bg-body-secondary|table-light)(?![\w-])/',
                (string) file_get_contents($path),
                $matches
            );
            foreach ($matches[0] as $class) {
                if (!in_array('.' . $class, $covered, true)) {
                    $missing[$class] = $class . ' (' . basename($path) . ')';
                }
            }
        }

        self::assertSame([], array_values($missing), 'Fond clair à reprendre pour les palettes sombres.');
    }
}
