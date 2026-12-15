<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

/**
 * Issue #1600 : droit des modèles de messages de crise, repris du droit commun pour chaque profil
 * du jeu (gestionnaire, lecteur...), comme à la mise à jour. Profil « Securite ISO - modeles de crise
 * seuls » (compte iso-modeles-crise, entité A) : ce seul droit. Lu par
 * access-matrix.d/1600-modeles-crise.sh.
 */

use GlpiPlugin\Grcmanager\SectionRights;

$crisisTemplatesOnly = (require __DIR__ . '/../section-only-profile.php')(
    SectionRights::CRISIS_TEMPLATE,
    'Securite ISO - modeles de crise seuls',
    'iso-modeles-crise',
    $a,
    $profileId,
    $userId,
    $ids['menu_pages'] ?? []
);
$ids['user_crisis_templates_only'] = $crisisTemplatesOnly['user'];
$ids['crisis_templates_rights_pages'] = $crisisTemplatesOnly['pages'];
