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
use GlpiPlugin\Grcmanager\Compat\ReAuthentication;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Privacy\RetentionDisposalRules;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDisposal;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(RetentionRule::class);

// Issue #1907, lot 2 : aperçu d'un effacement (son auteur seulement) ou procès-verbal (droit du registre des
// traitements et entité de l'opération). Cette page ne fait que lire.
Session::checkRight(RetentionRule::RIGHTNAME, READ);

$operation = RetentionDisposal::readable((int) ($_GET['id'] ?? 0));
if ($operation === null) {
    throw new AccessDeniedHttpException();
}
$isAccountPreview = $operation['status'] === RetentionDisposal::PREVIEW
    && $operation['action'] === RetentionDisposalRules::ANONYMIZE;
if ($isAccountPreview && User::canView()) {
    // GLPI 12 : mot de passe ressaisi avant de lire un compte, sinon l'aperçu perd les noms.
    ReAuthentication::check(User::class);
}

\GlpiPlugin\Grcmanager\Menu::header(
    RetentionRule::class,
    RetentionRule::getTypeName(Session::getPluralNumber())
);
\GlpiPlugin\Grcmanager\Menu::showSection(RetentionRule::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('retentiondisposal');

global $CFG_GLPI;
$ruleId = (int) $operation['plugin_grcmanager_retentionrules_id'];
TemplateRenderer::getInstance()->display('@grcmanager/retention_disposal.html.twig', [
    'operation' => RetentionDisposal::view($operation),
    'form_url'  => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/retentiondisposal.form.php',
    'back_url'  => (new RetentionRule())->can($ruleId, READ)
        ? RetentionRule::getFormURLWithID($ruleId) : RetentionRule::getSearchURL(),
]);

Html::footer();
