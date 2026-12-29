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
use GlpiPlugin\Grcmanager\Compat\ReAuthentication;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Privacy\RetentionDisposalRules;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDisposal;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(RetentionRule::class);

// Issue #1907, lot 2 : préparer un aperçu, puis l'exécuter après confirmation. Droit dédié ; tout le reste
// (réglage, ligne, éléments) est revérifié par RetentionDisposal. Jeton CSRF contrôlé par GLPI sur tout POST.
Session::checkRight(RetentionRule::RIGHTNAME, READ);
Session::checkRight(RetentionDisposal::RIGHT, RetentionDisposal::EXECUTE);

// GLPI 12 : mot de passe ressaisi avant de lire un compte. GLPI rejoue ensuite ce formulaire ; rien n'a été fait
// avant, et un aperçu ne s'exécute qu'une fois même si la page est renvoyée.
$askPassword = static function (bool $accounts): void {
    if ($accounts && User::canView()) {
        ReAuthentication::check(User::class);
    }
};

global $CFG_GLPI;
$page = $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/retentiondisposal.php?id=';
if (isset($_POST['prepare'])) {
    $rule = new RetentionRule();
    $ruleId = (int) ($_POST['rule'] ?? 0);
    $rule->check($ruleId, READ);
    $askPassword((string) $rule->fields['source'] === 'user');
    $prepared = RetentionDisposal::prepare($rule, (int) ($_POST['start'] ?? 0));
    if ($prepared['id'] > 0) {
        Html::redirect($page . $prepared['id']);
    }
    Session::addMessageAfterRedirect(htmlescape($prepared['error']), false, ERROR);
    Html::redirect(RetentionRule::getFormURLWithID($ruleId));
}
if (isset($_POST['execute'])) {
    $id = (int) ($_POST['id'] ?? 0);
    $operation = RetentionDisposal::readable($id);
    if ($operation === null) {
        throw new AccessDeniedHttpException();
    }
    $askPassword(
        $operation['status'] === RetentionDisposal::PREVIEW
        && $operation['action'] === RetentionDisposalRules::ANONYMIZE
    );
    $error = empty($_POST['confirm'])
        ? __('Tick the confirmation box: nothing was done.', 'grcmanager')
        : RetentionDisposal::execute($id);
    Session::addMessageAfterRedirect(
        htmlescape($error !== '' ? $error : __('Operation finished: its report is below.', 'grcmanager')),
        false,
        $error !== '' ? ERROR : INFO
    );
    Html::redirect($page . $id);
}
Html::redirect(RetentionRule::getSearchURL());
