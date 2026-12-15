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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\ComplianceEvent;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\ItemStandardTab;
use GlpiPlugin\Grcmanager\LogCoverage;
use GlpiPlugin\Grcmanager\NotificationTargetComplianceObligation;
use GlpiPlugin\Grcmanager\NotificationTargetContextItem;
use GlpiPlugin\Grcmanager\OfficialContact;
use GlpiPlugin\Grcmanager\OfficialContactNotification;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Consistency\ConsistencyRules;
use GlpiPlugin\Grcmanager\Services\Context\ContextItemRules;
use GlpiPlugin\Grcmanager\Services\Dashboard\DashboardCardService;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use GlpiPlugin\Grcmanager\StandardRights;
use Profile;
use Profile_User;
use ProfileRight;
use ReflectionMethod;

/**
 * Issue #1505 (lot 1) : les enjeux et parties intéressées (ContextItem) et les obligations légales
 * (ComplianceObligation) sont rattachables à plusieurs normes. Un profil qualité seul (accès ISO 9001)
 * ne voit ni ne compte une fiche rattachée au seul SMSI, sur la fiche, dans la liste et chez les
 * autres lecteurs ; il voit les fiches sans rattachement ; un profil SMSI voit tout.
 * Aucune assertion ne porte sur un texte traduit.
 */
final class ItemStandardContextTest extends GrcmanagerIntegrationTestCase
{
    private const PREFIX = 'PHPU-1505 ';

