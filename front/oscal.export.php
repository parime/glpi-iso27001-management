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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\OscalExport;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;

// Issue #884 : export OSCAL (JSON) du catalogue des mesures, de la SoA (profil et plan de sécurité du
// système) ou des résultats des tests d'efficacité, calculé à la demande avec les droits et l'entité
// de la personne, jamais conservé. Comme les autres exports du plugin : lien direct, chaque export
// tracé dans le journal d'audit.
Session::checkRight(OscalExport::RIGHTNAME, READ);
// Issue #1567 : rien à exporter sans ISO 27001 active (export bâti sur la SoA).
if (!OscalExport::canExport()) {
    throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
}

$model = (string) ($_GET['model'] ?? '');
if (!in_array($model, OscalBuilder::MODELS, true)) {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}
$document = OscalExport::build($model);
if ($document === null) {
    Session::addMessageAfterRedirect(
        htmlescape(__(
            'Nothing to export: the Statement of Applicability of this entity has no applicable control.',
            'grcmanager'
        )),
        false,
        ERROR
    );
    Html::redirect(Control::getSearchURL());
}

AuditLog::record(
    'export',
    $model === OscalBuilder::MODEL_ASSESSMENT_RESULTS ? ControlTest::class : Control::class,
    0,
    0,
    'success',
    ['format' => 'oscal', 'model' => $model, 'entity' => EntityPerimeter::soaEntity()]
);

$json = OscalBuilder::encode($document);
header('Content-Type: application/json; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . OscalBuilder::filename($model, date('Y-m-d')) . '"');
header('Content-Length: ' . strlen($json));
header('X-Content-Type-Options: nosniff');
echo $json;
exit;
