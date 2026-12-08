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

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Grcmanager\AuditorAccess;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\ServiceStatusSubscription;

// Issue #1398 : « Mes abonnements aux services ». Toute personne connectée, interface simplifiée
// comprise et sans droit sur le plugin, s'abonne aux services affichés de ses entités et s'en
// désabonne. Elle n'écrit que sa propre préférence (pas celle d'un autre : l'utilisateur est celui de
// la session). S'abonner à un service qu'elle ne voit pas est refusé (403). Jeton CSRF contrôlé par GLPI.
Session::checkLoginUser();
$usersId = (int) Session::getLoginUserID();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $processId = (int) ($_POST['processes_id'] ?? 0);
    if (isset($_POST['subscribe'])) {
        if (!ServiceStatusSubscription::canSubscribe($processId)) {
            throw new AccessDeniedHttpException();
        }
        $done = ServiceStatusSubscription::subscribe($usersId, $processId);
        $message = __('You will receive an e-mail at each change of state of this service.', 'grcmanager');
    } elseif (isset($_POST['unsubscribe'])) {
        $done = ServiceStatusSubscription::unsubscribe($usersId, $processId);
        $message = __('You will no longer receive e-mails about this service.', 'grcmanager');
    } else {
        throw new BadRequestHttpException();
    }
    if ($done) {
        Session::addMessageAfterRedirect(htmlescape($message));
    }
    Html::back();
}

AuditorAccess::header(__('My service subscriptions', 'grcmanager'), ServiceStatusSubscription::getPageURL());
PageHelp::show('servicestatus.subscriptions');
ServiceStatusSubscription::showMine($usersId);
AuditorAccess::footer();
