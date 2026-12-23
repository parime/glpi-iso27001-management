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
use GlpiPlugin\Grcmanager\Config\Block\FrameworkMappingBlock;
use GlpiPlugin\Grcmanager\FrameworkMapping;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkMappingCsv;

/**
 * Issue #1448 : bloc de la configuration qui importe une table de correspondance. Parcours de
 * l'administrateur : droits exigés (lecture, création, suppression définitive), analyse refusée
 * sans rien garder en session (référentiels absents ou identiques, nom vide, fichier absent),
 * analyse expirée ou falsifiée refusée, annulation, import confirmé puis suppression, tracés dans
 * le journal d'audit. Aucune assertion sur un texte traduit.
 */
final class FrameworkMappingBlockTest extends GrcmanagerIntegrationTestCase
{
    use ValidLoginSession;

    private const SESSION_KEY = 'grcmanager_framework_mapping_import';

    private const CSV = "source_code;target_code;relationship;comment\n"
        . "21.2.a;GV.RM-01;subset;Analyse des risques\n"
        . "21.2.b;DE.AE-02;partial;\n"
        . "21.2.z;GV.RM-01;;\n";

    /** @var array<string, mixed> */
    private array $savedProfile = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        $this->openValidLoginSession();
        $_SESSION['glpiactiveprofile'][FrameworkMapping::RIGHTNAME] = READ | CREATE | PURGE;
        FrameworkConfig::save(array_keys(FrameworkSelection::FRAMEWORKS));
        FrameworkConfig::reset();
        $_POST = [];
        $_FILES = [];
        unset($_SESSION[self::SESSION_KEY]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $this->restoreLoginSession();
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        $_POST = [];
        $_FILES = [];
        unset($_SESSION[self::SESSION_KEY]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        FrameworkConfig::reset();

        parent::tearDown();
    }

    /** Lance le traitement du bloc et renvoie l'adresse de la redirection (null : aucune). */
    private static function handle(): ?string
    {
        try {
            FrameworkMappingBlock::handle();
        } catch (RedirectException $redirect) {
            return $redirect->getResponse()->getTargetUrl();
        }

        return null;
    }

    private static function messages(int $level): int
    {
        return count($_SESSION['MESSAGE_AFTER_REDIRECT'][$level] ?? []);
    }

    /** Analyse en session, comme après l'envoi d'un fichier CSV lisible. */
    private static function pending(string $name, ?string $csv = self::CSV): string
    {
        $parsed = $csv === null ? ['rows' => [], 'errors' => []] : FrameworkMappingCsv::parse(
            $csv,
            FrameworkCodes::codes(FrameworkSelection::NIS2),
            FrameworkCodes::codes(FrameworkSelection::NIST_CSF)
        );
        $token = bin2hex(random_bytes(16));
        $_SESSION[self::SESSION_KEY] = [
            'token' => $token,
            'meta'  => [
                'name'             => $name,
                'source_framework' => FrameworkSelection::NIS2,
                'target_framework' => FrameworkSelection::NIST_CSF,
                'source_reference' => 'https://example.test/table-fictive',
                'licence'          => 'Document interne fictif',
                'comment'          => '',
            ],
            'rows'     => $parsed['rows'],
            'rejected' => count($parsed['errors']),
            'view'     => ['token' => $token, 'name' => $name],
        ];

        return $token;
    }

    private static function tableIdByName(string $name): int
    {
        foreach (FrameworkMapping::tableRows() as $table) {
            if ($table['name'] === $name) {
                return (int) $table['id'];
            }
        }

        return 0;
    }

    /** @return list<array<string, mixed>> */
    private static function auditEntries(string $action, int $id): array
    {
        global $DB;

        return iterator_to_array($DB->request([
            'FROM'  => AuditLog::getTable(),
            'WHERE' => ['action' => $action, 'itemtype' => FrameworkMapping::class, 'items_id' => $id],
        ]), false);
    }

    public function testRightsDecideWhatTheBlockShowsAndAccepts(): void
    {
        $this->assertStringEndsWith('#' . FrameworkMappingBlock::ANCHOR, FrameworkMappingBlock::url());
        $this->assertSame('frameworks', FrameworkMappingBlock::tab());
        $this->assertSame([FrameworkMappingBlock::ANCHOR], FrameworkMappingBlock::anchors());
        $this->assertStringEndsWith('.html.twig', FrameworkMappingBlock::template());

        $data = FrameworkMappingBlock::data()['framework_mapping'];
        $this->assertTrue($data['can_create']);
        $this->assertTrue($data['can_purge']);
        $this->assertArrayHasKey(FrameworkSelection::NIS2, $data['frameworks']);
        $this->assertNull($data['analysis']);
        $this->assertSame(FrameworkMappingCsv::MAX_ROWS, $data['max_rows']);
        $this->assertSame(FrameworkMapping::PREVIEW_ROWS, $data['preview_rows']);

        $_SESSION['glpiactiveprofile'][FrameworkMapping::RIGHTNAME] = READ;
        $this->assertTrue(FrameworkMappingBlock::canView());
        $data = FrameworkMappingBlock::data()['framework_mapping'];
        $this->assertFalse($data['can_create']);
        $this->assertFalse($data['can_purge']);
        $token = self::pending('PHPUnit table interdite');
        $posts = [
            ['analyse_framework_mapping' => 1],
            ['confirm_framework_mapping' => 1, 'import_token' => $token],
            ['delete_framework_mapping' => 1, 'mapping_id' => 1],
        ];
        foreach ($posts as $post) {
            $_POST = $post;
            try {
                FrameworkMappingBlock::handle();
                $this->fail(array_key_first($post) . ' accepté sans droit');
            } catch (AccessDeniedHttpException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, self::tableIdByName('PHPUnit table interdite'));

        $_SESSION['glpiactiveprofile'][FrameworkMapping::RIGHTNAME] = 0;
        $this->assertFalse(FrameworkMappingBlock::canView());

        // Aucun bouton envoyé : rien à faire, pas de redirection.
        $_POST = [];
        $this->assertNull(self::handle());
    }

    public function testAnalyseRefusedBeforeReadingAnyFile(): void
    {
        $local = tempnam(sys_get_temp_dir(), 'grc');
        file_put_contents($local, self::CSV);
        $notUploaded = ['mapping_file' => [
            'name' => 'table.csv', 'tmp_name' => $local, 'error' => UPLOAD_ERR_OK, 'size' => 100,
        ]];
        $nis2 = FrameworkSelection::NIS2;
        $csf = FrameworkSelection::NIST_CSF;
        $cases = [
            'référentiels absents'    => [['name' => 'PHPUnit analyse'], $notUploaded],
            'référentiel inconnu'     => [
                ['name' => 'PHPUnit analyse', 'source_framework' => 'inconnu', 'target_framework' => $csf],
                $notUploaded,
            ],
            'référentiels identiques' => [
                ['name' => 'PHPUnit analyse', 'source_framework' => $nis2, 'target_framework' => $nis2],
                $notUploaded,
            ],
            'nom vide'                => [
                ['name' => '   ', 'source_framework' => $nis2, 'target_framework' => $csf],
                $notUploaded,
            ],
            'aucun fichier'           => [
                ['name' => 'PHPUnit analyse', 'source_framework' => $nis2, 'target_framework' => $csf],
                [],
            ],
            'fichier non envoyé'      => [
                ['name' => 'PHPUnit analyse', 'source_framework' => $nis2, 'target_framework' => $csf],
                $notUploaded,
            ],
            'envoi en erreur'         => [
                ['name' => 'PHPUnit analyse', 'source_framework' => $nis2, 'target_framework' => $csf],
                ['mapping_file' => [
                    'name' => 'table.csv', 'tmp_name' => $local, 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0,
                ]],
            ],
        ];
        try {
            foreach ($cases as $case => [$post, $files]) {
                // Une analyse précédente est oubliée dès la nouvelle demande.
                self::pending('PHPUnit analyse précédente');
                $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
                $_POST = ['analyse_framework_mapping' => 1] + $post;
                $_FILES = $files;
                $this->assertSame(FrameworkMappingBlock::url(), self::handle(), $case);
                $this->assertSame(1, self::messages(ERROR), $case);
                $this->assertArrayNotHasKey(self::SESSION_KEY, $_SESSION, $case);
            }
        } finally {
            unlink($local);
        }
        $this->assertSame(0, self::tableIdByName('PHPUnit analyse'));
    }

    public function testConfirmWithAnExpiredForgedOrEmptyAnalysisChangesNothing(): void
    {
        $before = count(FrameworkMapping::tableRows());

        $_POST = ['confirm_framework_mapping' => 1, 'import_token' => 'jeton-fictif'];
        $this->assertSame(FrameworkMappingBlock::url(), self::handle());
        $this->assertSame(1, self::messages(ERROR));

        self::pending('PHPUnit jeton falsifié');
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $_POST = ['confirm_framework_mapping' => 1, 'import_token' => str_repeat('0', 32)];
        $this->assertNotNull(self::handle());
        $this->assertSame(1, self::messages(ERROR));
        $this->assertArrayNotHasKey(self::SESSION_KEY, $_SESSION, 'L\'analyse est consommée.');

        // Fichier sans aucun couple valide : rien à importer, même avec le bon jeton.
        $token = self::pending('PHPUnit table vide', null);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $_POST = ['confirm_framework_mapping' => 1, 'import_token' => $token];
        $this->assertNotNull(self::handle());
        $this->assertSame(1, self::messages(ERROR));

        $this->assertSame($before, count(FrameworkMapping::tableRows()));
    }

    public function testCancelDropsThePendingAnalysis(): void
    {
        self::pending('PHPUnit table annulée');
        $this->assertIsArray(FrameworkMappingBlock::data()['framework_mapping']['analysis']);

        $_POST = ['cancel_framework_mapping' => 1];
        $this->assertSame(FrameworkMappingBlock::url(), self::handle());
        $this->assertArrayNotHasKey(self::SESSION_KEY, $_SESSION);
        $this->assertNull(FrameworkMappingBlock::data()['framework_mapping']['analysis']);
        $this->assertSame(0, self::tableIdByName('PHPUnit table annulée'));
    }

    public function testConfirmedImportIsSavedAuditedThenDeleted(): void
    {
        $name = 'PHPUnit table importée ' . bin2hex(random_bytes(3));
        $token = self::pending($name);
        $_POST = ['confirm_framework_mapping' => 1, 'import_token' => $token];
        $this->assertSame(FrameworkMappingBlock::url(), self::handle());
        $this->assertSame(0, self::messages(ERROR));
        $this->assertSame(1, self::messages(INFO));
        $this->assertArrayNotHasKey(self::SESSION_KEY, $_SESSION);

        $id = self::tableIdByName($name);
        $this->assertGreaterThan(0, $id);
        $table = FrameworkMapping::get($id);
        $this->assertNotNull($table);
        $this->assertSame(FrameworkSelection::NIS2, $table['source_framework']);
        $this->assertSame(FrameworkSelection::NIST_CSF, $table['target_framework']);
        $this->assertSame('Document interne fictif', $table['licence']);
        $this->assertSame(['21.2.a', '21.2.b'], array_column(FrameworkMapping::getEntries($id), 'source_code'));

        $audit = self::auditEntries('framework_mapping_import', $id);
        $this->assertCount(1, $audit);
        $this->assertSame([
            'source'   => FrameworkSelection::NIS2,
            'target'   => FrameworkSelection::NIST_CSF,
            'pairs'    => 2,
            'rejected' => 1,
        ], json_decode((string) $audit[0]['details'], true));

        // Suppression : la table disparaît, la suppression est tracée.
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $_POST = ['delete_framework_mapping' => 1, 'mapping_id' => $id];
        $this->assertSame(FrameworkMappingBlock::url(), self::handle());
        $this->assertSame(1, self::messages(INFO));
        $this->assertNull(FrameworkMapping::get($id));
        $this->assertCount(1, self::auditEntries('framework_mapping_delete', $id));

        // Une table qui n'existe plus : ni message ni trace.
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $this->assertSame(FrameworkMappingBlock::url(), self::handle());
        $this->assertSame(0, self::messages(INFO));
        $this->assertCount(1, self::auditEntries('framework_mapping_delete', $id));
    }

    public function testEveryRejectionReasonHasItsOwnMessage(): void
    {
        $withDetail = [
            FrameworkMappingCsv::ERROR_UNKNOWN_SOURCE, FrameworkMappingCsv::ERROR_UNKNOWN_TARGET,
            FrameworkMappingCsv::ERROR_UNKNOWN_RELATIONSHIP, FrameworkMappingCsv::ERROR_DUPLICATE,
            FrameworkMappingCsv::ERROR_TOO_MANY_ROWS,
        ];
        foreach ($withDetail as $reason) {
            $label = FrameworkMappingBlock::errorLabel($reason, 'PHPU-DETAIL-42');
            $this->assertStringContainsString('PHPU-DETAIL-42', $label, $reason);
        }
        $labels = [];
        foreach (
            [
                FrameworkMappingCsv::ERROR_EMPTY, FrameworkMappingCsv::ERROR_MISSING_COLUMNS,
                FrameworkMappingCsv::ERROR_MISSING_SOURCE, FrameworkMappingCsv::ERROR_MISSING_TARGET,
            ] as $reason
        ) {
            $labels[$reason] = FrameworkMappingBlock::errorLabel($reason, '');
            $this->assertNotSame('', $labels[$reason], $reason);
        }
        $this->assertCount(count($labels), array_unique($labels), 'Un message distinct par raison.');
        $this->assertStringContainsString(
            (string) FrameworkMappingCsv::MAX_CODE_LENGTH,
            FrameworkMappingBlock::errorLabel(FrameworkMappingCsv::ERROR_CODE_TOO_LONG, '')
        );
    }
}
