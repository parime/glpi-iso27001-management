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

use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\LogCoverage;
use GlpiPlugin\Grcmanager\MfaCoverage;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;
use GlpiPlugin\Grcmanager\Services\Access\MfaDirectoryReader;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCsv;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiClient;
use GlpiPlugin\Grcmanager\Services\Logging\LogCoverageRules;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalDocumentReader;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalProfileImport;

/**
 * Issue #1513 : messages d'erreur des connecteurs et des imports (MFA, journaux, référentiels
 * personnalisés) : un message distinct par cause, le détail repris, jamais le code brut pour une
 * cause connue ; réglages de la couverture des journaux bornés ; menu des référentiels réservé au droit.
 */
final class ConnectorMessagesTest extends GrcmanagerIntegrationTestCase
{
    /**
     * @param list<string> $messages
     */
    private function assertAllDistinct(array $messages, string $what): void
    {
        $this->assertSame(count($messages), count(array_unique($messages)), $what . ' : un message par cause');
        foreach ($messages as $message) {
            $this->assertNotSame('', $message);
        }
    }

    public function testEachMicrosoftGraphErrorHasItsOwnMessageAndEntraUsesThem(): void
    {
        $codes = [
            EntraGraphClient::ERROR_CONFIG,
            EntraGraphClient::ERROR_UNAUTHORIZED,
            EntraGraphClient::ERROR_FORBIDDEN,
            EntraGraphClient::ERROR_LICENSE,
            EntraGraphClient::ERROR_RATE_LIMITED,
            EntraGraphClient::ERROR_TOO_LARGE,
            EntraGraphClient::ERROR_UNREACHABLE,
            'phpu-1513-unknown',
        ];
        $messages = array_map(static fn (string $code): string => MfaCoverage::graphErrorMessage($code), $codes);
        $this->assertAllDistinct($messages, 'Graph');
        foreach ($codes as $code) {
            $this->assertSame(
                MfaCoverage::graphErrorMessage($code),
                MfaCoverage::providerErrorMessage('entra', $code),
                'Entra reprend les messages Graph'
            );
            $this->assertNotSame($code, MfaCoverage::graphErrorMessage($code), 'jamais le code brut');
        }
    }

    public function testOktaAndGoogleErrorsAreSpecificToTheProvider(): void
    {
        $codes = [
            MfaDirectoryReader::ERROR_CONFIG,
            MfaDirectoryReader::ERROR_UNAUTHORIZED,
            MfaDirectoryReader::ERROR_FORBIDDEN,
            MfaDirectoryReader::ERROR_KEY,
            MfaDirectoryReader::ERROR_RATE_LIMITED,
            MfaDirectoryReader::ERROR_TOO_LARGE,
            MfaDirectoryReader::ERROR_UNREACHABLE,
            MfaDirectoryReader::ERROR_INVALID,
        ];
        foreach (['okta', 'google'] as $provider) {
            $this->assertAllDistinct(
                array_map(static fn (string $c): string => MfaCoverage::providerErrorMessage($provider, $c), $codes),
                $provider
            );
        }
        // Les causes propres au compte (configuration, refus, accès) parlent du bon fournisseur.
        foreach ([MfaDirectoryReader::ERROR_CONFIG, MfaDirectoryReader::ERROR_UNAUTHORIZED] as $code) {
            $this->assertNotSame(
                MfaCoverage::providerErrorMessage('okta', $code),
                MfaCoverage::providerErrorMessage('google', $code)
            );
        }
        $this->assertSame(
            MfaCoverage::providerErrorMessage('okta', MfaDirectoryReader::ERROR_INVALID),
            MfaCoverage::providerErrorMessage('okta', 'phpu-1513-unknown'),
            'une cause inconnue retombe sur la réponse inattendue'
        );

        $this->assertAllDistinct(
            [
                MfaCoverage::importErrorMessage('missing_account'),
                MfaCoverage::importErrorMessage('missing_methods'),
                MfaCoverage::importErrorMessage('phpu-1513-unknown'),
            ],
            'import MFA'
        );
        $this->assertSame([], MfaCoverage::cronInfo('phpu-1513-other'));
        $this->assertArrayHasKey('description', MfaCoverage::cronInfo(MfaCoverage::CRON_NAME));
    }

    public function testLogPlatformErrorsNameThePlatformAndNeverTheCode(): void
    {
        $codes = [
            LogApiClient::ERROR_CONFIG,
            LogApiClient::ERROR_UNAUTHORIZED,
            LogApiClient::ERROR_FORBIDDEN,
            LogApiClient::ERROR_NOT_FOUND,
            LogApiClient::ERROR_INTERNAL,
            LogApiClient::ERROR_UNREACHABLE,
            LogApiClient::ERROR_INCOMPLETE,
            LogApiClient::ERROR_TOO_MANY,
            'rights',
            LogApiClient::ERROR_INVALID,
        ];
        $messages = array_map(static fn (string $c): string => LogCoverage::apiErrorMessage($c, 'graylog'), $codes);
        $this->assertAllDistinct($messages, 'API de journaux');
        foreach ($codes as $i => $code) {
            if ($code === 'rights') {
                continue;
            }
            $this->assertStringContainsString('Graylog', $messages[$i], 'le nom de la plateforme est repris');
        }
        $this->assertStringContainsString(
            'phpu-1513-platform',
            LogCoverage::apiErrorMessage(LogApiClient::ERROR_CONFIG, 'phpu-1513-platform'),
            'une plateforme inconnue garde son code comme nom'
        );

        $this->assertAllDistinct(
            [
                LogCoverage::importErrorMessage('missing_host'),
                LogCoverage::importErrorMessage('rights'),
                LogCoverage::importErrorMessage('phpu-1513-unknown'),
            ],
            'import de journaux'
        );
        $this->assertSame(LogCoverage::importErrorMessage('rights'), LogCoverage::apiErrorMessage('rights', 'splunk'));
    }

