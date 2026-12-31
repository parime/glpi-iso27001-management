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
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Services\Continuity\ServiceStatusRules as Rules;
use GlpiPlugin\Grcmanager\ServiceStatus;

// Issue #862 : état des services (Assistance > Crise et continuité, onglet « État des services »).
// Lecture avec le droit de la continuité, services des entités de la session ; chaque changement
// exige le droit de modifier la continuité et un service affiché de ces entités. Jeton CSRF
// contrôlé par GLPI.
Session::checkRight(ServiceStatus::RIGHTNAME, READ);

$back = ServiceStatus::getSearchURL();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Session::checkRight(ServiceStatus::RIGHTNAME, UPDATE);
    $processId = (int) ($_POST['processes_id'] ?? 0);
    $process = new BusinessProcess();
    if (!$process->getFromDB($processId) || !$process->can($process->getID(), READ)) {
        throw new AccessDeniedHttpException();
    }
    if (isset($_POST['update_status'])) {
        $done = ServiceStatus::changeStatus($processId, $_POST);
    } elseif (isset($_POST['back_to_operational'])) {
        $done = ServiceStatus::backToOperational($processId);
    } else {
        throw new BadRequestHttpException();
    }
    $state = ServiceStatus::currentStates([$processId])[$processId]['status'] ?? '';
    $returned = $done && isset($_POST['update_status']) && $state === Rules::OPERATIONAL
        && Rules::isDisrupted(Rules::normalizeStatus($_POST['status'] ?? ''));
    $saved = $returned
        ? __('The linked problem is already solved: the service is back to operational.', 'grcmanager')
        : __('State of the service saved.', 'grcmanager');
    Session::addMessageAfterRedirect(
        htmlescape($done
            ? $saved
            : __(
                'The state of this service cannot be changed: check that the service status is enabled and '
                    . 'that the service is shown.',
                'grcmanager'
            )),
        false,
        $done ? INFO : ERROR
    );
    Html::redirect($back . '#grc-service-' . $processId);
}

Menu::header(ServiceStatus::class, ServiceStatus::getTypeName(), $back);
Menu::showSection(ServiceStatus::class);
\GlpiPlugin\Grcmanager\PageHelp::show('servicestatus');
TemplateRenderer::getInstance()->display('@grcmanager/service_status_page.html.twig', ServiceStatus::pageData());
Html::footer();
