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

use GlpiPlugin\Grcmanager\MantraAwareness;
use GlpiPlugin\Grcmanager\Services\Training\MantraClient;
use GlpiPlugin\Grcmanager\Services\Training\MantraConfig;

// Issue #1225 : sensibilisation lue dans Mantra (LibraCyber), en lecture seule. Droit du plugin pour
// consulter, modification du plugin pour synchroniser ; résultats par personne et adresses non
// rapprochées avec le droit des registres sensibles. Rien n'est jamais modifié dans Mantra.
Session::checkRight(MantraAwareness::RIGHTNAME, READ);

if (isset($_POST['sync_mantra'])) {
    Session::checkRight(MantraAwareness::RIGHTNAME, UPDATE);
    if (!MantraConfig::isConfigured()) {
        Session::addMessageAfterRedirect(
            htmlescape(MantraAwareness::errorLabel(MantraClient::ERROR_CONFIG)),
            false,
            ERROR
        );
    } else {
        $steps = MantraAwareness::synchronize();
        $errors = array_filter($steps, static fn (array $step): bool => (string) ($step['error'] ?? '') !== '');
        Session::addMessageAfterRedirect(
            htmlescape($errors === []
                ? __('Mantra synchronized.', 'grcmanager')
                : __('Mantra synchronized with errors: see the details below.', 'grcmanager')),
            false,
            $errors === [] ? INFO : WARNING
        );
    }
    Html::redirect(MantraAwareness::getSearchURL());
}

\GlpiPlugin\Grcmanager\Menu::header(
    MantraAwareness::class,
    MantraAwareness::getTypeName(),
    MantraAwareness::getSearchURL()
);
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(MantraAwareness::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('mantra');

MantraAwareness::showPage();

Html::footer();
