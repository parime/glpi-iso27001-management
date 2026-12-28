<?php

/**
 * Issue #1875 : réponse CAIQ et question importée piégées. Fragment inclus par tests/security/setup.php
 * xss, vérifié par xss-check.d/1875-csa-ccm.sh.
 */

$update('ccmanswers', [
    'implementation' => $canary, 'customer_duties' => $canary, 'comment' => $canary,
], (int) $ids['ccm_A']);
$update('customframeworks', ['name' => $canary, 'version' => $canary], (int) $ids['ccm_framework']);
$DB->update(
    'glpi_plugin_grcmanager_customrequirements',
    ['title' => $canary, 'theme' => $canary, 'description' => $canary],
    ['plugin_grcmanager_customframeworks_id' => (int) $ids['ccm_framework']]
);
