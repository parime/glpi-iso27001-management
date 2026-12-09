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

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\TrainingResultsPrivacyTables;
use GlpiPlugin\Grcmanager\Services\Dashboard\DashboardCardService;
use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\TrainingResultsPrivacy;
use Profile;
use ProfileRight;

/**
 * Issue #1426 : droit « Lire les résultats nominatifs » des formations (migration, formulaire) et
 * seuil minimal de répondants du tableau de bord. Données fictives ; aucun libellé comparé.
 */
final class TrainingResultsPrivacyTest extends GrcmanagerIntegrationTestCase
{
    private function profile(string $name, int $grcRights): int
    {
        $id = (int) (new Profile())->add(['name' => $name . '-' . mt_rand(100000, 999999), 'interface' => 'central']);
        $this->assertGreaterThan(0, $id);
        ProfileRight::updateProfileRights($id, [Installer::RIGHT_NAME => $grcRights]);

        return $id;
    }

    private function rightOf(int $profileId): int
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['rights'],
            'FROM'   => 'glpi_profilerights',
            'WHERE'  => ['profiles_id' => $profileId, 'name' => TrainingResultsPrivacy::RIGHT],
        ])->current();

        return (int) ($row['rights'] ?? -1);
    }

    public function testMigrationKeepsTheRightForTheProfilesThatReadTrainings(): void
    {
        global $DB;

        $reader = $this->profile('lecteur-1426', READ);
        $editor = $this->profile('redacteur-1426', READ | UPDATE | CREATE);
        $none = $this->profile('sans-droit-1426', 0);

        // Instance d'avant l'issue : le droit n'existe pas encore.
        $DB->delete('glpi_profilerights', ['name' => TrainingResultsPrivacy::RIGHT]);
        TrainingResultsPrivacyTables::migrate(new \Migration('1.0.0'));

        $this->assertSame(READ, $this->rightOf($reader));
        $this->assertSame(READ, $this->rightOf($editor));
        $this->assertSame(0, $this->rightOf($none));
        $superAdmin = (int) $DB->request([
            'SELECT' => ['id'], 'FROM' => 'glpi_profiles', 'WHERE' => ['name' => 'Super-Admin'],
        ])->current()['id'];
        $this->assertSame(READ, $this->rightOf($superAdmin));

        // Rejouable : un droit retiré par l'administrateur n'est pas rendu à la mise à jour suivante.
        ProfileRight::updateProfileRights($reader, [TrainingResultsPrivacy::RIGHT => 0]);
        TrainingResultsPrivacyTables::migrate(new \Migration('1.0.0'));
        $this->assertSame(0, $this->rightOf($reader));
    }

    public function testWithoutTheRightTheFormKeepsTheSavedResults(): void
    {
        global $DB;

        $alice = $this->createTestUser('Alice', 'Fictive1426');
        $training = new Training();
        $id = (int) $training->add([
            'title' => 'Sensibilisation fictive 1426', 'participants' => [$alice],
            'max_score' => 10, 'pass_threshold' => 80,
        ]);
        $this->assertGreaterThan(0, $id);
        $DB->update(Training::PARTICIPANTS_TABLE, ['assessment_result' => 'passed', 'score' => 9], [
            'plugin_grcmanager_trainings_id' => $id, 'users_id' => $alice,
        ]);

        $saved = $_SESSION['glpiactiveprofile'][TrainingResultsPrivacy::RIGHT] ?? 0;
        $_SESSION['glpiactiveprofile'][TrainingResultsPrivacy::RIGHT] = 0;
        try {
            $this->assertFalse(TrainingResultsPrivacy::canReadNominative());
            // Le formulaire sans le droit n'envoie ni note ni résultat.
            $this->assertTrue($training->update([
                'id' => $id, 'participants' => [$alice],
                'participant_status' => [$alice => 'completed'], 'participant_date' => [$alice => '2026-01-15'],
            ]));
        } finally {
            $_SESSION['glpiactiveprofile'][TrainingResultsPrivacy::RIGHT] = $saved;
        }

        $row = Training::getParticipants($id)[0];
        $this->assertSame('completed', $row['completion_status']);
        $this->assertSame('passed', $row['assessment_result']);
        $this->assertSame(9.0, $row['score']);
    }

    public function testDashboardPassRateIsHiddenBelowTheThreshold(): void
    {
        global $DB;

        $bob = $this->createTestUser('Bob', 'Fictif1426');
        $id = (int) (new Training())->add(['title' => 'Carte fictive 1426', 'participants' => [$bob]]);
        $DB->update(Training::PARTICIPANTS_TABLE, ['assessment_result' => 'failed'], [
            'plugin_grcmanager_trainings_id' => $id, 'users_id' => $bob,
        ]);
        $assessed = (int) $DB->request([
            'COUNT' => 'c',
            'FROM'  => Training::PARTICIPANTS_TABLE,
            'WHERE' => ['assessment_result' => ['<>', 'not_applicable']],
        ])->current()['c'];
        $label = 'Carte fictive 1426';

        // Seuil juste au-dessus du nombre d'évalués de l'instance : masqué (taux 0, libellé changé).
        $threshold = (string) min(100, $assessed + 1);
        TrainingResultsPrivacy::saveMinRespondents([TrainingResultsPrivacy::CONFIG_KEY => $threshold]);
        $card = DashboardCardService::trainingPassRate(['label' => $label]);
        if ($assessed > 0 && $assessed < 100) {
            $this->assertSame(0, $card['number']);
            $this->assertNotSame($label, $card['label']);
            $this->assertStringContainsString($label, $card['label']);
        }

        // Seuil de 1 : le libellé est celui demandé.
        TrainingResultsPrivacy::saveMinRespondents([TrainingResultsPrivacy::CONFIG_KEY => '1']);
        $this->assertSame($label, DashboardCardService::trainingPassRate(['label' => $label])['label']);
    }
}