    /** @var array<string, mixed> */
    private array $profileBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profileBackup = $_SESSION['glpiactiveprofile'];
        ActiveStandards::reset();
        ItemStandard::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        // Toutes les règles de cohérence actives (réglage annulé avec la transaction du test).
        ConsistencyCheck::saveSettings(array_map(static fn (): array => ['enabled' => '1'], ConsistencyRules::RULES));
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->profileBackup;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
    }

    /** Droits complets du plugin, avec la seule norme $standardRight. */
    private function sessionWith(string $standardRight): void
    {
        $rights = $this->profileBackup;
        foreach ([...StandardRights::names(), Installer::GDPR_RIGHT] as $right) {
            unset($rights[$right]);
        }
        $_SESSION['glpiactiveprofile'] = [$standardRight => READ] + $rights;
    }

    /**
     * Contact officiel (partie intéressée) rattaché aux normes $standards.
     *
     * @param list<string> $standards
     */
    private function contact(string $name, array $standards): int
    {
        $id = (int) (new ContextItem())->add([
            'kind'                  => ContextItemRules::KIND_PARTY,
            'name'                  => self::PREFIX . $name,
            'party_type'            => 'authority',
            'is_official_contact'   => 1,
            'contact_category'      => 'supervisory_authority',
            'on_data_breach'        => 1,
            'contact_verified_date' => date('Y-m-d'),
            'entities_id'           => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        ItemStandard::set(ContextItem::class, $id, $standards);

        return $id;
    }

    /**
     * Obligation dont la revue est échue depuis cent jours, suivie par la personne connectée.
     *
     * @param list<string> $standards
     */
    private function obligation(string $title, array $standards): int
    {
        $id = (int) (new ComplianceObligation())->add([
            'title'             => self::PREFIX . $title,
            'type'              => 'legal',
            'compliance_status' => 'non_compliant',
            'review_date'       => date('Y-m-d', strtotime('-100 days')),
            'users_id'          => (int) $_SESSION['glpiID'],
            'entities_id'       => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        ItemStandard::set(ComplianceObligation::class, $id, $standards);

        return $id;
    }

    /**
     * Identifiants de $itemtype trouvés par la recherche (Hooks::ADD_DEFAULT_WHERE), parmi $ids.
     *
     * @param class-string<\CommonDBTM> $itemtype
     * @param list<int> $ids
     * @return list<int>
     */
    private function searched(string $itemtype, array $ids): array
    {
        global $DB;

        $table = $itemtype::getTable();
        $found = [];
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => $table,
                'WHERE'  => ItemStandard::restrictSearch($itemtype, [[$table . '.id' => $ids]]),
            ]) as $row
        ) {
            $found[] = (int) $row['id'];
        }
        sort($found);

        return $found;
    }

    /** @return array{non_compliant: int, by_type: int, pending: int} décomptes des cartes des obligations */
    private function cards(): array
    {
        return [
            'non_compliant' => (int) DashboardCardService::obligationsNonCompliantCount()['number'],
            'by_type'       => (int) array_sum(
                array_column(DashboardCardService::obligationsByType()['data'], 'number')
            ),
            'pending'       => (int) DashboardCardService::obligationsPendingReviewCount()['number'],
        ];
    }

    /** @return string lecteurs secondaires réunis, pour y chercher les titres du test */
    private function readers(int $contactId): string
    {
        $today = date('Y-m-d');
        $obligationName = new ReflectionMethod(LogCoverage::class, 'obligationName');
        $names = [];
        foreach (LogCoverage::obligationChoices() as $id => $title) {
            $names[] = $title . '=' . $obligationName->invoke(null, $id);
        }

        return (string) json_encode([
            'export'      => array_column(ContextItem::exportLines(), 'name'),
            'contacts'    => array_column(OfficialContact::visibleContacts(), 'name'),
            'calendar'    => array_column(ComplianceEvent::collect(
                date('Y-m-d', strtotime('-120 days')),
                date('Y-m-d', strtotime('+30 days'))
            ), 'name'),
            'myspace'     => array_column(MySpaceProvider::items((int) $_SESSION['glpiID'], $today), 'name'),
            'consistency' => array_column(
                ConsistencyCheck::run($today, ['obligation_review_overdue'])['obligation_review_overdue']['gaps'],
                'name'
            ),
            'links'       => ContextItem::linkChoices(ComplianceObligation::class, 0),
            'log'         => $names,
            'linked'      => array_column(OfficialContact::linkedObligations($contactId), 'name'),
        ], JSON_UNESCAPED_UNICODE);
    }

    public function testRecordsAndSearchFollowTheStandardsOfTheSession(): void
    {
        $ismsContact = $this->contact('contact SMSI', [StandardRules::ISO27001]);
        $freeContact = $this->contact('contact commun', []);
        $ismsObligation = $this->obligation('obligation SMSI', [StandardRules::ISO27001]);
        $freeObligation = $this->obligation('obligation commune', []);

        $this->sessionWith(StandardRights::ISO9001);
        $this->assertTrue(ContextItem::canView());
        $this->assertTrue(ComplianceObligation::canView());
        $this->assertFalse((new ContextItem())->can($ismsContact, READ));
        $this->assertTrue((new ContextItem())->can($freeContact, READ));
        $this->assertFalse((new ComplianceObligation())->can($ismsObligation, READ));
        $this->assertFalse((new ComplianceObligation())->can($ismsObligation, UPDATE));
        $this->assertTrue((new ComplianceObligation())->can($freeObligation, UPDATE));
        $this->assertSame([$freeContact], $this->searched(ContextItem::class, [$ismsContact, $freeContact]));
        $this->assertSame(
            [$freeObligation],
            $this->searched(ComplianceObligation::class, [$ismsObligation, $freeObligation])
        );

        $this->sessionWith(StandardRights::ISO27001);
        $this->assertTrue((new ContextItem())->can($ismsContact, READ));
        $this->assertTrue((new ComplianceObligation())->can($ismsObligation, READ));
        $both = [$ismsObligation, $freeObligation];
        sort($both);
        $this->assertSame($both, $this->searched(ComplianceObligation::class, $both));

        // Sans aucune norme : plus rien, même avec le droit de la rubrique.
        $this->sessionWith('none');
        $this->assertFalse(ContextItem::canView());
        $this->assertFalse(ComplianceObligation::canView());
    }

    public function testStandardsTabIsOfferedOnBothRecords(): void
    {
        $contact = new ContextItem();
        $this->assertTrue($contact->getFromDB($this->contact('contact onglet', [])));
        $obligation = new ComplianceObligation();
        $this->assertTrue($obligation->getFromDB($this->obligation('obligation onglet', [])));

        $tab = new ItemStandardTab();
        $this->assertNotSame('', $tab->getTabNameForItem($contact));
        $this->assertNotSame('', $tab->getTabNameForItem($obligation));
        $this->assertContains(ContextItem::class, ItemStandard::ITEMTYPES);
        $this->assertContains(ComplianceObligation::class, ItemStandard::ITEMTYPES);
    }

    public function testSecondaryReadersFollowTheStandardsOfTheSession(): void
    {
        global $DB;

        $this->sessionWith(StandardRights::ISO9001);
        $qualityCards = $this->cards();
        $this->sessionWith(StandardRights::ISO27001);
        $ismsCards = $this->cards();

        $ismsContact = $this->contact('contact SMSI', [StandardRules::ISO27001]);
        $freeContact = $this->contact('contact commun', []);
        $this->obligation('obligation SMSI', [StandardRules::ISO27001]);
        $freeObligation = $this->obligation('obligation commune', []);
        $ismsLinked = $this->obligation('obligation SMSI citée', [StandardRules::ISO27001]);
        foreach ([$freeObligation, $ismsLinked] as $id) {
            $DB->insert(ContextItem::LINKS_TABLE, [
                ContextItem::FK => $freeContact, 'itemtype' => ComplianceObligation::class, 'items_id' => $id,
            ]);
        }

        // Profil qualité seul : seules les fiches sans rattachement sont lues et comptées.
        $this->sessionWith(StandardRights::ISO9001);
        $readers = $this->readers($freeContact);
        $this->assertStringContainsString(self::PREFIX . 'contact commun', $readers);
        $this->assertStringNotContainsString(self::PREFIX . 'contact SMSI', $readers);
        $this->assertStringContainsString(self::PREFIX . 'obligation commune', $readers);
        $this->assertStringNotContainsString(self::PREFIX . 'obligation SMSI', $readers);
        $this->assertSame(
            ['non_compliant' => $qualityCards['non_compliant'] + 1, 'by_type' => $qualityCards['by_type'] + 1,
                'pending' => $qualityCards['pending'] + 1],
            $this->cards()
        );
        $this->assertSame([], OfficialContact::visibleContacts(['id' => $ismsContact]));
        $this->assertSame(0, OfficialContactNotification::countNotifiedSince(['supervisory_authority'], '2100-01-01'));
        $this->assertIsArray(Control::suggestedReasons([PHP_INT_MAX]));

        // Profil SMSI : tout est lu et compté.
        $this->sessionWith(StandardRights::ISO27001);
        $readers = $this->readers($freeContact);
        foreach (['contact SMSI', 'contact commun', 'obligation SMSI', 'obligation commune', 'citée'] as $title) {
            $this->assertStringContainsString($title, $readers);
        }
        $this->assertSame(
            ['non_compliant' => $ismsCards['non_compliant'] + 3, 'by_type' => $ismsCards['by_type'] + 3,
                'pending' => $ismsCards['pending'] + 3],
            $this->cards()
        );
    }

    public function testAllowsOnlyRestrictsCommonObjectsInASession(): void
    {
        $isms = $this->obligation('obligation permise', [StandardRules::ISO27001]);

        $this->sessionWith(StandardRights::ISO9001);
        $this->assertFalse(ItemStandard::allows(ComplianceObligation::class, $isms));
        $this->assertTrue(ItemStandard::allows(Risk::class, $isms));
        $this->sessionWith(StandardRights::ISO27001);
        $this->assertTrue(ItemStandard::allows(ComplianceObligation::class, $isms));

        $entities = $_SESSION['glpiactiveentities'];
        unset($_SESSION['glpiactiveentities']);
        try {
            $this->sessionWith(StandardRights::ISO9001);
            $this->assertTrue(ItemStandard::allows(ComplianceObligation::class, $isms));
        } finally {
            $_SESSION['glpiactiveentities'] = $entities;
        }
    }

    /**
     * Personne dont le seul profil donne accès à ISO 9001 et à la rubrique de l'organisation.
     */
    private function qualityRecipient(): int
    {
        $profileId = (int) (new Profile())->add(['name' => self::PREFIX . 'qualite', 'interface' => 'central']);
        $this->assertGreaterThan(0, $profileId);
        ProfileRight::updateProfileRights($profileId, [
            StandardRights::ISO9001 => READ, ContextItem::RIGHTNAME => READ,
        ]);
        $usersId = $this->createTestUser('Phpu', 'Recipient1505');
        $this->assertGreaterThan(0, (int) (new Profile_User())->add([
            'users_id' => $usersId, 'profiles_id' => $profileId, 'entities_id' => 0, 'is_recursive' => 1,
        ]));

        return $usersId;
    }

    public function testRemindersSkipRecipientsWithoutTheStandards(): void
    {
        $infos = ['users_id' => $this->qualityRecipient(), 'email' => 'phpu-1505@example.com', 'language' => 'en_GB'];

        $obligation = new ComplianceObligation();
        $this->assertTrue($obligation->getFromDB($this->obligation('obligation a revoir', [StandardRules::ISO27001])));
        $target = new NotificationTargetComplianceObligation(0, ComplianceObligation::REVIEW_DUE_EVENT, $obligation);
        $this->assertFalse($target->validateSendTo(ComplianceObligation::REVIEW_DUE_EVENT, $infos));

        $contact = new ContextItem();
        $this->assertTrue($contact->getFromDB($this->contact('contact a verifier', [StandardRules::ISO27001])));
        foreach ([ContextItem::REVIEW_DUE_EVENT, ContextItem::CONTACT_VERIFICATION_EVENT] as $event) {
            $target = new NotificationTargetContextItem(0, $event, $contact);
            $this->assertFalse($target->validateSendTo($event, $infos), $event);
        }

        // Fiche sans rattachement : la relance du contact suit seulement le droit de la rubrique.
        $this->assertTrue($contact->getFromDB($this->contact('contact libre', [])));
        $this->assertTrue(ItemStandard::canReceiveItem(ContextItem::class, $contact->fields, (int) $infos['users_id']));
    }
}
