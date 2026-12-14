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

use Document;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\SupplierQuestionnaireTables as Tables;
use GlpiPlugin\Grcmanager\Services\Risk\SupplierAnswerFile as AnswerFile;
use GlpiPlugin\Grcmanager\SupplierAssessment;
use GlpiPlugin\Grcmanager\SupplierEvaluation;
use GlpiPlugin\Grcmanager\SupplierEvaluationAnswer;
use GlpiPlugin\Grcmanager\SupplierEvaluationFile;
use GlpiPlugin\Grcmanager\SupplierQuestionnaireQuestion;
use GlpiPlugin\Grcmanager\SupplierQuestionnaireTemplate;
use GlpiPlugin\Grcmanager\SupplierRisk;
use Log;
use Supplier;

/**
 * Issue #1513 (couverture) : questionnaire fournisseur échangé par fichier CSV (issue #865, lot 1)
 * et onglets « Questionnaires » / « Contrats du fournisseur » du risque fournisseur. Export tracé,
 * fichier d'une autre évaluation ou d'autres questions refusé, formules neutralisées, réponses et
 * pièces rattachées seulement aux questions de l'évaluation, rien sur une évaluation terminée,
 * onglets fermés hors du périmètre. Aucune assertion sur un libellé traduit.
 */
final class SupplierAnswerFileImportTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    /** @var list<string> */
    private array $files = [];

    /** @var list<int> */
    private array $documents = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        global $DB;

        $_SESSION = $this->session;
        // Documents créés par l'import (pièces et fichier reçu) : leurs fichiers survivraient au
        // retour en arrière de la base.
        foreach ($this->documents as $documentsId) {
            (new Document())->delete(['id' => $documentsId], true);
        }
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function risk(int $entityId = 0): SupplierRisk
    {
        $suppliersId = (int) (new Supplier())->add(['name' => 'PHPU-1513 file provider', 'entities_id' => 0]);
        $risk = new SupplierRisk();
        $id = (int) $risk->add([
            'suppliers_id' => $suppliersId,
            'title'        => 'PHPU-1513 file risk',
            'entities_id'  => $entityId,
            'users_id'     => (int) \Session::getLoginUserID(),
        ]);
        $this->assertGreaterThan(0, $id);
        $risk->getFromDB($id);

        return $risk;
    }

    private function evaluation(SupplierRisk $risk): SupplierEvaluation
    {
        $template = new SupplierQuestionnaireTemplate();
        $templateId = (int) $template->add([
            'name' => 'PHPU-1513 file template', 'domain' => 'security', 'is_recursive' => 1,
        ]);
        $template->getFromDB($templateId);
        SupplierQuestionnaireQuestion::saveQuestions($template, [], [
            ['section' => 'Data', 'question' => 'Data encrypted at rest?', 'weight' => 3, 'requires_evidence' => 1],
            ['section' => 'Data', 'question' => '=HYPERLINK("http://example.test")', 'weight' => 1],
            ['section' => 'Access', 'question' => 'Policy approved?', 'answer_type' => 'compliance', 'weight' => 2],
        ]);
        $evaluation = new SupplierEvaluation();
        $id = (int) $evaluation->add([Tables::RISK_FK => $risk->getID(), Tables::TEMPLATE_FK => $templateId]);
        $this->assertGreaterThan(0, $id);
        $evaluation->getFromDB($id);

        return $evaluation;
    }

    /**
     * Fichier exporté, rempli comme le ferait le fournisseur.
     *
     * @param array<string, array{0: string, 1: string, 2?: string}|null> $filled code => [réponse,
     *     commentaire, pièce], null : ligne retirée
     */
    private function filled(string $export, array $filled): string
    {
        $lines = preg_split('/\r\n|\n/', substr($export, 3)) ?: [];
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, "\u{FEFF}");
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $cells = str_getcsv($line, ';', '"', '');
            $code = $cells[AnswerFile::COLUMN_CODE] ?? '';
            if (array_key_exists($code, $filled) && $filled[$code] === null) {
                unset($filled[$code]);
                continue;
            }
            if (isset($filled[$code])) {
                $cells[AnswerFile::COLUMN_ANSWER] = $filled[$code][0];
                $cells[AnswerFile::COLUMN_COMMENT] = $filled[$code][1];
                $cells[AnswerFile::COLUMN_EVIDENCE] = $filled[$code][2] ?? '';
                unset($filled[$code]);
            }
            fputcsv($stream, $cells, ';', '"', '');
        }
        // Lignes ajoutées par le fournisseur (code inconnu de l'évaluation).
        foreach ($filled as $code => $values) {
            if ($values === null) {
                continue;
            }
            $cells = array_fill(0, AnswerFile::COLUMN_COUNT, '');
            $cells[AnswerFile::COLUMN_CODE] = $code;
            $cells[AnswerFile::COLUMN_ANSWER] = $values[0];
            fputcsv($stream, $cells, ';', '"', '');
        }
        rewind($stream);
        $content = (string) stream_get_contents($stream);
        fclose($stream);

        return $content;
    }

    private function file(string $content, string $suffix = ''): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'grc') . $suffix;
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }

    private function historyCount(SupplierEvaluation $evaluation): int
    {
        return countElementsInTable(Log::getTable(), [
            'itemtype' => SupplierEvaluation::class, 'items_id' => $evaluation->getID(),
        ]);
    }

    public function testTheExportedFileCarriesTheEvaluationAndNeutralisesFormulas(): void
    {
        $evaluation = $this->evaluation($this->risk());
        $before = $this->historyCount($evaluation);

        $content = SupplierEvaluationFile::export($evaluation);

        $this->assertStringStartsWith("\u{FEFF}" . AnswerFile::MARKER . ';', $content);
        $rows = array_map(
            static fn (string $line): array => str_getcsv($line, ';', '"', ''),
            array_values(array_filter(preg_split('/\r\n|\n/', substr($content, 3)) ?: []))
        );
        $this->assertSame((string) $evaluation->getID(), $rows[0][2]);
        $this->assertCount(AnswerFile::COLUMN_COUNT, $rows[1]);
        $this->assertSame(['Q01', 'Q02', 'Q03'], array_column(array_slice($rows, 2), 0));
        $this->assertStringStartsNotWith('=', $rows[3][2], 'formule de tableur neutralisée');
        $this->assertSame($before + 1, $this->historyCount($evaluation), 'export tracé dans l\'historique');

        $name = SupplierEvaluationFile::fileName($evaluation);
        $pattern = '/^questionnaire-' . $evaluation->getID() . '-[A-Za-z0-9_-]*\.csv$/';
        $this->assertMatchesRegularExpression($pattern, $name);
        $this->assertCount(AnswerFile::COLUMN_COUNT, SupplierEvaluationFile::header());
    }

    public function testAFilledFileIsPreviewedThenSavedWithItsEvidence(): void
    {
        $risk = $this->risk();
        $evaluation = $this->evaluation($risk);
        $export = SupplierEvaluationFile::export($evaluation);
        $content = $this->filled($export, [
            'Q01' => ['yes', 'PHPU-1513 AES-256 at rest', 'Certificate ISO.pdf'],
            'Q02' => ['no', ''],
            'Q03' => null,
            'Q99' => ['yes', ''],
        ]);

        $parsed = SupplierEvaluationFile::analyse($evaluation, $content);
        $this->assertNull($parsed['error']);
        $this->assertSame(['Q01', 'Q02'], array_column($parsed['changes'], 'code'));
        $warnings = array_column($parsed['warnings'], 'warning');
        $this->assertContains(AnswerFile::WARNING_UNKNOWN_CODE, $warnings, 'question inconnue signalée');
        $this->assertContains(AnswerFile::WARNING_MISSING_QUESTION, $warnings, 'Q03 absente signalée');
        foreach ($parsed['warnings'] as $warning) {
            $message = SupplierEvaluationFile::warningMessage($warning);
            $this->assertStringContainsString((string) $warning['value'], $message);
        }

        $preview = SupplierEvaluationFile::previewData($evaluation, $parsed, 'answers.csv');
        $this->assertNull($preview['error']);
        $this->assertSame($evaluation->getID(), $preview['evaluation_id']);
        $this->assertCount(2, $preview['changes']);
        $this->assertCount(count($parsed['warnings']), $preview['warnings']);
        $this->assertTrue($preview['can_upload']);

        $pdf = $this->file("%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
        $received = $this->file($content);
        $before = $this->historyCount($evaluation);
        $result = SupplierEvaluationFile::apply($evaluation, $parsed, $received, 'answers.csv', [
            ['path' => $pdf, 'name' => 'certificate iso.PDF'],
            ['path' => $pdf, 'name' => 'unrelated.pdf'],
        ]);

        $this->assertSame(2, $result['answers']);
        $this->assertSame(1, $result['documents']);
        $this->assertSame(['unrelated.pdf'], $result['unmatched'], 'pièce sans question signalée');
        $answers = SupplierEvaluationAnswer::getAnswers($evaluation->getID());
        $this->assertSame(['yes', 'no', ''], array_column($answers, 'answer'));
        $this->assertSame('PHPU-1513 AES-256 at rest', $answers[0]['answer_comment']);
        $this->assertSame(AnswerFile::SOURCE_FILE, $answers[0]['answer_source']);
        $this->assertGreaterThan(0, (int) $answers[0]['documents_id']);
        $this->documents[] = (int) $answers[0]['documents_id'];
        $this->assertGreaterThan($before, $this->historyCount($evaluation), 'import tracé dans l\'historique');
        // Le fichier reçu est gardé comme document du risque fournisseur (si GLPI accepte le .csv).
        global $DB;
        foreach (
            $DB->request([
                'SELECT' => ['documents_id'],
                'FROM'   => 'glpi_documents_items',
                'WHERE'  => ['itemtype' => SupplierRisk::class, 'items_id' => $risk->getID()],
            ]) as $row
        ) {
            $this->documents[] = (int) $row['documents_id'];
        }
        $evaluation->getFromDB($evaluation->getID());
        $this->assertNotNull($evaluation->fields['score'], 'score recalculé après l\'import');
    }

    public function testAFileOfAnotherEvaluationOrWithOtherQuestionsIsRefused(): void
    {
        $evaluation = $this->evaluation($this->risk());
        $other = $this->evaluation($this->risk());
        $foreign = $this->filled(SupplierEvaluationFile::export($other), ['Q01' => ['yes', '']]);

        $parsed = SupplierEvaluationFile::analyse($evaluation, $foreign);
        $this->assertSame(AnswerFile::ERROR_OTHER_EVALUATION, $parsed['error']);
        $result = SupplierEvaluationFile::apply($evaluation, $parsed, '', '');
        $this->assertSame(0, $result['answers']);
        $this->assertSame('', (string) SupplierEvaluationAnswer::getAnswers($evaluation->getID())[0]['answer']);

        // Questions changées après l'export : empreinte différente.
        $export = SupplierEvaluationFile::export($evaluation);
        global $DB;
        $first = SupplierEvaluationAnswer::getAnswers($evaluation->getID())[0];
        $DB->update(Tables::ANSWERS, ['question' => 'PHPU-1513 changed'], ['id' => (int) $first['id']]);
        $this->assertSame(
            AnswerFile::ERROR_OTHER_QUESTIONS,
            SupplierEvaluationFile::analyse($evaluation, $this->filled($export, ['Q01' => ['yes', '']]))['error']
        );

        // Fichiers qui ne sont pas un questionnaire : refusés sans être interprétés.
        $this->assertSame(
            AnswerFile::ERROR_BINARY,
            SupplierEvaluationFile::analyse($evaluation, "PK\x03\x04zip")['error']
        );
        $this->assertSame(AnswerFile::ERROR_EMPTY, SupplierEvaluationFile::analyse($evaluation, "\u{FEFF}  ")['error']);
        $this->assertSame(
            AnswerFile::ERROR_NOT_QUESTIONNAIRE,
            SupplierEvaluationFile::analyse($evaluation, "code;answer\nQ01;yes\n")['error']
        );
        $this->assertSame(
            AnswerFile::ERROR_TOO_LARGE,
            SupplierEvaluationFile::analyse($evaluation, str_repeat('a', AnswerFile::MAX_BYTES + 1))['error']
        );

        // Chaque refus a son propre message.
        $messages = array_map([SupplierEvaluationFile::class, 'errorMessage'], [
            AnswerFile::ERROR_TOO_LARGE, AnswerFile::ERROR_BINARY, AnswerFile::ERROR_NOT_QUESTIONNAIRE,
            AnswerFile::ERROR_OTHER_EVALUATION, AnswerFile::ERROR_OTHER_QUESTIONS, AnswerFile::ERROR_NO_HEADER,
            AnswerFile::ERROR_EMPTY,
        ]);
        $this->assertCount(7, array_unique($messages));
        $this->assertNotSame('', SupplierEvaluationFile::previewData($evaluation, $parsed, 'x.csv')['error']);
    }

    public function testNothingIsImportedIntoACompletedEvaluation(): void
    {
        $evaluation = $this->evaluation($this->risk());
        $parsed = SupplierEvaluationFile::analyse(
            $evaluation,
            $this->filled(SupplierEvaluationFile::export($evaluation), ['Q02' => ['no', '']])
        );
        $this->assertNull($parsed['error']);
        $this->assertTrue(SupplierEvaluationFile::canImport($evaluation));

        $this->assertTrue($evaluation->complete());
        $this->assertFalse(SupplierEvaluationFile::canImport($evaluation));
        $this->assertSame(
            ['answers' => 0, 'documents' => 0, 'unmatched' => []],
            SupplierEvaluationFile::apply($evaluation, $parsed, '', '')
        );
        $this->assertSame('', (string) SupplierEvaluationAnswer::getAnswers($evaluation->getID())[1]['answer']);
    }

    public function testTabsAreClosedOutsideTheEntitiesOfTheSession(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513 file North');
        $south = $this->createTestEntity(0, 'PHPU-1513 file South');
        EntityPerimeter::reset();
        $risk = $this->risk($north);
        $evaluation = $this->evaluation($risk);

        // Dans le périmètre : onglets affichés.
        $this->assertNotSame('', (new SupplierEvaluationFile())->getTabNameForItem($evaluation));
        ob_start();
        $this->assertTrue(SupplierEvaluationFile::displayTabContentForItem($evaluation));
        $this->assertNotSame('', (string) ob_get_clean());
        $tabs = (new SupplierAssessment())->getTabNameForItem($risk);
        $this->assertIsArray($tabs);
        $this->assertCount(2, $tabs);
        foreach (array_keys($tabs) as $tab) {
            ob_start();
            $this->assertTrue(SupplierAssessment::displayTabContentForItem($risk, $tab));
            ob_end_clean();
        }
        $this->assertSame('', (new SupplierAssessment())->getTabNameForItem(new SupplierRisk()));
        $this->assertSame('', (new SupplierEvaluationFile())->getTabNameForItem(new SupplierEvaluation()));

        // Profil limité à la filiale Sud : ni l'évaluation, ni les questionnaires du risque Nord.
        $_SESSION['glpiactive_entity'] = $south;
        $_SESSION['glpiactiveentities'] = [$south];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$south]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
        ob_start();
        $this->assertFalse(SupplierEvaluationFile::displayTabContentForItem($evaluation));
        $this->assertFalse(SupplierAssessment::displayTabContentForItem($risk, 1));
        $this->assertSame('', (string) ob_get_clean());
        $this->assertFalse(SupplierEvaluationFile::canImport($evaluation));
    }

    public function testTheContractsTabListsOnlyContractsOfTheSupplierInTheSession(): void
    {
        $risk = $this->risk();
        $contract = new \Contract();
        $mine = (int) $contract->add([
            'name' => 'PHPU-1513 hosting contract', 'entities_id' => 0, 'begin_date' => '2026-01-01', 'duration' => 12,
        ]);
        $foreign = (int) $contract->add(['name' => 'PHPU-1513 unrelated contract', 'entities_id' => 0]);
        (new \Contract_Supplier())->add([
            'contracts_id' => $mine, 'suppliers_id' => (int) $risk->fields['suppliers_id'],
        ]);

        ob_start();
        SupplierAssessment::displayTabContentForItem($risk, 2);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513 hosting contract', $html);
        $this->assertStringNotContainsString('PHPU-1513 unrelated contract', $html);
        $this->assertMatchesRegularExpression('/2027/', $html, 'échéance calculée : début + durée');
        $this->assertGreaterThan(0, $foreign);

        // Sans le droit natif sur les contrats : rien n'est listé.
        $_SESSION['glpiactiveprofile']['contract'] = 0;
        ob_start();
        SupplierAssessment::displayTabContentForItem($risk, 2);
        $this->assertStringNotContainsString('PHPU-1513 hosting contract', (string) ob_get_clean());
    }
}
