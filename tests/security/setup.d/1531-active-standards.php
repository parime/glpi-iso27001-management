<?php

/**
 * Issue #1531 : normes actives du jeu de données. Fragment inclus par tests/security/setup.php.
 *
 * Une installation neuve n'active que le SMSI ; le jeu de données utilise aussi le RGPD (registre
 * des traitements, demandes, violations) : les deux normes sont actives, comme sur une installation
 * mise à jour qui utilise le registre.
 */

\Config::setConfigurationValues('plugin:grcmanager', [
    'active_standards' => json_encode(['iso27001', 'gdpr']),
]);
