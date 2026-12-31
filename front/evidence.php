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

// Issue #145 : liste des preuves datées, de la plus proche de l'expiration à la plus lointaine.
// Search::show() applique la restriction d'entité de la table (entities_id/is_recursive, repris de
// l'élément porteur à la création).
Session::checkRight(\GlpiPlugin\Grcmanager\Evidence::RIGHTNAME, READ);

\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\Evidence::class,
    \GlpiPlugin\Grcmanager\Evidence::getTypeName(Session::getPluralNumber())
);
// Encadré « À quoi sert cette page ? ».
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\Evidence::class);
\GlpiPlugin\Grcmanager\PageHelp::show('evidence');

// Registre vide : RegisterGuide donne la marche à suivre.
if (!\GlpiPlugin\Grcmanager\Services\Ui\RegisterGuide::isEmpty(\GlpiPlugin\Grcmanager\Evidence::class)) {
    TemplateRenderer::getInstance()->display('@grcmanager/_list_toolbar.html.twig', ['notice' => __(
        'A validity date is entered from the "Evidence validity" tab of a control, supplier risk, audit or policy, for '
            . 'each attached document.',
        'grcmanager'
    )]);
}

if (!isset($_GET['sort'])) {
    $_GET['sort'] = 4;
    $_GET['order'] = 'ASC';
}
\GlpiPlugin\Grcmanager\Services\Ui\RegisterGuide::show(\GlpiPlugin\Grcmanager\Evidence::class);
Search::show(\GlpiPlugin\Grcmanager\Evidence::class);

Html::footer();
