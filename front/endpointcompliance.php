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

use GlpiPlugin\Grcmanager\EndpointCompliance;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceConfig;

// Issue #839 : conformité des postes lue dans Microsoft Intune et Defender for Endpoint (A.8.1, A.8.7,
// A.8.8, A.8.24). Droit du plugin et lecture native des ordinateurs ; entités de la session seulement.
// Rien n'est jamais lancé ni modifié dans Intune ni dans Defender. Le jeton CSRF est contrôlé par GLPI
// sur tout POST.
Session::checkRight(EndpointCompliance::RIGHTNAME, READ);
Session::checkRight(Computer::$rightname, READ);

$back = static function (): void {
    Html::redirect(EndpointCompliance::getSearchURL() . '#grc-endpoint-readings');
};

if (isset($_POST['read_endpoints'])) {
    Session::checkRight(EndpointCompliance::RIGHTNAME, UPDATE);
    $result = EndpointCompliance::read();
    if ($result['error'] === 'rights' || $result['sources'] === []) {
        Session::addMessageAfterRedirect(htmlescape(EndpointCompliance::errorMessage($result['error'])), false, ERROR);
    }
    foreach ($result['sources'] as $source => $answer) {
        if ($answer['error'] !== '') {
            Session::addMessageAfterRedirect(
                htmlescape(EndpointCompliance::errorMessage($answer['error'], $source)),
                false,
                ERROR
            );
            continue;
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('%1$s read: %2$d device(s).', 'grcmanager'),
            EndpointComplianceConfig::SOURCE_NAMES[$source] ?? $source,
            $answer['devices']
        )));
    }
    $back();
}

if (isset($_POST['clear_endpoints'])) {
    Session::checkRight(EndpointCompliance::RIGHTNAME, UPDATE);
    if (EndpointCompliance::clear()) {
        Session::addMessageAfterRedirect(htmlescape(__('Workstation readings deleted.', 'grcmanager')));
    } else {
        Session::addMessageAfterRedirect(
            htmlescape(__('Only a person who sees the root entity can delete the readings.', 'grcmanager')),
            false,
            ERROR
        );
    }
    $back();
}

\GlpiPlugin\Grcmanager\Menu::header(
    EndpointCompliance::class,
    EndpointCompliance::getTypeName(),
    EndpointCompliance::getSearchURL()
);
// Rubrique Parc > Sécurité du parc : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(EndpointCompliance::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('endpoint_compliance');

EndpointCompliance::showPage();

Html::footer();
