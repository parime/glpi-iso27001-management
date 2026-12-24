<?php

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyConsultation;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use User;

/**
 * Issue #1826 : le journal de consultation des politiques suit l'utilisateur (purge de GLPI) et la
 * durée de conservation. Données fictives ; seuls des identifiants et des nombres sont comparés
 * (aucun libellé traduit).
 */
final class PolicyConsultationRetentionTest extends GrcmanagerIntegrationTestCase
{
    private function policy(): int
    {
        $id = (int) (new Policy())->add([
            'title'             => 'PHPUnit 1826 journal',
            'version'           => '1.0',
            'status'            => PolicyLifecycle::STATUS_APPROVED,
            'approval_date'     => date('Y-m-d'),
            'log_consultations' => 1,
            '_policy_approval'  => true,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function consultation(int $policyId, int $usersId, string $date): void
    {
        global $DB;

        $this->assertTrue((bool) $DB->insert(PolicyConsultation::getTable(), [
            'plugin_grcmanager_policies_id' => $policyId,
            'users_id'                      => $usersId,
            'version'                       => '1.0',
            'date_consultation'             => $date,
        ]));
    }

    private function countForUser(int $usersId): int
    {
        return countElementsInTable(PolicyConsultation::getTable(), ['users_id' => $usersId]);
    }

    public function testPurgedUserLeavesNoConsultation(): void
    {
        $policyId = $this->policy();
        $alice = $this->createTestUser('Alice', 'Journal1826');
        $bob = $this->createTestUser('Bob', 'Journal1826');

        $this->assertTrue(PolicyConsultation::recordIfEnabled($policyId, $alice));
        $this->assertTrue(PolicyConsultation::recordIfEnabled($policyId, $alice));
        $this->assertTrue(PolicyConsultation::recordIfEnabled($policyId, $bob));
        $this->assertSame(2, $this->countForUser($alice));

        // Mise à la corbeille : le journal reste (l'utilisateur peut être restauré).
        $this->assertTrue((new User())->delete(['id' => $alice]));
        $this->assertSame(2, $this->countForUser($alice));

        // Purge définitive : Hooks::ITEM_PURGE sur User supprime ses lignes, pas celles des autres.
        $this->assertTrue((new User())->delete(['id' => $alice], true));
        $this->assertSame(0, $this->countForUser($alice));
        $this->assertSame(1, $this->countForUser($bob));

        // Appel direct : sans effet sur un identifiant invalide.
        $this->assertSame(0, PolicyConsultation::purgeUser(0));
        $this->assertSame(1, PolicyConsultation::purgeUser($bob));
        $this->assertSame(0, $this->countForUser($bob));
    }

    public function testExpiredConsultationsAreDeleted(): void
    {
        $policyId = $this->policy();
        $alice = $this->createTestUser('Alice', 'Expiration1826');
        $this->consultation($policyId, $alice, '2025-01-10 08:00:00');
        $this->consultation($policyId, $alice, '2026-01-10 08:00:00');
        $this->consultation($policyId, $alice, '2026-12-20 08:00:00');

        // 0 : sans limite, rien n'est supprimé.
        $this->assertSame(0, PolicyConsultation::purgeExpired(0, '2026-12-24 10:00:00'));
        $this->assertSame(3, PolicyConsultation::countFor($policyId));

        // 365 jours : seule la consultation de janvier 2025 a expiré.
        $this->assertSame(1, PolicyConsultation::purgeExpired(365, '2026-12-24 10:00:00'));
        $this->assertSame(2, PolicyConsultation::countFor($policyId));

        // 30 jours : il ne reste que la plus récente.
        $this->assertSame(1, PolicyConsultation::purgeExpired(30, '2026-12-24 10:00:00'));
        $this->assertSame(1, PolicyConsultation::countFor($policyId));
        $this->assertSame(1, countElementsInTable(PolicyConsultation::getTable(), [
            'plugin_grcmanager_policies_id' => $policyId,
            'date_consultation'             => '2026-12-20 08:00:00',
        ]));
    }

    public function testRetentionSettingIsBounded(): void
    {
        PolicyConsultation::saveRetention('99999');
        $this->assertSame(3650, PolicyConsultation::retentionDays());
        PolicyConsultation::saveRetention('-3');
        $this->assertSame(0, PolicyConsultation::retentionDays());
        PolicyConsultation::saveRetention('180');
        $this->assertSame(180, PolicyConsultation::retentionDays());
        $this->assertSame(180, PolicyConsultation::retentionConfig()['days']);
    }

    public function testDailyTaskIsRegistered(): void
    {
        $task = new \CronTask();
        $this->assertTrue($task->getFromDBbyName(PolicyConsultation::class, PolicyConsultation::CRON_NAME));
        $this->assertSame(DAY_TIMESTAMP, (int) $task->fields['frequency']);
        $this->assertNotEmpty(PolicyConsultation::cronInfo(PolicyConsultation::CRON_NAME));
    }
}
