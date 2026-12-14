<?php

/**
 * Issue #1398 : abonnements à l'état des services (désactivés par défaut), activés ici pour la
 * matrice d'accès et le contrôle XSS. Aucune ligne d'abonnement : la matrice s'abonne puis se
 * désabonne elle-même. Fragment inclus par tests/security/setup.php (jeu de données).
 */

\Config::setConfigurationValues('plugin:grcmanager', ['service_status_subscriptions' => '1']);
