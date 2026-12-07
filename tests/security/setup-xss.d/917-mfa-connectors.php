<?php

/**
 * Issue #917 : connecteurs MFA Okta et Google Workspace. Fragment inclus par tests/security/setup.php xss
 * (données piégées) : réglages écrits directement, sans la validation des formulaires, pour vérifier
 * l'échappement des blocs de l'onglet Connecteurs et de la page Couverture MFA.
 */

Config::setConfigurationValues('plugin:grcmanager', [
    'mfa_okta_domain'     => mb_substr($canary, 0, 253),
    'mfa_google_admin'    => mb_substr($canary, 0, 255),
    'mfa_google_account'  => mb_substr($canary, 0, 255),
    'mfa_google_customer' => mb_substr($canary, 0, 64),
]);
