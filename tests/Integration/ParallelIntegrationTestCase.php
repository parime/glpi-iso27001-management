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
 * Essais avec de vrais processus simultanés (tests/fixtures/concurrency/worker.php), chacun avec sa
 * connexion à la base. Les données doivent être visibles des autres connexions : pas de transaction de
 * test ici, chaque test supprime ce qu'il crée (sauf ses entrées du journal d'audit, jamais supprimées).
 */
abstract class ParallelIntegrationTestCase extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        global $DB;

        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open indisponible.');
        }
        parent::setUp();
        $DB->commit();
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->beginTransaction();
        parent::tearDown();
    }

    /**
     * Lance $count processus, les fait partir ensemble et rend leurs résultats.
     *
     * @param array<string, mixed> $input
     * @return list<mixed>
     */
    protected function parallel(int $count, string $scenario, array $input): array
    {
        $directory = sys_get_temp_dir() . '/grcmanager-parallel-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        $processes = [];
        $pipes = [];
        try {
            for ($i = 0; $i < $count; $i++) {
                $process = proc_open([
                    PHP_BINARY, dirname(__DIR__) . '/fixtures/concurrency/worker.php',
                    $directory, (string) $i, $scenario, (string) json_encode($input),
                ], [1 => ['file', "$directory/out-$i", 'w'], 2 => ['file', "$directory/err-$i", 'w']], $pipes);
                $this->assertIsResource($process);
                $processes[$i] = $process;
            }
            $end = microtime(true) + 80;
            while (count(glob("$directory/ready-*") ?: []) < $count && microtime(true) < $end) {
                usleep(20000);
            }
            file_put_contents("$directory/go", '1');
            $results = [];
            foreach ($processes as $i => $process) {
                proc_close($process);
                $output = (string) file_get_contents("$directory/out-$i");
                $decoded = json_decode(substr($output, (int) strrpos($output, '{"result"')), true);
                $error = (string) file_get_contents("$directory/err-$i");
                $this->assertIsArray($decoded, "Processus $i : " . mb_substr($output . $error, 0, 2000));
                $results[] = $decoded['result'];
            }

            return $results;
        } finally {
            array_map('unlink', glob("$directory/*") ?: []);
            rmdir($directory);
        }
    }
}
