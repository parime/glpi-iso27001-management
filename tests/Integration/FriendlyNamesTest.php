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

use GlpiPlugin\Grcmanager\BreachExposure;
use GlpiPlugin\Grcmanager\CanonicalProduct;
use GlpiPlugin\Grcmanager\CpeReference;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\ProductAlias;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Fiches sans champ « name » : leur titre, le fil d'Ariane et les messages de GLPI (« Élément
 * supprimé : ... ») affichaient « N/A ».
 */
final class FriendlyNamesTest extends GrcmanagerIntegrationTestCase
{
    /**
     * @return array<string, array{class-string<\CommonDBTM>, array<string, mixed>, string}>
     */
    public static function items(): array
    {
        return [
            'produit'  => [CanonicalProduct::class, ['manufacturer' => 'Acme', 'product' => 'Coffre'], 'Acme Coffre'],
            'cpe'      => [CpeReference::class, ['cpe' => 'cpe:2.3:a:acme:coffre'], 'cpe:2.3:a:acme:coffre'],
            'alias'    => [ProductAlias::class, ['alias' => 'Coffre Acme'], 'Coffre Acme'],
            'fuite'    => [
                BreachExposure::class,
                ['breach_title' => 'Fuite Acme', 'breach_name' => 'acme'],
                'Fuite Acme',
            ],
            'fuite 2'  => [BreachExposure::class, ['breach_title' => '', 'breach_name' => 'acme'], 'acme'],
            'exigence' => [IsmsRequirement::class, ['code' => '6.1.2'], '6.1.2 '],
        ];
    }

    /**
     * @param class-string<\CommonDBTM> $class
     * @param array<string, mixed> $fields
     */
    #[DataProvider('items')]
    public function testItemHasAReadableName(string $class, array $fields, string $expected): void
    {
        $item = new $class();
        $item->fields = $fields;
        $this->assertStringStartsWith($expected, $item->getName());
        $this->assertNotSame(NOT_AVAILABLE, $item->getName());
    }
}
