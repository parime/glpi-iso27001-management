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
use GlpiPlugin\Grcmanager\Config\Block\RetentionScheduleBlock;
use GlpiPlugin\Grcmanager\Compat\ReAuthentication;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Privacy\RetentionPeriod;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDisposal;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDueItems;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionExceptions;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(RetentionRule::class);

// Issue #1907 : durées de conservation et données GLPI à échéance (rien n'est modifié ici). Droit du
// registre des traitements ; les données GLPI ne sont lues que pour la ligne demandée, une page à la fois.
Session::checkRight(RetentionRule::RIGHTNAME, READ);

$rule = null;
$list = [];
$ruleId = (int) ($_GET['rule'] ?? 0);
if ($ruleId > 0) {
    $rule = new RetentionRule();
    $rule->check($ruleId, READ);
    $view = ($_GET['view'] ?? '') === RetentionDueItems::VIEW_EXCEPTIONS
        ? RetentionDueItems::VIEW_EXCEPTIONS : RetentionDueItems::VIEW_DUE;
    $itemtype = RetentionPeriod::SOURCES[(string) $rule->fields['source']] ?? '';
    if ($itemtype === 'User' && User::canView()) {
        // GLPI 12 : mot de passe ressaisi avant de lire un compte, sinon la liste paraît vide.
        ReAuthentication::check(User::class);
    }
    $canExcept = (bool) RetentionRule::canUpdate();
    $target = $canExcept ? RetentionExceptions::readable($itemtype, (int) ($_GET['except'] ?? 0)) : null;
    $list = [
        'view'        => $view,
        'unavailable' => RetentionDueItems::unavailable($rule, $view),
        'page'        => RetentionDueItems::page($rule, $view, (int) ($_GET['start'] ?? 0)),
        'itemtype'    => $itemtype,
        'refusal'     => RetentionDisposal::refusal($rule),
        'can_except'  => $canExcept,
        'period'      => RetentionRule::periodLabel($rule->fields),
        'action'      => RetentionRule::getFinalActions()[(string) $rule->fields['final_action']] ?? '',
        'reasons'     => RetentionExceptions::reasonTypes(),
        'target'      => $target === null ? null : [
            'id'        => (int) $target->getID(),
            'name'      => RetentionDueItems::nameOf($target),
            'exception' => RetentionExceptions::forItems($itemtype, [(int) $target->getID()])[(int) $target->getID()]
                ?? null,
        ],
    ];
}

\GlpiPlugin\Grcmanager\Menu::header(
    RetentionRule::class,
    RetentionRule::getTypeName(Session::getPluralNumber())
);
\GlpiPlugin\Grcmanager\Menu::showSection(RetentionRule::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('retentionrule');

TemplateRenderer::getInstance()->display('@grcmanager/retention_schedule.html.twig', [
    'rows'       => RetentionRule::viewRows(),
    'rule'       => $rule?->fields,
    'list'       => $list,
    'reports'    => $rule === null ? RetentionDisposal::reports() : [],
    'page_url'   => RetentionRule::getSearchURL(),
    'config_url' => RetentionScheduleBlock::canView() ? RetentionScheduleBlock::url() : '',
]);

Html::footer();
