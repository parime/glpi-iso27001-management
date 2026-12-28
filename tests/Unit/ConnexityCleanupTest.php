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
 * Issue #1942 : CommonDBTM::deleteChildrenAndRelationsFromDb() n'accepte que des CommonDBConnexity.
 * Toute autre classe est sautée avec un simple avertissement dans le journal, et ses lignes restent en
 * base. Ce contrôle lit le code, sans GLPI : il remonte les parents de chaque classe passée à cette
 * méthode jusqu'à une classe du cœur connue pour en hériter.
 */
final class ConnexityCleanupTest extends TestCase
{
    private const METHOD = 'deleteChildrenAndRelationsFromDb';

    /** Classes du cœur qui héritent de CommonDBConnexity (vérifié sur GLPI 11.0.14 et 12.0.3). */
    private const CORE_CONNEXITY = [
        'CommonDBConnexity',
        'CommonDBChild',
        'CommonDBRelation',
        'CommonITILActor',
        'CommonITILCost',
        'CommonItilObject_Item',
        'ITILTemplateField',
        'ITILTemplateHiddenField',
        'ITILTemplateMandatoryField',
        'ITILTemplatePredefinedField',
        'ITILTemplateReadonlyField',
        'Document_Item',
        'Item_Devices',
    ];

    /** @var array<string, string>|null fichier de chaque classe de inc/ */
    private static ?array $incClasses = null;

    public function testOnlyConnexityClassesArePassedToTheCoreCleanup(): void
    {
        $root = dirname(__DIR__, 2);
        $calls = 0;
        $errors = [];
        $files = [$root . '/hook.php', $root . '/setup.php'];
        foreach (['ajax', 'front', 'inc', 'src'] as $dir) {
            if (!is_dir($root . '/' . $dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }
        foreach ($files as $path) {
            $source = (string) file_get_contents($path);
            if (!str_contains($source, self::METHOD)) {
                continue;
            }
            $result = self::check($source);
            $calls += $result['calls'];
            foreach ($result['errors'] as $error) {
                $errors[] = substr($path, strlen($root) + 1) . ' : ' . $error;
            }
        }

        self::assertGreaterThan(0, $calls, 'le contrôle doit trouver les appels existants');
        self::assertSame([], $errors, 'supprimer ces lignes avec deleteByCriteria()');
    }

    public function testTheCheckRefusesWhatGlpiWouldSkip(): void
    {
        $code = static fn (string $argument): string => "<?php\nnamespace GlpiPlugin\\Grcmanager;\n"
            . "use PluginGrcmanagerSecurityIncidentCost as Cost;\n"
            . 'class X { function f() { $this->' . self::METHOD . '(' . $argument . '); } }';

        self::assertSame(['calls' => 1, 'errors' => []], self::check($code('[Cost::class]')));
        self::assertSame(
            ['calls' => 1, 'errors' => []],
            self::check($code('[\PluginGrcmanagerSecurityIncident_Item::class, \CommonDBChild::class,]'))
        );
        // Classe du plugin qui hérite directement de CommonDBTM.
        self::assertCount(1, self::check($code('[Cost::class, SecurityIncidentIoc::class]'))['errors']);
        // Classe inconnue, et liste que la lecture du code ne permet pas de contrôler.
        self::assertCount(1, self::check($code('[\Unknown::class]'))['errors']);
        self::assertCount(1, self::check($code('$classes'))['errors']);
        self::assertCount(1, self::check($code('[Cost::class, ...$classes]'))['errors']);
        // Un commentaire n'est pas un appel.
        self::assertSame(0, self::check("<?php\n// \$this->" . self::METHOD . "([Foo::class]);")['calls']);
    }

    /**
     * @return array{calls: int, errors: list<string>}
     */
    private static function check(string $source): array
    {
        $code = self::withoutComments($source);
        $errors = [];
        $calls = (int) preg_match_all(
            '/(?:->|::)\s*' . self::METHOD . '\s*\(\s*(.*?)\s*\)\s*;/si',
            $code,
            $matches
        );
        foreach ($matches[1] as $argument) {
            if (preg_match('/^\[(\s*[\w\\\\]+::class\s*(?:,\s*[\w\\\\]+::class\s*)*),?\s*\]$/', $argument) !== 1) {
                $errors[] = 'la liste doit être écrite sur place, en Classe::class : ' . $argument;
                continue;
            }
            preg_match_all('/([\w\\\\]+)::class/', $argument, $names);
            foreach ($names[1] as $name) {
                $class = self::resolve($name, $code);
                if (!self::isConnexity($class)) {
                    $errors[] = $class . ' n\'hérite pas de CommonDBConnexity';
                }
            }
        }

        return ['calls' => $calls, 'errors' => $errors];
    }

    /**
     * Une classe de compatibilité est déclarée deux fois (GLPI 11 et 12) : chaque parent compte.
     */
    private static function isConnexity(string $class): bool
    {
        if (in_array($class, self::CORE_CONNEXITY, true)) {
            return true;
        }
        $file = self::fileOf($class);
        if ($file === null) {
            return false;
        }
        $code = self::withoutComments((string) file_get_contents($file));
        $short = substr((string) strrchr('\\' . $class, '\\'), 1);
        $pattern = '/\bclass\s+' . preg_quote($short, '/') . '\s+extends\s+([\w\\\\]+)/';
        if ((int) preg_match_all($pattern, $code, $matches) === 0) {
            return false;
        }
        foreach ($matches[1] as $parent) {
            if (!self::isConnexity(self::resolve($parent, $code))) {
                return false;
            }
        }

        return true;
    }

    private static function fileOf(string $class): ?string
    {
        $root = dirname(__DIR__, 2);
        $prefix = 'GlpiPlugin\\Grcmanager\\';
        if (str_starts_with($class, $prefix)) {
            $file = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

            return is_file($file) ? $file : null;
        }
        if (self::$incClasses === null) {
            self::$incClasses = [];
            foreach (glob($root . '/inc/*.class.php') ?: [] as $file) {
                $code = self::withoutComments((string) file_get_contents($file));
                if (preg_match('/\bclass\s+(\w+)/', $code, $match) === 1) {
                    self::$incClasses[$match[1]] = $file;
                }
            }
        }

        return self::$incClasses[$class] ?? null;
    }

    /** Nom complet d'une classe citée dans ce code (espace de noms, « use », alias). */
    private static function resolve(string $name, string $code): string
    {
        if (str_starts_with($name, '\\')) {
            return substr($name, 1);
        }
        [$first, $rest] = array_pad(explode('\\', $name, 2), 2, '');
        $suffix = $rest === '' ? '' : '\\' . $rest;
        preg_match_all('/^use\s+([\w\\\\]+)(?:\s+as\s+(\w+))?\s*;/m', $code, $uses, PREG_SET_ORDER);
        foreach ($uses as $use) {
            $alias = $use[2] ?? substr((string) strrchr('\\' . $use[1], '\\'), 1);
            if ($alias === $first) {
                return ltrim($use[1], '\\') . $suffix;
            }
        }
        $namespace = preg_match('/^namespace\s+([\w\\\\]+)\s*;/m', $code, $match) === 1 ? $match[1] . '\\' : '';

        return $namespace . $name;
    }

    private static function withoutComments(string $source): string
    {
        $code = '';
        foreach (\PhpToken::tokenize($source) as $token) {
            $code .= $token->is([T_COMMENT, T_DOC_COMMENT]) ? ' ' : $token->text;
        }

        return $code;
    }
}
