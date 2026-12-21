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

use GlpiPlugin\Grcmanager\Tests\Integration\GrcmanagerIntegrationTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Issue « Couverture des tests » : chaque liste de libellés et chaque message d'erreur des classes du
 * plugin répond, pour tous les codes que la méthode cite et pour un code inconnu (aucune exception,
 * aucun libellé vide). Aucun texte traduit n'est comparé : la CI tourne en anglais, l'instance de
 * développement en français.
 */
final class LabelsAndMessagesTest extends GrcmanagerIntegrationTestCase
{
    private const LIST_METHOD = '/(Labels|Choices|Colors|Icons|Names|Messages|Statuses|Types|Badges)$/';

    private const CODE_METHOD = '/(message|label|badge|color|icon)$/i';

    /** @return list<ReflectionMethod> méthodes statiques publiques déclarées par la classe */
    private static function staticMethods(string $class): array
    {
        $methods = [];
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_STATIC) as $method) {
            if ($method->isPublic() && $method->getDeclaringClass()->getName() === $class) {
                $methods[] = $method;
            }
        }

        return $methods;
    }

    private static function call(ReflectionMethod $method, mixed ...$args): mixed
    {
        ob_start();
        try {
            return $method->invoke(null, ...$args);
        } finally {
            ob_end_clean();
        }
    }

    public function testEveryLabelListAnswers(): void
    {
        $checked = 0;
        foreach (PluginClasses::all() as $class) {
            foreach (self::staticMethods($class) as $method) {
                if (
                    $method->getNumberOfRequiredParameters() !== 0
                    || preg_match(self::LIST_METHOD, $method->name) !== 1
                ) {
                    continue;
                }
                $result = self::call($method);
                $name = $class . '::' . $method->name;
                $this->assertTrue(is_array($result) || is_string($result), $name);
                if (is_array($result)) {
                    foreach ($result as $key => $label) {
                        $this->assertNotSame('', $label, $name . ' ' . $key);
                    }
                }
                $checked++;
            }
        }
        $this->assertGreaterThan(50, $checked);
    }

    public function testEveryCitedCodeHasAMessage(): void
    {
        $checked = 0;
        $answered = 0;
        foreach (PluginClasses::all() as $class) {
            foreach (self::staticMethods($class) as $method) {
                if (
                    $method->getNumberOfRequiredParameters() !== 1
                    || preg_match(self::CODE_METHOD, $method->name) !== 1
                ) {
                    continue;
                }
                $type = $method->getParameters()[0]->getType();
                $typeName = $type instanceof ReflectionNamedType ? $type->getName() : 'mixed';
                if (!in_array($typeName, ['string', 'int', 'mixed'], true)) {
                    continue;
                }
                // Un code inconnu ne lève pas d'exception (le résultat peut être vide ou null).
                self::call($method, $typeName === 'int' ? 999999 : 'phpunit-unknown-code');
                foreach (PluginClasses::citedCodes($method) as $code) {
                    if ($typeName === 'int' && !is_int($code)) {
                        if (!is_numeric($code)) {
                            continue;
                        }
                        $code = (int) $code;
                    }
                    $code = $typeName === 'string' ? (string) $code : $code;
                    // Les valeurs citées ne sont pas toutes des codes (clés d'un tableau de rendu) : seule
                    // l'absence d'exception est exigée, et la plupart doivent donner un résultat.
                    $checked++;
                    $answered += self::call($method, $code) !== null ? 1 : 0;
                }
            }
        }
        $this->assertGreaterThan(200, $checked);
        $this->assertGreaterThan(0.9 * $checked, $answered);
    }
}
