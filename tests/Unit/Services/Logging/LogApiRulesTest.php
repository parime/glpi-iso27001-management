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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Logging;

use GlpiPlugin\Grcmanager\Services\Logging\LogApiRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #924 : contrôle des réglages saisis et lecture des dates des plateformes de journaux.
 */
final class LogApiRulesTest extends TestCase
{
    public function testBaseUrl(): void
    {
        $this->assertSame(
            'https://graylog.example.test:9000',
            Rules::normalizeBaseUrl('https://graylog.example.test:9000/api/')
        );
        $this->assertSame(
            'https://splunk.example.test:8089',
            Rules::normalizeBaseUrl('https://splunk.example.test:8089/services')
        );
        $this->assertSame('https://192.0.2.5/logs', Rules::normalizeBaseUrl('https://192.0.2.5/logs/'));
        $this->assertNull(Rules::normalizeBaseUrl('http://graylog.example.test'), 'http seulement si autorisé.');
        $this->assertSame('http://graylog.example.test', Rules::normalizeBaseUrl('http://graylog.example.test', true));
        $this->assertNull(Rules::normalizeBaseUrl('https://user:pw@graylog.example.test'));
        $this->assertNull(Rules::normalizeBaseUrl('https://graylog.example.test/?x=1'));
        $this->assertNull(Rules::normalizeBaseUrl('ftp://graylog.example.test'));
        $this->assertNull(Rules::normalizeBaseUrl('https://graylog.example.test/../admin'));
    }

    public function testIndexAndFields(): void
    {
        $this->assertSame('logs-*,filebeat-*', Rules::normalizeIndex(' Logs-*, filebeat-* logs-*'));
        $this->assertNull(Rules::normalizeIndex('_all'));
        $this->assertNull(Rules::normalizeIndex('logs/_doc'));
        $this->assertNull(Rules::normalizeIndex(''));
        $this->assertSame('host.name', Rules::normalizeField(' host.name '));
        $this->assertSame('@timestamp', Rules::normalizeField('@timestamp'));
        $this->assertNull(Rules::normalizeField('host name'));
        $this->assertNull(Rules::normalizeField('"host"'));
        $this->assertSame('main os_*', Rules::normalizeSplunkIndex('main, os_* main'));
        $this->assertNull(Rules::normalizeSplunkIndex('main | delete'));
        $this->assertSame(30, Rules::normalizeLookback('x'));
        $this->assertSame(365, Rules::normalizeLookback('9999'));
        $this->assertSame(1, Rules::normalizeLookback('0'));
    }

    public function testDates(): void
    {
        $this->assertSame('2025-12-01 10:00:00', Rules::toDateTime(1764583200, 'UTC'));
        $this->assertSame('2025-12-01 10:00:00', Rules::toDateTime('1764583200', 'UTC'));
        $this->assertSame('2025-12-01 10:00:00', Rules::toDateTime(1764583200000.0, 'UTC'), 'Millisecondes.');
        $this->assertSame('2025-12-01 10:00:00', Rules::toDateTime('2025-12-01T10:00:00.000Z', 'UTC'));
        $this->assertSame('2025-12-01 11:00:00', Rules::toDateTime('2025-12-01T10:00:00Z', 'Europe/Paris'));
        $this->assertNull(Rules::toDateTime(null));
        $this->assertNull(Rules::toDateTime(''));
        $this->assertNull(Rules::toDateTime('hier'));
        $this->assertNull(Rules::toDateTime(0));
        $this->assertNull(Rules::toDateTime(['x']));
    }

    public function testHostsAreMergedOnTheLatestEvent(): void
    {
        $merged = Rules::merge([
            ['host' => 'SRV-WEB01', 'ip' => '', 'last_event' => '2025-12-01 10:00:00'],
            ['host' => 'srv-web01', 'ip' => '', 'last_event' => '2025-12-02 10:00:00'],
            ['host' => 'srv-db01', 'ip' => '', 'last_event' => null],
        ]);
        $this->assertCount(2, $merged);
        $this->assertSame('2025-12-02 10:00:00', $merged[0]['last_event']);
        $this->assertNull(Rules::host('  ', 1764583200));
        $this->assertSame('192.0.2.30', Rules::host('192.0.2.30', null)['ip'] ?? null);
    }

    public function testSplunkSearchId(): void
    {
        $this->assertSame('1764583200.924', Rules::parseSplunkSid('<response><sid>1764583200.924</sid></response>'));
        $this->assertNull(Rules::parseSplunkSid('<response><sid>../../etc</sid></response>'));
        $this->assertNull(Rules::parseSplunkSid('<response/>'));
    }
}
