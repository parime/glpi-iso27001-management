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
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\ImportJournal;
use GlpiPlugin\Grcmanager\Menu;

// Annulation d'un import, commune à tous les imports qui passent par ImportRecorder : ce qui sera supprimé, remis et
// gardé est montré d'abord (?id=<import>), puis confirmé. Droits de la page de l'import et de son entité
// (ImportJournal::accessible()), puis can() sur chaque élément. Le jeton CSRF est contrôlé par GLPI sur tout POST.
Session::checkLoginUser();

$run = ImportJournal::accessible((int) ($_POST['undo_import'] ?? $_GET['id'] ?? 0));
if ($run === null) {
    throw new AccessDeniedHttpException();
}

if (isset($_POST['undo_import'])) {
    $undone = $run->undo();
    AuditLog::record('purge', (string) $run->fields['itemtype'], 0, 0, 'success', [
        'undone_import' => (string) $run->fields['file_name'],
        'deleted'       => $undone['deleted'],
        'restored'      => $undone['restored'],
        'kept'          => $undone['kept'],
    ], (int) $run->fields['entities_id']);
    $changed = $undone['deleted'] + $undone['restored'] > 0;
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        $changed
            ? __('Import undone. Deleted: %1$d, put back as before: %2$d, kept: %3$d.', 'grcmanager')
            : __('Nothing was undone. Deleted: %1$d, put back as before: %2$d, kept: %3$d.', 'grcmanager'),
        $undone['deleted'],
        $undone['restored'],
        $undone['kept']
    )), false, $changed ? INFO : WARNING);
    Html::redirect($run->pageUrl());
}

Menu::header($run->menuPage(), __('Undo an import', 'grcmanager'), ImportJournal::getFormURL());
Menu::showSection($run->menuPage());
\GlpiPlugin\Grcmanager\PageHelp::show('importjournal');
TemplateRenderer::getInstance()->display('@grcmanager/import_undo.html.twig', ['undo' => $run->undoData()]);
Html::footer();
