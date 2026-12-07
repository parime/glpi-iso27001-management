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
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\TrustCenter;
use GlpiPlugin\Grcmanager\TrustCenterItem;
use GlpiPlugin\Grcmanager\TrustCenterToken;

// Issue #874 : page de confiance, côté GLPI (GRC > Organisation du SMSI, onglet « Page de
// confiance ») : choix des éléments publiés, liens d'accès accordés et révoqués, consultations.
// Lecture avec le droit général du plugin, dans les entités de la session ; chaque envoi exige le
// droit de modifier et passe par check() (entité de l'objet). Jeton CSRF contrôlé par GLPI.
Session::checkRight(TrustCenter::RIGHTNAME, READ);

$back = TrustCenter::getSearchURL();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Session::checkRight(TrustCenter::RIGHTNAME, UPDATE);
    $item = new TrustCenterItem();
    $token = new TrustCenterToken();
    $id = (int) ($_POST['id'] ?? 0);
    if (isset($_POST['add_item'])) {
        $input = [
            'entities_id'     => Session::getActiveEntity(),
            'kind'            => $_POST['kind'] ?? '',
            'name'            => $_POST['name'] ?? '',
            'description'     => $_POST['description'] ?? '',
            'audience'        => $_POST['audience'] ?? '',
            'items_id'        => $_POST['items_id'] ?? 0,
            'documents_id'    => $_POST['documents_id'] ?? 0,
            'issuer'          => $_POST['issuer'] ?? '',
            'date_expiration' => $_POST['date_expiration'] ?? '',
        ];
        $item->check(-1, CREATE, $input);
        if ($item->add($input)) {
            Session::addMessageAfterRedirect(htmlescape(
                __('Element added. It is not published yet: check it, then publish it.', 'grcmanager')
            ));
        }
    } elseif (isset($_POST['publish']) || isset($_POST['unpublish'])) {
        $item->check($id, UPDATE);
        $item->update(['id' => $id, 'is_published' => isset($_POST['publish']) ? 1 : 0]);
    } elseif (isset($_POST['set_audience'])) {
        $item->check($id, UPDATE);
        $item->update(['id' => $id, 'audience' => $_POST['audience'] ?? '']);
    } elseif (isset($_POST['purge_item'])) {
        $item->check($id, PURGE);
        $item->delete(['id' => $id], true);
    } elseif (isset($_POST['grant_token'])) {
        $input = [
            'entities_id'   => Session::getActiveEntity(),
            'name'          => $_POST['name'] ?? '',
            'nda_reference' => $_POST['nda_reference'] ?? '',
            'days'          => $_POST['days'] ?? null,
        ];
        $token->check(-1, CREATE, $input);
        if ($token->add($input)) {
            Session::addMessageAfterRedirect(htmlescape(
                __('Access link created: copy it now, it will not be shown again.', 'grcmanager')
            ));
        }
    } elseif (isset($_POST['revoke_token'])) {
        $token->check($id, UPDATE);
        if ($token->update(['id' => $id, 'is_revoked' => 1])) {
            Session::addMessageAfterRedirect(htmlescape(__('Access link revoked.', 'grcmanager')));
        }
    } else {
        throw new \Glpi\Exception\Http\BadRequestHttpException();
    }
    Html::redirect($back);
}

Menu::header(TrustCenter::class, TrustCenter::getTypeName(), $back);
Menu::showSection(TrustCenter::class);
PageHelp::show('trustcenter');
TemplateRenderer::getInstance()->display('@grcmanager/trust_center.html.twig', TrustCenter::managementData());
Html::footer();
