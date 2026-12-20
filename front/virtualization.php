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

use GlpiPlugin\Grcmanager\Virtualization;

// Issue #840 : virtualisation lue dans Proxmox VE et vCenter (A.5.9, A.8.14). Droit du plugin et lecture
// native des ordinateurs ; ordinateurs des entités de la session seulement. Rien n'est jamais lancé ni
// modifié dans les hyperviseurs. Le jeton CSRF est contrôlé par GLPI sur tout POST.
Session::checkRight(Virtualization::RIGHTNAME, READ);
Session::checkRight(Computer::$rightname, READ);

$back = static function (string $anchor): void {
    Html::redirect(Virtualization::getSearchURL() . '#' . $anchor);
};

if (isset($_POST['read_virtualization'])) {
    Session::checkRight(Virtualization::RIGHTNAME, UPDATE);
    $result = Virtualization::read();
    if ($result['error'] === 'rights' || $result['sources'] === []) {
        Session::addMessageAfterRedirect(
            htmlescape(Virtualization::errorMessage($result['error'])),
            false,
            ERROR
        );
    }
    foreach ($result['sources'] as $answer) {
        if ($answer['error'] !== '') {
            // Issue #1635 : le nom de la connexion précède le message (plusieurs serveurs possibles).
            Session::addMessageAfterRedirect(
                htmlescape(sprintf(
                    __('%1$s: %2$s', 'grcmanager'),
                    $answer['name'],
                    Virtualization::errorMessage($answer['error'], $answer['source'])
                )),
                false,
                ERROR
            );
            continue;
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('%1$s read: %2$d host(s), %3$d VM(s).', 'grcmanager'),
            $answer['name'],
            $answer['hosts'],
            $answer['vms']
        )), false, $answer['truncated'] ? WARNING : INFO);
    }
    $back('grc-virtualization-connection');
}

if (isset($_POST['clear_virtualization'])) {
    Session::checkRight(Virtualization::RIGHTNAME, UPDATE);
    Virtualization::clear();
    Session::addMessageAfterRedirect(htmlescape(__('Virtualization readings deleted.', 'grcmanager')));
    $back('grc-virtualization-connection');
}

\GlpiPlugin\Grcmanager\Menu::header(
    Virtualization::class,
    Virtualization::getTypeName(),
    Virtualization::getSearchURL()
);
// Rubrique Parc > Sécurité du parc : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(Virtualization::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('virtualization');

Virtualization::showPage();

Html::footer();
