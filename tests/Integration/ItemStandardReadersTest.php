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
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditEvidenceRequest;
use GlpiPlugin\Grcmanager\AuditProgramme;
use GlpiPlugin\Grcmanager\ComplianceEvent;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\ManagementReviewDossier;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NotificationTargetAuditEvidenceRequest;
use GlpiPlugin\Grcmanager\NotificationTargetNonconformity;
use GlpiPlugin\Grcmanager\NotificationTargetPolicy;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\Services\Audit\ProgrammeReport;
use GlpiPlugin\Grcmanager\Services\Dashboard\DashboardCardService;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use GlpiPlugin\Grcmanager\StandardRights;
use Profile;
use Profile_User;
use ProfileRight;

/**
 * Issue #1592 : les autres lecteurs des objets communs (cartes de pilotage, Mon espace et son
 * récapitulatif, exports, MCP, notifications) appliquent le même filtre par norme que les fiches.
 */
final class ItemStandardReadersTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $profileBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profileBackup = $_SESSION['glpiactiveprofile'];
        ActiveStandards::reset();
        ItemStandard::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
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
     * Crée un objet de $itemtype, rattaché aux normes $standards.
     *
     * @param class-string<\CommonDBTM> $itemtype
     * @param array<string, mixed> $fields
     * @param list<string> $standards
     */
    private function item(string $itemtype, array $fields, array $standards): int
    {
        $item = getItemForItemtype($itemtype);
        $this->assertInstanceOf(\CommonDBTM::class, $item);
        $id = (int) $item->add($fields + ['entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        ItemStandard::set($itemtype, $id, $standards);

        return $id;
    }

    /** @return array{objectives: int, policies: int} */
    private function cards(): array
    {
        return [
            'objectives' => array_sum(array_column(DashboardCardService::objectivesByStatus()['data'], 'number')),
            'policies'   => array_sum(array_column(DashboardCardService::policiesByStatus()['data'], 'number')),
        ];
    }

    /** @return list<string> source#id des éléments de Mon espace */
    private function mySpace(): array
    {
        return array_map(
            static fn (array $item): string => $item['source'] . '#' . $item['id'],
            MySpaceProvider::items((int) $_SESSION['glpiID'], date('Y-m-d'))
        );
    }

    /** @return list<string> titres des audits du rapport PDF */
    private function reportAudits(): array
    {
        return array_column(ProgrammeReport::data()['audits'], 'title');
    }

    public function testCardsMySpaceAndExportsFollowTheStandardsOfTheSession(): void
    {
        $this->sessionWith(StandardRights::ISO9001);
        $qualityBefore = $this->cards();
        $this->sessionWith(StandardRights::ISO27001);
        $ismsBefore = $this->cards();

        $me = (int) $_SESSION['glpiID'];
        $target = date('Y-m-d', strtotime('+10 days'));
        $isms = [
            'objective'     => $this->item(Objective::class, [
                'title' => 'PHPU-1592 objectif SMSI', 'users_id' => $me, 'target_date' => $target,
            ], [StandardRules::ISO27001]),
            'nonconformity' => $this->item(Nonconformity::class, [
                'title' => 'PHPU-1592 constat SMSI', 'users_id' => $me, 'status' => 'open',
            ], [StandardRules::ISO27001]),
            'audit'         => $this->item(Audit::class, [
                'title'        => 'PHPU-1592 audit SMSI', 'users_id' => $me, 'status' => 'planned',
                'planned_date' => $target,
            ], [StandardRules::ISO27001]),
        ];
        $free = [
            'objective'     => $this->item(Objective::class, [
                'title' => 'PHPU-1592 objectif commun', 'users_id' => $me, 'target_date' => $target,
            ], []),
            'nonconformity' => $this->item(Nonconformity::class, [
                'title' => 'PHPU-1592 constat commun', 'users_id' => $me, 'status' => 'open',
            ], []),
            'audit'         => $this->item(Audit::class, [
                'title'        => 'PHPU-1592 audit commun', 'users_id' => $me, 'status' => 'planned',
                'planned_date' => $target,
            ], []),
        ];
        $this->item(Policy::class, ['title' => 'PHPU-1592 politique SMSI', 'status' => 'draft'], [
            StandardRules::ISO27001,
        ]);
        $this->item(Policy::class, ['title' => 'PHPU-1592 politique commune', 'status' => 'draft'], []);

        // Profil qualité seul : les objets du SMSI disparaissent des cartes, de Mon espace et du rapport.
        $this->sessionWith(StandardRights::ISO9001);
        $this->assertSame(
            ['objectives' => $qualityBefore['objectives'] + 1, 'policies' => $qualityBefore['policies'] + 1],
            $this->cards()
        );
        $space = $this->mySpace();
        foreach ($free as $source => $id) {
            $this->assertContains($source . '#' . $id, $space);
        }
        foreach ($isms as $source => $id) {
            $this->assertNotContains($source . '#' . $id, $space);
        }
        $this->assertContains('PHPU-1592 audit commun', $this->reportAudits());
        $this->assertNotContains('PHPU-1592 audit SMSI', $this->reportAudits());
        $this->assertNotContains('PHPU-1592 constat SMSI', array_column(ProgrammeReport::data()['findings'], 'title'));

        // Profil SMSI : tout est visible.
        $this->sessionWith(StandardRights::ISO27001);
        $this->assertSame(
            ['objectives' => $ismsBefore['objectives'] + 2, 'policies' => $ismsBefore['policies'] + 2],
            $this->cards()
        );
        $space = $this->mySpace();
        foreach ([$isms, $free] as $items) {
            foreach ($items as $source => $id) {
                $this->assertContains($source . '#' . $id, $space);
            }
        }
        $this->assertContains('PHPU-1592 audit SMSI', $this->reportAudits());
        $this->assertContains('PHPU-1592 constat SMSI', array_column(ProgrammeReport::data()['findings'], 'title'));
    }

    public function testPerimeterAddsNoRestrictionOutsideASession(): void
    {
        $this->sessionWith(StandardRights::ISO9001);
        $this->assertCount(2, ItemStandard::perimeter(Audit::class, Audit::getTable()));

        $entities = $_SESSION['glpiactiveentities'];
        unset($_SESSION['glpiactiveentities']);
        try {
            $this->assertSame([], ItemStandard::perimeter(Audit::class, Audit::getTable()));
        } finally {
            $_SESSION['glpiactiveentities'] = $entities;
        }
    }

    /**
     * Crée un profil qui ne donne accès qu'à la norme $standardRight et l'attribue à une personne.
     *
     * @return array{int, int} profil, personne
     */
    private function recipient(string $standardRight): array
    {
        $profileId = (int) (new Profile())->add(['name' => 'PHPU-1592 ' . $standardRight, 'interface' => 'central']);
        $this->assertGreaterThan(0, $profileId);
        ProfileRight::updateProfileRights($profileId, [$standardRight => READ]);
        $usersId = $this->createTestUser('Phpu', 'Recipient');
        $this->assertGreaterThan(0, (int) (new Profile_User())->add([
            'users_id' => $usersId, 'profiles_id' => $profileId, 'entities_id' => 0, 'is_recursive' => 1,
        ]));

        return [$profileId, $usersId];
    }

    public function testNotificationsReachOnlyRecipientsWithOneOfTheStandards(): void
    {
        [$qualityProfile, $quality] = $this->recipient(StandardRights::ISO9001);
        [, $isms] = $this->recipient(StandardRights::ISO27001);
        $this->assertSame([StandardRules::ISO9001], StandardRights::grantedToProfile($qualityProfile));

        $linked = $this->item(Nonconformity::class, ['title' => 'PHPU-1592 constat notifie'], [
            StandardRules::ISO27001,
        ]);
        $free = $this->item(Nonconformity::class, ['title' => 'PHPU-1592 constat libre'], []);
        $fields = static fn (int $id): array => ['id' => $id, 'entities_id' => 0, 'is_recursive' => 0];

        $this->assertFalse(ItemStandard::canReceiveItem(Nonconformity::class, $fields($linked), $quality));
        $this->assertTrue(ItemStandard::canReceiveItem(Nonconformity::class, $fields($linked), $isms));
        // Adresse sans compte GLPI : pas de profil, donc pas de norme.
        $this->assertFalse(ItemStandard::canReceiveItem(Nonconformity::class, $fields($linked), 0));
        // Objet sans rattachement : rien ne change pour les destinataires désignés.
        $this->assertTrue(ItemStandard::canReceiveItem(Nonconformity::class, $fields($free), $quality));
        $this->assertTrue(ItemStandard::canReceiveItem(Nonconformity::class, $fields($free), 0));

        // Norme inactive : son droit ne suffit plus.
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO9001]));
        $this->assertFalse(ItemStandard::canReceiveItem(Nonconformity::class, $fields($linked), $isms));
    }

    /** @return list<string> noms des échéances du calendrier de conformité des 30 prochains jours */
    private function calendar(): array
    {
        return array_column(ComplianceEvent::collect(date('Y-m-d'), date('Y-m-d', strtotime('+30 days'))), 'name');
    }

    private function dossier(ManagementReview $review): string
    {
        $from = date('Y-m-d', strtotime('-1 month'));

        return (string) json_encode(ManagementReviewDossier::collect($review, $from, date('Y-m-d')));
    }

    public function testCalendarProgrammeAndReviewDossierFollowTheStandardsOfTheSession(): void
    {
        $planned = date('Y-m-d', strtotime('+10 days'));
        $done = date('Y-m-d', strtotime('-5 days'));
        foreach ([[StandardRules::ISO27001, 'SMSI'], [StandardRules::ISO9001, 'qualite']] as [$standard, $label]) {
            $this->item(Audit::class, [
                'title' => 'PHPU-1592 prevu ' . $label, 'status' => 'planned', 'planned_date' => $planned,
            ], [$standard]);
            $this->item(Audit::class, [
                'title' => 'PHPU-1592 fait ' . $label, 'status' => 'completed', 'actual_date' => $done,
            ], [$standard]);
            $this->item(ManagementReview::class, [
                'title' => 'PHPU-1592 revue ' . $label, 'status' => 'planned', 'review_date' => $planned,
            ], [$standard]);
        }
        $review = new ManagementReview();
        $this->assertTrue($review->getFromDB($this->item(ManagementReview::class, [
            'title' => 'PHPU-1592 revue du dossier', 'status' => 'planned', 'review_date' => $planned,
        ], [])));

        $this->sessionWith(StandardRights::ISO9001);
        $calendar = $this->calendar();
        $this->assertNotContains('PHPU-1592 prevu SMSI', $calendar);
        $this->assertNotContains('PHPU-1592 revue SMSI', $calendar);
        $programme = (string) json_encode(AuditProgramme::programme(AuditProgramme::cycleStart(null)));
        $this->assertStringNotContainsString('PHPU-1592 prevu SMSI', $programme);
        $dossier = $this->dossier($review);
        $this->assertStringNotContainsString('PHPU-1592 fait SMSI', $dossier);

        $this->sessionWith(StandardRights::ISO27001);
        $calendar = $this->calendar();
        $this->assertNotContains('PHPU-1592 prevu qualite', $calendar);
        $this->assertNotContains('PHPU-1592 revue qualite', $calendar);
        $dossier = $this->dossier($review);
        $this->assertStringNotContainsString('PHPU-1592 fait qualite', $dossier);
    }

    public function testNotificationTargetsDropRecipientsWithoutTheStandards(): void
    {
        [, $quality] = $this->recipient(StandardRights::ISO9001);
        $infos = ['users_id' => $quality, 'email' => 'phpu-1592@example.com', 'language' => 'en_GB'];

        $finding = new Nonconformity();
        $this->assertTrue($finding->getFromDB($this->item(Nonconformity::class, [
            'title' => 'PHPU-1592 constat en retard',
        ], [StandardRules::ISO27001])));
        $target = new NotificationTargetNonconformity(0, Nonconformity::CAPA_OVERDUE_EVENT, $finding);
        $this->assertFalse($target->validateSendTo(Nonconformity::CAPA_OVERDUE_EVENT, $infos));

        $policy = new Policy();
        $this->assertTrue($policy->getFromDB($this->item(Policy::class, [
            'title' => 'PHPU-1592 politique a revoir', 'status' => 'draft',
        ], [StandardRules::ISO27001])));
        $target = new NotificationTargetPolicy(0, Policy::REVIEW_DUE_EVENT, $policy);
        $this->assertFalse($target->validateSendTo(Policy::REVIEW_DUE_EVENT, $infos));

        $request = new AuditEvidenceRequest();
        $request->fields = ['id' => 0, 'plugin_grcmanager_audits_id' => $this->item(Audit::class, [
            'title' => 'PHPU-1592 audit des preuves',
        ], [StandardRules::ISO27001])];
        $target = new NotificationTargetAuditEvidenceRequest(0, AuditEvidenceRequest::SUBMITTED_EVENT, $request);
        $this->assertFalse($target->validateSendTo(AuditEvidenceRequest::SUBMITTED_EVENT, $infos));
    }
}
