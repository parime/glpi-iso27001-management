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

use Closure;
use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\Block\EntraGraphConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\GoogleMfaConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\OktaMfaConnectorBlock;
use GlpiPlugin\Grcmanager\Install\MfaCoverageTables;
use GlpiPlugin\Grcmanager\MfaCoverage;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Access\GoogleMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\MfaDirectoryReader;
use GlpiPlugin\Grcmanager\Services\Access\MfaScheduleConfig;
use GlpiPlugin\Grcmanager\Services\Access\OktaMfaClient;
use GlpiPlugin\Grcmanager\Services\Access\OktaMfaConfig;

/**
 * Issue #917 : lecture directe d'Okta et de Google Workspace, lecture planifiée (tâche automatique
 * « mfasync », désactivée par défaut). Faux serveur Okta en mémoire (aucun appel réseau), comptes et
 * domaines fictifs (example.test). Aucune comparaison de texte traduit.
 */
final class MfaDirectConnectorsTest extends GrcmanagerIntegrationTestCase
{
    private int $entity;

    private int $otherEntity;

    private string $login = '';

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        MfaCoverage::reset();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $suffix = (string) random_int(1000, 9999);
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo MFA direct ' . $suffix);
        $this->otherEntity = $this->createTestEntity(0, 'PhpUnitDemo MFA autre ' . $suffix);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = (string) $this->entity;
        $_SESSION['glpiactive_entity'] = $this->entity;

