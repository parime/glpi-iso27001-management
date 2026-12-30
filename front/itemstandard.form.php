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
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\ItemStandardTab;

// Issue #1529 (lot C) : normes d'un objet commun (onglet « Normes »). Session authentifiée et jeton
// CSRF vérifiés par GLPI ; droit de modifier l'objet visé (rubrique, entité et normes de l'objet).
Session::checkLoginUser();

$itemtype = (string) ($_POST['itemtype'] ?? '');
if (!isset($_POST['update_standards']) || !in_array($itemtype, ItemStandard::ITEMTYPES, true)) {
    throw new BadRequestHttpException();
}
// Type limité aux classes communes ci-dessus ; objet construit par GLPI.
$item = getItemForItemtype($itemtype);
$id = (int) ($_POST['items_id'] ?? 0);
if (
    !$item instanceof CommonDBTM || !$item->getFromDB($id) || !$item->can($item->getID(), UPDATE)
    || !$item::canUpdate()
) {
    throw new AccessDeniedHttpException();
}
if (ItemStandardTab::save($item, array_map('strval', (array) ($_POST['standards'] ?? [])))) {
    Session::addMessageAfterRedirect(__('Standards saved.', 'grcmanager'), false, INFO);
} else {
    Session::addMessageAfterRedirect(
        __(
            'An item linked to standards must keep at least one: without any, it would be visible to every '
                . 'profile. Nothing was changed.',
            'grcmanager'
        ),
        false,
        ERROR
    );
}
Html::back();
