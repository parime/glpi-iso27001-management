<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests;

use GlpiPlugin\Grcmanager\Services\Risk\SupplierReportRules;
use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #663 : garde-fous d'accessibilité des gabarits, dont les pages publiques, que le parcours axe-core
 * de la CI n'ouvre pas (elles demandent un lien). Lecture de fichiers seulement : ni GLPI ni base.
 */
final class AccessibilityTemplatesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private static function read(string $path): string
    {
        return (string) file_get_contents(self::ROOT . '/' . $path);
    }

    /** @return list<string> */
    private static function screens(): array
    {
        $files = [];
        $directory = new \RecursiveDirectoryIterator(self::ROOT . '/templates', \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($directory) as $file) {
            $path = str_replace('\\', '/', (string) $file);
            if (str_ends_with($path, '.twig') && !str_contains($path, '/pdf/')) {
                $files[] = $path;
            }
        }

        return $files;
    }

    public function testIconOnlyButtonsAndLinksHaveAName(): void
    {
        $unnamed = [];
        foreach (self::screens() as $file) {
            preg_match_all(
                '#<(?:a|button)\b(?:\{%.*?%\}|\{\{.*?\}\}|"[^"]*"|[^>])*+>\s*<i [^>]*></i>\s*</(?:a|button)>#s',
                (string) file_get_contents($file),
                $matches
            );
            foreach ($matches[0] as $control) {
                if (!str_contains($control, 'aria-label=')) {
                    $unnamed[] = basename($file) . ' : ' . $control;
                }
            }
        }

        self::assertSame([], $unnamed);
    }

    /** GLPI réduit à un entier le « rand » d'une liste d'utilisateurs : un mot donne 0, le libellé la perd. */
    public function testUserListsKeepTheRandomNumberOfGlpi(): void
    {
        $broken = [];
        foreach (self::screens() as $file) {
            preg_match_all(
                "#dropdownField(\((?:'(?:\\\\.|[^'\\\\])*'|[^()']|(?1))*\))#s",
                (string) file_get_contents($file),
                $calls
            );
            foreach ($calls[1] as $call) {
                if (str_starts_with($call, "('User'") && preg_match("#'rand':\s*'#", $call) === 1) {
                    $broken[] = basename($file) . ' : ' . $call;
                }
            }
        }

        self::assertSame([], $broken);
    }

    public function testChartsFollowThePaletteAndHaveAName(): void
    {
        $charts = 0;
        foreach (self::screens() as $file) {
            $source = (string) file_get_contents($file);
            self::assertStringNotContainsString('echarts.init(', $source, basename($file));
            if (str_contains($source, 'GrcManagerA11y.chart(')) {
                ++$charts;
                self::assertStringContainsString('_draw_chart.html.twig', $source, basename($file));
                self::assertMatchesRegularExpression('/role="img"\s+aria-label=/', $source, basename($file));
            }
        }

        self::assertGreaterThan(0, $charts);
    }

    /** @return array<string, array{string, list<string>}> */
    public static function publicForms(): array
    {
        return [
            'signalement anonyme' => [
                'whistleblowing_public.html.twig',
                ['grc-wb-category', 'grc-wb-name', 'grc-wb-content', 'grc-wb-message'],
            ],
            'signalement par un fournisseur' => [
                'supplier_report_portal.html.twig',
                ['grc-report-kind-risk', 'grc-report-name', 'grc-report-description', 'grc-report-contact'],
            ],
        ];
    }

    /** @param list<string> $fields */
    #[DataProvider('publicForms')]
    public function testPublicFormErrorsAreLinkedToTheirField(string $template, array $fields): void
    {
        $source = self::read('templates/' . $template);

        self::assertStringContainsString('<html lang="{{ lang }}">', $source);
        self::assertStringContainsString('form.error_summary(', $source);
        foreach ($fields as $id) {
            self::assertStringContainsString("form.field_attributes('" . $id . "'", $source);
            self::assertStringContainsString("form.field_error('" . $id . "'", $source);
        }
    }

    public function testSupplierQuestionsNameTheirFields(): void
    {
        $source = self::read('templates/supplier_portal.html.twig');

        self::assertStringContainsString('role="group" aria-labelledby="grc-question-{{ question.id }}"', $source);
        self::assertStringContainsString("form.field_attributes('grc-answer-' ~ question.id", $source);
        self::assertStringContainsString("form.field_attributes('grc-evidence-' ~ question.id", $source);
    }

    public function testEveryPublicErrorNamesItsField(): void
    {
        self::assertSame('category', WhistleblowRules::errorField(WhistleblowRules::ERROR_CATEGORY));
        self::assertSame('name', WhistleblowRules::errorField(WhistleblowRules::ERROR_SUBJECT_REQUIRED));
        self::assertSame('name', WhistleblowRules::errorField(WhistleblowRules::ERROR_SUBJECT_TOO_LONG));
        self::assertSame('content', WhistleblowRules::errorField(WhistleblowRules::ERROR_TEXT_REQUIRED));
        self::assertSame('content', WhistleblowRules::errorField(WhistleblowRules::ERROR_TEXT_TOO_LONG));
        self::assertSame('', WhistleblowRules::errorField('unknown'));

        $long = str_repeat('a', 100000);
        $empty = SupplierReportRules::collect([])['errors'];
        $tooLong = SupplierReportRules::collect([
            'kind' => 'risk', 'name' => $long, 'description' => $long, 'contact' => $long,
        ])['errors'];
        $field = [SupplierReportRules::class, 'errorField'];
        self::assertSame(['kind', 'name', 'description'], array_map($field, $empty));
        self::assertSame(['name', 'description', 'contact'], array_map($field, $tooLong));
        self::assertSame('', SupplierReportRules::errorField('unknown'));
    }

    /** Une suppression demande toujours confirmation : question sur le bouton ou sur son formulaire. */
    public function testDeletionsAskForConfirmation(): void
    {
        $attributes = '(?:\{%.*?%\}|\{\{.*?\}\}|"[^"]*"|\'[^\']*\'|[^>"\'])*?';
        $asks = static fn (string $tag): bool
            => str_contains($tag, 'data-grc-confirm=') || str_contains($tag, 'confirm(');
        $silent = [];
        $found = 0;
        foreach (self::screens() as $file) {
            $html = (string) file_get_contents($file);
            preg_match_all('#<button\b' . $attributes . '>#s', $html, $buttons, PREG_OFFSET_CAPTURE);
            foreach ($buttons[0] as [$button, $offset]) {
                $verbs = 'purge|delete|remove|unlink|detach|clear|reset|erase';
                if (preg_match('/\bname="[^"]*(?:' . $verbs . ')/', $button) !== 1) {
                    continue;
                }
                $found++;
                $before = substr($html, 0, $offset);
                $start = strrpos($before, '<form');
                $form = '';
                if ($start !== false && strrpos($before, '</form>') < $start) {
                    preg_match('#<form\b' . $attributes . '>#s', $html, $match, 0, $start);
                    $form = $match[0] ?? '';
                }
                if (!$asks($button) && !$asks($form)) {
                    $silent[] = basename($file) . ' : ' . $button;
                }
            }
        }

        self::assertGreaterThan(50, $found);
        self::assertSame([], $silent);
        self::assertStringContainsString("'js/grcmanager-actions.js'", self::read('setup.php'));
    }
}
