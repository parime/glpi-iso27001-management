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

/**
 * Petits serveurs simulés sur une adresse de boucle locale (127.0.0.0/8), lancés dans un processus
 * PHP à part : aucun appel à Internet ni au DNS public. Le test est sauté si le port ne peut pas être
 * ouvert (droits, port déjà pris).
 */
trait LocalNetworkServer
{
    /** @var list<resource> */
    private array $servers = [];

    /**
     * Lance $code (script PHP, arguments dans $argv) et attend sa ligne « ready ».
     *
     * @param list<string> $arguments
     */
    private function startLocalServer(string $code, array $arguments): void
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open indisponible.');
        }
        $command = array_merge([PHP_BINARY, '-r', $code, '--'], $arguments);
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            self::markTestSkipped('Serveur local non lancé.');
        }
        $this->servers[] = $process;
        $line = trim((string) fgets($pipes[1]));
        if ($line !== 'ready') {
            self::markTestSkipped('Serveur local indisponible : ' . $line);
        }
    }

    private function stopLocalServers(): void
    {
        foreach ($this->servers as $process) {
            proc_terminate($process);
            proc_close($process);
        }
        $this->servers = [];
    }
}
