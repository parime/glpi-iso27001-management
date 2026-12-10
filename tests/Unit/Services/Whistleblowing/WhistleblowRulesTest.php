<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Whistleblowing;

use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1441 : règles du canal de signalement anonyme (code de suivi, délais de la directive,
 * limitation de débit sans adresse IP en clair).
 */
final class WhistleblowRulesTest extends TestCase
{
    public function testCodeIsRandomLongAndOnlyItsHashIsKept(): void
    {
        $code = Rules::generateCode();
        $this->assertSame(Rules::CODE_LENGTH, strlen($code));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $code);
        $this->assertNotSame($code, Rules::generateCode());
        $hash = Rules::hashCode($code);
        $this->assertSame(64, strlen($hash));
        $this->assertStringNotContainsString($code, $hash);
        $this->assertTrue(Rules::sameHash($hash, Rules::hashCode($code)));
        $this->assertFalse(Rules::sameHash($hash, Rules::hashCode(Rules::generateCode())));
        $this->assertFalse(Rules::sameHash('', $hash));
    }

    public function testCodeIsNormalizedFromWhatThePersonTyped(): void
    {
        $code = Rules::generateCode();
        $formatted = Rules::formatCode($code);
        $this->assertSame(39, strlen($formatted));
        $this->assertSame($code, Rules::normalizeCode($formatted));
        $this->assertSame($code, Rules::normalizeCode(' ' . strtolower($formatted) . ' '));
        $this->assertNull(Rules::normalizeCode(substr($code, 1)));
        $this->assertNull(Rules::normalizeCode($code . 'A'));
        $this->assertNull(Rules::normalizeCode(str_replace(substr($code, 0, 1), '1', $code) . '0'));
        $this->assertNull(Rules::normalizeCode(['x']));
        $this->assertNull(Rules::normalizeCode(null));
        $this->assertNull(Rules::normalizeCode(str_repeat('A', 200)));
    }

    public function testReportAndMessageLimits(): void
    {
        $this->assertNull(Rules::reportError('security', 'Objet', 'Texte'));
        $this->assertSame(Rules::ERROR_CATEGORY, Rules::reportError('unknown', 'Objet', 'Texte'));
        $this->assertSame(Rules::ERROR_CATEGORY, Rules::reportError(['security'], 'Objet', 'Texte'));
        $this->assertSame(Rules::ERROR_SUBJECT_REQUIRED, Rules::reportError('fraud', '', 'Texte'));
        $this->assertSame(Rules::ERROR_SUBJECT_TOO_LONG, Rules::reportError('fraud', str_repeat('a', 256), 'Texte'));
        $this->assertSame(Rules::ERROR_TEXT_REQUIRED, Rules::reportError('fraud', 'Objet', ''));
        $this->assertSame(
            Rules::ERROR_TEXT_TOO_LONG,
            Rules::reportError('fraud', 'Objet', str_repeat('a', Rules::MAX_TEXT + 1))
        );
        $this->assertNull(Rules::messageError(str_repeat('a', Rules::MAX_TEXT)));
        $this->assertSame("ligne 1\nligne 2", Rules::cleanText("  ligne 1\r\nligne 2\x07 "));
        $this->assertSame('', Rules::cleanText(['x']));
    }

    public function testAcknowledgementIsDueWithinSevenDays(): void
    {
        // Réception au jour, sans heure : l'échéance est la fin du 7e jour.
        $this->assertSame('2026-03-08 23:59:59', Rules::acknowledgementDue('2026-03-01'));
        $this->assertSame('2026-03-08 23:59:59', Rules::acknowledgementDue('2026-03-01 10:00:00'));
        $row = ['date_creation' => '2026-03-01', 'date_acknowledged' => null, 'date_feedback' => null];
        $this->assertSame(Rules::DEADLINE_ON_TIME, Rules::deadlines($row, '2026-03-02 10:00:00')['ack_state']);
        $this->assertSame(Rules::DEADLINE_SOON, Rules::deadlines($row, '2026-03-07 10:00:00')['ack_state']);
        $this->assertSame(Rules::DEADLINE_SOON, Rules::deadlines($row, '2026-03-08 22:00:00')['ack_state']);
        $this->assertSame(Rules::DEADLINE_OVERDUE, Rules::deadlines($row, '2026-03-09 00:00:01')['ack_state']);
        $row['date_acknowledged'] = '2026-03-03 10:00:00';
        $this->assertSame(Rules::DEADLINE_DONE, Rules::deadlines($row, '2026-03-20 10:00:00')['ack_state']);
        $row['date_acknowledged'] = '2026-03-08 18:00:00';
        $this->assertSame(Rules::DEADLINE_DONE, Rules::deadlines($row, '2026-03-20 10:00:00')['ack_state']);
        $row['date_acknowledged'] = '2026-03-10 10:00:00';
        $this->assertSame(Rules::DEADLINE_DONE_LATE, Rules::deadlines($row, '2026-03-20 10:00:00')['ack_state']);
    }

    public function testFeedbackIsDueThreeMonthsAfterTheAcknowledgementOrTheSevenDays(): void
    {
        // Accusé envoyé : 3 mois après lui.
        $this->assertSame('2026-06-03 23:59:59', Rules::feedbackDue('2026-03-01', '2026-03-03 09:00:00'));
        // Pas d'accusé : 3 mois après la fin du délai de 7 jours.
        $this->assertSame('2026-06-08 23:59:59', Rules::feedbackDue('2026-03-01', null));
        // Accusé tardif : il ne repousse pas l'échéance.
        $this->assertSame('2026-06-08 23:59:59', Rules::feedbackDue('2026-03-01', '2026-03-20 10:00:00'));
        $row = [
            'date_creation' => '2026-03-01', 'date_acknowledged' => '2026-03-02 10:00:00',
            'date_feedback' => null,
        ];
        $this->assertSame(Rules::DEADLINE_ON_TIME, Rules::deadlines($row, '2026-04-01 10:00:00')['feedback_state']);
        $this->assertSame(Rules::DEADLINE_SOON, Rules::deadlines($row, '2026-05-25 10:00:00')['feedback_state']);
        $this->assertSame(Rules::DEADLINE_OVERDUE, Rules::deadlines($row, '2026-06-03 10:00:00')['feedback_state']);
        $row['date_feedback'] = '2026-05-01 10:00:00';
        $this->assertSame(Rules::DEADLINE_DONE, Rules::deadlines($row, '2026-07-01 10:00:00')['feedback_state']);
    }

    public function testPublicDateHasNoTimeOfDay(): void
    {
        $this->assertSame('2026-03-01', Rules::publicDate((int) strtotime('2026-03-01 14:37:12')));
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', Rules::publicDate());
    }

    public function testOverdueOpenReportsComeFirstAndClosedLast(): void
    {
        $now = '2026-03-20 10:00:00';
        $rows = Rules::sortForHandlers([
            ['id' => 1, 'status' => 'closed', 'date_creation' => '2026-01-01 10:00:00'],
            [
                'id' => 2, 'status' => 'acknowledged', 'date_creation' => '2026-03-15 10:00:00',
                'date_acknowledged' => '2026-03-16 10:00:00',
            ],
            ['id' => 3, 'status' => 'received', 'date_creation' => '2026-03-01 10:00:00'],
            ['id' => 4, 'status' => 'received', 'date_creation' => '2026-03-18 10:00:00'],
        ], $now);
        $this->assertSame([3, 2, 4, 1], array_column($rows, 'id'));
    }

    public function testThrottleWindowAndSaltRotation(): void
    {
        $now = '2026-03-01 10:30:00';
        $first = Rules::throttle(null, $now, 2);
        $this->assertSame(['hits' => 1, 'window_start' => $now, 'allowed' => true], $first);
        $second = Rules::throttle($first, '2026-03-01 10:40:00', 2);
        $this->assertTrue($second['allowed']);
        $third = Rules::throttle($second, '2026-03-01 10:50:00', 2);
        $this->assertFalse($third['allowed']);
        // Une heure plus tard : nouvelle fenêtre.
        $this->assertTrue(Rules::throttle($third, '2026-03-01 11:30:00', 2)['allowed']);

        $this->assertTrue(Rules::saltExpired(null, $now));
        $this->assertFalse(Rules::saltExpired('2026-03-01 10:00:00', $now));
        $this->assertTrue(Rules::saltExpired('2026-03-01 09:30:00', $now));
    }

    public function testIpIsNeverPartOfAStoredBucket(): void
    {
        $ip = '203.0.113.42';
        $saltA = bin2hex(random_bytes(32));
        $saltB = bin2hex(random_bytes(32));
        $key = Rules::ipBucket('submit', $ip, $saltA);
        $this->assertStringNotContainsString($ip, $key);
        $this->assertStringNotContainsString($ip, Rules::bucketHash($key));
        $this->assertSame(64, strlen(Rules::bucketHash($key)));
        // Sel différent (fenêtre suivante) : la même adresse ne donne plus le même compteur.
        $this->assertNotSame($key, Rules::ipBucket('submit', $ip, $saltB));
        // Sans le sel, l'empreinte simple de l'adresse ne permet pas de retrouver le compteur.
        $this->assertNotSame(Rules::bucketHash('submit|' . hash('sha256', $ip)), Rules::bucketHash($key));
    }
}
