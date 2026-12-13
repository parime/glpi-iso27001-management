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

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\RedirectException;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\Block\CustomFrameworkImportBlock;
use GlpiPlugin\Grcmanager\Config\Block\OscalProfileImportBlock;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\CustomRequirement;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCsv;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalProfileImport;

/**
 * Issue #1513 : blocs de la configuration qui importent un référentiel personnalisé (CSV ou
 * catalogue OSCAL) et appliquent un profil OSCAL. Parcours de l'administrateur : droits exigés,
 * fichier absent refusé sans rien enregistrer, analyse expirée ou falsifiée refusée, import
 * confirmé (création puis nouvelle version) tracé dans le journal d'audit, profil sans mesure du
 * référentiel sans effet. Aucune assertion sur un texte traduit.
 */
final class FrameworkImportBlocksTest extends GrcmanagerIntegrationTestCase
{
    use ValidLoginSession;

    private const CUSTOM_KEY = 'grcmanager_customframework_import';
    private const PROFILE_KEY = 'grcmanager_oscal_profile_import';

    private const CSV_V1 = "code;theme;title;description;annex_a\n"
        . "PHPU-IMP-01;Gouvernance;Politique fictive;Revue annuelle;A.5.1\n"
        . "PHPU-IMP-02;Accès;Authentification forte fictive;;A.8.5\n"
        . ";Accès;Ligne sans code;;\n";

    private const CSV_V2 = "code;theme;title;description;annex_a\n"
        . "PHPU-IMP-01;Gouvernance;Politique fictive, version 2;Revue annuelle;A.5.1\n"
        . "PHPU-IMP-03;Continuité;Plan de reprise fictif;;A.5.30\n";

    /** @var array<string, mixed> */
    private array $savedProfile = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        $this->openValidLoginSession();
        $_POST = [];
        $_GET = [];
        $_FILES = [];
        unset($_SESSION[self::CUSTOM_KEY], $_SESSION[self::PROFILE_KEY]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $this->restoreLoginSession();
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        $_POST = [];
        $_GET = [];
        $_FILES = [];
        unset($_SESSION[self::CUSTOM_KEY], $_SESSION[self::PROFILE_KEY]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        FrameworkConfig::save(array_keys(FrameworkSelection::FRAMEWORKS));
        FrameworkConfig::reset();

        parent::tearDown();
    }

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/fixtures/oscal/' . $name);
    }

    /** Lance le traitement du bloc et renvoie l'adresse de la redirection (null : aucune). */
    private static function handleCustom(): ?string
    {
        try {
            CustomFrameworkImportBlock::handle();
        } catch (RedirectException $redirect) {
            return $redirect->getResponse()->getTargetUrl();
        }

        return null;
    }

    private static function handleProfile(): ?string
    {
        try {
            OscalProfileImportBlock::handle();
        } catch (RedirectException $redirect) {
            return $redirect->getResponse()->getTargetUrl();
        }

        return null;
    }

