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

use GlpiPlugin\Grcmanager\Config\Block\LicenseExpiryAlertBlock;
use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\LicenseExpiryAlert;
use GlpiPlugin\Grcmanager\NotificationTargetLicenseExpiryAlert;
use GlpiPlugin\Grcmanager\Services\Export\Csv;
use GlpiPlugin\Grcmanager\Services\License\LicenseComplianceRules as Rules;
use GlpiPlugin\Grcmanager\Services\License\LicenseInventory;
use GlpiPlugin\Grcmanager\SoftwareLicenseCompliance;

/**
 * Issue #779 : conformité des licences logicielles (A.5.32) sur les objets natifs de GLPI.
 * Entités, logiciels, ordinateurs et licences fictifs.
 *
 * Entités : Siège (sous la racine) > Agence ; Filiale cachée (hors des entités de la session).
 */
final class SoftwareLicenseComplianceTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;

    private const TODAY = '2026-11-20';

    private string $suffix;

    private int $head;

    private int $branch;

    private int $hidden;

    private int $microsoft;

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        LicenseInventory::reset();
        SoftwareLicenseCompliance::reset();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiparententities'        => $_SESSION['glpiparententities'] ?? null,
        ];
        $this->suffix = (string) random_int(1000, 9999);
        $this->head = $this->createTestEntity(0, 'PhpUnitDemo Siège ' . $this->suffix);
        $this->branch = $this->createTestEntity($this->head, 'PhpUnitDemo Agence ' . $this->suffix);
        global $DB;
        // Ascendance réelle de l'agence (le gabarit des tests ne connaît que la racine).
        $DB->update(
            'glpi_entities',
            ['level' => 2, 'ancestors_cache' => json_encode([0 => 0, $this->head => $this->head])],
            ['id' => $this->branch]
        );
        $this->hidden = $this->createTestEntity(0, 'PhpUnitDemo Filiale ' . $this->suffix);
        // Session : Siège et Agence seulement ; la racine est une entité parente.
        $_SESSION['glpiactiveentities'] = [$this->head, $this->branch];
        $_SESSION['glpiactiveentities_string'] = implode("','", $_SESSION['glpiactiveentities']);
        $_SESSION['glpiparententities'] = [0 => 0];
        $this->microsoft = (int) (new \Manufacturer())->import(['name' => 'Microsoft Corporation']);
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            if ($value === null) {
                unset($_SESSION[$key]);
            } else {
                $_SESSION[$key] = $value;
            }
        }
        LicenseInventory::reset();
        SoftwareLicenseCompliance::reset();
        parent::tearDown();
    }

    private function software(string $name, int $manufacturer): int
    {
        return (int) (new \Software())->add([
            'name' => 'PhpUnitDemo ' . $name . ' ' . $this->suffix, 'entities_id' => 0, 'is_recursive' => 1,
            'manufacturers_id' => $manufacturer,
        ]);
    }

    /**
     * Ordinateur fictif de l'entité, avec le logiciel installé.
     */
    private function computerWith(int $softwareId, int $entityId, string $version = '1.0'): int
    {
        $versionId = (int) (new \SoftwareVersion())->add([
            'name' => $version, 'softwares_id' => $softwareId, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $computerId = (int) (new \Computer())->add([
            'name' => 'PC demo ' . random_int(1, 999999), 'entities_id' => $entityId,
        ]);
        (new \Item_SoftwareVersion())->add([
            'itemtype' => \Computer::class, 'items_id' => $computerId, 'softwareversions_id' => $versionId,
            'entities_id' => $entityId,
        ]);

        return $computerId;
    }

    private function licence(int $softwareId, int $entityId, int $number, bool $recursive, ?string $expire = null): int
    {
        $input = [
            'name' => 'Licence demo ' . random_int(1, 999999), 'softwares_id' => $softwareId,
            'entities_id' => $entityId, 'is_recursive' => $recursive ? 1 : 0, 'number' => $number,
        ];
        if ($expire !== null) {
            $input['expire'] = $expire;
        }

        return (int) (new \SoftwareLicense())->add($input);
    }

    /**
     * Constats de ce test (logiciels fictifs), sous la forme « type:portée:entité:logiciel:postes ».
     *
     * @return list<string>
     */
    private function mine(): array
    {
        SoftwareLicenseCompliance::reset();
        $mine = [];
        foreach (SoftwareLicenseCompliance::findings(self::TODAY) as $finding) {
            if (!str_ends_with($finding['software_name'], ' ' . $this->suffix)) {
                continue;
            }
            $mine[] = $finding['type'] . ':' . $finding['scope'] . ':' . $finding['entity_id'] . ':'
                . $finding['software_id'] . ':' . $finding['installs'] . '/' . $finding['seats'];
        }
        sort($mine);

        return $mine;
    }

    /**
     * @return array<string, int>
     */
    private function glpiCounts(): array
    {
        $counts = [];
        foreach (
            [
                'glpi_softwares', 'glpi_softwareversions', 'glpi_items_softwareversions', 'glpi_softwarelicenses',
                'glpi_items_softwarelicenses', 'glpi_tickets', 'glpi_manufacturers',
            ] as $table
        ) {
            $counts[$table] = countElementsInTable($table);
        }

        return $counts;
    }

    public function testThreeFindingsInTheUserEntitiesOnly(): void
    {
        $suite = $this->software('Suite', $this->microsoft);
        $free = $this->software('Libre', 0);
        $cad = $this->software('CAO', $this->microsoft);

        // Logiciel commercial sans licence dans l'agence ; aussi dans la filiale cachée.
        $this->computerWith($suite, $this->branch);
        $this->computerWith($suite, $this->hidden);
        // La licence récursive de la filiale ne couvre pas l'agence (entité soeur) et reste invisible.
        $this->licence($suite, $this->hidden, 10, true);
        // Logiciel sans éditeur surveillé : jamais signalé.
        $this->computerWith($free, $this->branch);
        // Une licence récursive du siège d'un poste, deux installations dans l'agence.
        $pc1 = $this->computerWith($cad, $this->branch);
        $this->computerWith($cad, $this->branch, '2.0');
        $this->licence($cad, $this->head, 1, true);
        // Licence expirée de l'agence, à laquelle un ordinateur équipé est encore affecté.
        $expired = $this->licence($cad, $this->branch, 5, false, '2026-06-30');
        (new \Item_SoftwareLicense())->add([
            'itemtype' => \Computer::class, 'items_id' => $pc1, 'softwarelicenses_id' => $expired,
        ]);

        $before = $this->glpiCounts();
        $expected = [
            Rules::FINDING_EXPIRED . ':entity:' . $this->branch . ':' . $cad . ':2/5',
            Rules::FINDING_OVERDEPLOYED . ':entity:' . $this->branch . ':' . $cad . ':2/1',
            Rules::FINDING_UNLICENSED . ':entity:' . $this->branch . ':' . $suite . ':1/0',
        ];
        $this->assertSame($expected, $this->mine());
        $this->assertSame($before, $this->glpiCounts(), 'Rien n\'est créé ni modifié dans GLPI.');

        // Page : regroupée par entité, sans la filiale.
        $page = SoftwareLicenseCompliance::pageData(self::TODAY);
        $entities = array_column($page['groups'], 'entity');
        $this->assertNotContains('PhpUnitDemo Filiale ' . $this->suffix, $entities);
        $this->assertGreaterThanOrEqual(1, $page['counts'][Rules::FINDING_UNLICENSED]);

        // Export : une ligne par constat ; preuve et contrôle de cohérence.
        $csv = SoftwareLicenseCompliance::csvRows(self::TODAY);
        $lines = array_values(array_filter($csv, fn (array $r): bool => str_ends_with($r[3], ' ' . $this->suffix)));
        $this->assertCount(3, $lines);
        $evidence = SoftwareLicenseCompliance::evidence('A.5.32');
        $this->assertNotNull($evidence);
        $this->assertGreaterThanOrEqual(1, $evidence['expired']);
        $this->assertNull(SoftwareLicenseCompliance::evidence('A.5.1'));

        $results = ConsistencyCheck::run(self::TODAY);
        $this->assertTrue($results['software_license_gap']['evaluated']);
        $gaps = array_map(
            static fn (array $gap): string => $gap['itemtype'] . ':' . $gap['id'],
            $results['software_license_gap']['gaps']
        );
        $this->assertContains(\Software::class . ':' . $suite, $gaps);
        $this->assertContains(\SoftwareLicense::class . ':' . $expired, $gaps);
    }

    public function testRecursiveParentLicenceCoversTheBranchAndUnlimitedIsRespected(): void
    {
        $suite = $this->software('Suite', $this->microsoft);
        $this->computerWith($suite, $this->branch);
        $this->computerWith($suite, $this->branch);
        // Non récursive au siège : ne compte pas pour l'agence.
        $this->licence($suite, $this->head, 5, false);
        $this->assertSame(
            [Rules::FINDING_UNLICENSED . ':entity:' . $this->branch . ':' . $suite . ':2/0'],
            $this->mine()
        );
        // Récursive et illimitée (nombre -1) : tout est couvert.
        $this->licence($suite, $this->head, -1, true);
        $this->assertSame([], $this->mine());
    }

    public function testWatchedPublishersCanBeChanged(): void
    {
        $suite = $this->software('Suite', $this->microsoft);
        $this->computerWith($suite, $this->branch);
        $this->assertCount(1, $this->mine());

        LicenseInventory::save("Autodesk\nAdobe", '');
        $this->assertSame(['Autodesk', 'Adobe'], LicenseInventory::settings()['publishers']);
        $this->assertSame([], $this->mine(), 'Éditeur retiré de la liste : plus signalé.');

        LicenseInventory::save('Microsoft', 'Suite');
        $this->assertSame([], $this->mine(), 'Logiciel ignoré par son nom.');

        LicenseInventory::reset();
        $this->assertSame(Rules::DEFAULT_PUBLISHERS, LicenseInventory::settings()['publishers']);
        $this->assertCount(1, $this->mine());
    }

    public function testNativeRightsAreRequired(): void
    {
        $suite = $this->software('Suite', $this->microsoft);
        $this->computerWith($suite, $this->branch);
        $this->assertCount(1, $this->mine());

        foreach ([\SoftwareLicense::$rightname, \Software::$rightname, 'plugin_grcmanager_sensitive'] as $right) {
            $saved = $_SESSION['glpiactiveprofile'][$right] ?? 0;
            $_SESSION['glpiactiveprofile'][$right] = 0;
            try {
                $this->assertFalse(SoftwareLicenseCompliance::canView(), $right);
                $this->assertSame([], $this->mine(), $right);
                $this->assertNull(SoftwareLicenseCompliance::evidence('A.5.32'), $right);
                $this->assertNull(SoftwareLicenseCompliance::consistencyGaps(self::TODAY), $right);
                $this->assertFalse(SoftwareLicenseCompliance::getMenuContent(), $right);
            } finally {
                $_SESSION['glpiactiveprofile'][$right] = $saved;
            }
        }

        // Sans droit de lire les ordinateurs, leurs installations ne sont pas lues.
        $saved = $_SESSION['glpiactiveprofile'][\Computer::$rightname] ?? 0;
        $_SESSION['glpiactiveprofile'][\Computer::$rightname] = 0;
        try {
            $this->assertSame([], $this->mine());
        } finally {
            $_SESSION['glpiactiveprofile'][\Computer::$rightname] = $saved;
        }
    }

    public function testExpiringLicenceOverquotaAndCoverage(): void
    {
        $suite = $this->software('Suite', $this->microsoft);
        $cad = $this->software('CAO', $this->microsoft);
        $other = $this->software('Bureau', $this->microsoft);
        // Licence de l'agence qui expire dans 25 jours, encore utilisée.
        $this->computerWith($suite, $this->branch);
        $soon = $this->licence($suite, $this->branch, 5, false, '2026-12-15');
        // Surdéploiement sur une licence qui autorise le dépassement.
        $this->computerWith($cad, $this->branch);
        $this->computerWith($cad, $this->branch);
        $overquota = $this->licence($cad, $this->branch, 1, false);
        (new \SoftwareLicense())->update(['id' => $overquota, 'allow_overquota' => 1]);
        // Logiciel commercial sans licence : couverture 2 sur 3.
        $this->computerWith($other, $this->branch);

        $before = $this->glpiCounts();
        $this->assertSame([
            Rules::FINDING_EXPIRING . ':entity:' . $this->branch . ':' . $suite . ':1/5',
            Rules::FINDING_OVERDEPLOYED . ':entity:' . $this->branch . ':' . $cad . ':2/1',
            Rules::FINDING_UNLICENSED . ':entity:' . $this->branch . ':' . $other . ':1/0',
        ], $this->mine());
        $this->assertSame($before, $this->glpiCounts(), 'Aucune donnée de GLPI créée ni modifiée.');

        $mine = array_values(array_filter(
            SoftwareLicenseCompliance::findings(self::TODAY),
            fn (array $f): bool => $f['software_id'] === $cad
        ));
        $this->assertTrue($mine[0]['overquota_allowed']);

        // L'échéance proche n'est pas un écart du contrôle de cohérence.
        $gaps = array_map(
            static fn (array $gap): string => $gap['itemtype'] . ':' . $gap['items_id'],
            SoftwareLicenseCompliance::consistencyGaps(self::TODAY) ?? []
        );
        $this->assertNotContains(\SoftwareLicense::class . ':' . $soon, $gaps);
        $this->assertContains(\Software::class . ':' . $cad, $gaps);

        // Preuve : échéances comptées à part, couverture.
        $evidence = SoftwareLicenseCompliance::evidence('A.5.32');
        $this->assertNotNull($evidence);
        // La preuve lit la date du jour (pas TODAY) : passé le 15/12/2026, la licence est expirée.
        $this->assertGreaterThanOrEqual(1, $evidence['expiring'] + $evidence['expired']);
        $this->assertNotNull($evidence['coverage']);
        $this->assertGreaterThanOrEqual(3, $evidence['coverage']['watched']);

        // Horizon réglable : 10 jours, l'échéance du 15/12 n'est plus signalée ; borné à 365.
        LicenseInventory::save('Microsoft', '', 10);
        $this->assertSame(10, LicenseInventory::settings()['expiring_days']);
        $this->assertNotContains(
            Rules::FINDING_EXPIRING . ':entity:' . $this->branch . ':' . $suite . ':1/5',
            $this->mine()
        );
        LicenseInventory::save('Microsoft', '', 9999);
        $this->assertSame(Rules::MAX_EXPIRING_DAYS, LicenseInventory::settings()['expiring_days']);
        LicenseInventory::reset();
        $this->assertSame(Rules::DEFAULT_EXPIRING_DAYS, LicenseInventory::settings()['expiring_days']);

        // Export : colonne du dépassement autorisé.
        $rows = array_values(array_filter(
            SoftwareLicenseCompliance::csvRows(self::TODAY),
            fn (array $r): bool => $r[3] === 'PhpUnitDemo CAO ' . $this->suffix
        ));
        $this->assertCount(1, $rows);
        $this->assertSame('Yes', $rows[0][10]);
    }

    public function testChildLicencesShareTheSeatsOfTheirParent(): void
    {
        $suite = $this->software('Volume', $this->microsoft);
        for ($i = 0; $i < 4; $i++) {
            $this->computerWith($suite, $this->branch);
        }
        // Contrat de 3 postes réparti en deux licences filles de 1 et 2 : 3 postes, pas 6.
        $parent = $this->licence($suite, $this->branch, 3, false);
        foreach ([1, 2] as $number) {
            $child = $this->licence($suite, $this->branch, $number, false);
            $this->assertTrue((new \SoftwareLicense())->update(['id' => $child, 'softwarelicenses_id' => $parent]));
        }
        // Licence fille expirée encore affectée : nommée avec sa mère.
        $cad = $this->software('Atelier', $this->microsoft);
        $computer = $this->computerWith($cad, $this->branch);
        $cadParent = $this->licence($cad, $this->branch, 5, false, '2026-01-31');
        $expiredChild = $this->licence($cad, $this->branch, 1, false, '2026-01-31');
        $this->assertTrue(
            (new \SoftwareLicense())->update(['id' => $expiredChild, 'softwarelicenses_id' => $cadParent])
        );
        (new \Item_SoftwareLicense())->add([
            'softwarelicenses_id' => $expiredChild, 'itemtype' => \Computer::class, 'items_id' => $computer,
        ]);

        $before = $this->glpiCounts();
        $this->assertContains(
            Rules::FINDING_OVERDEPLOYED . ':entity:' . $this->branch . ':' . $suite . ':4/3',
            $this->mine()
        );
        $this->assertSame($before, $this->glpiCounts(), 'Aucune donnée de GLPI créée ni modifiée.');

        $findings = SoftwareLicenseCompliance::findings(self::TODAY);
        $volume = array_values(array_filter($findings, fn (array $f): bool => $f['software_id'] === $suite));
        $this->assertTrue($volume[0]['nested']);
        // Note des licences filles ajoutée au détail, quelle que soit la langue : le détail d'une
        // famille imbriquée prolonge celui de la même constatation sans imbrication.
        $withNote = SoftwareLicenseCompliance::detail($volume[0]);
        $withoutNote = SoftwareLicenseCompliance::detail(['nested' => false] + $volume[0]);
        $this->assertNotSame($withoutNote, $withNote);
        $this->assertStringStartsWith($withoutNote . ' ', $withNote);
        $expired = array_values(array_filter(
            $findings,
            fn (array $f): bool => $f['type'] === Rules::FINDING_EXPIRED && $f['licence_id'] === $expiredChild
        ));
        $this->assertCount(1, $expired);
        $this->assertStringContainsString(' > ', $expired[0]['licence_name']);
    }

    public function testCsvCellsCannotInjectFormulas(): void
    {
        $id = (int) (new \Software())->add([
            'name' => '=HYPERLINK("http://example.test") ' . $this->suffix, 'entities_id' => 0, 'is_recursive' => 1,
            'manufacturers_id' => $this->microsoft,
        ]);
        $this->computerWith($id, $this->branch);
        SoftwareLicenseCompliance::reset();
        $rows = array_values(array_filter(
            SoftwareLicenseCompliance::csvRows(self::TODAY),
            fn (array $r): bool => str_ends_with($r[3], ' ' . $this->suffix)
        ));
        $this->assertCount(1, $rows);
        $this->assertStringStartsWith("'=", Csv::neutralizeCell($rows[0][3]));
    }

    /** Compte d'une seule entité, avec ou sans le droit de lire les licences. */
    private function licenceReader(string $firstname, int $entityId, bool $licences = true): int
    {
        global $DB;

        $profileId = (int) (new \Profile())->add([
            'name' => 'PhpUnitDemo licences ' . $firstname . $this->suffix, 'interface' => 'central',
        ]);
        $rights = [
            LicenseExpiryAlert::RIGHTNAME => READ, \Software::$rightname => READ,
            \SoftwareLicense::$rightname => $licences ? READ : 0,
        ];
        foreach ($rights as $name => $value) {
            $DB->updateOrInsert('glpi_profilerights', ['rights' => $value], [
                'profiles_id' => $profileId, 'name' => $name,
            ]);
        }
        $usersId = $this->createTestUser($firstname, 'Licence2007');
        $DB->delete('glpi_profiles_users', ['users_id' => $usersId]);
        (new \Profile_User())->add([
            'users_id' => $usersId, 'profiles_id' => $profileId, 'entities_id' => $entityId, 'is_recursive' => 0,
        ]);
        (new \UserEmail())->add([
            'users_id' => $usersId, 'email' => strtolower($firstname) . '@phpunit2007.example', 'is_default' => 1,
        ]);

        return $usersId;
    }

    /**
     * Issue #2007 : une alerte par entité, une fois par date d'échéance, seulement à qui lit les
     * licences de l'entité.
     */
    public function testExpiryAlertIsSentOncePerDateToReadersOfTheEntityOnly(): void
    {
        global $DB, $CFG_GLPI;

        $DB->delete(LicenseExpiryAlert::getTable(), ['id' => ['>', 0]]);
        $readers = [
            'Hugo'  => $this->licenceReader('Hugo', $this->head),
            'Fatou' => $this->licenceReader('Fatou', $this->hidden),
            'Nina'  => $this->licenceReader('Nina', $this->head, false),
        ];
        $software = $this->software('Visio 2007', $this->microsoft);
        $ids = [];
        foreach (['Siege' => $this->head, 'Cachee' => $this->hidden] as $name => $entity) {
            $this->computerWith($software, $entity);
            $ids[$name] = (int) (new \SoftwareLicense())->add([
                'name' => 'Licence' . $name . $this->suffix, 'softwares_id' => $software, 'entities_id' => $entity,
                'number' => 5, 'expire' => '2026-12-15',
            ]);
        }
        // Technicien responsable de la licence cachée, sans droit dans l'entité de celle-ci.
        $DB->update('glpi_softwarelicenses', ['users_id_tech' => $readers['Hugo']], ['id' => $ids['Cachee']]);

        $notification = $DB->request([
            'FROM'  => 'glpi_notifications',
            'WHERE' => ['itemtype' => LicenseExpiryAlert::class, 'event' => LicenseExpiryAlert::EVENT],
        ])->current();
        $this->assertIsArray($notification, 'Notification créée à l\'installation.');
        $DB->delete('glpi_notificationtargets', ['notifications_id' => $notification['id']]);
        $group = (int) (new \Group())->add(['name' => 'PhpUnitDemo 2007', 'entities_id' => 0, 'is_recursive' => 1]);
        foreach ($readers as $usersId) {
            (new \Group_User())->add(['groups_id' => $group, 'users_id' => $usersId]);
        }
        $targets = [
            [NotificationTargetLicenseExpiryAlert::TARGET_LICENSE_TECH, \Notification::USER_TYPE],
            [$group, \Notification::GROUP_TYPE],
        ];
        foreach ($targets as [$itemsId, $type]) {
            $DB->insert('glpi_notificationtargets', [
                'notifications_id' => $notification['id'], 'items_id' => $itemsId, 'type' => $type,
            ]);
        }

        $saved = [$CFG_GLPI['use_notifications'] ?? 0, $CFG_GLPI['notifications_mailing'] ?? 0];
        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;
        try {
            $now = self::TODAY . ' 08:00:00';
            $this->assertGreaterThanOrEqual(2, LicenseExpiryAlert::runAlerts($now));
            $this->assertSame(0, LicenseExpiryAlert::runAlerts($now), 'Une fois par date d\'échéance.');
        } finally {
            [$CFG_GLPI['use_notifications'], $CFG_GLPI['notifications_mailing']] = $saved;
        }

        $mails = [];
        foreach (
            $DB->request([
                'FROM'  => 'glpi_queuednotifications',
                'WHERE' => ['itemtype' => LicenseExpiryAlert::class, 'recipient' => ['LIKE', '%@phpunit2007.example']],
            ]) as $row
        ) {
            $mails[$row['recipient']] = ($mails[$row['recipient']] ?? '') . $row['body_text'];
        }
        ksort($mails);
        $this->assertSame(['fatou@phpunit2007.example', 'hugo@phpunit2007.example'], array_keys($mails));
        $this->assertStringContainsString('LicenceSiege', $mails['hugo@phpunit2007.example']);
        $this->assertStringNotContainsString('LicenceCachee', $mails['hugo@phpunit2007.example']);
        $this->assertStringContainsString('LicenceCachee', $mails['fatou@phpunit2007.example']);
        $this->assertStringNotContainsString('LicenceSiege', $mails['fatou@phpunit2007.example']);

        // Date repoussée puis de nouveau proche : signalée de nouveau.
        $DB->update('glpi_softwarelicenses', ['expire' => '2027-12-15'], ['id' => $ids['Siege']]);
        $this->assertSame(0, LicenseExpiryAlert::runAlerts(self::TODAY . ' 09:00:00'));
        $this->assertGreaterThanOrEqual(1, LicenseExpiryAlert::runAlerts('2027-12-01 08:00:00'));
    }

    public function testExpiryAlertIsOffByDefaultAndFollowsItsSwitch(): void
    {
        $task = LicenseExpiryAlert::cronTask();
        $this->assertNotNull($task);
        $enabled = LicenseExpiryAlert::isEnabled();
        try {
            LicenseExpiryAlert::setEnabled(false);
            $this->assertSame(\CronTask::STATE_DISABLE, (int) LicenseExpiryAlert::cronTask()?->fields['state']);
            $this->assertSame(0, LicenseExpiryAlert::cronLicenseexpiry($task), 'Rien sans l\'interrupteur.');
            $this->assertTrue(LicenseExpiryAlert::setEnabled(true));
            $this->assertFalse(LicenseExpiryAlert::setEnabled(true), 'Valeur inchangée.');
            $this->assertSame(\CronTask::STATE_WAITING, (int) LicenseExpiryAlert::cronTask()?->fields['state']);
            $html = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
                LicenseExpiryAlertBlock::template(),
                LicenseExpiryAlertBlock::data() + ['csrf_token' => '']
            );
            $this->assertStringContainsString('data-license-alert-state="on"', $html);
        } finally {
            LicenseExpiryAlert::setEnabled($enabled);
        }
        $this->assertArrayHasKey('description', LicenseExpiryAlert::cronInfo(LicenseExpiryAlert::CRON_NAME));
        $this->assertSame([], LicenseExpiryAlert::cronInfo('autre'));
    }

    public function testNoExpiryAlertWithoutHorizon(): void
    {
        LicenseInventory::save('Microsoft', '', 0);
        $this->assertSame([], SoftwareLicenseCompliance::expiringEverywhere(self::TODAY));
    }

    /** Issue #834 : personnes affectées à une licence, comptées sous GLPI 12 seulement. */
    public function testLicencesAssignedToPeople(): void
    {
        global $DB;

        $online = $this->software('Service en ligne', $this->microsoft);
        $hiddenOnline = $this->software('Service caché', $this->microsoft);
        $user = $this->createTestUser('Lea', 'Licence834');
        $deleted = $this->createTestUser('Leo', 'Corbeille834');
        $DB->update('glpi_users', ['is_deleted' => 1], ['id' => $deleted]);
        $expired = $this->licence($online, $this->branch, 5, false, '2026-06-30');
        $unused = $this->licence($online, $this->branch, 5, false, '2026-07-31');
        $hidden = $this->licence($hiddenOnline, $this->hidden, 5, false, '2026-06-30');
        $this->assertSame([], $this->mine(), 'Aucune affectation.');
        foreach ([[$expired, $user], [$expired, $deleted], [$unused, $deleted], [$hidden, $user]] as [$licence, $id]) {
            $DB->insert('glpi_softwarelicenses_users', ['softwarelicenses_id' => $licence, 'users_id' => $id]);
        }

        $desk = $this->software('Bureau', $this->microsoft);
        $shared = $this->licence($desk, $this->branch, 1, false);
        foreach ([$this->computerWith($desk, $this->branch), $this->computerWith($desk, $this->branch, '2.0')] as $pc) {
            $DB->update('glpi_computers', ['users_id' => $user], ['id' => $pc]);
        }
        $DB->insert('glpi_softwarelicenses_users', ['softwarelicenses_id' => $shared, 'users_id' => $user]);

        $header = SoftwareLicenseCompliance::csvRows(self::TODAY)[0];
        if (!\GlpiPlugin\Grcmanager\Compat\GlpiVersion::isAtLeast12()) {
            $this->assertSame(
                [Rules::FINDING_OVERDEPLOYED . ':entity:' . $this->branch . ':' . $desk . ':2/1'],
                $this->mine(),
                'GLPI 11 : rien ne change.'
            );
            $this->assertCount(12, $header);

            return;
        }
        $this->assertCount(13, $header);
        $this->assertSame(
            [Rules::FINDING_EXPIRED . ':entity:' . $this->branch . ':' . $online . ':0/5'],
            $this->mine(),
            'Une personne avec deux ordinateurs : un poste. Ni la corbeille ni l\'entité cachée.'
        );
        $findings = array_values(array_filter(
            SoftwareLicenseCompliance::findings(self::TODAY),
            static fn (array $f): bool => $f['licence_id'] === $expired
        ));
        $this->assertSame(1, $findings[0]['users']);
        $detail = SoftwareLicenseCompliance::detail($findings[0]);
        $this->assertStringStartsWith(SoftwareLicenseCompliance::detail(['users' => 0] + $findings[0]) . ' ', $detail);
        $this->assertStringNotContainsString('Licence834', $detail, 'Un nombre, jamais un nom.');

        // Troisième appareil, d'une autre personne : deux postes pour un seul licencié.
        $this->computerWith($desk, $this->branch, '3.0');
        $DB->update('glpi_computers', ['users_id' => 2], ['id' => $DB->request([
            'SELECT' => ['MAX' => 'id AS id'], 'FROM' => 'glpi_computers',
        ])->current()['id']]);
        $this->assertContains(
            Rules::FINDING_OVERDEPLOYED . ':entity:' . $this->branch . ':' . $desk . ':3/1',
            $this->mine()
        );
        $over = array_values(array_filter(
            SoftwareLicenseCompliance::findings(self::TODAY),
            static fn (array $f): bool => $f['software_id'] === $desk
        ));
        $this->assertSame([2, 1], [$over[0]['needed'], $over[0]['users']]);
        $this->assertNotSame(
            SoftwareLicenseCompliance::detail(['users' => 0] + $over[0]),
            SoftwareLicenseCompliance::detail($over[0])
        );
    }
}
