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

use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\AccessReviewContainerAccount;

// Issue #1269 : comptes des plateformes de conteneurs (Portainer, Kubernetes) dans une campagne de revue
// des accès. Voir : revue des accès ; agir : mise à jour de CETTE
// campagne (vérifiée sur la campagne, donc sur son entité). Jeton CSRF vérifié par GLPI.
if (!AccessReviewContainerAccount::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

if (isset($_POST['snapshot'])) {
    $campaign = new AccessReview();
    $campaign->check((int) ($_POST['campaign_id'] ?? 0), UPDATE);
    $count = AccessReviewContainerAccount::snapshot($campaign);
    Session::addMessageAfterRedirect(htmlescape(
        sprintf(__('%d account(s) of the container platforms added to the campaign.', 'grcmanager'), $count)
    ), false, $count > 0 ? INFO : WARNING);
    Html::back();
}

if (isset($_POST['decide'])) {
    $lineId = (int) ($_POST['line_id'] ?? 0);
    (new AccessReview())->check(AccessReviewContainerAccount::campaignOf($lineId), UPDATE);
    $error = AccessReviewContainerAccount::decide(
        $lineId,
        (string) $_POST['decide'],
        (string) ($_POST['comment'] ?? ''),
        (int) Session::getLoginUserID()
    );
    if ($error !== '') {
        Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
    }
    Html::back();
}

// Issue #1114 : sans action (ouverture directe), pas d'écran : requête invalide, au lieu d'un renvoi
// vers la liste des campagnes.
throw new \Glpi\Exception\Http\BadRequestHttpException();
