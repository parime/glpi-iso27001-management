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
use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Ii901Requirement;
use GlpiPlugin\Grcmanager\Services\Ii901\Ii901Rules;

// Issue #1882 : profil d'un système, états choisis dans le tableau et fiche d'une règle II 901. Droit de
// la rubrique et entité contrôlés à chaque écriture ; le jeton CSRF est contrôlé par GLPI sur tout POST.
$item = new Ii901Requirement();

if (isset($_POST['set_profile']) || isset($_POST['save_statuses'])) {
    if (!Ii901Requirement::canUpdate()) {
        throw new AccessDeniedHttpException();
    }
    if (isset($_POST['set_profile'])) {
        // Un système est un dossier d'homologation que la personne peut modifier.
        $dossier = new Accreditation();
        $dossier->check((int) ($_POST['system'] ?? 0), UPDATE);
        $profile = Ii901Rules::normalizeProfile($_POST['profile'] ?? '');
        $created = Ii901Requirement::setProfile($dossier, $profile);
        AuditLog::record('config_change', Accreditation::class, (int) $dossier->getID(), 0, 'success', [
            'changes' => ['ii901_profile' => $profile],
        ]);
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Profile saved; %d rule record(s) created.', 'grcmanager'),
            $created
        )));
        Html::redirect(Ii901Requirement::getSearchURL() . '?system=' . (int) $dossier->getID());
    }
    $updated = Ii901Requirement::saveStatuses(
        (array) ($_POST['statuses'] ?? []),
        (array) ($_POST['before'] ?? [])
    );
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        _n('%d rule updated.', '%d rules updated.', $updated, 'grcmanager'),
        $updated
    )));
    Html::back();
} elseif (isset($_POST['update'])) {
    $item->check((int) ($_POST['id'] ?? 0), UPDATE);
    $item->update($_POST);
    Html::back();
} else {
    Session::checkRight(Ii901Requirement::$rightname, READ);
    $id = (int) ($_GET['id'] ?? 0);
    // Fiche d'une entité non accessible, ou référentiel désactivé : refusée comme le reste du cœur.
    $item->check($id, READ);

    \GlpiPlugin\Grcmanager\Menu::header(Ii901Requirement::class, Ii901Requirement::getTypeName(1));
    $item->display(['id' => $id]);
    Html::footer();
}
