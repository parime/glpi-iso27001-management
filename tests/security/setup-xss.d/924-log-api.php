<?php

/**
 * Issue #924 : lecture par API des plateformes de journaux. Fragment inclus par tests/security/setup.php
 * xss (données piégées) : hôte lu et réglages écrits directement, sans la validation des formulaires,
 * pour vérifier l'échappement de la page Couverture de la journalisation et de l'onglet Connecteurs.
 */

use GlpiPlugin\Grcmanager\Install\LogCoverageTables;

$DB->update(LogCoverageTables::HOSTS, ['host' => mb_substr($canary, 0, 255)], [
    'host' => 'Hote journaux API securite A',
]);
Config::setConfigurationValues('plugin:grcmanager', [
    'logapi_elastic_username' => mb_substr($canary, 0, 255),
    'logapi_last_read'        => json_encode(['graylog' => [
        'date' => date('Y-m-d H:i:s'), 'error' => mb_substr($canary, 0, 64), 'hosts' => 0, 'entity' => 0,
    ]]),
]);
