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
use GlpiPlugin\Grcmanager\AntiBriberyRequirements;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Risk\InfrastructureRiskCatalog;

// Issue #178 : catalogue de risques types d'infrastructure.
Session::checkRight(\GlpiPlugin\Grcmanager\Risk::$rightname, READ);

if (isset($_POST['import'])) {
    Session::checkRight(\GlpiPlugin\Grcmanager\Risk::$rightname, CREATE);
    $created = \GlpiPlugin\Grcmanager\RiskCatalog::import((array) ($_POST['keys'] ?? []));
    if ($created === []) {
        $message = __('Tick at least one risk that is not in the register yet.', 'grcmanager');
        Session::addMessageAfterRedirect(htmlescape($message), false, WARNING);
    } else {
        $message = sprintf(
            _n(
                '%d risk added to the register, to be assessed.',
                '%d risks added to the register, to be assessed.',
                count($created),
                'grcmanager'
            ),
            count($created)
        );
        Session::addMessageAfterRedirect(htmlescape($message));
    }
    Html::redirect(\GlpiPlugin\Grcmanager\RiskCatalog::getSearchURL());
}

// Issue #1038 : sous-page de la rubrique Risques.
\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\Navigation\Section\RiskSection::CATALOG,
    \GlpiPlugin\Grcmanager\RiskCatalog::getTypeName()
);
\GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\Navigation\Section\RiskSection::CATALOG);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('riskcatalog');

// Mesures de la SoA suivie par l'entité active : un lien vers celle d'une autre entité répondait « Accès refusé ».
$controlIds = \GlpiPlugin\Grcmanager\EntityPerimeter::controlIdsByCode();
$controls = [];
foreach (InfrastructureRiskCatalog::keys() as $key) {
    foreach (InfrastructureRiskCatalog::controls($key) as $code) {
        $controls[$key][$code] = isset($controlIds[$code])
            ? \GlpiPlugin\Grcmanager\Control::getFormURLWithID($controlIds[$code])
            : '';
    }
}
$iso27090Enabled = FrameworkConfig::isEnabled(FrameworkSelection::ISO27090);
// Issue #880 : vue « MITRE ATLAS » (menaces sur les systèmes d'IA), seulement si le catalogue est
// activé dans l'onglet Référentiels de la configuration ; sinon rien n'en paraît.
$atlasEnabled = FrameworkConfig::isEnabled(FrameworkSelection::MITRE_ATLAS);
$views = $atlasEnabled ? [
    'risks' => \GlpiPlugin\Grcmanager\RiskCatalog::getSearchURL(),
    'atlas' => \GlpiPlugin\Grcmanager\RiskCatalog::getSearchURL() . '?view=atlas',
] : [];

if ($atlasEnabled && ($_GET['view'] ?? '') === 'atlas') {
    TemplateRenderer::getInstance()->display(
        '@grcmanager/risk_catalog_atlas.html.twig',
        \GlpiPlugin\Grcmanager\RiskAtlasTechnique::catalogData(
            \GlpiPlugin\Grcmanager\EntityPerimeter::controlIdsByCode()
        ) + [
            'views'     => $views,
            'view'      => 'atlas',
            'risks_url' => \GlpiPlugin\Grcmanager\Risk::getSearchURL(),
        ]
    );
    Html::footer();
    return;
}

TemplateRenderer::getInstance()->display('@grcmanager/risk_catalog.html.twig', [
    'views'      => $views,
    'view'       => 'risks',
    'action'     => \GlpiPlugin\Grcmanager\RiskCatalog::getSearchURL(),
    'risks_url'  => \GlpiPlugin\Grcmanager\Risk::getSearchURL(),
    'entries'    => \GlpiPlugin\Grcmanager\RiskCatalog::getEntries(),
    'categories' => array_combine(
        InfrastructureRiskCatalog::keys(),
        array_map([InfrastructureRiskCatalog::class, 'category'], InfrastructureRiskCatalog::keys())
    ),
    'labels'     => \GlpiPlugin\Grcmanager\Risk::getCategories(),
    // Infrastructure puis systèmes d'IA (sections ISO/IEC 27090:2026).
    'groups'     => [
        InfrastructureRiskCatalog::GROUP_INFRASTRUCTURE => __('Infrastructure', 'grcmanager'),
        InfrastructureRiskCatalog::GROUP_AI             => $iso27090Enabled
            ? __('AI systems (ISO/IEC 27090)', 'grcmanager')
            : __('AI systems', 'grcmanager'),
    ] + (AntiBriberyRequirements::hasStandard() ? [
        // Issue #1881 : seulement avec ISO 37001 ou la loi Sapin II.
        InfrastructureRiskCatalog::GROUP_BRIBERY => __('Corruption and influence peddling', 'grcmanager'),
    ] : []),
    'group_of'   => array_combine(
        InfrastructureRiskCatalog::keys(),
        array_map([InfrastructureRiskCatalog::class, 'group'], InfrastructureRiskCatalog::keys())
    ),
    // Issue #403 : sans ISO/IEC 27090, ni badges ni lien vers ce référentiel.
    'iso27090'   => array_combine(
        InfrastructureRiskCatalog::keys(),
        array_map(
            static fn (string $key): array => $iso27090Enabled ? InfrastructureRiskCatalog::iso27090($key) : [],
            InfrastructureRiskCatalog::keys()
        )
    ),
    'iso27090_enabled' => $iso27090Enabled,    'controls'   => $controls,
    'imported'   => \GlpiPlugin\Grcmanager\RiskCatalog::importedRisks(),
    'risk_url'   => \GlpiPlugin\Grcmanager\Risk::getFormURL(),
    'can_create' => Session::haveRight(\GlpiPlugin\Grcmanager\Risk::$rightname, CREATE),
]);

Html::footer();
