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

use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\Risk;
use Migration;

/**
 * Issue #1513 (couverture) : une mise à jour du plugin rejoue toute l'installation
 * (plugin_grcmanager_install() -> Installer::install()) sur une base déjà installée. Rejouée, elle
 * ne doit rien dupliquer (droits, notifications, colonnes par défaut des listes, tâches planifiées,
 * catalogue des mesures et des exigences), ne jamais écraser ce que l'organisation a saisi
 * (applicabilité d'une mesure, état d'une exigence, risques), et seulement compléter ce qui manque.
 * C'est la garantie qu'une mise à jour ne détruit aucune preuve de la SoA ni du registre.
 *
 * L'installation modifie le schéma (ALTER TABLE), ce que GLPI refuse dans une transaction : elle
 * est rejouée hors de la transaction du test, comme le fait un déploiement. Les données préparées
 * par un test sont donc remises en état à la main (finally).
 */
final class InstallerReplayTest extends GrcmanagerIntegrationTestCase
{
    /**
     * Nombre de lignes du cœur et du plugin que l'installation sème.
     *
     * @return array<string, int>
     */
    private function seeded(): array
    {
        global $DB;

        $like = ['LIKE', 'GlpiPlugin\\\\Grcmanager\\\\%'];
        $count = static fn (string $table, array $where = []): int => countElementsInTable($table, $where);
        $rights = 0;
        foreach (
            $DB->request([
                'COUNT' => 'c',
                'FROM'  => 'glpi_profilerights',
                'WHERE' => ['name' => ['LIKE', '%grcmanager%']],
            ]) as $row
        ) {
            $rights = (int) $row['c'];
        }

        return [
            'profile rights'       => $rights,
            'notifications'        => $count('glpi_notifications', ['itemtype' => $like]),
            'notification targets' => (int) $DB->request([
                'COUNT'      => 'c',
                'FROM'       => 'glpi_notificationtargets',
                'INNER JOIN' => [
                    'glpi_notifications' => [
                        'FKEY' => ['glpi_notificationtargets' => 'notifications_id', 'glpi_notifications' => 'id'],
                    ],
                ],
                'WHERE'      => ['glpi_notifications.itemtype' => $like],
            ])->current()['c'],
            'templates'            => $count('glpi_notificationtemplates', ['itemtype' => $like]),
            'display preferences'  => $count('glpi_displaypreferences', ['itemtype' => $like, 'users_id' => 0]),
            'automatic actions'    => $count('glpi_crontasks', ['itemtype' => $like]),
            'controls'             => $count(Control::getTable(), ['entities_id' => 0]),
            'clauses'              => $count(IsmsRequirement::getTable()),
        ];
    }

    private function replay(): bool
    {
        global $DB;

        $DB->commit();
        ob_start();
        try {
            return (new Installer())->install(new Migration(PLUGIN_GRCMANAGER_VERSION));
        } finally {
            ob_end_clean();
            $DB->beginTransaction();
        }
    }

    public function testReplayingTheInstallationDuplicatesNothing(): void
    {
        $before = $this->seeded();
        foreach (['profile rights', 'notifications', 'display preferences', 'controls', 'clauses'] as $key) {
            $this->assertGreaterThan(0, $before[$key], $key . ' semés par l\'installation');
        }

        $this->assertTrue($this->replay());
        $this->assertSame($before, $this->seeded(), 'première reprise');
        $this->assertTrue($this->replay());
        $this->assertSame($before, $this->seeded(), 'seconde reprise');
    }

