<?php

/**
 * Issue #1810 : référentiel ISO/IEC 20000-1 coché pour la matrice d'accès
 * (access-matrix.d/1810-iso20000.sh) : carte des exigences et preuves tirées de GLPI sur la page
 * des référentiels. Rien n'est créé : les preuves se calculent sur les tickets, problèmes et
 * changements existants du jeu de données. Le fragment se relance sans effet.
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iso20000', true);
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::reset();
