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

use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\BadRequestHttpException;
use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Grcmanager\AuditorAccess;
use GlpiPlugin\Grcmanager\CrisisAlert;
use GlpiPlugin\Grcmanager\CrisisMessageRecipient;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\PageHelp;

// Issue #1897 : alerte de crise. Session GLPI obligatoire. Trois usages :
// - répondre à une alerte : la personne appelée, pour elle seule, sans droit sur le plugin ;
// - préparer et lancer une alerte depuis une cellule de crise ou un plan (CrisisAlert::canManage()) ;
// - suivre, appeler un suppléant, terminer (canRead() / canManage()).
// Ouvrir une adresse n'enregistre jamais de réponse : seulement un envoi de formulaire (jeton CSRF de GLPI).
Session::checkLoginUser();

$id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['launch'])) {
        $source = CrisisAlert::sourceOf((string) ($_POST['itemtype'] ?? ''), (int) ($_POST['items_id'] ?? 0));
        if (!CrisisAlert::isEnabled() || $source === null || !CrisisAlert::canManage($source)) {
            throw new AccessDeniedHttpException();
        }
        $result = CrisisAlert::launch($source, $_POST);
        if (is_string($result)) {
            Session::addMessageAfterRedirect(htmlescape($result), false, ERROR);
            Html::back();
        }
        Session::addMessageAfterRedirect(htmlescape(__('Crisis alert launched.', 'grcmanager')));
        Html::redirect(CrisisAlert::getPageURL() . '?id=' . $result);
    }
    $alert = new CrisisAlert();
    if (!$alert->getFromDB($id)) {
        throw new NotFoundHttpException();
    }
    if (isset($_POST['answer'])) {
        if (!$alert->isAddressedTo((int) Session::getLoginUserID())) {
            throw new AccessDeniedHttpException();
        }
        if ($alert->answer((string) $_POST['answer'])) {
            Session::addMessageAfterRedirect(htmlescape(__('Your answer is recorded.', 'grcmanager')));
        } else {
            Session::addMessageAfterRedirect(
                htmlescape(__('Your answer could not be recorded: the alert may be over.', 'grcmanager')),
                false,
                ERROR
            );
        }
        Html::redirect($alert->getPageURLWithID());
    }
    if (!$alert->isManageable()) {
        throw new AccessDeniedHttpException();
    }
    if (isset($_POST['call_next'])) {
        $called = $alert->callNext((int) $_POST['call_next']);
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            _n('%d person called.', '%d people called.', $called, 'grcmanager'),
            $called
        )), false, $called > 0 ? INFO : WARNING);
        Html::redirect($alert->getPageURLWithID());
    }
    if (isset($_POST['stop'])) {
        if ($alert->stop()) {
            Session::addMessageAfterRedirect(htmlescape(__('Alert ended: nobody else will be called.', 'grcmanager')));
        }
        Html::redirect($alert->getPageURLWithID());
    }
    throw new BadRequestHttpException();
}

// Rubrique « Crise et continuité » pour qui suit ou prépare, « Mon espace GRC » pour qui répond.
$section = null;
if ($id > 0) {
    $alert = new CrisisAlert();
    if (!$alert->getFromDB($id)) {
        throw new NotFoundHttpException();
    }
    if (!$alert->isAddressedTo((int) Session::getLoginUserID()) && !$alert->isReadable()) {
        throw new AccessDeniedHttpException();
    }
    $template = '@grcmanager/crisis_alert_page.html.twig';
    $data = $alert->pageData();
    $section = $data['tracking'] !== null ? (string) $alert->fields['itemtype'] : null;
} elseif (isset($_GET['itemtype'])) {
    $source = CrisisAlert::sourceOf((string) $_GET['itemtype'], (int) ($_GET['items_id'] ?? 0));
    if (!CrisisAlert::isEnabled() || $source === null || !CrisisAlert::canManage($source)) {
        throw new AccessDeniedHttpException();
    }
    $template = '@grcmanager/crisis_alert_prepare.html.twig';
    $section = $source::class;
    $data = CrisisAlert::prepareData($source, (int) ($_GET[CrisisMessageRecipient::TEMPLATE_FK] ?? 0));
} else {
    $template = '@grcmanager/crisis_alert_mine.html.twig';
    $data = ['alerts' => CrisisAlert::forUser((int) Session::getLoginUserID(), false)];
}

if ($section !== null) {
    Menu::header($section, CrisisAlert::getTypeName(1), CrisisAlert::getPageURL());
} else {
    AuditorAccess::header(CrisisAlert::getTypeName(1), CrisisAlert::getPageURL());
}
PageHelp::show('crisisalert');
TemplateRenderer::getInstance()->display($template, $data);
if ($section !== null) {
    Html::footer();
} else {
    AuditorAccess::footer();
}