    private static function errorCount(): int
    {
        return count($_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
    }

    /** Analyse en session, comme après l'envoi d'un fichier CSV lisible. */
    private static function pendingCsv(string $csv, int $target, string $name, string $version): string
    {
        $parsed = CustomFrameworkCsv::parse($csv, CustomFramework::annexACodes());
        $token = bin2hex(random_bytes(16));
        $_SESSION[self::CUSTOM_KEY] = [
            'token'    => $token,
            'target'   => $target,
            'name'     => $name,
            'version'  => $version,
            'format'   => 'csv',
            'source'   => 'PHPUnit source fictive',
            'rows'     => $parsed['rows'],
            'rejected' => count($parsed['errors']),
            'view'     => ['token' => $token],
        ];

        return $token;
    }

    /** @return list<array<string, mixed>> */
    private static function auditEntries(string $action, int $frameworkId): array
    {
        global $DB;

        return iterator_to_array($DB->request([
            'FROM'  => AuditLog::getTable(),
            'WHERE' => ['action' => $action, 'itemtype' => CustomFramework::class, 'items_id' => $frameworkId],
        ]), false);
    }

    private static function frameworkIdByName(string $name): int
    {
        $framework = new CustomFramework();

        return $framework->getFromDBByCrit(['name' => $name]) ? (int) $framework->getID() : 0;
    }

    public function testBlocksAreVisibleWithTheReadRightOnly(): void
    {
        $_SESSION['glpiactiveprofile'][CustomFramework::RIGHTNAME] = READ;
        $this->assertTrue(CustomFrameworkImportBlock::canView());
        $this->assertTrue(OscalProfileImportBlock::canView());
        $data = CustomFrameworkImportBlock::data()['custom_import'];
        $this->assertFalse($data['can_create']);
        $this->assertFalse($data['can_update']);
        $this->assertFalse(OscalProfileImportBlock::data()['profile_import']['can_update']);

        $_SESSION['glpiactiveprofile'][CustomFramework::RIGHTNAME] = 0;
        $this->assertFalse(CustomFrameworkImportBlock::canView());
        $this->assertFalse(OscalProfileImportBlock::canView());

        // Ni analyse ni confirmation sans le droit de création ou de modification.
        $_SESSION['glpiactiveprofile'][CustomFramework::RIGHTNAME] = READ;
        $this->pendingCsv(self::CSV_V1, 0, 'PHPUnit référentiel interdit', '1');
        foreach (['analyse_custom_framework', 'confirm_custom_framework'] as $action) {
            $_POST = [$action => 1, 'import_token' => 'x'];
            try {
                CustomFrameworkImportBlock::handle();
                $this->fail($action . ' accepté sans droit');
            } catch (AccessDeniedHttpException) {
                $this->addToAssertionCount(1);
            }
        }
        foreach (['analyse_oscal_profile', 'confirm_oscal_profile'] as $action) {
            $_POST = [$action => 1, 'import_token' => 'x'];
            try {
                OscalProfileImportBlock::handle();
                $this->fail($action . ' accepté sans droit');
            } catch (AccessDeniedHttpException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, self::frameworkIdByName('PHPUnit référentiel interdit'));
    }

    public function testAnalyseWithoutAnUploadedFileStoresNothing(): void
    {
        // Fichier absent, puis fichier qui n'a pas été envoyé par le navigateur (chemin local).
        $local = tempnam(sys_get_temp_dir(), 'grc');
        file_put_contents($local, self::CSV_V1);
        $uploads = [
            [],
            ['csv_file' => ['name' => 'f.csv', 'tmp_name' => $local, 'error' => UPLOAD_ERR_OK, 'size' => 100]],
            ['csv_file' => ['name' => 'f.csv', 'tmp_name' => $local, 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0]],
        ];
        try {
            foreach ($uploads as $files) {
                $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
                $_POST = ['analyse_custom_framework' => 1, 'name' => 'PHPUnit sans fichier'];
                $_FILES = $files;
                $this->assertNotNull(self::handleCustom());
                $this->assertSame(1, self::errorCount());
                $this->assertArrayNotHasKey(self::CUSTOM_KEY, $_SESSION);
            }
        } finally {
            unlink($local);
        }
        $this->assertSame(0, self::frameworkIdByName('PHPUnit sans fichier'));
    }

    public function testConfirmWithAnExpiredOrForgedTokenChangesNothing(): void
    {
        $before = countElementsInTable(CustomFramework::getTable());

        $_POST = ['confirm_custom_framework' => 1, 'import_token' => 'jeton-fictif'];
        $this->assertNotNull(self::handleCustom());
        $this->assertSame(1, self::errorCount());

        $this->pendingCsv(self::CSV_V1, 0, 'PHPUnit jeton falsifié', '1');
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $_POST = ['confirm_custom_framework' => 1, 'import_token' => str_repeat('0', 32)];
        $this->assertNotNull(self::handleCustom());
        $this->assertSame(1, self::errorCount());
        // L'analyse est consommée : un second essai avec le bon jeton ne passe plus.
        $this->assertArrayNotHasKey(self::CUSTOM_KEY, $_SESSION);
        $this->assertSame($before, countElementsInTable(CustomFramework::getTable()));
    }

    public function testCancelDropsThePendingAnalysis(): void
    {
        $this->pendingCsv(self::CSV_V1, 0, 'PHPUnit annulé', '1');
        $this->assertIsArray(CustomFrameworkImportBlock::data()['custom_import']['analysis']);
        $_POST = ['cancel_custom_framework' => 1];
        $this->assertNotNull(self::handleCustom());
        $this->assertArrayNotHasKey(self::CUSTOM_KEY, $_SESSION);
        $this->assertNull(CustomFrameworkImportBlock::data()['custom_import']['analysis']);
        $this->assertSame(0, self::frameworkIdByName('PHPUnit annulé'));
    }

    public function testConfirmedImportCreatesTheFrameworkThenANewVersionUpdatesIt(): void
    {
        $token = $this->pendingCsv(self::CSV_V1, 0, 'PHPUnit référentiel importé', '1.0');
        $_POST = ['confirm_custom_framework' => 1, 'import_token' => $token];
        $this->assertNotNull(self::handleCustom());
        $this->assertSame(0, self::errorCount());

        $id = self::frameworkIdByName('PHPUnit référentiel importé');
        $this->assertGreaterThan(0, $id);
        $framework = CustomFramework::getById($id);
        $this->assertSame('1.0', (string) $framework->fields['version']);
        $this->assertSame('PHPUnit source fictive', (string) $framework->fields['source']);
        $codes = array_column(CustomFramework::getRequirements($id), 'code');
        sort($codes);
        $this->assertSame(['PHPU-IMP-01', 'PHPU-IMP-02'], $codes);

        $audit = self::auditEntries('custom_framework_import', $id);
        $this->assertCount(1, $audit);
        $details = json_decode((string) $audit[0]['details'], true);
        $this->assertSame(1, $details['rejected'], 'ligne sans code rejetée et comptée');
        $this->assertSame('csv', $details['format']);
        $this->assertSame(2, $details['summary'][CustomFrameworkSync::CREATE]);

        // Nouvelle version du même référentiel : version vide = version enregistrée gardée.
        $_GET = ['cf_target' => $id];
        $this->assertSame($id, CustomFrameworkImportBlock::data()['custom_import']['target']);
        $token = $this->pendingCsv(self::CSV_V2, $id, '', '');
        $_POST = ['confirm_custom_framework' => 1, 'import_token' => $token];
        $this->assertNotNull(self::handleCustom());

        $framework = CustomFramework::getById($id);
        $this->assertSame('1.0', (string) $framework->fields['version']);
        $requirements = array_column(CustomFramework::getRequirements($id), null, 'code');
        $this->assertSame('Politique fictive, version 2', (string) $requirements['PHPU-IMP-01']['title']);
        $this->assertArrayHasKey('PHPU-IMP-03', $requirements);
        // Exigence absente du fichier : gardée (statut compris), marquée retirée.
        $this->assertSame(1, (int) $requirements['PHPU-IMP-02']['is_removed']);
        $this->assertCount(2, self::auditEntries('custom_framework_import', $id));

        // Une cible inconnue n'est pas retenue par le bloc.
        $_GET = ['cf_target' => 999999999];
        $this->assertSame(0, CustomFrameworkImportBlock::data()['custom_import']['target']);
    }

    public function testNewVersionNeedsTheUpdateRight(): void
    {
        $id = (int) (new CustomFramework())->add(['name' => 'PHPUnit nouvelle version interdite', 'version' => '1']);
        $this->assertGreaterThan(0, $id);
        $_SESSION['glpiactiveprofile'][CustomFramework::RIGHTNAME] = READ | CREATE;
        $token = $this->pendingCsv(self::CSV_V1, $id, '', '2');
        $_POST = ['confirm_custom_framework' => 1, 'import_token' => $token];
        try {
            CustomFrameworkImportBlock::handle();
            $this->fail('nouvelle version acceptée sans droit de modification');
        } catch (AccessDeniedHttpException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame([], CustomFramework::getRequirements($id));
        $this->assertSame('1', (string) CustomFramework::getById($id)->fields['version']);
    }

    public function testPreviewStepsDescribeEachChange(): void
    {
        $id = (int) (new CustomFramework())->add(['name' => 'PHPUnit aperçu', 'version' => '1']);
        $parsed = CustomFrameworkCsv::parse(self::CSV_V1, CustomFramework::annexACodes());
        CustomFramework::applyPlan($id, CustomFrameworkSync::plan([], $parsed['rows']));
        $v2 = CustomFrameworkCsv::parse(self::CSV_V2, CustomFramework::annexACodes());
        $plan = CustomFrameworkSync::plan(CustomFramework::getExistingForSync($id), $v2['rows']);

        $steps = (new \ReflectionMethod(CustomFrameworkImportBlock::class, 'steps'))->invoke(null, $plan);
        $byCode = array_column($steps, null, 'code');
        $this->assertSame('ti ti-pencil', $byCode['PHPU-IMP-01']['icon']);
        $this->assertNotSame('', $byCode['PHPU-IMP-01']['changed']);
        $this->assertSame(['A.5.1'], $byCode['PHPU-IMP-01']['annex_a']);
        $this->assertSame('ti ti-plus', $byCode['PHPU-IMP-03']['icon']);
        $this->assertSame('ti ti-archive', $byCode['PHPU-IMP-02']['icon']);
    }

    public function testProfileAnalyseRefusesAMissingFrameworkOrFile(): void
    {
        $_POST = ['analyse_oscal_profile' => 1, 'framework' => 999999999];
        $this->assertNotNull(self::handleProfile());
        $this->assertSame(1, self::errorCount());
        $this->assertArrayNotHasKey(self::PROFILE_KEY, $_SESSION);

        $id = (int) (new CustomFramework())->add(['name' => 'PHPUnit profil sans fichier', 'version' => '1']);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $_POST = ['analyse_oscal_profile' => 1, 'framework' => $id];
        $this->assertStringContainsString('cf_profile=' . $id, (string) self::handleProfile());
        $this->assertSame(1, self::errorCount());
        $this->assertArrayNotHasKey(self::PROFILE_KEY, $_SESSION);

        // Plusieurs fichiers dont un qui n'a pas été envoyé par le navigateur : tout est refusé.
        $local = tempnam(sys_get_temp_dir(), 'grc');
        file_put_contents($local, self::fixture('basic_select_with_id_profile.json'));
        $uploaded = new \ReflectionMethod(OscalProfileImportBlock::class, 'uploadedFiles');
        try {
            $this->assertNull($uploaded->invoke(null, null));
            $this->assertNull($uploaded->invoke(null, [
                'name' => ['a.json', 'b.json'], 'tmp_name' => [$local, $local],
                'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK], 'size' => [10, 10],
            ]));
            $this->assertNull($uploaded->invoke(null, [
                'name' => ['a.json'], 'tmp_name' => [''], 'error' => [UPLOAD_ERR_NO_FILE], 'size' => [0],
            ]));
        } finally {
            unlink($local);
        }
    }

    public function testConfirmedProfileIsAppliedAndAudited(): void
    {
        $id = (int) (new CustomFramework())->add(['name' => 'PHPUnit catalogue et profil', 'version' => '1']);
        $catalog = OscalCatalogImport::parse(self::fixture('fictitious_catalog.json'), CustomFramework::annexACodes());
        CustomFramework::applyPlan($id, CustomFrameworkSync::plan([], $catalog['rows']));
        $profile = OscalProfileImport::parse(self::fixture('basic_select_with_id_profile.json'));
        $this->assertSame([], $profile['errors']);

        // Aperçu : les lignes qui changent viennent d'abord.
        $plan = OscalProfileImport::plan(CustomFramework::profileRequirements($id), $profile);
        $steps = (new \ReflectionMethod(OscalProfileImportBlock::class, 'steps'))->invoke(null, $plan['steps']);
        $this->assertNotEmpty($steps);
        $this->assertTrue($steps[0]['changed']);
        $this->assertContains(true, array_column($steps, 'selected'));

        // Jeton faux : rien n'est appliqué.
        $_SESSION[self::PROFILE_KEY] = ['token' => 'bon', 'framework' => $id, 'profile' => $profile, 'view' => []];
        $_POST = ['confirm_oscal_profile' => 1, 'import_token' => 'mauvais'];
        $this->assertNotNull(self::handleProfile());
        $this->assertSame(1, self::errorCount());
        $this->assertSame([], self::auditEntries('custom_framework_profile_import', $id));

        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $_SESSION[self::PROFILE_KEY] = ['token' => 'bon', 'framework' => $id, 'profile' => $profile, 'view' => []];
        $_POST = ['confirm_oscal_profile' => 1, 'import_token' => 'bon'];
        $this->assertNotNull(self::handleProfile());
        $this->assertSame(0, self::errorCount());
        $after = array_column(CustomFramework::getRequirements($id), null, 'oscal_id');
        $this->assertSame(OscalProfileImport::SELECTED, $after['s1.1.1']['profile_selection']);
        $this->assertSame(CustomRequirement::STATUS_NOT_APPLICABLE, $after['s2.1.2']['status']);
        $audit = self::auditEntries('custom_framework_profile_import', $id);
        $this->assertCount(1, $audit);
        $this->assertSame($profile['title'], json_decode((string) $audit[0]['details'], true)['profile']);
        $listed = array_column(OscalProfileImportBlock::data()['profile_import']['frameworks'], null, 'id');
        $this->assertSame($profile['title'], $listed[$id]['profile']);
        $this->assertNotSame('', $listed[$id]['applied']);
    }

    public function testProfileWithoutAnyControlOfTheFrameworkChangesNothing(): void
    {
        $id = (int) (new CustomFramework())->add(['name' => 'PHPUnit profil étranger', 'version' => '1']);
        $catalog = OscalCatalogImport::parse(self::fixture('fictitious_catalog.json'), CustomFramework::annexACodes());
        CustomFramework::applyPlan($id, CustomFrameworkSync::plan([], $catalog['rows']));
        $before = CustomFramework::getRequirements($id);
        $foreign = OscalProfileImport::parse(self::fixture('NIST_SP-800-53_rev5_LOW-baseline_profile.json'));

        $_SESSION[self::PROFILE_KEY] = ['token' => 't', 'framework' => $id, 'profile' => $foreign, 'view' => []];
        $_POST = ['confirm_oscal_profile' => 1, 'import_token' => 't'];
        $this->assertNotNull(self::handleProfile());
        $this->assertSame(1, self::errorCount());
        $this->assertSame($before, CustomFramework::getRequirements($id));
        $this->assertSame([], self::auditEntries('custom_framework_profile_import', $id));

        // Annulation : l'analyse disparaît.
        $_SESSION[self::PROFILE_KEY] = [
            'token' => 't', 'framework' => $id, 'profile' => $foreign, 'view' => ['x' => 1],
        ];
        $this->assertSame(['x' => 1], OscalProfileImportBlock::data()['profile_import']['analysis']);
        $_POST = ['cancel_oscal_profile' => 1];
        $this->assertNotNull(self::handleProfile());
        $this->assertArrayNotHasKey(self::PROFILE_KEY, $_SESSION);
    }
}
