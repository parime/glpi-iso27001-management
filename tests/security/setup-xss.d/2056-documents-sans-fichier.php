<?php

/**
 * Issue #2056 : nom piégé d'un document absent et d'un lien web, et adresse piégée (jamais retenue : elle
 * n'est pas en http). Fragment inclus par tests/security/setup.php (jeu XSS).
 */

foreach (['policy_link_document', 'policy_missing_document'] as $key) {
    $DB->update('glpi_documents', ['name' => $canary], ['id' => (int) $ids[$key]]);
}
$DB->update('glpi_documents', ['link' => 'javascript:' . $canary], ['id' => (int) $ids['policy_missing_document']]);
