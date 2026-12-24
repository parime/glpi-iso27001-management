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

use GlpiPlugin\Grcmanager\Services\MailDomain\SystemDnsReader;

/**
 * Issue #855 (couverture) : question DS de DNSSEC posée par SystemDnsReader à un serveur DNS simulé
 * sur la boucle locale (127.0.0.7, port 53), qui répond d'après une table fixe : zone signée, non
 * signée, nom inexistant, échec du serveur, réponse illisible. Choix du serveur : réglage du module,
 * sinon le premier « nameserver » d'un fichier resolv.conf fictif. Aucun appel au DNS public.
 */
final class SystemDnsReaderTest extends GrcmanagerIntegrationTestCase
{
    use LocalNetworkServer;

    private const SERVER = '127.0.0.7';

    /** Réponses du serveur simulé : nombre d'enregistrements DS, « nx », « servfail » ou « garbage ». */
    private const ZONES = [
        'fr'          => 1,
        'signed.fr'   => 2,
        'unsigned.fr' => 0,
        'missing.fr'  => 'nx',
        'broken.fr'   => 'servfail',
        'com'         => 0,
        'other.com'   => 1,
        'org'         => 'garbage',
    ];

    /** Serveur DNS minimal (UDP) : copie la question, ajoute N enregistrements DS de 4 octets. */
    private const DNS_SERVER = <<<'PHP'
        $socket = @stream_socket_server('udp://' . $argv[1] . ':53', $errno, $error, STREAM_SERVER_BIND);
        if ($socket === false) {
            echo 'bind ' . $error . "\n";
            exit(1);
        }
        echo "ready\n";
        $zones = json_decode($argv[2], true);
        while (true) {
            $packet = stream_socket_recvfrom($socket, 4096, 0, $peer);
            if (!is_string($packet) || strlen($packet) < 12) {
                continue;
            }
            $offset = 12;
            $labels = [];
            while ($offset < strlen($packet) && ($length = ord($packet[$offset])) > 0) {
                $labels[] = substr($packet, $offset + 1, $length);
                $offset += $length + 1;
            }
            $question = substr($packet, 12, $offset + 5 - 12);
            $answer = $zones[strtolower(implode('.', $labels))] ?? 'nx';
            if ($answer === 'garbage') {
                stream_socket_sendto($socket, substr($packet, 0, 2) . 'xx', 0, $peer);
                continue;
            }
            $rcode = $answer === 'nx' ? 3 : ($answer === 'servfail' ? 2 : 0);
            $count = is_int($answer) ? $answer : 0;
            $response = substr($packet, 0, 2) . pack('nnnnn', 0x8180 | $rcode, 1, $count, 0, 0) . $question;
            for ($i = 0; $i < $count; $i++) {
                $response .= pack('nnnNn', 0xC00C, 43, 1, 300, 4) . "\x00\x01\x08\x02";
            }
            stream_socket_sendto($socket, $response, 0, $peer);
        }
        PHP;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->startLocalServer(self::DNS_SERVER, [self::SERVER, (string) json_encode(self::ZONES)]);
    }

    protected function tearDown(): void
    {
        $this->stopLocalServers();
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function resolvConf(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'grcdns');
        $this->files[] = $path;
        file_put_contents($path, $content);

        return $path;
    }

    public function testDsAnswerOfTheConfiguredServer(): void
    {
        $reader = new SystemDnsReader(self::SERVER, '/chemin/absent/resolv.conf');

        $this->assertTrue($reader->hasDs('signed.fr'), 'Zone de premier niveau signée, DS présent.');
        $this->assertTrue($reader->hasDs('signed.fr.'), 'Point final ignoré.');
        $this->assertTrue($reader->hasDs('fr'), 'Zone de premier niveau demandée seule.');
        $this->assertFalse($reader->hasDs('unsigned.fr'), 'Réponse sans DS : non signé.');
        $this->assertFalse($reader->hasDs('missing.fr'), 'Nom inexistant : non signé.');
        $this->assertNull($reader->hasDs('broken.fr'), 'Échec du serveur : inconnu.');
        $this->assertNull($reader->hasDs('other.com'), 'Zone .com sans DS relayé : inconnu.');
        $this->assertNull($reader->hasDs('example.org'), 'Réponse illisible : inconnu.');
    }

    public function testServerReadFromResolvConfWhenNoneIsChosen(): void
    {
        $conf = $this->resolvConf("# fichier fictif\nsearch example.test\nnameserver pas-une-ip\nnameserver "
            . self::SERVER . "\nnameserver 192.0.2.53\n");
        $reader = new SystemDnsReader('', $conf);
        $this->assertTrue($reader->hasDs('signed.fr'));
        $this->assertFalse($reader->hasDs('unsigned.fr'));

        // Ni réglage ni serveur lisible : la question n'est pas posée.
        $this->assertNull((new SystemDnsReader('', '/chemin/absent/resolv.conf'))->hasDs('signed.fr'));
        $empty = $this->resolvConf("search example.test\nnameserver pas-une-ip\n");
        $this->assertNull((new SystemDnsReader('nom-de-serveur', $empty))->hasDs('signed.fr'));
    }
}
