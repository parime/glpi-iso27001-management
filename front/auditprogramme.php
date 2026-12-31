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
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditChecklist;
use GlpiPlugin\Grcmanager\AuditProgramme;
use GlpiPlugin\Grcmanager\Config\Block\AuditProgrammeBlock;
use GlpiPlugin\Grcmanager\Config\SettingsLink;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;

/**
 * Issue #773 : programme d'audit interne pluriannuel (ISO 27001 9.2, ISO 19011). Matrice des
 * processus du SMSI par année du cycle de certification, couverture et alertes. Lecture avec le
 * droit de lire les audits ; les réglages (début du cycle, formations qualifiantes des
 * auditeurs) demandent le droit de les modifier. Audits et processus des entités de la session.
 */
Session::checkRight(Audit::$rightname, READ);

// Issue #1045 : les réglages sont dans la configuration du plugin (onglet « Mesures, audits et
// preuves »). L'ancien envoi reste accepté pendant une version et mène à ce bloc.
if (isset($_POST['save_settings'])) {
    Session::checkRight(Audit::$rightname, UPDATE);
    AuditProgramme::saveSettings($_POST);
    SettingsLink::redirectMoved(AuditProgrammeBlock::ANCHOR);
}

// Issue #773, lot 3 : planifier un audit interne depuis une case du programme (processus, année).
// Droit de créer un audit dans l'entité du processus ; processus des entités de la session.
if (isset($_POST['plan_audit'])) {
    Session::checkRight(Audit::$rightname, CREATE);
    $process = AuditProgramme::plannableProcess((int) ($_POST['process_id'] ?? 0));
    if ($process === null) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    } else {
        $input = AuditProgramme::planInput($process, (int) ($_POST['year'] ?? 0), null, $_POST['planned_date'] ?? null);
        if ($input === null) {
            Session::addMessageAfterRedirect(
                __(
                    'Choose a date that is not past, in the year of the box: an audit cannot be planned in the past.',
                    'grcmanager'
                ),
                false,
                ERROR
            );
        } else {
            (new Audit())->check(-1, CREATE, $input);
            $auditId = AuditProgramme::planAudit((int) $process['id'], $input);
            if ($auditId > 0) {
                Session::addMessageAfterRedirect(
                    __('Audit planned: complete its objectives, scope, criteria and auditors.', 'grcmanager')
                );
                Html::redirect(Audit::getFormURLWithID($auditId));
            }
        }
        Html::redirect(AuditProgramme::getSearchURL());
    }
}

$start = AuditProgramme::cycleStart($_GET['start'] ?? null);

\GlpiPlugin\Grcmanager\Menu::header(AuditProgramme::class, AuditProgramme::getTypeName());
\GlpiPlugin\Grcmanager\Menu::showSection(AuditProgramme::class);
// Encadré « À quoi sert cette page ? ».
\GlpiPlugin\Grcmanager\PageHelp::show('auditprogramme');

TemplateRenderer::getInstance()->display('@grcmanager/audit_programme.html.twig', [
    'programme'     => AuditProgramme::programme($start),
    'start_choices' => AuditProgramme::startChoices(),
    'can_edit'      => Audit::canUpdate(),
    'settings_link' => SettingsLink::data(AuditProgrammeBlock::ANCHOR),
    'audits_url'    => Audit::getSearchURL(),
    'new_audit_url' => Audit::canCreate() ? Audit::getFormURL() : '',
    'coverage_url'  => AuditChecklist::getCoverageURL(),
    'raci_url'      => ResponsibilityActivity::canView() ? ResponsibilityActivity::getSearchURL() : '',
    'action'        => AuditProgramme::getSearchURL(),
    'check_labels'  => AuditProgramme::checkLabels(),
    'check_states'  => AuditProgramme::checkStates(),
]);

Html::footer();
