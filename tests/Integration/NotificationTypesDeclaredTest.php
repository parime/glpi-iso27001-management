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

use Notification;
use NotificationTarget;

/**
 * Issue #2010 : chaque notification du plugin s'ouvre, s'enregistre et s'active dans Configuration >
 * Notifications. GLPI n'y propose que les types déclarés dans setup.php (notificationtemplates_types) ;
 * pour un autre, le champ « Type » est vide et l'enregistrement est refusé.
 *
 * Les notifications sont celles que l'installation a créées, sans liste écrite ici : une future
 * notification dont le type n'est pas déclaré fait échouer ce test.
 */
final class NotificationTypesDeclaredTest extends GrcmanagerIntegrationTestCase
{
    /** @return list<string> types proposés dans les fiches des notifications et des modèles */
    private static function declaredTypes(): array
    {
        global $CFG_GLPI;

        return array_values($CFG_GLPI['notificationtemplates_types']);
    }

    /**
     * Lignes d'une table de notifications qui portent un type du plugin.
     *
     * @return list<array<string, mixed>>
     */
    private static function pluginRows(string $table): array
    {
        global $DB;

        $rows = [];
        foreach ($DB->request(['FROM' => $table]) as $row) {
            $plugin = isPluginItemType((string) $row['itemtype']);
            if ($plugin !== false && strtolower((string) $plugin['plugin']) === 'grcmanager') {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private static function help(string $itemtype): string
    {
        return $itemtype . ' : type à ajouter à la liste « notificationtemplates_types » de setup.php, sinon '
            . 'la notification ne peut pas être activée depuis sa fiche.';
    }

    public function testEveryInstalledNotificationCanBeSavedFromItsForm(): void
    {
        $rows = self::pluginRows('glpi_notifications');
        $this->assertNotSame([], $rows, 'notifications créées à l\'installation');

        foreach ($rows as $row) {
            $itemtype = (string) $row['itemtype'];
            $this->assertContains($itemtype, self::declaredTypes(), self::help($itemtype));

            // GLPI retire l'onglet principal de la fiche quand le type n'est pas un objet de la base.
            $notification = new Notification();
            $this->assertTrue($notification->getFromDB((int) $row['id']));
            $this->assertArrayHasKey('Notification$main', $notification->defineAllTabs(), $itemtype);

            // La fiche affiche le nom du type et l'événement choisi.
            $item = getItemForItemtype($itemtype);
            $this->assertNotFalse($item, $itemtype);
            $this->assertNotSame('', $item->getTypeName(1), $itemtype);
            $target = NotificationTarget::getInstanceByType($itemtype);
            $this->assertInstanceOf(NotificationTarget::class, $target, $itemtype);
            $this->assertArrayHasKey((string) $row['event'], $target->getAllEvents(), $itemtype);
        }
    }

    public function testEveryInstalledTemplateCanBeSavedFromItsForm(): void
    {
        $rows = self::pluginRows('glpi_notificationtemplates');
        $this->assertNotSame([], $rows, 'modèles créés à l\'installation');

        foreach ($rows as $row) {
            $itemtype = (string) $row['itemtype'];
            $this->assertContains($itemtype, self::declaredTypes(), self::help($itemtype));
        }
    }

    /** Notifications créées plus tard (canal d'équipe) ou par l'administrateur : tout type qui a une cible. */
    public function testEveryNotificationTargetOfThePluginHasADeclaredType(): void
    {
        $root = dirname(__DIR__, 2);
        $files = array_merge(
            glob($root . '/src/NotificationTarget*.php') ?: [],
            glob($root . '/inc/notificationtarget*.class.php') ?: []
        );
        $this->assertNotSame([], $files);

        $expected = array_map(static fn (string $file): string => strtolower(
            (string) preg_replace('/^notificationtarget|(\.class)?\.php$/i', '', basename($file))
        ), $files);
        $declared = [];
        foreach (self::declaredTypes() as $itemtype) {
            $plugin = isPluginItemType($itemtype);
            if ($plugin !== false && strtolower((string) $plugin['plugin']) === 'grcmanager') {
                $declared[] = strtolower((string) $plugin['class']);
            }
        }

        $this->assertSame([], array_values(array_diff($expected, $declared)), 'cible sans type déclaré dans setup.php');
    }
}
