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

use GlpiPlugin\Grcmanager\Install\TrustCenterTables as Tables;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\QuestionnaireAnswer;
use GlpiPlugin\Grcmanager\Services\Questionnaire\AnswerLibraryRules;
use GlpiPlugin\Grcmanager\Services\TrustCenter\TrustCenterRules as Rules;
use GlpiPlugin\Grcmanager\TrustCenter;
use GlpiPlugin\Grcmanager\TrustCenterItem;
use GlpiPlugin\Grcmanager\TrustCenterToken;

/**
 * Issue #1513 (couverture) : page de confiance (#874), seconde partie. Page d'exploitation limitée
 * aux entités de la session (éléments, jetons, accès), lien d'un jeton montré une seule fois et
 * seulement à qui gère la page, politiques et réponses proposées seulement si elles sont approuvées
 * ou validées et lisibles, jeton d'une autre entité qui n'ouvre pas un élément réservé, fichier
 * envoyé en pièce jointe, limitation de débit. Aucune assertion sur un libellé traduit.
 */
final class TrustCenterExposureTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** @var list<int> */
    private array $documents = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        \Config::setConfigurationValues(TrustCenter::CONFIG_CONTEXT, [TrustCenter::ENABLED_KEY => 1]);
    }

    protected function tearDown(): void
    {
        foreach ($this->documents as $documentsId) {
            (new \Document())->delete(['id' => $documentsId], true);
        }
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    /** @param array<string, mixed> $fields */
    private function item(array $fields): int
    {
        $id = (int) (new TrustCenterItem())->add($fields + ['entities_id' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function publish(int $id): void
    {
        $this->assertTrue((new TrustCenterItem())->update(['id' => $id, 'is_published' => 1]));
    }

    private function document(string $name, int $entityId = 0): int
    {
        $file = 'phpu-1513-trust-' . uniqid() . '.txt';
        file_put_contents(GLPI_TMP_DIR . '/' . $file, 'PHPU-1513 content of ' . $name);
        $id = (int) (new \Document())->add([
            'name' => $name, 'entities_id' => $entityId, 'is_recursive' => 0,
            '_filename' => [$file], '_tag_filename' => [$file],
        ]);
        $this->assertGreaterThan(0, $id);
        $this->documents[] = $id;

        return $id;
    }

    private function limitTo(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
    }

    public function testTheManagementPageOnlyShowsTheEntitiesOfTheSession(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513 trust north');
        $south = $this->createTestEntity(0, 'PHPU-1513 trust south');
        $mine = $this->item([
            'kind' => Rules::KIND_CERTIFICATE, 'name' => 'PHPU-1513 north cert', 'entities_id' => $north,
            'audience' => Rules::AUDIENCE_PUBLIC,
        ]);
        $this->item(['kind' => Rules::KIND_CERTIFICATE, 'name' => 'PHPU-1513 south cert', 'entities_id' => $south]);
        $token = new TrustCenterToken();
        $tokenId = (int) $token->add(['name' => 'PHPU-1513 north customer', 'entities_id' => $north, 'days' => 10]);
        $otherToken = (int) $token->add(['name' => 'PHPU-1513 south customer', 'entities_id' => $south, 'days' => 10]);
        $this->assertGreaterThan(0, $otherToken);
        TrustCenterToken::recordAccess(
            TrustCenterToken::findByToken(TrustCenterToken::pullCreated()['token']),
            TrustCenterToken::EVENT_VIEW
        );
        $this->publish($mine);
        $this->limitTo($north);

        $data = TrustCenter::managementData();
        $this->assertTrue($data['enabled']);
        $this->assertSame(['PHPU-1513 north cert'], array_column($data['items'], 'name'));
        $this->assertTrue($data['items'][0]['published']);
        $this->assertTrue($data['items'][0]['shown']);
        $this->assertSame(Rules::AUDIENCE_PUBLIC, $data['items'][0]['audience']);
        $this->assertSame([$tokenId], array_column($data['tokens'], 'id'));
        $this->assertSame(Rules::STATUS_ACTIVE, $data['tokens'][0]['status']);
        // Le dernier accès (jeton du Sud) n'est pas listé dans le Nord.
        $this->assertNotContains('PHPU-1513 south customer', array_column($data['accesses'], 'recipient'));
        $this->assertSame('', $data['new_link'], 'jeton du Sud jamais montré dans le Nord');
    }

    public function testTheLinkOfANewTokenIsShownOnceAndOnlyToAManager(): void
    {
        (new TrustCenterToken())->add(['name' => 'PHPU-1513 shown once', 'days' => 10]);
        $_SESSION['glpiactiveprofile'][TrustCenter::RIGHTNAME] = READ;
        $data = TrustCenter::managementData();
        $this->assertFalse($data['can_manage']);
        $this->assertSame('', $data['new_link'], 'lecture seule : lien non montré');

        $_SESSION['glpiactiveprofile'][TrustCenter::RIGHTNAME] = READ | UPDATE;
        (new TrustCenterToken())->add(['name' => 'PHPU-1513 shown once again', 'days' => 10]);
        $data = TrustCenter::managementData();
        $this->assertTrue($data['can_manage']);
        $this->assertMatchesRegularExpression('/trustcenter\.public\.php\?t=[0-9a-f]{64}$/', $data['new_link']);
        $this->assertSame('', TrustCenter::managementData()['new_link'], 'montré une seule fois');
    }

    public function testOnlyApprovedPoliciesAndValidatedAnswersAreOffered(): void
    {
        global $DB;

        $approved = (int) (new Policy())->add(['title' => 'PHPU-1513 approved policy', 'status' => 'draft']);
        $draft = (int) (new Policy())->add(['title' => 'PHPU-1513 draft policy', 'status' => 'draft']);
        $DB->update(Policy::getTable(), ['status' => 'approved', 'version' => '2.0'], ['id' => $approved]);
        $validated = (int) (new QuestionnaireAnswer())->add([
            'name' => 'PHPU-1513 validated answer', 'question' => 'Backups?', 'answer' => 'Daily.',
            'status' => AnswerLibraryRules::STATUS_VALIDATED, 'entities_id' => 0,
        ]);
        $pending = (int) (new QuestionnaireAnswer())->add([
            'name' => 'PHPU-1513 pending answer', 'answer' => 'Draft.', 'entities_id' => 0,
        ]);

        $policies = TrustCenter::approvedPolicies();
        $this->assertArrayHasKey($approved, $policies);
        $this->assertStringContainsString('2.0', $policies[$approved]);
        $this->assertArrayNotHasKey($draft, $policies);
        $answers = TrustCenter::validatedAnswers();
        $this->assertArrayHasKey($validated, $answers);
        $this->assertArrayNotHasKey($pending, $answers);

        // Publiée, la politique approuvée montre sa version, jamais d'identifiant.
        $item = $this->item([
            'kind' => Rules::KIND_POLICY, 'items_id' => $approved, 'audience' => Rules::AUDIENCE_PUBLIC,
        ]);
        $this->publish($item);
        $entries = TrustCenter::publicData(null)['sections'][Rules::KIND_POLICY] ?? [];
        $entry = array_values(array_filter($entries, static fn (array $e): bool => $e['version'] === '2.0'));
        $this->assertCount(1, $entry);
        $this->assertArrayNotHasKey('id', $entry[0]);

        // Sans droit de lecture : rien n'est proposé.
        $_SESSION['glpiactiveprofile'][Policy::RIGHTNAME] = 0;
        $_SESSION['glpiactiveprofile'][QuestionnaireAnswer::RIGHTNAME] = 0;
        $this->assertSame([], TrustCenter::approvedPolicies());
        $this->assertSame([], TrustCenter::validatedAnswers());
    }

    public function testAReservedElementOpensOnlyWithATokenCoveringItsEntity(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513 trust token north');
        $south = $this->createTestEntity(0, 'PHPU-1513 trust token south');
        $documentId = $this->document('PHPU-1513-pentest-report-item', $north);
        $id = $this->item([
            'kind' => Rules::KIND_DOCUMENT, 'documents_id' => $documentId, 'entities_id' => $north,
            'name' => 'PHPU-1513 pentest',
        ]);
        $this->publish($id);
        $row = (new TrustCenterItem());
        $row->getFromDB($id);
        $key = (string) $row->fields['public_key'];

        (new TrustCenterToken())->add(['name' => 'PHPU-1513 south reader', 'entities_id' => $south, 'days' => 5]);
        $southClear = TrustCenterToken::pullCreated()['token'];
        $southToken = TrustCenterToken::findByToken($southClear);
        (new TrustCenterToken())->add(['name' => 'PHPU-1513 north reader', 'entities_id' => $north, 'days' => 5]);
        $northClear = TrustCenterToken::pullCreated()['token'];
        $northToken = TrustCenterToken::findByToken($northClear);

        $anonymous = TrustCenter::publicData(null);
        $this->assertContains('PHPU-1513 pentest', array_column($anonymous['reserved'], 'name'));
        $this->assertFalse($anonymous['has_token']);
        $this->assertNull(TrustCenter::download($key, TrustCenterToken::entities($southToken)), 'autre entité');

        $data = TrustCenter::publicData(TrustCenterToken::entities($northToken), $northToken, $northClear);
        $this->assertTrue($data['has_token']);
        $this->assertSame('PHPU-1513 north reader', $data['recipient']);
        $this->assertNotContains('PHPU-1513 pentest', array_column($data['reserved'], 'name'));
        $entries = array_column($data['sections'][Rules::KIND_DOCUMENT] ?? [], null, 'name');
        $this->assertTrue($entries['PHPU-1513 pentest']['restricted']);
        $this->assertStringContainsString('t=' . $northClear, $entries['PHPU-1513 pentest']['download']);
        $this->assertStringNotContainsString((string) $documentId . '&', $entries['PHPU-1513 pentest']['download']);

        $download = TrustCenter::download($key, TrustCenterToken::entities($northToken));
        $this->assertNotNull($download);
        ob_start();
        TrustCenter::send($download);
        $this->assertSame('PHPU-1513 content of PHPU-1513-pentest-report-item', (string) ob_get_clean());

        // Jeton révoqué : plus rien ne s'ouvre avec lui.
        (new TrustCenterToken())->update(['id' => (int) $northToken['id'], 'is_revoked' => 1]);
        $revoked = TrustCenterToken::findByToken($northClear);
        $this->assertSame(Rules::STATUS_REVOKED, Rules::tokenStatus($revoked, date('Y-m-d H:i:s')));
    }

    public function testThePublicPageIsRateLimitedPerKey(): void
    {
        $key = 'ip|PHPU-1513-' . bin2hex(random_bytes(4));
        $this->assertTrue(TrustCenter::hit($key, 2));
        $this->assertTrue(TrustCenter::hit($key, 2));
        $this->assertFalse(TrustCenter::hit($key, 2));
        $this->assertTrue(TrustCenter::hit($key . '-other', 2), 'autre adresse indépendante');
    }
}
