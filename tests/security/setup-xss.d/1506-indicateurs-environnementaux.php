<?php

/**
 * Issue #1506 (lot 3) : indicateur environnemental piégé (nom, unité, source des données, commentaire)
 * de l'entité A. Fragment inclus par tests/security/setup.php xss, vérifié par
 * xss-check.d/1506-indicateurs-environnementaux.sh.
 */

$update('environmentalindicators', [
    'name'        => mb_substr($canary, 0, 255),
    'unit'        => mb_substr($canary, 0, 64),
    'data_source' => $canary,
    'comment'     => $canary,
], (int) $ids['environmental_indicator_A']);
