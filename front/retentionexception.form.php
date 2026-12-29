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

use GlpiPlugin\Grcmanager\Compat\ReAuthentication;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionExceptions;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(RetentionRule::class);

// Issue #1907 : exception justifiée à la conservation d'un ticket, d'un compte ou d'un document. Seule
// l'exception est écrite, jamais l'élément GLPI. Droit de modifier le registre, élément lisible (vérifié
// par RetentionExceptions) ; le jeton CSRF est contrôlé par GLPI sur tout POST.
Session::checkRight(RetentionRule::RIGHTNAME, READ);

$ruleId = (int) ($_POST['rule'] ?? 0);
$back = $ruleId > 0 ? RetentionRule::getFormURLWithID($ruleId) : RetentionRule::getSearchURL();
if (!isset($_POST['save']) && !isset($_POST['remove'])) {
    Html::redirect($back);
}

Session::checkRight(RetentionRule::RIGHTNAME, UPDATE);
$itemtype = is_string($_POST['itemtype'] ?? null) ? $_POST['itemtype'] : '';
$itemsId = (int) ($_POST['items_id'] ?? 0);
if ($itemtype === 'User' && User::canView()) {
    // GLPI 12 : mot de passe ressaisi avant de lire un compte, sinon il paraît introuvable.
    ReAuthentication::check(User::class);
}

if (isset($_POST['remove'])) {
    $error = RetentionExceptions::remove($itemtype, $itemsId)
        ? '' : __('This item cannot be found or you cannot read it.', 'grcmanager');
    $done = __('Exception removed: the retention period applies again.', 'grcmanager');
} else {
    $error = RetentionExceptions::save(
        $itemtype,
        $itemsId,
        $_POST['reason_type'] ?? '',
        $_POST['reason'] ?? '',
        $_POST['date_end'] ?? ''
    );
    $done = __('Exception recorded: the item leaves the list of due data.', 'grcmanager');
}
Session::addMessageAfterRedirect(
    htmlescape($error !== '' ? $error : $done),
    false,
    $error !== '' ? ERROR : INFO
);
Html::redirect($back . ($error !== '' && isset($_POST['save']) && $ruleId > 0 ? '&except=' . $itemsId : ''));
