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

/**
 * Processus d'un essai simultané (ParallelIntegrationTestCase) : démarre GLPI, signale qu'il est prêt,
 * attend le départ commun, exécute un scénario et écrit son résultat en JSON.
 *
 * Arguments : dossier de synchronisation, numéro du processus, scénario, paramètres en JSON.
 */

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\SupplierEvaluationLink;
use GlpiPlugin\Grcmanager\SupplierReport;
use GlpiPlugin\Grcmanager\WhistleblowChannel;
use GlpiPlugin\Grcmanager\WhistleblowReport;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

[, $directory, $number, $scenario, $json] = $argv;

require dirname(__DIR__, 2) . '/integration-bootstrap.php';

global $DB;
$_SESSION['glpiactiveprofile'] = ['id' => 4, 'interface' => 'central'];
foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['profiles_id' => 4]]) as $right) {
    $_SESSION['glpiactiveprofile'][$right['name']] = (int) $right['rights'];
}
$_SESSION['glpiactiveprofile'][WhistleblowReport::RIGHTNAME] = READ | UPDATE | PURGE;
$_SESSION['glpiactive_entity'] = 0;
$_SESSION['glpiactiveentities'] = [0];
$_SESSION['glpiactiveentities_string'] = "'0'";
$_SESSION['glpiID'] = 2;
$_SESSION['glpiname'] = 'glpi';

$input = json_decode((string) $json, true, 16, JSON_THROW_ON_ERROR);
$scenarios = [
    'supplier-report' => static fn (): mixed => SupplierReport::decide((int) $input['id'], 'risk_created', '')['error'],
    'whistleblow-risk' => static function () use ($input): int {
        $report = WhistleblowReport::loadFor((int) $input['id'], UPDATE);

        return $report === null ? 0 : $report->createRisk($input['name'], 'PHPUnit', 'process');
    },
    'throttle' => static function () use ($input): int {
        $allowed = 0;
        for ($i = 0; $i < (int) $input['hits']; $i++) {
            $allowed += SupplierEvaluationLink::hit($input['key'], (int) $input['limit']) ? 1 : 0;
        }

        return $allowed;
    },
    'salt' => static function (): string {
        $salt = WhistleblowChannel::currentSalt();
        WhistleblowChannel::hit('phpunit-parallel', 1000);

        return $salt;
    },
    'audit' => static function () use ($input, $number): int {
        $written = 0;
        for ($i = 0; $i < (int) $input['entries']; $i++) {
            $written += AuditLog::record($input['action'], '', 0, 0, 'success', ['n' => "$number-$i"]) ? 1 : 0;
        }

        return $written;
    },
];

file_put_contents("$directory/ready-$number", '1');
$end = microtime(true) + 90;
while (!is_file("$directory/go")) {
    if (microtime(true) > $end) {
        exit(2);
    }
    usleep(500);
    clearstatcache();
}
echo json_encode(['result' => $scenarios[$scenario]()], JSON_THROW_ON_ERROR);
