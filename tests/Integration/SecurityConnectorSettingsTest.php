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

use CronTask;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Config\Block\CrowdStrikeFalconBlock;
use GlpiPlugin\Grcmanager\Config\Block\DependencyTrackBlock;
use GlpiPlugin\Grcmanager\Config\Block\EntraGraphConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\EsetProtectBlock;
use GlpiPlugin\Grcmanager\Config\Block\EvidenceSourceBlock;
use GlpiPlugin\Grcmanager\Config\Block\GoogleMfaConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\OktaMfaConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\SophosCentralBlock;
use GlpiPlugin\Grcmanager\Config\Block\TenableScBlock;
use GlpiPlugin\Grcmanager\Config\Block\TrendVisionOneBlock;
use GlpiPlugin\Grcmanager\Config\EvidenceSourceSettings;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig;
use GlpiPlugin\Grcmanager\Services\Access\GoogleMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\OktaMfaConfig;
use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackConfig;
use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconConfig;
use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralConfig;
use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneConfig;
use GlpiPlugin\Grcmanager\Services\TenableSc\TenableScConfig;
use GlpiPlugin\Grcmanager\TrendVisionOneAlert;

/**
 * Issue #1513 : blocs de réglages des connecteurs de sécurité (EDR ESET PROTECT et Sophos Central,
 * Tenable Security Center, Dependency-Track, MFA Okta, Google Workspace et Microsoft Graph, sources
 * de preuves SharePoint). Enregistrement refusé sans le droit de modification, valeurs invalides
 * refusées sans rien écrire, secrets chiffrés en base et jamais réaffichés, tâche planifiée qui suit
 * l'interrupteur, essai de connexion sans configuration ou vers une adresse interne refusé sans
 * appel réseau. Messages vérifiés par leur type, jamais par leur texte.
 */
final class SecurityConnectorSettingsTest extends GrcmanagerIntegrationTestCase
{
    use SettingsBlockSession;

