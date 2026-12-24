<?php

/**
 * Issue #1813 : référentiel SecNumCloud (ANSSI) activé, vu du prestataire : sa carte, son réglage de
 * perspective et ses badges sur les mesures sont parcourus par les tests de sécurité. Fragment inclus
 * par tests/security/setup.php ; rejouable.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('secnumcloud', true);
\GlpiPlugin\Grcmanager\Services\Control\SecNumCloudConfig::save('provider');
