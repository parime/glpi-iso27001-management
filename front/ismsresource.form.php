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
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\IsmsResources;
use GlpiPlugin\Grcmanager\IsmsResourceTab;
use GlpiPlugin\Grcmanager\Risk;

/**
 * Issue #1865 : enregistre l'onglet « Ressources » d'un risque ou d'une mesure. Ni menu ni écran
 * propres. Droit « Budget du SMSI » (modification) ET droit de modifier le risque ou les mesures ;
 * jeton CSRF contrôlé par GLPI.
 */
Session::checkRight(IsmsResources::BUDGET_RIGHT, UPDATE);

$item = match ($_POST['itemtype'] ?? '') {
    'risk'    => new Risk(),
    'control' => new Control(),
    default   => throw new BadRequestHttpException(),
};
$id = (int) ($_POST['items_id'] ?? 0);
if (!$item->getFromDB($id) || !IsmsResourceTab::canEdit($item)) {
    throw new AccessDeniedHttpException();
}

$saved = false;
if ($item instanceof Risk) {
    $saved = IsmsResourceTab::saveRisk($item, $_POST);
    $url = IsmsResourceTab::riskUrl($id);
} else {
    $saved = isset($_POST['remove'])
        ? IsmsResourceTab::removeControlRow($item, (int) $_POST['remove'])
        : IsmsResourceTab::saveControl($item, $_POST);
    $url = IsmsResourceTab::controlUrl($id);
}
if ($saved) {
    Session::addMessageAfterRedirect(htmlescape(__('Resources saved.', 'grcmanager')));
}
Html::redirect($url);
