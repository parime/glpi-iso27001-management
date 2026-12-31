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

namespace GlpiPlugin\Grcmanager\Services\Scanner;

use DOMElement;
use XMLReader;

/**
 * Issue #1439 : sortie XML de Nmap (option -oX) : chaque port ouvert d'un hôte actif devient un
 * constat « service exposé », à revoir (attendu ou non) ; les hôtes actifs sans port ouvert servent à
 * clore les constats d'une analyse précédente.
 *
 * Sources officielles suivies :
 * - sortie XML et sa déclaration « <!DOCTYPE nmaprun> » :
 *   https://nmap.org/book/output-formats-xml-output.html
 * - DTD (nmaprun@start, host, status@state up|down|unknown|skipped, address@addr et @addrtype
 *   ipv4|ipv6|mac, hostnames/hostname@name, ports/port@protocol et @portid, state@state,
 *   service@name, @product, @version, runstats/finished@time) : https://nmap.org/book/nmap-dtd.html
 * - états d'un port (open, closed, filtered, unfiltered, open|filtered, closed|filtered) :
 *   https://nmap.org/book/man-port-scanning-basics.html
 *
 * Nmap ne donne pas de gravité : un port ouvert est de niveau faible par convention du plugin
 * (ScannerReports::SCORE_EXPOSURE). Seul l'état « open » est retenu. Issue #2017 : vulnérabilités signalées
 * par les scripts NSE, voir NmapScripts.
 */
final class NmapReport implements ScannerReportParser
{
    public const SCANNER = 'nmap';

    /** Identifiant de test d'un port ouvert. */
    public const TEST_OPEN_PORT = 'open-port';

    public static function scanner(): string
    {
        return self::SCANNER;
    }

    public static function label(): string
    {
        return 'Nmap';
    }

    public static function extensions(): array
    {
        return ['xml'];
    }

    public static function accepts(string $head): bool
    {
        return preg_match('/<nmaprun[\s>]/', $head) === 1;
    }

    public static function parseFile(string $path): array
    {
        return XmlReport::parseFile($path, [self::class, 'read']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function parseString(string $xml): array
    {
        return XmlReport::parseString($xml, [self::class, 'read']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function read(XMLReader $reader): array
    {
        $out = ScannerReports::failure(ScannerReports::ERROR_NONE);
        $index = [];
        $seenRoot = false;
        $start = '';
        $end = '';
        $scripts = new NmapScripts('');
        $ok = @$reader->read();
        while ($ok) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                $ok = @$reader->read();
                continue;
            }
            if (!$seenRoot) {
                if ($reader->localName !== 'nmaprun') {
                    return ScannerReports::failure(ScannerReports::ERROR_INVALID);
                }
                $seenRoot = true;
                $start = self::epoch((string) $reader->getAttribute('start'));
                $scripts = new NmapScripts((string) $reader->getAttribute('args'));
                $ok = @$reader->read();
                continue;
            }
            if ($reader->localName === 'host' && $reader->depth === 1) {
                $node = XmlReport::expand($reader);
                if ($node !== null) {
                    self::host($node, $out, $index, $scripts);
                }
                $ok = @$reader->next();
                continue;
            }
            if ($reader->localName === 'finished') {
                $end = self::epoch((string) $reader->getAttribute('time'));
            }
            $ok = @$reader->read();
        }
        if (!$seenRoot || $out['hosts'] === []) {
            return ScannerReports::failure(ScannerReports::ERROR_INVALID);
        }
        $out['report']['scan_start'] = $start !== '' ? $start : $end;
        $out['report']['scan_end'] = $end;

        return PentestReports::finish($out);
    }

    /**
     * @param array<string, mixed> $out
     * @param array<string, int>   $index
     */
    private static function host(DOMElement $node, array &$out, array &$index, NmapScripts $scripts): void
    {
        $status = XmlReport::child($node, 'status');
        if ($status === null || $status->getAttribute('state') !== 'up') {
            return;
        }
        $addresses = [];
        foreach (XmlReport::children($node, 'address') as $address) {
            $type = $address->getAttribute('addrtype') ?: 'ipv4';
            $addresses[$type] ??= ScannerReports::normalizeHost(ScannerReports::text($address->getAttribute('addr')));
        }
        $hostname = '';
        $names = XmlReport::child($node, 'hostnames');
        foreach ($names === null ? [] : XmlReport::children($names, 'hostname') as $name) {
            $hostname = ScannerReports::normalizeHost(ScannerReports::text($name->getAttribute('name')));
            if ($hostname !== '') {
                break;
            }
        }
        $host = $addresses['ipv4'] ?? ($addresses['ipv6'] ?? $hostname);
        if ($host === '') {
            return;
        }
        if (($out['hosts'][$host] ?? '') === '') {
            $out['hosts'][$host] = $hostname;
        }
        $hostScripts = XmlReport::child($node, 'hostscript');
        if ($hostScripts !== null) {
            $scripts->read($hostScripts, ['host' => $host, 'hostname' => $hostname, 'port' => ''], $out, $index);
        }
        $ports = XmlReport::child($node, 'ports');
        foreach ($ports === null ? [] : XmlReport::children($ports, 'port') as $port) {
            $number = ScannerReports::port($port->getAttribute('portid'), $port->getAttribute('protocol'));
            $scripts->read($port, ['host' => $host, 'hostname' => $hostname, 'port' => $number], $out, $index);
            $state = XmlReport::child($port, 'state');
            if ($state === null || $state->getAttribute('state') !== 'open') {
                $out['skipped']++;
                continue;
            }
            $service = XmlReport::child($port, 'service');
            $label = $service === null ? '' : trim(implode(' ', array_filter([
                $service->getAttribute('name'),
                $service->getAttribute('product'),
                $service->getAttribute('version'),
            ])));
            $score = ScannerReports::LEVEL_FLOOR[ScannerReports::SEVERITY_LOW];
            PentestReports::add($out, $index, [
                'host'         => $host,
                'hostname'     => $hostname,
                'port'         => $number,
                'test_id'      => self::TEST_OPEN_PORT,
                'name'         => ScannerReports::text($label !== '' ? $label : '?'),
                'severity'     => $score,
                'score_source' => ScannerReports::SCORE_EXPOSURE,
            ], self::SCANNER);
        }
    }

    /**
     * Date d'un temps Unix de Nmap, au format de la base, '' si illisible.
     */
    private static function epoch(string $value): string
    {
        $value = trim($value);

        return ctype_digit($value) ? ScannerReports::date('@' . $value) : '';
    }
}