    /** Valeurs fictives (aucun vrai service n'est appelé). */
    private const FAKE_SOPHOS = 'PHPU1513-SOPHOS-1';
    private const FAKE_TENABLE = 'PHPU1513-TENABLE-1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openBlockSession();
        // Adresses internes refusées : règle par défaut, quel que soit le réglage de l'instance.
        Http::setAllowPrivateNetworks(false);
    }

    protected function tearDown(): void
    {
        $this->closeBlockSession();
        parent::tearDown();
    }

    private function cronState(string $itemtype, string $name): ?int
    {
        $task = new CronTask();

        return $task->getFromDBbyName($itemtype, $name) ? (int) $task->fields['state'] : null;
    }

    public function testNothingIsSavedWithoutTheUpdateRight(): void
    {
        $before = $this->configRows();
        $this->readOnlyProfile();
        $posts = [
            EsetProtectBlock::class         => ['save_eset' => '1', 'eset_password' => 'PHPU1513-PW'],
            SophosCentralBlock::class       => ['test_sophos' => '1'],
            CrowdStrikeFalconBlock::class   => ['save_falcon' => '1', 'falcon_client_secret' => 'PHPU1513-CS'],
            TrendVisionOneBlock::class      => ['save_trendv1' => '1', 'trendv1_api_key' => 'PHPU1918'],
            TenableScBlock::class           => ['save_tenablesc' => '1', 'tenablesc_secret_key' => 'PHPU1513'],
            DependencyTrackBlock::class     => ['save_dtrack' => '1', 'dtrack_api_key' => 'PHPU1513'],
            OktaMfaConnectorBlock::class    => ['save_mfa_okta' => '1', 'mfa_okta_token' => 'PHPU1513'],
            GoogleMfaConnectorBlock::class  => ['save_mfa_google' => '1', 'mfa_google_admin' => 'a@example.test'],
            EntraGraphConnectorBlock::class => ['save_mfa_graph' => '1', 'mfa_graph_secret' => 'PHPU1513'],
            EvidenceSourceBlock::class      => ['save_evidence_sources' => '1', 'evidence_source_max_mb' => '5'],
        ];
        foreach ($posts as $block => $post) {
            $this->assertSame('denied', $this->submit($block, $post)['result'], $block);
            $this->assertSame('ignored', $this->submit($block, ['PHPU1513_other' => '1'])['result'], $block);
        }
        $this->assertSame($before, $this->configRows());
    }

    public function testEsetPasswordIsEncryptedKeptAndClearedAndTheTaskFollowsTheSwitch(): void
    {
        $post = [
            'save_eset'        => '1',
            'eset_enabled'     => '1',
            'eset_region'      => 'DE',
            'eset_username'    => ' api@example.test ',
            'eset_password'    => 'PHPU1513-ESET-PW',
            'eset_entities_id' => '0',
            'eset_timeout'     => '25',
        ];
        $result = $this->submit(EsetProtectBlock::class, $post);
        $this->assertSame('redirect', $result['result']);
        $this->assertSame(0, $result['errors']);
        $this->assertSame('de', EsetProtectConfig::region());
        $this->assertSame('api@example.test', EsetProtectConfig::username());
        $this->assertSame(25, EsetProtectConfig::timeout());
        $this->assertTrue(EsetProtectConfig::isEnabled());
        $this->assertEncrypted(EsetProtectConfig::PASSWORD_KEY, 'PHPU1513-ESET-PW');
        $this->assertSame('PHPU1513-ESET-PW', EsetProtectConfig::password());
        $cron = [\GlpiPlugin\Grcmanager\EsetProtectAlert::class, \GlpiPlugin\Grcmanager\EsetProtectAlert::CRON_NAME];
        $this->assertSame(CronTask::STATE_WAITING, $this->cronState(...$cron), 'tâche planifiée activée');

        // Mot de passe vide : gardé ; région inconnue : la précédente reste.
        $this->submit(EsetProtectBlock::class, ['eset_password' => '', 'eset_region' => 'mars'] + $post);
        $this->assertSame('PHPU1513-ESET-PW', EsetProtectConfig::password());
        $this->assertSame('de', EsetProtectConfig::region());
        $html = $this->renderBlock(EsetProtectBlock::template(), EsetProtectBlock::data());
        $this->assertStringContainsString('id="' . EsetProtectBlock::ANCHOR . '"', $html);
        $this->assertStringNotContainsString('PHPU1513-ESET-PW', $html);

        // Effacement : connecteur désactivé (pas de lecture sans mot de passe).
        $this->submit(EsetProtectBlock::class, ['eset_clear_password' => '1', 'eset_password' => ''] + $post);
        $this->assertFalse(EsetProtectConfig::hasPassword());
        $this->assertFalse(EsetProtectConfig::isEnabled());
        $this->assertFalse(EsetProtectConfig::isConfigured());
        $this->assertSame(CronTask::STATE_DISABLE, $this->cronState(...$cron), 'tâche planifiée désactivée');

        // Essai sans configuration : erreur, aucun appel.
        $test = $this->submit(EsetProtectBlock::class, ['test_eset' => '1']);
        $this->assertSame('redirect', $test['result']);
        $this->assertSame(1, $test['errors']);
    }

    public function testTrendVisionOneKeepsItsKeySecretAndFollowsTheSwitch(): void
    {
        $post = [
            'save_trendv1'        => '1',
            'trendv1_enabled'     => '1',
            'trendv1_region'      => 'jp',
            'trendv1_api_key'     => 'PHPU1918-TREND-KEY',
            'trendv1_entities_id' => '0',
            'trendv1_timeout'     => '25',
        ];
        $result = $this->submit(TrendVisionOneBlock::class, $post);
        $this->assertSame('redirect', $result['result']);
        $this->assertSame(0, $result['errors']);
        $this->assertSame('jp', TrendVisionOneConfig::region());
        $this->assertSame(25, TrendVisionOneConfig::timeout());
        $this->assertTrue(TrendVisionOneConfig::isEnabled());
        $this->assertEncrypted(TrendVisionOneConfig::API_KEY, 'PHPU1918-TREND-KEY');
        $cron = [TrendVisionOneAlert::class, TrendVisionOneAlert::CRON_NAME];
        $this->assertSame(CronTask::STATE_WAITING, $this->cronState(...$cron));
        $html = $this->renderBlock(TrendVisionOneBlock::template(), TrendVisionOneBlock::data());
        $this->assertStringContainsString('id="' . TrendVisionOneBlock::ANCHOR . '"', $html);
        $this->assertStringNotContainsString('PHPU1918-TREND-KEY', $html);

        // Clé effacée : connecteur et tâche désactivés ; essai sans clé : erreur, aucun appel.
        $this->submit(TrendVisionOneBlock::class, ['trendv1_clear_key' => '1', 'trendv1_api_key' => ''] + $post);
        $this->assertFalse(TrendVisionOneConfig::isConfigured());
        $this->assertFalse(TrendVisionOneConfig::isEnabled());
        $this->assertSame(CronTask::STATE_DISABLE, $this->cronState(...$cron));
        $this->assertSame(1, $this->submit(TrendVisionOneBlock::class, ['test_trendv1' => '1'])['errors']);
    }

    public function testFalconSecretIsEncryptedKeptAndClearedAndTheTaskFollowsTheSwitch(): void
    {
        $post = [
            'save_falcon'          => '1',
            'falcon_enabled'       => '1',
            'falcon_cloud'         => 'US-2',
            'falcon_client_id'     => ' PHPU1513-CLIENT ',
            'falcon_client_secret' => 'PHPU1513-FALCON-SECRET',
            'falcon_entities_id'   => '0',
            'falcon_timeout'       => '25',
        ];
        $result = $this->submit(CrowdStrikeFalconBlock::class, $post);
        $this->assertSame('redirect', $result['result']);
        $this->assertSame(0, $result['errors']);
        $this->assertSame('us-2', CrowdStrikeFalconConfig::cloud());
        $this->assertSame('PHPU1513-CLIENT', CrowdStrikeFalconConfig::clientId());
        $this->assertSame(25, CrowdStrikeFalconConfig::timeout());
        $this->assertTrue(CrowdStrikeFalconConfig::isEnabled());
        $this->assertEncrypted(CrowdStrikeFalconConfig::SECRET_KEY, 'PHPU1513-FALCON-SECRET');
        $cron = [
            \GlpiPlugin\Grcmanager\CrowdStrikeFalconAlert::class,
            \GlpiPlugin\Grcmanager\CrowdStrikeFalconAlert::CRON_NAME,
        ];
        $this->assertSame(CronTask::STATE_WAITING, $this->cronState(...$cron), 'tâche planifiée activée');

        // Secret vide : gardé ; cloud inconnu : le précédent reste.
        $this->submit(CrowdStrikeFalconBlock::class, ['falcon_client_secret' => '', 'falcon_cloud' => 'mars'] + $post);
        $this->assertSame('PHPU1513-FALCON-SECRET', CrowdStrikeFalconConfig::secret());
        $this->assertSame('us-2', CrowdStrikeFalconConfig::cloud());
        $html = $this->renderBlock(CrowdStrikeFalconBlock::template(), CrowdStrikeFalconBlock::data());
        $this->assertStringContainsString('id="' . CrowdStrikeFalconBlock::ANCHOR . '"', $html);
        $this->assertStringNotContainsString('PHPU1513-FALCON-SECRET', $html);

        // Effacement : connecteur désactivé (pas de lecture sans secret).
        $this->submit(
            CrowdStrikeFalconBlock::class,
            ['falcon_clear_secret' => '1', 'falcon_client_secret' => ''] + $post
        );
        $this->assertFalse(CrowdStrikeFalconConfig::hasSecret());
        $this->assertFalse(CrowdStrikeFalconConfig::isEnabled());
        $this->assertSame(CronTask::STATE_DISABLE, $this->cronState(...$cron), 'tâche planifiée désactivée');

        // Essai sans configuration : erreur, aucun appel.
        $test = $this->submit(CrowdStrikeFalconBlock::class, ['test_falcon' => '1']);
        $this->assertSame('redirect', $test['result']);
        $this->assertSame(1, $test['errors']);
    }

    public function testSophosSecretIsEncryptedAndAnUnreachableEntityIsRefused(): void
    {
        $post = [
            'save_sophos'          => '1',
            'sophos_enabled'       => '1',
            'sophos_client_id'     => 'PHPU1513-CLIENT',
            'sophos_client_secret' => self::FAKE_SOPHOS,
            'sophos_entities_id'   => '987654321',
            'sophos_timeout'       => 'abc',
        ];
        $before = SophosCentralConfig::entityId();
        $this->assertSame('redirect', $this->submit(SophosCentralBlock::class, $post)['result']);
        $this->assertSame('PHPU1513-CLIENT', SophosCentralConfig::clientId());
        $this->assertEncrypted(SophosCentralConfig::SECRET_KEY, self::FAKE_SOPHOS);
        $this->assertSame($before, SophosCentralConfig::entityId(), 'entité hors session refusée');
        $this->assertTrue(SophosCentralConfig::isEnabled());
        $html = $this->renderBlock(SophosCentralBlock::template(), SophosCentralBlock::data());
        $this->assertStringNotContainsString(self::FAKE_SOPHOS, $html);

        $this->submit(SophosCentralBlock::class, ['sophos_clear_secret' => '1', 'sophos_client_secret' => ''] + $post);
        $this->assertFalse(SophosCentralConfig::hasSecret());
        $this->assertFalse(SophosCentralConfig::isEnabled());
        $this->assertSame(1, $this->submit(SophosCentralBlock::class, ['test_sophos' => '1'])['errors']);
    }

    public function testTenableAddressAndKeysAreCheckedAndAnInternalServerIsNeverCalled(): void
    {
        $post = [
            'save_tenablesc'         => '1',
            'tenablesc_enabled'      => '1',
            'tenablesc_url'          => 'https://192.0.2.10/rest',
            'tenablesc_access_key'   => 'PHPU1513-ACCESS',
            'tenablesc_secret_key'   => self::FAKE_TENABLE,
            'tenablesc_verify_tls'   => '1',
            'tenablesc_timeout'      => '30',
            'tenablesc_entities_id'  => '0',
            'tenablesc_repositories' => ['3', '1', '3', 'x'],
        ];
        $result = $this->submit(TenableScBlock::class, $post);
        $this->assertSame(0, $result['errors']);
        $this->assertSame('https://192.0.2.10', TenableScConfig::url(), 'suffixe /rest retiré');
        $this->assertTrue(TenableScConfig::isConfigured());
        $this->assertEncrypted(TenableScConfig::SECRET_KEY, self::FAKE_TENABLE);
        $this->assertEncrypted(TenableScConfig::ACCESS_KEY, 'PHPU1513-ACCESS');
        $html = $this->renderBlock(TenableScBlock::template(), TenableScBlock::data());
        $this->assertStringNotContainsString(self::FAKE_TENABLE, $html);
        $this->assertStringNotContainsString('PHPU1513-ACCESS', $html);

        // Adresse en http ou avec identifiants : refusée, l'ancienne reste.
        foreach (['http://scanner.example.test', 'https://user:pw@scanner.example.test'] as $url) {
            $refused = $this->submit(TenableScBlock::class, ['tenablesc_url' => $url] + $post);
            $this->assertGreaterThanOrEqual(1, $refused['errors'], $url);
            $this->assertSame('https://192.0.2.10', TenableScConfig::url(), $url);
        }

        // Essai vers une adresse interne : refusé par Http avant tout appel, erreur affichée.
        $test = $this->submit(TenableScBlock::class, ['test_tenablesc' => '1']);
        $this->assertSame('redirect', $test['result']);
        $this->assertSame(1, $test['errors']);

        $this->submit(TenableScBlock::class, ['tenablesc_clear_keys' => '1', 'tenablesc_access_key' => '',
            'tenablesc_secret_key' => ''] + $post);
        $this->assertFalse(TenableScConfig::hasKeys());
        $this->assertSame(1, $this->submit(TenableScBlock::class, ['test_tenablesc' => '1'])['errors']);
    }

    public function testDependencyTrackRefusesHttpUnlessDeclaredAndKeepsItsKeySecret(): void
    {
        $post = [
            'save_dtrack'    => '1',
            'dtrack_enabled' => '1',
            'dtrack_url'     => 'http://dtrack.example.test',
            'dtrack_api_key' => 'PHPU1513-DTRACK-KEY',
            'dtrack_timeout' => '15',
        ];
        $this->assertSame(1, $this->submit(DependencyTrackBlock::class, $post)['errors'], 'http sans laboratoire');
        $this->assertNotSame('http://dtrack.example.test', DependencyTrackConfig::url());

        $result = $this->submit(DependencyTrackBlock::class, ['dtrack_allow_http' => '1'] + $post);
        $this->assertSame(0, $result['errors']);
        $this->assertSame('http://dtrack.example.test', DependencyTrackConfig::url());
        $this->assertTrue(DependencyTrackConfig::allowHttp());
        $this->assertSame('PHPU1513-DTRACK-KEY', DependencyTrackConfig::apiKey());
        $this->assertEncrypted(DependencyTrackConfig::API_KEY, 'PHPU1513-DTRACK-KEY');
        $this->assertTrue(DependencyTrackConfig::isEnabled());
        $html = $this->renderBlock(DependencyTrackBlock::template(), DependencyTrackBlock::data());
        $this->assertStringNotContainsString('PHPU1513-DTRACK-KEY', $html);

        // Serveur interne : essai refusé par Http, sans appel.
        $moved = ['dtrack_url' => 'https://192.0.2.20', 'dtrack_allow_http' => ''];
        $this->submit(DependencyTrackBlock::class, ['dtrack_api_key' => ''] + $moved + $post);
        $this->assertSame('http://dtrack.example.test', DependencyTrackConfig::url(), 'clé requise');
        $this->submit(DependencyTrackBlock::class, $moved + $post);
        $this->assertSame('https://192.0.2.20', DependencyTrackConfig::url());
        $this->assertSame(1, $this->submit(DependencyTrackBlock::class, ['test_dtrack' => '1'])['errors']);

        $this->submit(DependencyTrackBlock::class, ['dtrack_clear_key' => '1', 'dtrack_api_key' => ''] + $post);
        $this->assertFalse(DependencyTrackConfig::hasApiKey());
        $this->assertFalse(DependencyTrackConfig::isEnabled());
        $this->assertSame(1, $this->submit(DependencyTrackBlock::class, ['test_dtrack' => '1'])['errors']);
    }

    public function testMfaDirectoriesRefuseInvalidValuesAndNeverShowTheirSecrets(): void
    {
        // Okta : domaine invalide refusé ; jeton chiffré ; essai sans jeton refusé sans appel.
        $okta = [
            'save_mfa_okta' => '1',
            'mfa_okta_domain' => 'https://PHPU1513.okta.com/',
            'mfa_okta_token' => 'PHPU1513-OKTA-TOKEN',
        ];
        $this->assertSame(0, $this->submit(OktaMfaConnectorBlock::class, $okta)['errors']);
        $this->assertSame('phpu1513.okta.com', OktaMfaConfig::domain());
        $this->assertEncrypted(OktaMfaConfig::TOKEN_KEY, 'PHPU1513-OKTA-TOKEN');
        $this->assertStringNotContainsString(
            'PHPU1513-OKTA-TOKEN',
            $this->renderBlock(OktaMfaConnectorBlock::template(), OktaMfaConnectorBlock::data())
        );
        $badDomain = $this->submit(OktaMfaConnectorBlock::class, ['mfa_okta_domain' => 'not a domain!'] + $okta);
        $this->assertSame(1, $badDomain['errors']);
        $this->assertSame('phpu1513.okta.com', OktaMfaConfig::domain());
        $this->submit(OktaMfaConnectorBlock::class, ['mfa_okta_clear_token' => '1', 'mfa_okta_token' => ''] + $okta);
        $this->assertFalse(OktaMfaConfig::hasToken());
        $this->assertSame(1, $this->submit(OktaMfaConnectorBlock::class, ['test_mfa_okta' => '1'])['errors']);

        // Google : clé JSON de compte de service exigée, administrateur en adresse e-mail.
        $key = (string) json_encode([
            'client_email' => 'phpu1513@project.iam.gserviceaccount.com',
            'private_key'  => "-----BEGIN PRIVATE KEY-----\nPHPU1513KEY\n-----END PRIVATE KEY-----\n",
        ]);
        $google = [
            'save_mfa_google' => '1', 'mfa_google_admin' => 'Admin@Example.test',
            'mfa_google_customer' => 'C0PHPU1513', 'mfa_google_key' => $key,
        ];
        $this->assertSame(0, $this->submit(GoogleMfaConnectorBlock::class, $google)['errors']);
        $this->assertSame('admin@example.test', GoogleMfaConfig::admin());
        $this->assertSame('phpu1513@project.iam.gserviceaccount.com', GoogleMfaConfig::serviceAccount());
        $this->assertTrue(GoogleMfaConfig::hasKey());
        $this->assertStringNotContainsString(
            'PHPU1513KEY',
            $this->renderBlock(GoogleMfaConnectorBlock::template(), GoogleMfaConnectorBlock::data())
        );
        $invalid = [
            ['mfa_google_key' => '{"x":1}'],
            ['mfa_google_admin' => 'no-at-sign'],
            ['mfa_google_customer' => 'C0 ; drop'],
        ];
        foreach ($invalid as $bad) {
            $this->assertSame(1, $this->submit(GoogleMfaConnectorBlock::class, $bad + $google)['errors']);
        }
        $this->assertSame('admin@example.test', GoogleMfaConfig::admin());
        $clear = ['mfa_google_clear_key' => '1', 'mfa_google_key' => ''];
        $this->submit(GoogleMfaConnectorBlock::class, $clear + $google);
        $this->assertFalse(GoogleMfaConfig::hasKey());
        $this->assertSame(1, $this->submit(GoogleMfaConnectorBlock::class, ['test_mfa_google' => '1'])['errors']);

        // Microsoft Graph : locataire et identifiant d'application contrôlés, secret chiffré.
        $graph = [
            'save_mfa_graph'      => '1',
            'mfa_graph_tenant'    => 'phpu1513.onmicrosoft.com',
            'mfa_graph_client_id' => '00000000-0000-4000-8000-000000001513',
            'mfa_graph_secret'    => 'PHPU1513-GRAPH-SECRET',
        ];
        $this->assertSame(0, $this->submit(EntraGraphConnectorBlock::class, $graph)['errors']);
        $this->assertSame('phpu1513.onmicrosoft.com', EntraGraphConfig::tenant());
        $this->assertEncrypted(EntraGraphConfig::SECRET_KEY, 'PHPU1513-GRAPH-SECRET');
        $this->assertStringNotContainsString(
            'PHPU1513-GRAPH-SECRET',
            $this->renderBlock(EntraGraphConnectorBlock::template(), EntraGraphConnectorBlock::data())
        );
        $badClient = $this->submit(EntraGraphConnectorBlock::class, ['mfa_graph_client_id' => 'PHPU1513'] + $graph);
        $this->assertSame(1, $badClient['errors']);
        $this->assertSame('00000000-0000-4000-8000-000000001513', EntraGraphConfig::clientId());
        $clearSecret = ['mfa_graph_clear_secret' => '1', 'mfa_graph_secret' => ''];
        $this->submit(EntraGraphConnectorBlock::class, $clearSecret + $graph);
        $this->assertFalse(EntraGraphConfig::hasSecret());
        $this->assertSame(1, $this->submit(EntraGraphConnectorBlock::class, ['test_mfa_graph' => '1'])['errors']);
    }

    public function testEvidenceSourcesRefuseUnsafeFoldersAndIgnoreMalformedLibraries(): void
    {
        $post = [
            'save_evidence_sources'     => '1',
            'evidence_source_dir'       => '',
            'evidence_source_libraries' => "https://phpu1513.sharepoint.com/sites/Isms | Evidence\nnot a library",
            'evidence_source_max_mb'    => '5',
            'evidence_source_enabled'   => '1',
        ];
        $result = $this->submit(EvidenceSourceBlock::class, $post);
        $this->assertSame('redirect', $result['result']);
        $this->assertSame(0, $result['errors']);
        $this->assertSame(1, $result['infos'] - 1, 'une ligne ignorée signalée, plus la confirmation');
        $this->assertCount(1, EvidenceSourceSettings::libraries());
        $this->assertTrue(EvidenceSourceSettings::isEnabled());
        $this->assertSame(5, EvidenceSourceSettings::maxMb());

        // Dossier hors du dossier des fichiers de GLPI : refusé, rien ne change.
        foreach (['../../etc', '/var/www', 'a/../../b'] as $dir) {
            $refused = $this->submit(EvidenceSourceBlock::class, ['evidence_source_dir' => $dir] + $post);
            $this->assertSame(1, $refused['errors'], $dir);
        }
        $this->assertSame('', EvidenceSourceSettings::relativeDir());

        // Activation sans aucune source : refusée.
        $empty = $this->submit(EvidenceSourceBlock::class, ['evidence_source_libraries' => ''] + $post);
        $this->assertSame(1, $empty['errors']);
        $this->assertCount(1, EvidenceSourceSettings::libraries());
        $this->assertStringContainsString(
            'id="' . EvidenceSourceBlock::ANCHOR . '"',
            $this->renderBlock(EvidenceSourceBlock::template(), EvidenceSourceBlock::data())
        );
    }
}
