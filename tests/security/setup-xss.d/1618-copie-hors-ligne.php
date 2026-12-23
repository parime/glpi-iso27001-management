<?php

/**
 * Issue #1618 : copies hors ligne des sauvegardes. Fragment inclus par tests/security/setup.php xss (données piégées).
 */

use GlpiPlugin\Grcmanager\Install\BackupCoverageTables;

// Copie hors ligne et travail piégés (page de la couverture des sauvegardes, badge « Copie hors ligne »).
$DB->update(BackupCoverageTables::HOSTS, [
    'host' => mb_substr($canary, 0, 255), 'job' => mb_substr($canary, 0, 255),
], ['host' => 'Copie hors ligne securite A']);
