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
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\SupplierPortalTables as Portal;
use GlpiPlugin\Grcmanager\Install\SupplierQuestionnaireTables as Tables;
use GlpiPlugin\Grcmanager\Services\Risk\SupplierPortalRules as Rules;
use GlpiPlugin\Grcmanager\SupplierEvaluation;
use GlpiPlugin\Grcmanager\SupplierEvaluationAnswer;
use GlpiPlugin\Grcmanager\SupplierEvaluationLink;
use GlpiPlugin\Grcmanager\SupplierQuestionnaireQuestion;
use GlpiPlugin\Grcmanager\SupplierQuestionnaireTemplate;
use GlpiPlugin\Grcmanager\SupplierRisk;
use Supplier;

/**
 * Issue #1513 (couverture) : lien sécurisé du portail fournisseur (issue #865, lot 2), seule entrée
 * sans session du module fournisseurs. Jeton gardé par son empreinte seulement et montré une seule
 * fois, liens d'une seule évaluation, révocation, limitation de débit, envois comptés (deux envois
 * simultanés n'en font qu'un), brouillons relus avant d'entrer dans l'évaluation, pièces rangées
 * sous un nom aléatoire contrôlé. Aucune assertion sur un libellé traduit.
 */
final class SupplierPortalLinkTest extends GrcmanagerIntegrationTestCase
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
        $_SESSION = $this->session;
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

    private function evaluation(string $title = 'PHPU-1513 hosting'): SupplierEvaluation
    {
        $suppliersId = (int) (new Supplier())->add(['name' => 'PHPU-1513 provider', 'entities_id' => 0]);
        $risk = new SupplierRisk();
        $riskId = (int) $risk->add([
            'suppliers_id' => $suppliersId,
            'title'        => $title,
            'entities_id'  => 0,
            'users_id'     => (int) \Session::getLoginUserID(),
        ]);
        $this->assertGreaterThan(0, $riskId);

        $template = new SupplierQuestionnaireTemplate();
        $templateId = (int) $template->add(['name' => 'PHPU-1513 template', 'domain' => 'security']);
        $this->assertGreaterThan(0, $templateId);
        $template->getFromDB($templateId);
        SupplierQuestionnaireQuestion::saveQuestions($template, [], [
            ['section' => 'Data', 'question' => 'Data encrypted at rest?', 'weight' => 3, 'requires_evidence' => 1],
            ['section' => 'Access', 'question' => 'MFA required?', 'weight' => 1],
        ]);

        $evaluation = new SupplierEvaluation();
        $id = (int) $evaluation->add([Tables::RISK_FK => $riskId, Tables::TEMPLATE_FK => $templateId]);
        $this->assertGreaterThan(0, $id);
        $evaluation->getFromDB($id);

        return $evaluation;
    }

    /** @return array<string, int> code => id */
    private function answerIds(SupplierEvaluation $evaluation): array
    {
        return array_map(
            'intval',
            array_column(SupplierEvaluationAnswer::getAnswers($evaluation->getID()), 'id', 'code')
        );
    }

    /** @return array<string, mixed> */
    private function linkRow(int $linkId): array
    {
        global $DB;

        $row = $DB->request(['FROM' => Portal::LINKS, 'WHERE' => ['id' => $linkId]])->current();
        $this->assertIsArray($row);

        return $row;
    }

    private function auditCount(string $action, int $itemsId = -1): int
    {
        $where = ['itemtype' => SupplierEvaluationLink::class, 'action' => $action];
        if ($itemsId >= 0) {
            $where['items_id'] = $itemsId;
        }

        return countElementsInTable(AuditLog::getTable(), $where);
    }

    public function testTheTabOnlyExistsOnceTheAdministratorEnablesThePortal(): void
    {
        $evaluation = $this->evaluation();
        SupplierEvaluationLink::setEnabled(false);
        $this->assertFalse(SupplierEvaluationLink::isEnabled());
        $this->assertSame('', (new SupplierEvaluationLink())->getTabNameForItem($evaluation));

        $before = countElementsInTable(AuditLog::getTable(), ['action' => 'config_change']);
        SupplierEvaluationLink::setEnabled(true);
        $this->assertTrue(SupplierEvaluationLink::isEnabled());
        $this->assertSame(
            $before + 1,
            countElementsInTable(AuditLog::getTable(), ['action' => 'config_change']),
            'activation tracée dans le journal d\'audit'
        );
        $this->assertNotSame('', (new SupplierEvaluationLink())->getTabNameForItem($evaluation));
        // Pas d'onglet sur un autre objet ni sur une évaluation pas encore créée.
        $this->assertSame('', (new SupplierEvaluationLink())->getTabNameForItem(new SupplierEvaluation()));
        $this->assertSame('', (new SupplierEvaluationLink())->getTabNameForItem(new Supplier()));
        $this->assertTrue(SupplierEvaluationLink::configData()['enabled']);
        $this->assertStringEndsWith('/front/config.php', SupplierEvaluationLink::configData()['action']);
    }

    public function testOnlyTheFingerprintOfTheTokenIsKeptAndItIsShownOnce(): void
    {
        global $DB;

        SupplierEvaluationLink::setEnabled(true);
        $evaluation = $this->evaluation();
        $token = SupplierEvaluationLink::create($evaluation, 400, 99);

        $this->assertTrue(Rules::isWellFormed($token));
        $links = SupplierEvaluationLink::links($evaluation->getID());
        $this->assertCount(1, $links);
        $link = $links[0];
        $this->assertSame(Rules::hashToken($token), $link['token_hash']);
        $this->assertSame(
            0,
            countElementsInTable(Portal::LINKS, ['token_hash' => $token]),
            'jeton en clair jamais gardé'
        );
        // Durée et nombre d'envois bornés.
        $this->assertSame(Rules::MAX_USES, (int) $link['max_uses']);
        $this->assertLessThanOrEqual(
            strtotime('+' . Rules::MAX_DAYS . ' days') + 5,
            strtotime((string) $link['date_expiration'])
        );
        $this->assertSame((int) \Session::getLoginUserID(), (int) $link['users_id']);
        $this->assertSame(1, $this->auditCount('create', (int) $link['id']));

        // Le jeton est retrouvé par son empreinte ; tout autre jeton, mal formé ou non, ne mène à rien.
        $this->assertSame((int) $link['id'], (int) SupplierEvaluationLink::findByToken($token)['id']);
        $this->assertNull(SupplierEvaluationLink::findByToken(Rules::generateToken()));
        $this->assertNull(SupplierEvaluationLink::findByToken(strtoupper($token)));
        $this->assertNull(SupplierEvaluationLink::findByToken($token . 'a'));
        $this->assertNull(SupplierEvaluationLink::findByToken(['t' => $token]));
        $this->assertNull(SupplierEvaluationLink::findByToken("' OR 1=1 -- "));

        // L'adresse complète n'est affichée qu'une fois, juste après la création.
        $render = static function () use ($evaluation): string {
            ob_start();
            SupplierEvaluationLink::displayTabContentForItem($evaluation);

            return (string) ob_get_clean();
        };
        $first = $render();
        $this->assertStringContainsString('supplierportal.php?t=' . $token, $first);
        $this->assertStringNotContainsString($token, $render(), 'jeton montré une seule fois');

        // Un autre utilisateur ou une autre évaluation ne récupère pas le jeton d'une création.
        $other = $this->evaluation('PHPU-1513 other');
        SupplierEvaluationLink::create($evaluation, 1, 1);
        ob_start();
        SupplierEvaluationLink::displayTabContentForItem($other);
        $this->assertStringNotContainsString('supplierportal.php?t=', (string) ob_get_clean());
        $this->assertSame(0, (int) $DB->request([
            'COUNT' => 'c', 'FROM' => Portal::LINKS, 'WHERE' => [Tables::EVALUATION_FK => $other->getID()],
        ])->current()['c']);
    }

    public function testDefaultsAppliedToInvalidDurationsAndUses(): void
    {
        $evaluation = $this->evaluation();
        SupplierEvaluationLink::create($evaluation, 'abc', -3);
        $link = SupplierEvaluationLink::links($evaluation->getID())[0];

        $this->assertSame(1, (int) $link['max_uses'], 'nombre négatif ramené à 1 envoi');
        $days = (strtotime((string) $link['date_expiration']) - strtotime((string) $link['date_creation'])) / 86400;
        $this->assertEqualsWithDelta(Rules::DEFAULT_DAYS, $days, 0.01, 'durée illisible : durée par défaut');
    }

    public function testARevokedLinkIsClosedAndCannotBeRevokedFromAnotherEvaluation(): void
    {
        $evaluation = $this->evaluation();
        $other = $this->evaluation('PHPU-1513 other');
        $token = SupplierEvaluationLink::create($evaluation, 7, 2);
        $linkId = (int) SupplierEvaluationLink::findByToken($token)['id'];
        $now = date('Y-m-d H:i:s');
        $this->assertSame(Rules::STATUS_ACTIVE, Rules::status($this->linkRow($linkId), $now, false));

        $this->assertFalse(SupplierEvaluationLink::revoke($other, $linkId), 'lien d\'une autre évaluation');
        $this->assertSame(0, (int) $this->linkRow($linkId)['is_revoked']);

        $this->assertTrue(SupplierEvaluationLink::revoke($evaluation, $linkId));
        $row = $this->linkRow($linkId);
        $this->assertSame(1, (int) $row['is_revoked']);
        $this->assertSame((int) \Session::getLoginUserID(), (int) $row['users_id_revoke']);
        $this->assertSame(Rules::STATUS_REVOKED, Rules::status($row, $now, false));
        $this->assertSame(1, $this->auditCount('update', $linkId));
        $this->assertFalse(SupplierEvaluationLink::revoke($evaluation, $linkId), 'déjà révoqué');

        // Évaluation terminée : plus aucune gestion de lien.
        $this->assertTrue(SupplierEvaluationLink::canManage($evaluation));
        $this->assertTrue($evaluation->complete());
        $this->assertFalse(SupplierEvaluationLink::canManage($evaluation));
    }

    public function testRequestsAreThrottledPerBucketAndWindow(): void
    {
        global $DB;

        $key = 'ip|203.0.113.' . random_int(1, 254) . '|' . bin2hex(random_bytes(4));
        $this->assertTrue(SupplierEvaluationLink::hit($key, 3));
        $this->assertTrue(SupplierEvaluationLink::hit($key, 3));
        $this->assertTrue(SupplierEvaluationLink::hit($key, 3));
        $this->assertFalse(SupplierEvaluationLink::hit($key, 3), 'quatrième requête de la fenêtre refusée');
        $this->assertTrue(SupplierEvaluationLink::hit($key . '|other', 3), 'autre compartiment indépendant');

        // Seule l'empreinte de la clé (adresse IP, jeton) est gardée.
        $this->assertSame(0, countElementsInTable(Portal::THROTTLES, ['bucket' => $key]));
        $bucket = hash('sha256', 'grcmanager-portal|' . $key);
        $this->assertSame(4, (int) $DB->request([
            'FROM' => Portal::THROTTLES, 'WHERE' => ['bucket' => $bucket],
        ])->current()['hits']);

        // Fenêtre passée : le compteur repart de zéro.
        $DB->update(Portal::THROTTLES, [
            'window_start' => date('Y-m-d H:i:s', time() - SupplierEvaluationLink::WINDOW_SECONDS - 5),
        ], ['bucket' => $bucket]);
        $this->assertTrue(SupplierEvaluationLink::hit($key, 3));

        // Compteurs de plus d'un jour purgés.
        $DB->insert(Portal::THROTTLES, [
            'bucket' => hash('sha256', 'PHPU-1513 old'), 'hits' => 1,
            'window_start' => date('Y-m-d H:i:s', strtotime('-2 days')),
        ]);
        SupplierEvaluationLink::hit($key, 3);
        $this->assertSame(0, countElementsInTable(Portal::THROTTLES, ['bucket' => hash('sha256', 'PHPU-1513 old')]));
    }

    public function testAnAccessIsCountedAndThePublicPageOnlyShowsTheQuestions(): void
    {
        $evaluation = $this->evaluation('PHPU-1513-CONFIDENTIAL-SRK');
        $token = SupplierEvaluationLink::create($evaluation, 7, 1);
        $link = SupplierEvaluationLink::findByToken($token);

        SupplierEvaluationLink::recordAccess($link);
        $row = $this->linkRow((int) $link['id']);
        $this->assertSame(1, (int) $row['access_count']);
        $this->assertNotEmpty($row['date_last_access']);
        $this->assertSame(1, $this->auditCount('view', (int) $link['id']));

        $ids = $this->answerIds($evaluation);
        $data = SupplierEvaluationLink::portalData(
            $row,
            $evaluation,
            $token,
            [$ids['Q02'] => ['answer' => 'no', 'comment' => 'PHPU-1513 typed']],
            []
        );
        $this->assertSame('form', $data['state']);
        $this->assertSame(['Q01', 'Q02'], array_column($data['questions'], 'code'));
        $this->assertTrue($data['questions'][0]['requires_evidence']);
        $this->assertSame('no', $data['questions'][1]['answer'], 'saisie gardée après une erreur');
        $this->assertSame(1, $data['remaining']);
        $encoded = (string) json_encode($data);
        $this->assertStringNotContainsString('CONFIDENTIAL-SRK', $encoded, 'aucun nom du risque');
        $this->assertStringNotContainsString('PHPU-1513 provider', $encoded, 'aucun nom du fournisseur');
    }

    public function testASubmissionIsADraftCountedOnceEvenWhenSentTwiceAtTheSameTime(): void
    {
        $evaluation = $this->evaluation();
        $ids = $this->answerIds($evaluation);
        $token = SupplierEvaluationLink::create($evaluation, 7, 2);
        $link = SupplierEvaluationLink::findByToken($token);
        $answers = Rules::collect(
            SupplierEvaluationAnswer::getAnswers($evaluation->getID()),
            [$ids['Q01'] => 'yes', $ids['Q02'] => 'maybe', 999999 => 'yes'],
            [$ids['Q01'] => 'PHPU-1513 AES-256']
        );
        $this->assertSame(['Q02'], $answers['errors'], 'réponse hors liste refusée');
        $this->assertSame([$ids['Q01']], array_keys($answers['answers']), 'question d\'une autre évaluation ignorée');

        $draftId = SupplierEvaluationLink::submit($link, $evaluation, $answers['answers'], []);
        $this->assertGreaterThan(0, $draftId);
        // Même état du lien lu avant le premier envoi : le second envoi simultané est refusé.
        $this->assertSame(0, SupplierEvaluationLink::submit($link, $evaluation, $answers['answers'], []));
        $this->assertSame(1, (int) $this->linkRow((int) $link['id'])['uses']);
        $this->assertSame(1, $this->auditCount('import', (int) $link['id']));

        // Rien n'entre dans l'évaluation avant la relecture.
        $this->assertSame('', (string) SupplierEvaluationAnswer::getAnswers($evaluation->getID())[0]['answer']);
        $drafts = SupplierEvaluationLink::drafts($evaluation->getID());
        $this->assertSame([['id' => $draftId, 'link' => (int) $link['id']]], array_map(
            static fn (array $d): array => ['id' => $d['id'], 'link' => $d['link']],
            $drafts
        ));
        $this->assertSame(1, $drafts[0]['answers']);
        $this->assertSame(0, $drafts[0]['files']);
        $other = $this->evaluation('PHPU-1513 other');
        $this->assertNull(SupplierEvaluationLink::draft($other, $draftId), 'brouillon d\'une autre évaluation');

        // Envoi d'un lien révoqué refusé.
        $fresh = SupplierEvaluationLink::findByToken($token);
        SupplierEvaluationLink::revoke($evaluation, (int) $fresh['id']);
        $this->assertSame(0, SupplierEvaluationLink::submit($fresh, $evaluation, $answers['answers'], []));
    }

    public function testAReviewedDraftIsSavedWithItsEvidenceThenClosed(): void
    {
        SupplierEvaluationLink::setEnabled(true);
        $evaluation = $this->evaluation();
        $ids = $this->answerIds($evaluation);
        $token = SupplierEvaluationLink::create($evaluation, 7, 1);
        $link = SupplierEvaluationLink::findByToken($token);
        $draftId = SupplierEvaluationLink::submit($link, $evaluation, [
            $ids['Q01'] => ['answer' => 'yes', 'comment' => 'PHPU-1513 AES-256'],
            $ids['Q02'] => ['answer' => 'partial', 'comment' => ''],
        ], []);

        // Pièce reçue : rangée par le serveur sous un nom aléatoire dans le dossier du plugin.
        $dir = SupplierEvaluationLink::storageDir();
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        $stored = bin2hex(random_bytes(16)) . '.bin';
        $path = $dir . '/' . $stored;
        file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
        $this->files[] = $path;
        $this->assertSame($path, SupplierEvaluationLink::storedPath($stored));
        // Tout autre nom (chemin, nom non aléatoire, fichier absent) est ignoré.
        foreach (['../' . $stored, '/etc/passwd', 'evidence.pdf', bin2hex(random_bytes(16)) . '.bin', 42] as $bad) {
            $this->assertSame('', SupplierEvaluationLink::storedPath($bad));
        }
        global $DB;
        $DB->update(Portal::DRAFTS, ['files' => json_encode([
            $ids['Q01'] => [
                'stored' => $stored, 'name' => 'Q01-certificate.pdf', 'sha256' => hash_file('sha256', $path),
            ],
        ])], ['id' => $draftId]);

        $draft = SupplierEvaluationLink::draft($evaluation, $draftId);
        $this->assertIsArray($draft);
        $preview = SupplierEvaluationLink::previewData($evaluation, $draft);
        $this->assertNull($preview['error']);
        $this->assertSame($draftId, $preview['draft_id']);
        $this->assertSame(['Q01-certificate.pdf'], $preview['received_files']);
        $this->assertFalse($preview['can_upload'], 'pas de dépôt de pièce par le relecteur');
        $this->assertSame(['Q01', 'Q02'], array_column($preview['changes'], 'code'));

        $result = SupplierEvaluationLink::apply($evaluation, $draft);
        $this->assertIsArray($result);
        $this->assertSame(2, $result['answers']);
        $this->assertSame(1, $result['documents']);
        $answers = SupplierEvaluationAnswer::getAnswers($evaluation->getID());
        $this->assertSame(['yes', 'partial'], array_column($answers, 'answer'));
        $this->assertSame([Rules::SOURCE_LINK, Rules::SOURCE_LINK], array_column($answers, 'answer_source'));
        $this->assertGreaterThan(0, (int) $answers[0]['documents_id']);
        $this->documents[] = (int) $answers[0]['documents_id'];
        $this->assertFileDoesNotExist($path, 'pièce en attente supprimée après la relecture');
        $this->assertNull(SupplierEvaluationLink::draft($evaluation, $draftId), 'brouillon fermé');
        $this->assertSame(SupplierEvaluationLink::DRAFT_APPLIED, (string) $DB->request([
            'FROM' => Portal::DRAFTS, 'WHERE' => ['id' => $draftId],
        ])->current()['status']);
        $evaluation->getFromDB($evaluation->getID());
        $this->assertNotNull($evaluation->fields['score'], 'score recalculé');
    }

    public function testADraftIsRefusedWhenTheQuestionsChangedOrTheEvaluationIsCompleted(): void
    {
        global $DB;

        $evaluation = $this->evaluation();
        $ids = $this->answerIds($evaluation);
        $link = SupplierEvaluationLink::findByToken(SupplierEvaluationLink::create($evaluation, 7, 3));
        $draftId = SupplierEvaluationLink::submit($link, $evaluation, [
            $ids['Q01'] => ['answer' => 'yes', 'comment' => ''],
        ], []);

        // Questions modifiées depuis la création du lien : empreinte différente, rien n'est enregistré.
        $DB->update(Portal::DRAFTS, ['fingerprint' => str_repeat('0', 64)], ['id' => $draftId]);
        $draft = SupplierEvaluationLink::draft($evaluation, $draftId);
        $this->assertNotNull(SupplierEvaluationLink::parsed($evaluation, $draft)['error']);
        $this->assertNull(SupplierEvaluationLink::apply($evaluation, $draft));
        $this->assertSame('', (string) SupplierEvaluationAnswer::getAnswers($evaluation->getID())[0]['answer']);

        // Brouillon écarté par le relecteur : fermé, tracé, rien n'est enregistré.
        SupplierEvaluationLink::close($evaluation, $draft, SupplierEvaluationLink::DRAFT_DISCARDED);
        $this->assertNull(SupplierEvaluationLink::draft($evaluation, $draftId));
        $row = $DB->request(['FROM' => Portal::DRAFTS, 'WHERE' => ['id' => $draftId]])->current();
        $this->assertSame(SupplierEvaluationLink::DRAFT_DISCARDED, $row['status']);
        $this->assertSame((int) \Session::getLoginUserID(), (int) $row['users_id_review']);

        // Évaluation terminée : un brouillon valide n'est pas enregistré non plus.
        $link = SupplierEvaluationLink::findByToken(SupplierEvaluationLink::create($evaluation, 7, 1));
        $second = SupplierEvaluationLink::submit($link, $evaluation, [
            $ids['Q02'] => ['answer' => 'no', 'comment' => ''],
        ], []);
        $this->assertTrue($evaluation->complete());
        $pending = SupplierEvaluationLink::draft($evaluation, $second);
        $this->assertIsArray($pending);
        $this->assertNull(SupplierEvaluationLink::apply($evaluation, $pending));
        $this->assertSame('', (string) SupplierEvaluationAnswer::getAnswers($evaluation->getID())[1]['answer']);
    }

    public function testAFileThatWasNotUploadedThroughTheFormIsRefused(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'grc');
        file_put_contents($path, '%PDF-1.4');
        $this->files[] = $path;

        // Fichier présent sur le serveur mais pas reçu par le formulaire, nom dangereux, erreur d'envoi.
        $this->assertNotNull(SupplierEvaluationLink::evidenceError(UPLOAD_ERR_OK, $path, 'certificate.pdf'));
        $this->assertNotNull(SupplierEvaluationLink::evidenceError(UPLOAD_ERR_OK, $path, ['certificate.pdf']));
        $this->assertNotNull(SupplierEvaluationLink::evidenceError(UPLOAD_ERR_INI_SIZE, '', 'big.pdf'));
        $this->assertNotNull(SupplierEvaluationLink::evidenceError(UPLOAD_ERR_PARTIAL, '', 'half.pdf'));
    }

    public function testTheTabIsRefusedWithoutTheRightToReadTheEvaluation(): void
    {
        SupplierEvaluationLink::setEnabled(true);
        $north = $this->createTestEntity(0, 'PHPU-1513 North');
        $south = $this->createTestEntity(0, 'PHPU-1513 South');
        EntityPerimeter::reset();
        $evaluation = $this->evaluation();
        global $DB;
        $DB->update(SupplierEvaluation::getTable(), ['entities_id' => $north], ['id' => $evaluation->getID()]);
        $DB->update(SupplierRisk::getTable(), ['entities_id' => $north], [
            'id' => (int) $evaluation->fields[Tables::RISK_FK],
        ]);
        $evaluation->getFromDB($evaluation->getID());

        $_SESSION['glpiactive_entity'] = $south;
        $_SESSION['glpiactiveentities'] = [$south];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$south]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();

        ob_start();
        $shown = SupplierEvaluationLink::displayTabContentForItem($evaluation);
        $output = (string) ob_get_clean();
        $this->assertFalse($shown);
        $this->assertSame('', $output);
        $this->assertFalse(SupplierEvaluationLink::canManage($evaluation));
    }
}
