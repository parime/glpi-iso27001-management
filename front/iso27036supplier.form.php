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
use GlpiPlugin\Grcmanager\Iso27036Relationship;
use GlpiPlugin\Grcmanager\Iso27036Requirement;

// Issue #1876 : envoi des étapes ISO/IEC 27036 d'un fournisseur (onglet Sécurité de sa fiche). Droit de
// modifier les risques fournisseurs, référentiel actif, fournisseur visible et entité accessible
// (Iso27036Relationship::save()). Le jeton CSRF est contrôlé par GLPI sur tout POST.
Session::checkRight(Iso27036Requirement::$rightname, READ);
if (!Iso27036Requirement::isFrameworkEnabled()) {
    throw new AccessDeniedHttpException();
}
if (!isset($_POST['save_steps'])) {
    Html::redirect(Iso27036Requirement::getSearchURL());
}

$error = Iso27036Relationship::save((int) ($_POST['suppliers_id'] ?? 0), $_POST);
if ($error === 'rights') {
    throw new AccessDeniedHttpException();
}
if ($error === '') {
    Session::addMessageAfterRedirect(htmlescape(__('Steps of the relationship saved.', 'grcmanager')));
} else {
    Session::addMessageAfterRedirect(
        htmlescape(__('Nothing saved: explain in the notes why a step does not apply.', 'grcmanager')),
        false,
        ERROR
    );
}
Html::back();
