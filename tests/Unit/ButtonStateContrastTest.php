<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #663 : contraste des boutons « contour » et « fantôme » survolés, enfoncés ou atteints au
 * clavier. a11y-check.py et a11y-audit.py mesurent les pages au repos, pointeur hors de la page : ces
 * états ne sont contrôlés qu'ici, sur les couleurs écrites dans public/css/grcmanager-a11y.css.
 *
 * Contrôle aussi, dans les gabarits, deux défauts qu'axe-core ne voit que si l'écran a des données :
 * graphique sans alternative en texte, en-tête de tableau vide.
 */
final class ButtonStateContrastTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private const VARIANTS = ['primary', 'secondary', 'success', 'warning', 'danger', 'info'];

    /** Seuil AA de WCAG 1.4.3 pour un texte normal. */
    private const MINIMUM = 4.5;

    private static function stylesheet(): string
    {
        $css = file_get_contents(self::ROOT . '/public/css/grcmanager-a11y.css');
        self::assertIsString($css);

        return $css;
    }

    /** @return array<string, string> nom de la variable => valeur, pour un thème */
    private static function inks(string $selector): array
    {
        $found = preg_match_all(
            '/^' . preg_quote($selector, '/') . ' \{([^}]*--grcmanager-btn-on-ink[^}]*)\}/m',
            self::stylesheet(),
            $blocks
        );
        self::assertSame(1, $found, 'Couleurs des boutons introuvables pour ' . $selector);
        preg_match_all('/--grcmanager-btn-([a-z-]+): ([^;]+);/', $blocks[1][0], $matches);

        return array_combine($matches[1], $matches[2]);
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $channels = array_map(static function (string $part): float {
            $value = hexdec($part) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    private static function contrast(string $one, string $two): float
    {
        $values = [self::luminance($one), self::luminance($two)];

        return (max($values) + 0.05) / (min($values) + 0.05);
    }

    /** @return array<string, array{string, string}> sélecteur du thème, fond des cartes */
    public static function themes(): array
    {
        return [
            'clair'  => [':root', '#ffffff'],
            'sombre' => ['[data-glpi-theme-dark="1"]', '#242323'],
        ];
    }

    #[DataProvider('themes')]
    public function testInkIsReadableAtRestAndOnceSwapped(string $selector, string $surface): void
    {
        $inks = self::inks($selector);
        foreach (self::VARIANTS as $variant) {
            $ink = $inks[$variant . '-ink'] ?? '';
            if ($variant === 'primary') {
                // Suit la palette choisie dans GLPI : mélange avec du noir ou du blanc, sans valeur fixe.
                self::assertStringStartsWith('color-mix(', $ink);
                continue;
            }
            self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $ink, $variant);
            self::assertGreaterThanOrEqual(self::MINIMUM, self::contrast($ink, $surface), $variant . ' au repos');
            self::assertGreaterThanOrEqual(self::MINIMUM, self::contrast($ink, $inks['on-ink']), $variant . ' survolé');
        }
    }

    public function testEveryVariantSwapsItsColorsInEveryState(): void
    {
        $css = self::stylesheet();
        foreach (self::VARIANTS as $variant) {
            self::assertStringContainsString(
                ".btn-outline-$variant,\n.btn-ghost-$variant {\n"
                . "    --grcmanager-btn-ink: var(--grcmanager-btn-$variant-ink);",
                $css
            );
        }
        self::assertMatchesRegularExpression(
            '/:is\(:hover, :active, :focus-visible, \.active, \.show\),[^{]*\{\s*'
            . 'color: var\(--grcmanager-btn-on-ink\);\s*background-color: var\(--grcmanager-btn-ink\);/',
            $css
        );
    }

    #[DataProvider('themes')]
    public function testColouredTextIsReadable(string $selector, string $surface): void
    {
        $pattern = '/^' . preg_quote($selector, '/') . '(?: |,\n[^{}]*)\{([^}]*--grcmanager-text-[^}]*)\}/m';
        self::assertGreaterThan(0, preg_match($pattern, self::stylesheet(), $block));
        self::assertSame(5, preg_match_all('/--grcmanager-text-([a-z]+): (#[0-9a-f]{6});/', $block[1], $matches));
        foreach (array_combine($matches[1], $matches[2]) as $name => $ink) {
            self::assertGreaterThanOrEqual(self::MINIMUM, self::contrast($ink, $surface), $name);
        }
    }

    /**
     * Sans repère du plugin, un onglet posé sur une fiche de GLPI (ordinateur, contrat, profil...) ne
     * reçoit aucune règle de grcmanager-a11y.css. Les gabarits inclus commencent par un tiret bas.
     */
    public function testEveryTabCarriesAPluginMarker(): void
    {
        $missing = [];
        $tabs = array_merge(
            glob(self::ROOT . '/templates/tabs/[!_]*.twig') ?: [],
            glob(self::ROOT . '/templates/[!_]*_tab.html.twig') ?: [],
            glob(self::ROOT . '/templates/*/[!_]*_tab.html.twig') ?: []
        );
        self::assertNotEmpty($tabs);
        foreach ($tabs as $file) {
            $twig = (string) file_get_contents($file);
            if (preg_match('/class="[^"]*grcmanager-|id="grc(manager)?-|\/plugins\/grcmanager\//', $twig) !== 1) {
                $missing[] = basename($file);
            }
        }
        self::assertSame([], $missing, 'Ajouter <div class="grcmanager-content" hidden></div>');
    }

    public function testChartsAndTableHeadersHaveText(): void
    {
        $problems = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::ROOT . '/templates', \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'twig') {
                continue;
            }
            $twig = (string) file_get_contents($file->getPathname());
            if (preg_match('/<th>\s*<\/th>/', $twig) === 1 && !str_contains($file->getPathname(), 'pdf')) {
                $problems[] = $file->getFilename() . ' : en-tête de tableau vide';
            }
            if (str_contains($twig, 'echarts.init(') && preg_match('/role="img"\s+aria-label="/', $twig) !== 1) {
                $problems[] = $file->getFilename() . ' : graphique sans alternative en texte';
            }
        }
        self::assertSame([], $problems);
    }
}
