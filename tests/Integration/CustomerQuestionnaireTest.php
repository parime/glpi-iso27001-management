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

use GlpiPlugin\Grcmanager\CustomerQuestionnaire;
use GlpiPlugin\Grcmanager\CustomerQuestionnaireQuestion;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\Install\CustomerQuestionnaireTables as Tables;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\QuestionnaireAnswer;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;
use GlpiPlugin\Grcmanager\Services\Questionnaire\AnswerLibraryRules as Rules;
use Supplier;

/**
 * Issue #544 : bibliothèque de réponses et questionnaires des clients, sur des données fictives.
 * Indépendant de la langue : seuls les codes, les identifiants et les textes saisis sont comparés.
 */
final class CustomerQuestionnaireTest extends GrcmanagerIntegrationTestCase
{
    protected function tearDown(): void
    {
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function answer(array $fields): int
    {
        return (int) (new QuestionnaireAnswer())->add($fields + ['entities_id' => 0]);
    }

    private function questionnaire(): CustomerQuestionnaire
    {
        $questionnaire = new CustomerQuestionnaire();
        $id = (int) $questionnaire->add([
            'name' => 'PHPUNIT-CQ ' . uniqid(), 'entities_id' => 0,
            'customer_type' => CustomerQuestionnaire::CUSTOMER_ENTITY, 'customer_entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($questionnaire->getFromDB($id));

        return $questionnaire;
    }

    public function testAnswersAreValidatedAndVersioned(): void
    {
        global $DB;

        $this->assertSame(0, $this->answer(['name' => ' ', 'answer' => 'Text']));
        $this->assertSame(0, $this->answer(['name' => 'PHPUNIT-QA-0', 'answer' => '']));

        $id = $this->answer([
            'name' => 'PHPUNIT-QA-1', 'answer' => 'AES-256 at rest.', 'status' => Rules::STATUS_VALIDATED,
            'keywords' => 'encryption; at rest', 'version' => 9, 'users_id_validator' => 99,
        ]);
        $this->assertGreaterThan(0, $id);
        $answer = new QuestionnaireAnswer();
        $answer->getFromDB($id);
        $this->assertSame(1, (int) $answer->fields['version'], 'Version fixée par le plugin.');
        $this->assertSame(2, (int) $answer->fields['users_id_validator'], 'Personne qui valide.');
        $this->assertNotEmpty($answer->fields['review_date']);
        $this->assertSame('encryption, at rest', $answer->fields['keywords']);

        // Même texte : ni version ni nouvelle validation.
        $this->assertTrue($answer->update(['id' => $id, 'answer' => 'AES-256 at rest. ', 'comment' => 'x']));
        $answer->getFromDB($id);
        $this->assertSame(1, (int) $answer->fields['version']);
        $this->assertSame(0, countElementsInTable(Tables::VERSIONS, [Tables::ANSWER_FK => $id]));

        // Nouveau texte : version 2 en brouillon, version 1 archivée.
        $this->assertTrue($answer->update([
            'id' => $id, 'answer' => 'AES-256, keys in a HSM.', 'status' => 'validated',
        ]));
        $answer->getFromDB($id);
        $this->assertSame(2, (int) $answer->fields['version']);
        $this->assertSame(Rules::STATUS_DRAFT, $answer->fields['status']);
        $this->assertSame(0, (int) $answer->fields['users_id_validator']);
        $versions = QuestionnaireAnswer::versions($id);
        $this->assertCount(1, $versions);
        $this->assertSame(1, $versions[0]['version']);
        $this->assertSame('AES-256 at rest.', $versions[0]['answer']);

        // Purge : versions et liens supprimés, les questionnaires gardent leur texte.
        $questionnaire = $this->questionnaire();
        $DB->insert(Tables::QUESTIONS, [
            Tables::QUESTIONNAIRE_FK => $questionnaire->getID(), 'match_key' => 'c:1', 'question' => 'Q',
            'response' => 'Kept', Tables::ANSWER_FK => $id, 'answer_version' => 2,
        ]);
        $this->assertTrue($answer->delete(['id' => $id], true));
        $this->assertSame(0, countElementsInTable(Tables::VERSIONS, [Tables::ANSWER_FK => $id]));
        $questions = CustomerQuestionnaireQuestion::getQuestions($questionnaire->getID());
        $this->assertSame(0, (int) $questions[0][Tables::ANSWER_FK]);
        $this->assertSame('Kept', $questions[0]['response']);
    }

    public function testExpiredEvidenceOfALinkedPolicyIsFlagged(): void
    {
        global $DB;

        $policyId = (int) (new Policy())->add(['title' => 'PHPUNIT-QA policy ' . uniqid(), 'status' => 'draft']);
        $this->assertGreaterThan(0, $policyId);
        $id = $this->answer([
            'name' => 'PHPUNIT-QA-2', 'answer' => 'See our policy.', QuestionnaireAnswer::LINKS_MARKER => 1,
            '_linked_policies' => [$policyId, 99999999],
        ]);
        $this->assertSame([$policyId], QuestionnaireAnswer::linkedIds($id)[Policy::class], 'Élément inconnu ignoré.');
        $today = date('Y-m-d');
        $this->assertSame(EvidenceValidity::STATUS_NONE, QuestionnaireAnswer::evidenceStates([$id], $today)[$id]);

        $DB->insert(Evidence::getTable(), [
            'itemtype' => Policy::class, 'items_id' => $policyId, 'documents_id' => 0, 'entities_id' => 0,
            'valid_until' => date('Y-m-d', strtotime('-1 day')),
        ]);
        $this->assertSame(EvidenceValidity::STATUS_EXPIRED, QuestionnaireAnswer::evidenceStates([$id], $today)[$id]);

        // Sans le marqueur du formulaire, les liens ne bougent pas.
        (new QuestionnaireAnswer())->update(['id' => $id, 'comment' => 'x']);
        $this->assertSame([$policyId], QuestionnaireAnswer::linkedIds($id)[Policy::class]);
        // Avec le marqueur et une liste vide : lien retiré.
        (new QuestionnaireAnswer())->update(['id' => $id, QuestionnaireAnswer::LINKS_MARKER => 1]);
        $this->assertSame([], QuestionnaireAnswer::linkedIds($id)[Policy::class]);
    }

    public function testCustomerIsASupplierOrAnEntity(): void
    {
        $questionnaire = new CustomerQuestionnaire();
        $this->assertFalse((bool) $questionnaire->add(['name' => ' ', 'entities_id' => 0]));
        $this->assertFalse((bool) $questionnaire->add([
            'name' => 'PHPUNIT-CQ-1', 'entities_id' => 0, 'customer_type' => CustomerQuestionnaire::CUSTOMER_SUPPLIER,
        ]), 'Fournisseur à choisir.');

        $supplierId = (int) (new Supplier())->add(['name' => 'PHPUNIT-CQ supplier', 'entities_id' => 0]);
        $id = (int) $questionnaire->add([
            'name' => 'PHPUNIT-CQ-2', 'entities_id' => 0, 'customer_type' => CustomerQuestionnaire::CUSTOMER_SUPPLIER,
            'suppliers_id' => $supplierId, 'customer_entities_id' => 0, 'status' => CustomerQuestionnaire::STATUS_SENT,
            'source_header' => '["forged"]',
        ]);
        $this->assertGreaterThan(0, $id);
        $questionnaire->getFromDB($id);
        $this->assertSame(date('Y-m-d'), $questionnaire->fields['date_sent'], 'Envoyé : date du jour.');
        $this->assertSame('', (string) ($questionnaire->fields['source_header'] ?? ''), 'Jamais depuis le formulaire.');
        $this->assertSame([$id], array_map(
            static fn (array $row): int => (int) $row['id'],
            CustomerQuestionnaire::forCustomer('suppliers_id', $supplierId)
        ));
        $this->assertSame([], array_filter(
            CustomerQuestionnaire::forCustomer('customer_entities_id', 0),
            static fn (array $row): bool => (int) $row['id'] === $id
        ), 'Un client fournisseur n\'est pas l\'entité racine.');
    }

    public function testImportSuggestAnswerAndExport(): void
    {
        $answerId = $this->answer([
            'name' => 'PHPUNIT-QA Encryption at rest', 'answer' => 'Yes: AES-256 for databases and backups.',
            'keywords' => 'encryption, at rest', 'status' => Rules::STATUS_VALIDATED,
        ]);
        $questionnaire = $this->questionnaire();
        $file = "Ref;Domain;Question;Answer\n"
            . "1;Crypto;Is customer data encryption applied at rest?;\n"
            . "2;Backup;How are backups tested?;Every month\n";
        $analysis = CustomerQuestionnaireQuestion::analyse($file);
        $this->assertNull($analysis['error']);
        $this->assertSame(['added' => 2, 'updated' => 0, 'unchanged' => 0], CustomerQuestionnaireQuestion::plan(
            $questionnaire,
            $analysis
        ));
        $this->assertSame(['added' => 2, 'updated' => 0, 'unchanged' => 0], CustomerQuestionnaireQuestion::import(
            $questionnaire,
            $analysis,
            'customer.csv'
        ));
        $questionnaire->getFromDB($questionnaire->getID());
        $this->assertSame('customer.csv', $questionnaire->fields['source_name']);
        $this->assertSame(3, (int) $questionnaire->fields['column_answer']);

        // Réimport du même fichier : aucun doublon.
        $again = CustomerQuestionnaireQuestion::import($questionnaire, $analysis, 'customer.csv');
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 2], $again);
        $this->assertSame(
            ['total' => 2, 'answered' => 1],
            CustomerQuestionnaireQuestion::counts($questionnaire->getID())
        );

        // La réponse validée est proposée pour la première question.
        $data = CustomerQuestionnaireQuestion::pageData($questionnaire, 1);
        $this->assertContains($answerId, array_column($data['items'][0]['suggestions'], 'id'));
        $this->assertArrayHasKey($answerId, $data['library']);

        // Choisie : son texte et sa version sont repris ; le texte libre de la seconde est gardé.
        $questions = CustomerQuestionnaireQuestion::getQuestions($questionnaire->getID());
        $changed = CustomerQuestionnaireQuestion::saveResponses($questionnaire, [
            $questions[0]['id'] => ['answer' => $answerId, 'response' => ''],
            $questions[1]['id'] => ['answer' => 0, 'response' => 'Restore tests every month.'],
            99999999            => ['answer' => $answerId, 'response' => 'ignored'],
        ]);
        $this->assertSame(2, $changed);
        $questions = CustomerQuestionnaireQuestion::getQuestions($questionnaire->getID());
        $this->assertSame('Yes: AES-256 for databases and backups.', $questions[0]['response']);
        $this->assertSame($answerId, (int) $questions[0][Tables::ANSWER_FK]);
        $this->assertSame(1, (int) $questions[0]['answer_version']);

        // Complétée puis enregistrée avec le même choix : le texte complété est gardé.
        CustomerQuestionnaireQuestion::saveResponses($questionnaire, [
            $questions[0]['id'] => ['answer' => $answerId, 'response' => 'Yes: AES-256. Keys rotate yearly.'],
        ]);
        $export = CustomerQuestionnaireQuestion::export($questionnaire);
        $this->assertStringContainsString('"Yes: AES-256. Keys rotate yearly."', $export);
        $this->assertStringContainsString('"Restore tests every month."', $export);
        $this->assertStringStartsWith("\u{FEFF}Ref;Domain;Question;Answer\n", $export);

        // Une nouvelle version du fichier garde les réponses données.
        $changedFile = "Ref;Domain;Question;Answer\n1;Crypto;Is data encrypted at rest (databases)?;\n";
        $result = CustomerQuestionnaireQuestion::import(
            $questionnaire,
            CustomerQuestionnaireQuestion::analyse($changedFile),
            'customer-v2.csv'
        );
        $this->assertSame(['added' => 0, 'updated' => 1, 'unchanged' => 0], $result);
        $questions = CustomerQuestionnaireQuestion::getQuestions($questionnaire->getID());
        $this->assertSame('Yes: AES-256. Keys rotate yearly.', $questions[0]['response']);
    }
}
