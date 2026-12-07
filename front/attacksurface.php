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

use GlpiPlugin\Grcmanager\ExternalAttackSurface;
use GlpiPlugin\Grcmanager\Services\AttackSurface\AttackSurfaceRules;

// Issue #856 : surface d'attaque externe passive (A.5.9, A.8.20, A.8.22). Droit du plugin, noms des
// entités de la session. Recherche dans les journaux de transparence sur clic seulement, si un
// administrateur l'a activée ; import d'un export Shodan ou Censys lu puis oublié. Rien d'autre
// n'est lancé ni modifié. Le jeton CSRF est contrôlé par GLPI sur tout POST.
Session::checkRight(ExternalAttackSurface::RIGHTNAME, READ);

$page = ExternalAttackSurface::getSearchURL();

if (isset($_POST['search_domain'])) {
    Session::checkRight(ExternalAttackSurface::RIGHTNAME, UPDATE);
    $status = ExternalAttackSurface::search((int) ($_POST['id'] ?? 0));
    if ($status === '' || $status === 'disabled') {
        Session::addMessageAfterRedirect(htmlescape(ExternalAttackSurface::errorMessage(
            $status === '' ? 'not_found' : 'disabled'
        )), false, ERROR);
    } else {
        Session::addMessageAfterRedirect(
            htmlescape(ExternalAttackSurface::statusLabel($status)),
            false,
            $status === AttackSurfaceRules::STATUS_OK ? INFO : WARNING
        );
    }
    Html::redirect($page . '#grc-attack-surface-domains');
}

if (isset($_POST['import_export'])) {
    Session::checkRight(ExternalAttackSurface::RIGHTNAME, UPDATE);
    $file = $_FILES['export_file'] ?? null;
    if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
        $tooLarge = is_array($file) && in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        Session::addMessageAfterRedirect(
            htmlescape(ExternalAttackSurface::errorMessage($tooLarge ? 'size' : 'upload')),
            false,
            ERROR
        );
        Html::redirect($page . '#grc-attack-surface-import');
    }
    if ((int) $file['size'] > ExternalAttackSurface::maxUploadBytes()) {
        Session::addMessageAfterRedirect(htmlescape(ExternalAttackSurface::errorMessage('size')), false, ERROR);
        Html::redirect($page . '#grc-attack-surface-import');
    }
    // Lu depuis le fichier temporaire de PHP (supprimé à la fin de la requête) ; le nom du fichier
    // reçu n'est jamais utilisé.
    $content = (string) file_get_contents(
        (string) $file['tmp_name'],
        false,
        null,
        0,
        ExternalAttackSurface::maxUploadBytes()
    );
    $result = ExternalAttackSurface::import((string) ($_POST['source'] ?? ''), $content);
    unset($content);
    if ($result['error'] !== '') {
        Session::addMessageAfterRedirect(
            htmlescape(ExternalAttackSurface::errorMessage($result['error'])),
            false,
            ERROR
        );
        Html::redirect($page . '#grc-attack-surface-import');
    }
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __(
            'Export imported: %1$d new service(s), %2$d updated, %3$d line(s) ignored, %4$d name(s) of the watched '
                . 'domains added.',
            'grcmanager'
        ),
        $result['created'],
        $result['updated'],
        $result['skipped'],
        $result['hosts']
    )), false, $result['skipped'] > 0 ? WARNING : INFO);
    if ($result['truncated']) {
        Session::addMessageAfterRedirect(htmlescape(__(
            'The file holds more services than the import keeps: only the first ones were kept.',
            'grcmanager'
        )), false, WARNING);
    }
    Html::redirect($page . '#grc-attack-surface-services');
}

if (isset($_POST['clear_import'])) {
    Session::checkRight(ExternalAttackSurface::RIGHTNAME, UPDATE);
    $count = ExternalAttackSurface::clearImport((string) ($_POST['source'] ?? ''));
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        _n('%d imported service removed.', '%d imported services removed.', $count, 'grcmanager'),
        $count
    )));
    Html::redirect($page . '#grc-attack-surface-services');
}

if (isset($_POST['review_host']) || isset($_POST['unreview_host'])) {
    Session::checkRight(ExternalAttackSurface::RIGHTNAME, UPDATE);
    if (
        !ExternalAttackSurface::setReviewed(
            (int) ($_POST['id'] ?? 0),
            isset($_POST['review_host']),
            (string) ($_POST['review_comment'] ?? '')
        )
    ) {
        Session::addMessageAfterRedirect(htmlescape(ExternalAttackSurface::errorMessage('not_found')), false, ERROR);
    }
    Html::redirect($page . '#grc-attack-surface-hosts');
}

\GlpiPlugin\Grcmanager\Menu::header(ExternalAttackSurface::class, ExternalAttackSurface::getTypeName(), $page);
// Rubrique Parc > Sécurité du parc : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(ExternalAttackSurface::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('attacksurface');

ExternalAttackSurface::showPage();

Html::footer();
