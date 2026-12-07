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
use GlpiPlugin\Grcmanager\QuestionnaireAnswer;
use GlpiPlugin\Grcmanager\Services\Questionnaire\AnswerLibraryRules;
use GlpiPlugin\Grcmanager\Services\TrustCenter\TrustCenterRules as Rules;
use GlpiPlugin\Grcmanager\TrustCenter;
use GlpiPlugin\Grcmanager\TrustCenterItem;
use GlpiPlugin\Grcmanager\TrustCenterToken;

/**
 * Issue #874 : page de confiance, sur des données fictives. Indépendant de la langue : seuls les
 * codes, les identifiants et les textes saisis sont comparés.
 */
final class TrustCenterTest extends GrcmanagerIntegrationTestCase
{
    protected function tearDown(): void
    {
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        unset($_SESSION['grcmanager_trust_center_token_once']);

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function item(array $fields): int
    {
        return (int) (new TrustCenterItem())->add($fields + ['entities_id' => 0]);
    }

    /**
     * @return list<string>
     */
    private static function shownNames(array $data): array
    {
        $names = [];
        foreach ($data['sections'] as $entries) {
            foreach ($entries as $entry) {
                $names[] = $entry['name'];
            }
        }

        return $names;
    }

    private function document(string $name, int $entityId = 0): int
    {
        $file = 'trust-test-' . uniqid() . '.txt';
        file_put_contents(GLPI_TMP_DIR . '/' . $file, 'PHPUNIT trust center ' . $name);
        $id = (int) (new \Document())->add([
            'name' => $name, 'entities_id' => $entityId, 'is_recursive' => 0,
            '_filename' => [$file], '_tag_filename' => [$file],
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    public function testDisabledByDefaultAndHiddenFromTheMenu(): void
    {
        \Config::deleteConfigurationValues(TrustCenter::CONFIG_CONTEXT, [TrustCenter::ENABLED_KEY]);
        $this->assertFalse(TrustCenter::isEnabled());
        $this->assertFalse(TrustCenter::getMenuContent(), 'Pas d\'onglet tant que la page est désactivée.');

        $this->assertNull(TrustCenter::saveSettings([TrustCenter::ENABLED_KEY => 1]));
        $this->assertTrue(TrustCenter::isEnabled());
        $this->assertIsArray(TrustCenter::getMenuContent());
        $this->assertNotNull(TrustCenter::saveSettings([TrustCenter::PUBLIC_URL_KEY => 'javascript:alert(1)']));
        $this->assertNull(TrustCenter::saveSettings([TrustCenter::PUBLIC_URL_KEY => 'https://trust.example.com/']));
        $this->assertStringStartsWith(
            'https://trust.example.com/plugins/grcmanager/front/trustcenter.public.php',
            TrustCenter::publicURL()
        );
        $this->assertFalse(TrustCenter::isEnabled(), 'Case décochée : page désactivée.');
    }

    public function testNothingIsPublishedOrPublicWithoutAnExplicitChoice(): void
    {
        $id = $this->item(['kind' => Rules::KIND_CERTIFICATE, 'name' => 'PHPUNIT-TC cert', 'audience' => 'other']);
        $this->assertGreaterThan(0, $id);
        $item = new TrustCenterItem();
        $item->getFromDB($id);
        $this->assertSame(0, (int) $item->fields['is_published']);
        $this->assertSame(Rules::AUDIENCE_NDA, $item->fields['audience']);
        $this->assertTrue(Rules::isKey($item->fields['public_key']));
        $this->assertNotContains('PHPUNIT-TC cert', self::shownNames(TrustCenter::publicData(null)));
        $this->assertNotContains('PHPUNIT-TC cert', array_column(TrustCenter::publicData(null)['reserved'], 'name'));

        $this->assertSame(0, $this->item(['kind' => 'user', 'name' => 'PHPUNIT-TC bad']), 'Type inconnu refusé.');
        $this->assertSame(0, $this->item(['kind' => Rules::KIND_CERTIFICATE, 'name' => ' ']), 'Nom obligatoire.');
        $this->assertSame(0, $this->item(['kind' => Rules::KIND_DOCUMENT, 'name' => 'x']), 'Document obligatoire.');
    }

    public function testPublicAndReservedElements(): void
    {
        $public = $this->item([
            'kind' => Rules::KIND_CERTIFICATE, 'name' => 'PHPUNIT-TC public', 'audience' => Rules::AUDIENCE_PUBLIC,
            'issuer' => 'PHPUNIT body', 'date_expiration' => date('Y-m-d', strtotime('+1 year')),
        ]);
        $reserved = $this->item(['kind' => Rules::KIND_SOA_SUMMARY, 'name' => 'PHPUNIT-TC soa']);
        $expired = $this->item([
            'kind' => Rules::KIND_CERTIFICATE, 'name' => 'PHPUNIT-TC expired', 'audience' => Rules::AUDIENCE_PUBLIC,
            'date_expiration' => date('Y-m-d', strtotime('-1 day')),
        ]);
        $item = new TrustCenterItem();
        foreach ([$public, $reserved, $expired] as $id) {
            $this->assertTrue($item->update(['id' => $id, 'is_published' => 1, 'name' => 'PHPUNIT-TC renamed']));
        }
        $item->getFromDB($public);
        $this->assertSame('PHPUNIT-TC public', $item->fields['name'], 'Seule la publication change.');

        $anonymous = TrustCenter::publicData(null);
        $this->assertContains('PHPUNIT-TC public', self::shownNames($anonymous));
        $this->assertNotContains('PHPUNIT-TC soa', self::shownNames($anonymous));
        $this->assertContains('PHPUNIT-TC soa', array_column($anonymous['reserved'], 'name'), 'Réservé : nommé.');
        $this->assertNotContains('PHPUNIT-TC expired', self::shownNames($anonymous), 'Certificat expiré.');
        $this->assertNotContains('PHPUNIT-TC expired', array_column($anonymous['reserved'], 'name'));
        $encoded = (string) json_encode($anonymous);
        $this->assertStringNotContainsString('"id"', $encoded, 'Aucun identifiant sur la page publique.');
        $this->assertStringNotContainsString('entities_id', $encoded);
        $this->assertStringNotContainsString('public_key', $encoded);

        $withToken = TrustCenter::publicData([0]);
        $this->assertContains('PHPUNIT-TC soa', self::shownNames($withToken));
        $soa = array_values(array_filter(
            $withToken['sections'][Rules::KIND_SOA_SUMMARY],
            static fn (array $entry): bool => $entry['name'] === 'PHPUNIT-TC soa'
        ))[0];
        $this->assertArrayHasKey('totals', $soa);
        $other = self::shownNames(TrustCenter::publicData([999999]));
        $this->assertNotContains('PHPUNIT-TC soa', $other, 'Autre entité.');

        $this->assertTrue($item->update(['id' => $public, 'is_published' => 0]));
        $this->assertNotContains('PHPUNIT-TC public', self::shownNames(TrustCenter::publicData(null)));
    }

    public function testAnswersOfTheLibraryMustStayValidated(): void
    {
        $draft = (int) (new QuestionnaireAnswer())->add([
            'name' => 'PHPUNIT-TC draft answer', 'answer' => 'Draft text.', 'entities_id' => 0,
        ]);
        $this->assertSame(0, $this->item(['kind' => Rules::KIND_ANSWER, 'items_id' => $draft]), 'Brouillon refusé.');
        $answerId = (int) (new QuestionnaireAnswer())->add([
            'name' => 'PHPUNIT-TC answer', 'question' => 'Encryption?', 'answer' => 'AES-256 at rest.',
            'status' => AnswerLibraryRules::STATUS_VALIDATED, 'entities_id' => 0,
        ]);
        $id = $this->item([
            'kind' => Rules::KIND_ANSWER, 'items_id' => $answerId, 'audience' => Rules::AUDIENCE_PUBLIC,
        ]);
        $this->assertGreaterThan(0, $id);
        (new TrustCenterItem())->update(['id' => $id, 'is_published' => 1]);
        $entries = TrustCenter::publicData(null)['sections'][Rules::KIND_ANSWER] ?? [];
        $this->assertContains('AES-256 at rest.', array_column($entries, 'answer'));

        $this->assertTrue((new QuestionnaireAnswer())->update([
            'id' => $answerId, 'status' => AnswerLibraryRules::STATUS_RETIRED,
        ]));
        $this->assertNotContains(
            'PHPUNIT-TC answer',
            self::shownNames(TrustCenter::publicData(null)),
            'Réponse retirée : plus sur la page.'
        );
    }

    public function testTokenIsShownOnceKeptHashedAndRevocable(): void
    {
        $token = new TrustCenterToken();
        $this->assertFalse($token->add(['name' => ' ']), 'Destinataire obligatoire.');
        $id = (int) $token->add(['name' => 'PHPUNIT-TC customer', 'nda_reference' => 'NDA-1', 'days' => 5000]);
        $this->assertGreaterThan(0, $id);
        $created = TrustCenterToken::pullCreated();
        $this->assertNotNull($created);
        $this->assertNull(TrustCenterToken::pullCreated(), 'Montré une seule fois.');
        $clear = $created['token'];
        $this->assertTrue(Rules::isWellFormed($clear));
        $this->assertSame(0, countElementsInTable(TrustCenterToken::getTable(), ['token_hash' => $clear]));

        $row = TrustCenterToken::findByToken($clear);
        $this->assertSame($id, (int) ($row['id'] ?? 0));
        $this->assertNull(TrustCenterToken::findByToken(str_repeat('0', 64)));
        $this->assertNull(TrustCenterToken::findByToken(strtoupper($clear)));
        $this->assertLessThanOrEqual(
            strtotime('+' . Rules::MAX_DAYS . ' days +1 minute'),
            strtotime((string) $row['date_expiration']),
            'Durée bornée.'
        );
        $this->assertSame(Rules::STATUS_ACTIVE, Rules::tokenStatus($row, date('Y-m-d H:i:s')));
        $this->assertContains(0, TrustCenterToken::entities($row));

        TrustCenterToken::recordAccess($row, TrustCenterToken::EVENT_VIEW);
        $this->assertSame(1, countElementsInTable(Tables::ACCESSES, [Tables::TOKEN_FK => $id]));

        $this->assertTrue($token->update(['id' => $id, 'is_revoked' => 1]));
        $row = TrustCenterToken::findByToken($clear);
        $this->assertSame(Rules::STATUS_REVOKED, Rules::tokenStatus($row, date('Y-m-d H:i:s')));
        $this->assertFalse($token->update(['id' => $id, 'is_revoked' => 1]), 'Déjà révoqué.');
        $this->assertFalse($token->update(['id' => $id, 'name' => 'other']), 'Rien d\'autre ne change.');
    }

    public function testDownloadsOnlyForOpenElementsByRandomKey(): void
    {
        $documentId = $this->document('PHPUNIT-TC pentest');
        $id = $this->item(['kind' => Rules::KIND_DOCUMENT, 'documents_id' => $documentId]);
        $item = new TrustCenterItem();
        $item->getFromDB($id);
        $this->assertSame('PHPUNIT-TC pentest', $item->fields['name'], 'Nom du document par défaut.');
        $key = (string) $item->fields['public_key'];

        $this->assertNull(TrustCenter::download($key, [0]), 'Pas publié.');
        $item->update(['id' => $id, 'is_published' => 1]);
        $this->assertNull(TrustCenter::download($key, null), 'Réservé, sans jeton.');
        $this->assertNull(TrustCenter::download((string) $id, [0]), 'Pas par identifiant.');
        $this->assertNull(TrustCenter::download(str_repeat('0', 32), [0]));
        $download = TrustCenter::download($key, [0]);
        $this->assertNotNull($download);
        $this->assertFileExists($download['path']);

        $item->update(['id' => $id, 'audience' => Rules::AUDIENCE_PUBLIC]);
        $this->assertNotNull(TrustCenter::download($key, null), 'Public : sans jeton.');
        (new \Document())->delete(['id' => $documentId], true);
        $this->assertNull(TrustCenter::download($key, null), 'Document supprimé.');
    }
}
