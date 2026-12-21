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

use CommonDBTM;
use GlpiPlugin\Grcmanager\Tests\Integration\GrcmanagerIntegrationTestCase;
use NotificationTarget;
use ReflectionClass;
use ReflectionMethod;

/**
 * Issue « Couverture des tests » : pages du plugin (méthodes statiques show...() sans paramètre) et
 * cibles de notification (balises, données de chaque événement), rendues sans erreur pour le
 * super-administrateur, sur une base vide de données métier.
 */
final class PagesAndNotificationsTest extends GrcmanagerIntegrationTestCase
{
    private const PAGE_METHOD = '/^(show[A-Z]\w*|pageData|summary|overview|dashboardData|registerData|reportData'
        . '|indicators|evidence\w*)$/';

    /** Exports et téléchargements : ils envoient des en-têtes HTTP, hors d'un test. */
    private const SKIPPED = '/(Export|Csv|Pdf|Download)/';

    private static function quietly(callable $call): mixed
    {
        ob_start();
        try {
            return $call();
        } finally {
            ob_end_clean();
        }
    }

    public function testPagesRender(): void
    {
        $checked = 0;
        foreach (PluginClasses::all() as $class) {
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_STATIC) as $method) {
                if (
                    !$method->isPublic() || $method->class !== $class
                    || $method->getNumberOfRequiredParameters() !== 0
                    || preg_match(self::PAGE_METHOD, $method->name) !== 1
                    || preg_match(self::SKIPPED, $method->name) === 1
                ) {
                    continue;
                }
                self::quietly(static fn () => $method->invoke(null));
                $checked++;
            }
        }
        $this->assertGreaterThan(50, $checked);
    }

    /** Élément suivi par la cible (GlpiPlugin\Grcmanager\X pour NotificationTargetX), créé avec un nom. */
    private static function itemFor(string $targetClass): ?CommonDBTM
    {
        if (preg_match('/^GlpiPlugin\\\\Grcmanager\\\\NotificationTarget(\w+)$/', $targetClass, $match) !== 1) {
            return null;
        }
        $itemtype = 'GlpiPlugin\\Grcmanager\\' . $match[1];
        if (!is_subclass_of($itemtype, CommonDBTM::class)) {
            return null;
        }
        $item = new $itemtype();
        try {
            $id = $item->add(['name' => 'PhpUnitCov', 'entities_id' => 0]);
        } catch (\Glpi\Exception\Database\StatementException | \TypeError) {
            return null;
        }

        return $id && $item->getFromDB((int) $id) ? $item : null;
    }

    public function testNotificationTargetsDescribeTheirTagsAndFillTheirData(): void
    {
        $targets = 0;
        $events = 0;
        foreach (PluginClasses::all() as $class) {
            // Incident de sécurité : cible bâtie sur les objets ITIL de GLPI, testée à part.
            if (!is_subclass_of($class, NotificationTarget::class) || !str_starts_with($class, 'GlpiPlugin\\')) {
                continue;
            }
            $item = self::itemFor($class);
            $target = new $class(0, '', $item);
            $target->getTags();
            $this->assertNotEmpty($target->tag_descriptions, $class);
            $targets++;
            if ($item === null) {
                continue;
            }
            foreach (array_keys($target->getEvents()) as $event) {
                $eventTarget = new $class(0, (string) $event, $item);
                self::quietly(static function () use ($eventTarget, $event): void {
                    $eventTarget->addDataForTemplate((string) $event, []);
                    $eventTarget->addNotificationTargets(0);
                    $eventTarget->addSpecificTargets(['type' => \Notification::USER_TYPE, 'items_id' => 1], []);
                });
                $this->assertIsArray($eventTarget->data, $class . ' ' . $event);
                $events++;
            }
        }
        $this->assertGreaterThan(20, $targets);
        $this->assertGreaterThan(20, $events);
    }
}
