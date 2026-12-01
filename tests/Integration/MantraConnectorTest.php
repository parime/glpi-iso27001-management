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

use GlpiPlugin\Grcmanager\Install\MantraTables;
use GlpiPlugin\Grcmanager\Install\PhishingTables;
use GlpiPlugin\Grcmanager\MantraAwareness;
use GlpiPlugin\Grcmanager\PhishingCampaign;
use GlpiPlugin\Grcmanager\PhishingResult;
use GlpiPlugin\Grcmanager\Services\Training\MantraClient;
use GlpiPlugin\Grcmanager\Services\Training\MantraConfig;
use GlpiPlugin\Grcmanager\Tests\Mock\MockMantra;
use GlpiPlugin\Grcmanager\Training;
use Profile_User;

/**
 * Issue #1225 : synchronisation Mantra contre le faux serveur bâti sur la spécification officielle
 * (en mémoire) : formations et participations, avancement des personnes, campagnes mensuelles
 * d'hameçonnage, rapprochement par adresse, absence de doublon au second passage, lectures seules.
 * Assertions sur des nombres et des codes, jamais sur des textes traduits.
 */
final class MantraConnectorTest extends GrcmanagerIntegrationTestCase
{
    private MockMantra $mock;

    /** @var array<string, int> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        foreach ([MantraTables::LINKS, MantraTables::USERS] as $table) {
            $DB->delete($table, ['id' => ['>', 0]]);
        }
        \Config::setConfigurationValues(MantraConfig::CONTEXT, [
            MantraConfig::ENTITY_KEY   => '0',
            MantraConfig::LAST_RUN_KEY => '',
            PhishingCampaign::RETENTION_KEY => '0',
        ]);
        $this->mock = new MockMantra();
        foreach (MockMantra::EMAILS as $index => $email) {
            $id = $this->createTestUser('PHPUNIT-MANTRA-' . ($index + 1), 'Fictif', ['_useremails' => [-1 => $email]]);
            (new Profile_User())->add(['users_id' => $id, 'profiles_id' => 1, 'entities_id' => 0, 'is_recursive' => 1]);
            $this->users[$email] = $id;
        }
    }

    private function client(): MantraClient
    {
        $mock = $this->mock;

        return new MantraClient(
            'https://api.example.test/v1',
            MockMantra::CLIENT,
            MockMantra::SECRET,
            0,
            static function (string $method, string $url, array $headers, ?string $body) use ($mock): array {
                $parts = parse_url($url);
                $query = [];
                parse_str((string) ($parts['query'] ?? ''), $query);

                return $mock->handle($method, (string) $parts['path'], $query, $headers, $body);
            }
        );
    }

    /** @return array<int, array<string, mixed>> participations d'une formation, par utilisateur */
    private function participations(int $trainingId): array
    {
        global $DB;

        $rows = [];
        $request = [
            'FROM'  => Training::PARTICIPANTS_TABLE,
            'WHERE' => ['plugin_grcmanager_trainings_id' => $trainingId],
        ];
        foreach ($DB->request($request) as $row) {
            $rows[(int) $row['users_id']] = $row;
        }

        return $rows;
    }

