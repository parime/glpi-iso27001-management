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
use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Grcmanager\ServiceAssurance;
use GlpiPlugin\Grcmanager\ServiceAssuranceActions as Actions;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

// Issue #1900 : actions de l'onglet « Disponibilité et capacité » d'une application (seul écran qui poste ici).
FrameworkConfig::checkEnabled(FrameworkSelection::ISO20000);
Session::checkRight(ServiceAssurance::RIGHTNAME, READ);

// can() et non getFromDB() : l'application doit être visible par la personne (droit natif ET entité).
$appliancesId = (int) ($_POST['appliances_id'] ?? 0);
$service = new Appliance();
if ($appliancesId <= 0 || !$service->can($appliancesId, READ) || $service->isTemplate()) {
    throw new NotFoundHttpException();
}

// Bouton => [droit exigé, message de réussite, traitement].
$rowId = (int) ($_POST['id'] ?? 0);
$actions = [
    'save_service' => [
        UPDATE,
        __('Target and service hours saved.', 'grcmanager'),
        static fn (): ?string => Actions::saveService($service, $_POST),
    ],
    'record_review' => [
        UPDATE,
        __('Review recorded.', 'grcmanager'),
        static fn (): ?string => Actions::recordReview($service, $_POST),
    ],
    'save_outage' => [
        UPDATE,
        __('Outage saved.', 'grcmanager'),
        static fn (): ?string => Actions::saveOutage($service, $_POST),
    ],
    'delete_outage' => [
        PURGE,
        __('Outage deleted.', 'grcmanager'),
        static fn (): ?string => Actions::deleteOutage($service, $rowId),
    ],
    'confirm_month' => [
        UPDATE,
        __('Month confirmed.', 'grcmanager'),
        static fn (): ?string => Actions::confirmMonth($service, $_POST['confirm_month']),
    ],
    'enter_rate' => [
        UPDATE,
        __('Month confirmed.', 'grcmanager'),
        static fn (): ?string => Actions::enterRate($service, $_POST),
    ],
    'save_capacity' => [
        UPDATE,
        __('Resource saved.', 'grcmanager'),
        static fn (): ?string => Actions::saveCapacity($service, $_POST),
    ],
    'delete_capacity' => [
        PURGE,
        __('Resource deleted.', 'grcmanager'),
        static fn (): ?string => Actions::deleteCapacity($service, $rowId),
    ],
    'add_measure' => [
        UPDATE,
        __('Measure saved.', 'grcmanager'),
        static fn (): ?string => Actions::addMeasure($service, $_POST),
    ],
    'read_license' => [
        UPDATE,
        __('Measure saved.', 'grcmanager'),
        static fn (): ?string => Actions::readLicense($service, $rowId),
    ],
    'delete_measure' => [
        PURGE,
        __('Measure deleted.', 'grcmanager'),
        static fn (): ?string => Actions::deleteMeasure($service, (int) $_POST['delete_measure']),
    ],
];
$name = array_key_first(array_intersect_key($actions, $_POST));
if ($name === null) {
    throw new NotFoundHttpException();
}
[$right, $done, $run] = $actions[$name];
if (!ServiceAssurance::canWrite($service, $right)) {
    throw new AccessDeniedHttpException();
}
$error = $name !== 'save_service' && ServiceAssurance::getService($appliancesId) === null
    ? __('Save the target and the service hours first.', 'grcmanager')
    : $run();

Session::addMessageAfterRedirect(htmlescape($error ?? $done), false, $error === null ? INFO : ERROR);
Html::redirect(ServiceAssurance::tabURL($appliancesId));