    public function testLogCoverageSettingsAreBoundedBeforeBeingSaved(): void
    {
        $saved = LogCoverage::setSettings(['scope' => 'phpu-1513', 'policy_days' => 999999, 'stale_days' => 'x']);
        $this->assertSame(LogCoverageRules::SCOPE_CRITICAL_SERVERS, $saved['scope']);
        $this->assertSame(LogCoverageRules::MAX_DAYS, $saved['policy_days']);
        $this->assertSame(LogCoverageRules::DEFAULT_STALE_DAYS, $saved['stale_days']);
        $this->assertSame($saved, LogCoverage::getSettings(), 'relu tel qu\'enregistré');

        $saved = LogCoverage::setSettings(['scope' => $saved['scope'], 'policy_days' => 0, 'stale_days' => 2]);
        $this->assertSame(1, $saved['policy_days'], 'jamais moins d\'un jour');
        $this->assertSame(2, $saved['stale_days']);
        $this->assertSame($saved, LogCoverage::getSettings());
    }

    public function testCustomFrameworkImportErrorsAreDistinctAndKeepTheDetail(): void
    {
        $codes = [
            CustomFrameworkCsv::ERROR_EMPTY,
            CustomFrameworkCsv::ERROR_MISSING_COLUMNS,
            CustomFrameworkCsv::ERROR_MISSING_CODE,
            CustomFrameworkCsv::ERROR_MISSING_TITLE,
            CustomFrameworkCsv::ERROR_CODE_TOO_LONG,
            CustomFrameworkCsv::ERROR_DUPLICATE_CODE,
            CustomFrameworkCsv::ERROR_UNKNOWN_ANNEX_A,
            CustomFrameworkCsv::ERROR_TOO_MANY_ROWS,
            OscalCatalogImport::ERROR_INVALID_JSON,
            OscalCatalogImport::ERROR_NOT_CATALOG,
            OscalCatalogImport::ERROR_SCHEMA,
            OscalCatalogImport::ERROR_TOO_DEEP,
            OscalCatalogImport::ERROR_IS_PROFILE,
            OscalProfileImport::ERROR_NOT_PROFILE,
            OscalProfileImport::ERROR_SCHEMA,
            OscalDocumentReader::ERROR_INVALID_XML,
            OscalDocumentReader::ERROR_INVALID_YAML,
            OscalDocumentReader::ERROR_XML_DOCTYPE,
            OscalProfileImport::ERROR_PROFILE_LOOP,
            OscalProfileImport::ERROR_PROFILE_TOO_DEEP,
            OscalProfileImport::ERROR_SEVERAL_ROOTS,
        ];
        $messages = array_map(static fn (string $c): string => CustomFramework::errorLabel($c, 'PHPU-1513-D'), $codes);
        $this->assertAllDistinct($messages, 'référentiel personnalisé');
        foreach ($codes as $i => $code) {
            $this->assertNotSame($code, $messages[$i], 'jamais le code brut pour une cause connue');
        }
        foreach (
            [
                CustomFrameworkCsv::ERROR_DUPLICATE_CODE,
                CustomFrameworkCsv::ERROR_UNKNOWN_ANNEX_A,
                CustomFrameworkCsv::ERROR_TOO_MANY_ROWS,
                OscalCatalogImport::ERROR_SCHEMA,
                OscalProfileImport::ERROR_PROFILE_LOOP,
                OscalProfileImport::ERROR_SEVERAL_ROOTS,
            ] as $code
        ) {
            $this->assertStringContainsString('PHPU-1513-D', CustomFramework::errorLabel($code, 'PHPU-1513-D'));
        }
        $this->assertStringContainsString(
            (string) CustomFrameworkCsv::MAX_CODE_LENGTH,
            CustomFramework::errorLabel(CustomFrameworkCsv::ERROR_CODE_TOO_LONG, '')
        );
        $this->assertSame('phpu-1513-other', CustomFramework::errorLabel('phpu-1513-other', 'x'));
    }

    public function testTheTemplateOnlyReferencesRealAnnexAControlsAndTheMenuNeedsTheRight(): void
    {
        $known = CustomFramework::annexACodes();
        $examples = CustomFramework::templateExamples();
        $this->assertNotSame([], $examples);
        $codes = [];
        foreach ($examples as $row) {
            $this->assertCount(5, $row, 'code, groupe, intitulé, description, annexe A');
            $codes[] = $row[0];
            foreach (preg_split('/[\s,]+/', $row[4], -1, PREG_SPLIT_NO_EMPTY) as $annex) {
                $this->assertContains($annex, $known, 'mesure de l\'annexe A existante');
            }
        }
        $this->assertSame(count($codes), count(array_unique($codes)), 'codes d\'exemple uniques');

        $menu = CustomFramework::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertSame(CustomFramework::getSearchURL(false), $menu['page']);

        $right = $_SESSION['glpiactiveprofile'][CustomFramework::RIGHTNAME] ?? 0;
        $_SESSION['glpiactiveprofile'][CustomFramework::RIGHTNAME] = 0;
        try {
            $this->assertFalse(CustomFramework::getMenuContent(), 'aucun menu sans droit');
        } finally {
            $_SESSION['glpiactiveprofile'][CustomFramework::RIGHTNAME] = $right;
        }
    }
}
