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
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyConditionalText;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyConditions;

// Issue #1429 : aperçu en direct des blocs conditionnels d'une politique, pendant la saisie et sans
// rien enregistrer. Envoi POST seulement (jeton CSRF vérifié par GLPI), droit de lire les politiques,
// entité d'aperçu limitée à celles de la session. Rien n'est écrit en base.
Session::checkRight(Policy::$rightname, READ);
if (!Policy::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}
$entityId = (int) ($_POST['entities_id'] ?? -1);
if ($entityId < 0 || !Session::haveAccessToEntity($entityId)) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
// Texte d'une politique : borné, comme le champ de la fiche.
$text = mb_substr((string) ($_POST['description'] ?? ''), 0, 200000);

// Fragment HTML inséré dans la fiche de la politique, pas un écran : pas d'en-tête GLPI.
header('Content-Type: text/html; charset=UTF-8');
TemplateRenderer::getInstance()->display('@grcmanager/_policy_conditions_preview.html.twig', [
    'condition_preview' => PolicyConditionalText::hasMarkers($text)
        ? PolicyConditions::preview($text, $entityId)
        : null,
    'condition_state'   => PolicyConditions::state(),
]);