    public function testReplayingTheInstallationKeepsWhatTheOrganisationEntered(): void
    {
        global $DB;

        $control = $DB->request([
            'FROM'  => Control::getTable(),
            'WHERE' => ['entities_id' => 0],
            'ORDER' => 'id',
            'LIMIT' => 1,
        ])->current();
        $clause = $DB->request(['FROM' => IsmsRequirement::getTable(), 'ORDER' => 'id', 'LIMIT' => 1])->current();
        $this->assertIsArray($control);
        $this->assertIsArray($clause);
        $riskId = 0;

        try {
            // Une mesure déclarée non applicable, avec sa justification : preuve de la SoA.
            $DB->update(Control::getTable(), [
                'applicability'         => 'no',
                'justification'         => 'PHPU-1513 no such activity',
                'implementation_status' => 'implemented',
            ], ['id' => (int) $control['id']]);
            // Une exigence du système de management déjà traitée.
            $DB->update(IsmsRequirement::getTable(), ['status' => 'PHPU-1513'], ['id' => (int) $clause['id']]);
            // Un risque du registre.
            $riskId = (int) (new Risk())->add([
                'title' => 'PHPU-1513 replay risk', 'probability' => 'probable', 'impact' => 'high',
                'entities_id' => 0,
            ]);
            $this->assertGreaterThan(0, $riskId);
            $risk = Risk::getById($riskId)->fields;

            $this->assertTrue($this->replay());

            $after = $DB->request([
                'FROM' => Control::getTable(), 'WHERE' => ['id' => (int) $control['id']],
            ])->current();
            $this->assertSame('no', $after['applicability']);
            $this->assertSame('PHPU-1513 no such activity', $after['justification']);
            $this->assertSame('implemented', $after['implementation_status']);
            $this->assertSame('PHPU-1513', (string) $DB->request([
                'FROM'  => IsmsRequirement::getTable(),
                'WHERE' => ['id' => (int) $clause['id']],
            ])->current()['status'], 'état saisi conservé');
            $this->assertSame(1, countElementsInTable(IsmsRequirement::getTable(), [
                'code' => (string) $clause['code'],
            ]), 'aucune exigence en double');

            $replayed = Risk::getById($riskId)->fields;
            foreach (['title', 'probability', 'impact', 'risk_level', 'entities_id'] as $field) {
                $this->assertSame($risk[$field], $replayed[$field], $field);
            }
        } finally {
            // Préparé hors de la transaction annulée en fin de test (voir replay()) : remis en état.
            $DB->update(Control::getTable(), [
                'applicability'         => $control['applicability'],
                'justification'         => $control['justification'],
                'implementation_status' => $control['implementation_status'],
            ], ['id' => (int) $control['id']]);
            $DB->update(IsmsRequirement::getTable(), ['status' => $clause['status']], ['id' => (int) $clause['id']]);
            if ($riskId > 0) {
                $DB->delete(Risk::getTable(), ['id' => $riskId]);
                $DB->delete('glpi_logs', ['itemtype' => Risk::class, 'items_id' => $riskId]);
            }
            $DB->commit();
            $DB->beginTransaction();
        }
    }

    public function testAMissingCatalogueEntryIsSeededAgainOnce(): void
    {
        global $DB;

        $clause = $DB->request(['FROM' => IsmsRequirement::getTable(), 'ORDER' => 'id DESC', 'LIMIT' => 1])->current();
        $this->assertIsArray($clause);

        try {
            $DB->delete(IsmsRequirement::getTable(), ['id' => (int) $clause['id']]);
            $this->assertTrue($this->replay());
            $this->assertSame(1, countElementsInTable(IsmsRequirement::getTable(), [
                'code' => (string) $clause['code'],
            ]), 'exigence supprimée semée de nouveau, une seule fois');
        } finally {
            // Ligne d'origine remise, avec son identifiant et son état.
            $DB->delete(IsmsRequirement::getTable(), ['code' => (string) $clause['code']]);
            $DB->insert(IsmsRequirement::getTable(), $clause);
            $DB->commit();
            $DB->beginTransaction();
        }
    }

    public function testReplayingTheInstallationKeepsTheRightsGivenToProfiles(): void
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => 'glpi_profilerights',
            'WHERE' => ['name' => Installer::RIGHT_NAME],
            'ORDER' => 'profiles_id',
            'LIMIT' => 1,
        ])->current();
        $this->assertIsArray($row);
        $chosen = (int) $row['rights'] === READ ? 0 : READ;

        try {
            // Droit du plugin changé à la main par l'administrateur.
            $DB->update('glpi_profilerights', ['rights' => $chosen], ['id' => (int) $row['id']]);
            $this->assertTrue($this->replay());

            $this->assertSame($chosen, (int) $DB->request([
                'FROM'  => 'glpi_profilerights',
                'WHERE' => ['id' => (int) $row['id']],
            ])->current()['rights'], 'droit choisi par l\'administrateur conservé');
            $this->assertSame(1, countElementsInTable('glpi_profilerights', [
                'profiles_id' => (int) $row['profiles_id'], 'name' => Installer::RIGHT_NAME,
            ]));
        } finally {
            $DB->update('glpi_profilerights', ['rights' => (int) $row['rights']], ['id' => (int) $row['id']]);
            $DB->commit();
            $DB->beginTransaction();
        }
    }
}
