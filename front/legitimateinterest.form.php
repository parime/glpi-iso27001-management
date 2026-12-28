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

use GlpiPlugin\Grcmanager\LegitimateInterest;
use GlpiPlugin\Grcmanager\ProcessingActivity;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(LegitimateInterest::class);

// Issue #1898 : analyse d'intérêt légitime d'une fiche du registre des traitements. Droits et entité de
// la fiche (check() du cœur) ; le jeton CSRF est contrôlé par GLPI sur tout POST.
Session::checkRight(LegitimateInterest::RIGHTNAME, UPDATE);

$activityId = (int) ($_POST[LegitimateInterest::ACTIVITY_FK] ?? 0);
$activity = new ProcessingActivity();
$activity->check($activityId, UPDATE);

if (isset($_POST['save'])) {
    LegitimateInterest::saveForm($activityId, $_POST);
} else {
    $assessment = LegitimateInterest::forActivity($activityId);
    if ($assessment === null) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    if (isset($_POST['approve'])) {
        $assessment->approve();
    } elseif (isset($_POST['reopen'])) {
        $assessment->reopen();
    }
}

Html::back();
