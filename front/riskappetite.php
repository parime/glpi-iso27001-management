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
use GlpiPlugin\Grcmanager\Services\Risk\RiskAppetiteRules;

// Issue #378 : appétence et tolérance au risque par catégorie, et risques qui les dépassent.
// Registre sensible : lecture avec son droit, modification avec UPDATE.
Session::checkRight(\GlpiPlugin\Grcmanager\RiskAppetite::RIGHTNAME, READ);

// Issue #378, troisième étape : groupe Direction, seul à pouvoir accepter un risque au-delà de la
// tolérance. Issue #656 : il se choisit dans la page de configuration du plugin (front/config.php),
// cette page ne fait que l'afficher.

if (isset($_POST['save_appetite'])) {
    Session::checkRight(\GlpiPlugin\Grcmanager\RiskAppetite::RIGHTNAME, UPDATE);
    $posted = $_POST['appetite'] ?? [];
    $rejected = \GlpiPlugin\Grcmanager\RiskAppetite::save(is_array($posted) ? $posted : []);
    // Issue #1181 : appétence des sous-catégories, puis position de chaque risque recalculée.
    $nodes = $_POST['node_appetite'] ?? [];
    $rejected = array_merge(
        $rejected,
        \GlpiPlugin\Grcmanager\RiskAppetite::saveSubcategories(is_array($nodes) ? $nodes : [])
    );
    \GlpiPlugin\Grcmanager\RiskAppetite::refreshPositions();
    if ($rejected !== []) {
        Session::addMessageAfterRedirect(
            htmlescape(__(
                'The tolerance cannot be below the appetite: these categories were not saved.',
                'grcmanager'
            )),
            false,
            ERROR
        );
    }
    Html::back();
}

\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\RiskAppetite::class,
    \GlpiPlugin\Grcmanager\RiskAppetite::getTypeName()
);
// Rubrique « Risques » : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\RiskAppetite::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('riskappetite');

// Issue #1181 : familles et sous-catégories en arbre, appétence propre ou héritée.
$categories = [];
foreach (\GlpiPlugin\Grcmanager\RiskAppetite::treeRows() as $row) {
    $row['field'] = $row['id'] > 0 ? 'node_appetite[' . $row['id'] . ']' : 'appetite[' . $row['family'] . ']';
    $categories[] = $row;
}
// Issue #1198 : le chiffre « au-delà de la tolérance » du tableau de bord ouvre la même liste,
// réduite à ces risques (?position=above_tolerance).
$toleranceOnly = ($_GET['position'] ?? '') === \GlpiPlugin\Grcmanager\RiskAppetite::TOLERANCE_FILTER;
$risks = [];
foreach (\GlpiPlugin\Grcmanager\RiskAppetite::risksAbove($toleranceOnly) as $risk) {
    $acceptedBy = (int) ($risk['users_id_acceptance'] ?? 0);
    $risks[] = [
        'title'           => (string) $risk['title'],
        'url'             => \GlpiPlugin\Grcmanager\Risk::getFormURLWithID((int) $risk['id']),
        'category'        => (int) ($risk['plugin_grcmanager_riskcategories_id'] ?? 0) > 0
            ? \GlpiPlugin\Grcmanager\RiskCategory::pathLabel((int) $risk['plugin_grcmanager_riskcategories_id'])
            : (\GlpiPlugin\Grcmanager\Risk::getCategories()[$risk['category']] ?? ''),
        'level_badge'     => \GlpiPlugin\Grcmanager\RiskAppetite::levelBadgeData((string) $risk['risk_level']),
        'treatment'       => \GlpiPlugin\Grcmanager\Risk::getTreatments()[$risk['treatment']] ?? '',
        'above_tolerance' => $risk['position'] === RiskAppetiteRules::ABOVE_TOLERANCE,
        'needs_decision'  => $risk['needs_decision'],
        'accepted_by'     => $acceptedBy > 0 ? getUserName($acceptedBy) : '',
        'by_direction'    => (int) ($risk['is_direction_acceptance'] ?? 0) === 1,
        'needs_direction' => RiskAppetiteRules::needsDirectionSignature(
            (string) $risk['position'],
            (string) $risk['treatment'],
            \GlpiPlugin\Grcmanager\RiskAppetite::getDirectionGroupId() > 0,
            (int) ($risk['is_direction_acceptance'] ?? 0) === 1
        ),
    ];
}

TemplateRenderer::getInstance()->display('@grcmanager/risk_appetite.html.twig', [
    'categories' => $categories,
    'levels'     => ['' => Dropdown::EMPTY_VALUE] + \GlpiPlugin\Grcmanager\Risk::getRiskLevels(),
    'can_update' => \GlpiPlugin\Grcmanager\RiskAppetite::canUpdate(),
    'action'     => \GlpiPlugin\Grcmanager\RiskAppetite::getSearchURL(),
    'risks'      => $risks,
    'tolerance_only'  => $toleranceOnly,
    'above_list_id'   => \GlpiPlugin\Grcmanager\RiskAppetite::ABOVE_LIST_ANCHOR,
    'all_above_url'   => \GlpiPlugin\Grcmanager\RiskAppetite::aboveListUrl(false),
    // Issue #1181 : lien vers la gestion de la taxonomie (configuration, onglet Risques).
    'can_edit_taxonomy' => \GlpiPlugin\Grcmanager\RiskAppetite::canUpdate()
        && Session::haveRight(\GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME, READ),
    'register_url' => \GlpiPlugin\Grcmanager\Risk::getSearchURL(),
    'kri_url'    => \GlpiPlugin\Grcmanager\RiskIndicator::getSearchURL(),
    'direction_groups_id' => \GlpiPlugin\Grcmanager\RiskAppetite::getDirectionGroupId(),
    // Issue #656 : lien vers le réglage, pour qui peut le modifier.
    'can_open_config' => \GlpiPlugin\Grcmanager\RiskAppetite::canUpdate()
        && Session::haveRight(\GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME, UPDATE),
    'direction_group_name' => Dropdown::getDropdownName(
        'glpi_groups',
        \GlpiPlugin\Grcmanager\RiskAppetite::getDirectionGroupId()
    ),
]);

Html::footer();