    public function testSynchronizationFillsTrainingsUsersAndCampaigns(): void
    {
        $steps = MantraAwareness::synchronize($this->client());

        foreach ($steps as $step) {
            self::assertSame('', $step['error']);
            self::assertTrue($step['complete']);
        }
        self::assertSame(2, $steps['lessons']['created']);
        self::assertSame(3, $steps['users']['matched']);
        self::assertSame(1, $steps['users']['unmatched']);

        // Leçons devenues des formations en ligne notées sur 100, seuil de la société (80 %).
        $trainings = MantraAwareness::linkedIds(MantraAwareness::KIND_LESSON);
        self::assertCount(2, $trainings);
        $training = new Training();
        self::assertTrue($training->getFromDB($trainings[0]));
        self::assertSame('e_learning', $training->fields['format']);
        self::assertSame(100, (int) $training->fields['max_score']);
        self::assertSame(80, (int) $training->fields['pass_threshold']);

        [$one, $two, $three] = array_values($this->users);
        $byUser = $this->participations((int) $training->fields['id']);
        self::assertCount(3, $byUser);
        self::assertSame('completed', $byUser[$one]['completion_status']);
        self::assertSame('passed', $byUser[$one]['assessment_result']);
        self::assertSame(95.0, (float) $byUser[$one]['score']);
        self::assertSame('completed', $byUser[$two]['completion_status']);
        self::assertSame('failed', $byUser[$two]['assessment_result']);
        self::assertSame('pending', $byUser[$three]['completion_status']);

        // Avancement : personne non rapprochée gardée avec son adresse seulement.
        self::assertSame(3, countElementsInTable(MantraTables::USERS, ['users_id' => ['>', 0], 'identifier' => '']));
        self::assertSame(1, countElementsInTable(MantraTables::USERS, [
            'users_id' => 0, 'identifier' => MockMantra::UNKNOWN_EMAIL,
        ]));
        self::assertSame(1, MantraAwareness::dropOffCard()['number']);
        self::assertSame(50, MantraAwareness::completionCard()['number']);

        // Hameçonnage : une campagne par mois, une personne comptée une fois.
        $campaigns = MantraAwareness::linkedIds(MantraAwareness::KIND_MONTH);
        self::assertCount(2, $campaigns);
        $counts = [];
        foreach ($campaigns as $id) {
            $campaign = new PhishingCampaign();
            self::assertTrue($campaign->getFromDB($id));
            self::assertSame('Mantra', $campaign->fields['tool']);
            $counts[(string) $campaign->fields['campaign_date']] = PhishingCampaign::countsOf($campaign->fields)
                + ['unmatched' => (int) $campaign->fields['nb_unmatched']];
        }
        ksort($counts);
        [$previous, $current] = array_values($counts);
        self::assertSame(
            ['sent' => 3, 'opened' => 2, 'clicked' => 1, 'submitted' => 1, 'reported' => 1, 'unmatched' => 0],
            $previous
        );
        self::assertSame(
            ['sent' => 2, 'opened' => 2, 'clicked' => 1, 'submitted' => 0, 'reported' => 1, 'unmatched' => 1],
            $current
        );
        // Formation de rattrapage proposée à qui a cliqué ou communiqué des informations.
        $remedial = array_merge(
            PhishingResult::remedialUserIds($campaigns[0]),
            PhishingResult::remedialUserIds($campaigns[1])
        );
        sort($remedial);
        $expected = [$one, $two];
        sort($expected);
        self::assertSame($expected, $remedial);

        // Onglet de la fiche : deux leçons et deux simulations pour la première personne.
        $data = MantraAwareness::userData($one);
        self::assertNotNull($data);
        self::assertCount(2, $data['lessons']);
        self::assertCount(2, $data['simulations']);
        self::assertNull(MantraAwareness::userData($this->createTestUser('PHPUNIT-MANTRA-X', 'Fictif')));

        // Rien n'est envoyé à Mantra : le jeton, puis des lectures.
        $methods = array_count_values(array_column($this->mock->calls, 'method'));
        self::assertSame(['POST' => 1, 'GET' => 4], $methods);
    }

    public function testSecondSynchronizationAddsNoDuplicate(): void
    {
        MantraAwareness::synchronize($this->client());
        $trainings = countElementsInTable(Training::getTable());
        $campaigns = countElementsInTable(PhishingTables::CAMPAIGNS);
        $participants = countElementsInTable(Training::PARTICIPANTS_TABLE);
        $results = countElementsInTable(PhishingTables::RESULTS);
        $history = countElementsInTable('glpi_logs', ['itemtype' => PhishingCampaign::class]);

        $steps = MantraAwareness::synchronize($this->client());

        self::assertSame(0, $steps['lessons']['created']);
        self::assertSame(0, $steps['simulations']['campaigns']);
        self::assertSame($trainings, countElementsInTable(Training::getTable()));
        self::assertSame($campaigns, countElementsInTable(PhishingTables::CAMPAIGNS));
        self::assertSame($participants, countElementsInTable(Training::PARTICIPANTS_TABLE));
        self::assertSame($results, countElementsInTable(PhishingTables::RESULTS));
        // Mois inchangés : pas de nouvel import ni d'historique.
        self::assertSame($history, countElementsInTable('glpi_logs', ['itemtype' => PhishingCampaign::class]));
    }

    public function testAnonymizedCampaignIsNotImportedAgain(): void
    {
        MantraAwareness::synchronize($this->client());
        $campaign = new PhishingCampaign();
        self::assertTrue($campaign->getFromDB(MantraAwareness::linkedIds(MantraAwareness::KIND_MONTH)[0]));
        PhishingResult::anonymize($campaign);
        global $DB;
        $DB->update(MantraTables::LINKS, ['fingerprint' => ''], ['kind' => MantraAwareness::KIND_MONTH]);

        MantraAwareness::synchronize($this->client());

        self::assertSame(0, countElementsInTable(PhishingTables::RESULTS, [
            PhishingCampaign::FK => $campaign->getID(),
        ]));
    }

    public function testFailedAuthenticationChangesNothing(): void
    {
        $before = countElementsInTable(Training::getTable());
        $mock = $this->mock;
        $transport = static fn (string $method, string $url, array $headers, ?string $body): array
            => $mock->handle($method, (string) parse_url($url, PHP_URL_PATH), [], $headers, $body);
        $client = new MantraClient('https://api.example.test/v1', 'autre', 'autre', 0, $transport);

        $steps = MantraAwareness::synchronize($client);

        self::assertSame(MantraClient::ERROR_UNAUTHORIZED, $steps['users']['error']);
        self::assertSame($before, countElementsInTable(Training::getTable()));
        $lastRun = MantraConfig::lastRun();
        self::assertSame(MantraClient::ERROR_UNAUTHORIZED, $lastRun['steps']['simulations']['error'] ?? '');
    }
}
