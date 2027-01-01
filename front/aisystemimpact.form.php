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

use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiSystemImpact;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiImpactRules;

// Issue #1889 : évaluation d'impact d'un système d'IA. Droits et entité de la fiche du système (check() du
// cœur), référentiel du type activé ; le jeton CSRF est contrôlé par GLPI sur tout POST.
Session::checkRight(AiSystemImpact::RIGHTNAME, UPDATE);

$system = new AiSystem();
$system->check((int) ($_POST[AiSystemImpact::SYSTEM_FK] ?? 0), UPDATE);
$kind = AiImpactRules::sanitizeKind($_POST['kind'] ?? '');
if (!in_array($kind, AiSystemImpact::enabledKinds(), true)) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

if (isset($_POST['save'])) {
    if (AiSystemImpact::saveForm($system, $kind, $_POST)) {
        \GlpiPlugin\Grcmanager\SavedMessage::ensure();
    }
    Html::back();
}

$assessment = AiSystemImpact::forSystem((int) $system->getID(), $kind);
if ($assessment === null) {
    throw new \Glpi\Exception\Http\NotFoundHttpException();
}
match (true) {
    isset($_POST['approve']) => $assessment->approve(),
    isset($_POST['reopen'])  => $assessment->reopen(),
    isset($_POST['notify'])  => $assessment->recordNotification(
        $_POST['date_notification'] ?? '',
        $_POST['notification_note'] ?? ''
    ),
    default                  => null,
};
Html::back();