        global $DB;
        $this->login = 'phpunitdemo.okta.' . $suffix;
        $id = $this->createTestUser('Demo', 'okta' . $suffix, ['name' => $this->login]);
        $DB->delete('glpi_profiles_users', ['users_id' => $id]);
        $DB->insert('glpi_profiles_users', [
            'users_id' => $id, 'profiles_id' => 1, 'entities_id' => $this->entity, 'is_recursive' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        MfaCoverage::reset();
        parent::tearDown();
    }

    /** Faux Okta : un compte rapprochable (login GLPI), un compte inconnu. */
    private function okta(int $factorsStatus = 200): OktaMfaClient
    {
        $base = 'https://example.okta.com/api/v1/users';
        $login = $this->login . '@example.test';
        $routes = [
            $base . '?limit=200'   => (string) json_encode([
                ['id' => '00u1', 'status' => 'ACTIVE', 'profile' => ['login' => $login, 'email' => $login]],
                ['id' => '00u2', 'status' => 'ACTIVE', 'profile' => [
                    'login' => 'nobody.demo@example.test', 'email' => 'nobody.demo@example.test',
                ]],
            ]),
            $base . '/00u1/factors' => (string) json_encode([
                ['id' => 'f1', 'factorType' => 'sms', 'provider' => 'OKTA', 'status' => 'ACTIVE'],
            ]),
            $base . '/00u2/factors' => (string) json_encode([
                ['id' => 'f2', 'factorType' => 'push', 'provider' => 'OKTA', 'status' => 'ACTIVE'],
            ]),
        ];
        $transport = static function (string $method, string $url) use ($routes, $factorsStatus): array {
            $status = str_ends_with($url, '/factors') ? $factorsStatus : 200;

            return ['status' => $status, 'body' => $routes[$url] ?? '[]', 'retry_after' => 0, 'headers' => []];
        };

        return new OktaMfaClient('example.okta.com', 'jeton-fictif', Closure::fromCallable($transport));
    }

    private function storedRows(string $provider, int $entity): int
    {
        return countElementsInTable(MfaCoverageTables::ACCOUNTS, ['provider' => $provider, 'entities_id' => $entity]);
    }

    public function testOktaReadOnClickIsStoredAsTheOktaImport(): void
    {
        $result = MfaCoverage::importFromProvider($this->okta());
        $this->assertSame('', $result['graph_error']);
        $this->assertSame(2, $result['imported']);
        $this->assertSame(1, $result['matched']);
        $this->assertSame(2, $this->storedRows('okta', $this->entity));

        // Relancée : remplace, sans doublon.
        MfaCoverage::importFromProvider($this->okta());
        $this->assertSame(2, $this->storedRows('okta', $this->entity));

        // Une lecture refusée ne remplace rien.
        $refused = MfaCoverage::importFromProvider($this->okta(403));
        $this->assertSame(MfaDirectoryReader::ERROR_FORBIDDEN, $refused['graph_error']);
        $this->assertSame(2, $this->storedRows('okta', $this->entity));

        // Profil en lecture seule : rien n'est écrit.
        MfaCoverage::clear('okta');
        $right = $_SESSION['glpiactiveprofile'][SectionRights::ACCESS];
        $_SESSION['glpiactiveprofile'][SectionRights::ACCESS] = READ;
        try {
            $this->assertSame(['rights'], MfaCoverage::importFromProvider($this->okta())['errors']);
            $this->assertSame(0, $this->storedRows('okta', $this->entity));
        } finally {
            $_SESSION['glpiactiveprofile'][SectionRights::ACCESS] = $right;
        }
    }

    public function testScheduledReadingStoresInTheChosenEntity(): void
    {
        // La session regarde une autre entité : la lecture planifiée range dans l'entité choisie.
        $_SESSION['glpiactive_entity'] = $this->otherEntity;
        $_SESSION['glpiactiveentities'] = [$this->otherEntity];
        $_SESSION['glpiactiveentities_string'] = (string) $this->otherEntity;

        $result = MfaCoverage::readScheduled($this->okta(), $this->entity);
        $this->assertSame('', $result['graph_error']);
        $this->assertSame(1, $result['matched'], 'Rapprochement avec les comptes de l\'entité choisie.');
        $this->assertSame(2, $this->storedRows('okta', $this->entity));
        $this->assertSame(0, $this->storedRows('okta', $this->otherEntity));

        MfaCoverage::readScheduled($this->okta(), $this->entity);
        $this->assertSame(2, $this->storedRows('okta', $this->entity), 'Relancée sans doublon.');
    }

    public function testAutomaticActionIsDisabledByDefaultAndFollowsTheSwitches(): void
    {
        $task = new CronTask();
        $this->assertTrue($task->getFromDBbyName(MfaCoverage::class, MfaCoverage::CRON_NAME));
        $this->assertNotSame([], MfaCoverage::cronInfo(MfaCoverage::CRON_NAME));
        $this->assertSame([], MfaCoverage::cronInfo('other'));
        foreach (MfaScheduleConfig::PROVIDERS as $provider) {
            MfaScheduleConfig::save($provider, false, 0);
        }
        MfaCoverage::syncCron();
        $this->assertFalse(MfaCoverage::cronState()['active']);

        $this->assertNotSame([], MfaScheduleConfig::saveFromPost('okta', [
            'mfa_auto_okta' => '1', 'mfa_auto_entities_id_okta' => (string) $this->entity,
        ]));
        $this->assertTrue(MfaScheduleConfig::isEnabled('okta'));
        $this->assertSame($this->entity, MfaScheduleConfig::entity('okta'));
        $this->assertTrue(MfaCoverage::cronState()['active']);
        // Ancien formulaire sans ces champs : rien ne change.
        $this->assertSame([], MfaScheduleConfig::saveFromPost('okta', []));
        $this->assertTrue(MfaScheduleConfig::isEnabled('okta'));

        MfaScheduleConfig::saveFromPost('okta', ['mfa_auto_okta' => '0']);
        $this->assertFalse(MfaCoverage::cronState()['active']);
    }

    public function testSettingsKeepSecretsEncryptedAndBlocksNeverShowThem(): void
    {
        global $DB;

        $this->assertFalse(OktaMfaConfig::save('not a domain/x', '', false)['saved']);
        $saved = OktaMfaConfig::save('https://Example.okta.com/', 'jeton-okta-fictif', false);
        $this->assertTrue($saved['saved']);
        $this->assertSame('example.okta.com', OktaMfaConfig::domain());
        $this->assertSame('changed', $saved['changes'][OktaMfaConfig::TOKEN_KEY]);
        $this->assertTrue(OktaMfaConfig::isConfigured());
        $stored = $DB->request([
            'SELECT' => ['value'],
            'FROM'   => 'glpi_configs',
            'WHERE'  => ['context' => OktaMfaConfig::CONTEXT, 'name' => OktaMfaConfig::TOKEN_KEY],
        ])->current();
        $this->assertNotSame('jeton-okta-fictif', (string) ($stored['value'] ?? ''), 'Jeton chiffré en base.');

        $this->assertFalse(GoogleMfaConfig::save('admin@example.test', '', 'pas une clé', false)['saved']);
        $this->assertFalse(GoogleMfaConfig::save('admin@example.test', 'x&y', '', false)['saved']);
        $keyJson = (string) json_encode([
            'type'         => 'service_account',
            'client_email' => 'grc-reader@example-project.iam.gserviceaccount.test',
            'private_key'  => "-----BEGIN PRIVATE KEY-----\nZmljdGlm\n-----END PRIVATE KEY-----\n",
        ]);
        $this->assertTrue(GoogleMfaConfig::save('admin@example.test', '', $keyJson, false)['saved']);
        $this->assertTrue(GoogleMfaConfig::isConfigured());
        $this->assertSame(GoogleMfaConfig::DEFAULT_CUSTOMER, GoogleMfaConfig::customer());
        $this->assertSame('grc-reader@example-project.iam.gserviceaccount.test', GoogleMfaConfig::serviceAccount());

        $renderer = TemplateRenderer::getInstance();
        $context = ['csrf_token' => 'fictif-csrf', 'can_edit_config' => true, 'can_edit_sensitive' => false];
        $okta = $renderer->render(OktaMfaConnectorBlock::template(), OktaMfaConnectorBlock::data() + $context);
        $this->assertStringContainsString('name="save_mfa_okta"', $okta);
        $this->assertStringContainsString('name="test_mfa_okta"', $okta);
        $this->assertStringContainsString('name="mfa_auto_okta"', $okta);
        $this->assertStringNotContainsString('jeton-okta-fictif', $okta);
        $google = $renderer->render(GoogleMfaConnectorBlock::template(), GoogleMfaConnectorBlock::data() + $context);
        $this->assertStringContainsString('name="save_mfa_google"', $google);
        $this->assertStringContainsString('name="mfa_auto_google"', $google);
        $this->assertStringNotContainsString('PRIVATE KEY', $google);
        $this->assertStringNotContainsString('ZmljdGlm', $google);
        $graph = $renderer->render(EntraGraphConnectorBlock::template(), EntraGraphConnectorBlock::data() + $context);
        $this->assertStringContainsString('name="mfa_auto_entra"', $graph);

        // Lecture seule : blocs affichés sans bouton d'enregistrement.
        $readOnly = ['can_edit_config' => false] + $context;
        $okta = $renderer->render(OktaMfaConnectorBlock::template(), OktaMfaConnectorBlock::data() + $readOnly);
        $this->assertStringNotContainsString('name="save_mfa_okta"', $okta);

        // Page d'exploitation : « Lire maintenant » pour les fournisseurs configurés, lien vers la
        // configuration, aucun champ de secret.
        $html = $renderer->render('@grcmanager/mfa_coverage.html.twig', MfaCoverage::pageData());
        $this->assertStringContainsString('id="grc-mfa-direct"', $html);
        $this->assertStringContainsString('name="fetch_mfa_provider"', $html);
        $this->assertStringContainsString('value="okta"', $html);
        $this->assertStringContainsString('value="google"', $html);
        $this->assertStringNotContainsString('type="password"', $html);
        $this->assertInstanceOf(OktaMfaClient::class, MfaCoverage::reader('okta'));
        $this->assertNotNull(MfaCoverage::reader('google'));
        $this->assertNull(MfaCoverage::reader('other'));

        OktaMfaConfig::save('', '', true);
        GoogleMfaConfig::save('', '', '', true);
        $this->assertFalse(OktaMfaConfig::isConfigured());
        $this->assertFalse(GoogleMfaConfig::isConfigured());
        $this->assertNull(MfaCoverage::reader('okta'));
    }
}
