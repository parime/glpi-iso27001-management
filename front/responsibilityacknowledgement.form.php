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
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\ResponsibilityAcknowledgement;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;

/**
 * Issue #1414 : prise de connaissance des responsabilités de la matrice.
 * - « acknowledge » : la personne confirme pour elle-même, sans droit sur le plugin
 *   (acknowledge() ne lit que ses propres affectations, et refuse si elles ont changé depuis
 *   l'affichage) ;
 * - « remind » : relance des personnes en attente des entités de la session, droit de modifier la
 *   matrice.
 * Le jeton CSRF est contrôlé par GLPI sur tout POST ; sans action, retour à « Mon espace GRC ».
 */
Session::checkLoginUser();

if (isset($_POST['acknowledge'])) {
    if (empty($_POST['confirm_read'])) {
        Session::addMessageAfterRedirect(
            __('Tick the box to confirm that you have read your responsibilities.', 'grcmanager'),
            false,
            ERROR
        );
        Html::redirect(ResponsibilityAcknowledgement::getMineURL());
    }
    $error = ResponsibilityAcknowledgement::acknowledge(
        (int) Session::getLoginUserID(),
        (string) ($_POST['fingerprint'] ?? '')
    );
    if ($error === '') {
        MySpace::forgetCount();
        Session::addMessageAfterRedirect(__('Thank you: your acknowledgement has been recorded.', 'grcmanager'));
    } else {
        Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
    }
    Html::redirect(ResponsibilityAcknowledgement::getMineURL());
}

if (isset($_POST['remind'])) {
    if (!Session::haveRight(ResponsibilityActivity::$rightname, UPDATE)) {
        throw new AccessDeniedHttpException();
    }
    $count = ResponsibilityAcknowledgement::sendReminders();
    if ($count < 0) {
        Session::addMessageAfterRedirect(
            __(
                'The reminder notification is disabled: an administrator must enable it in Setup > Notifications.',
                'grcmanager'
            ),
            false,
            ERROR
        );
    } else {
        Session::addMessageAfterRedirect(sprintf(__('%d reminder(s) sent.', 'grcmanager'), $count));
    }
    Html::redirect(ResponsibilityActivity::getSearchURL() . '#grc-responsibility-acknowledgement');
}

Html::redirect(ResponsibilityAcknowledgement::getMineURL());
