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

use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlAutoTest;
use GlpiPlugin\Grcmanager\Nonconformity;

// Issue #1440 : onglet « Tests automatiques » d'une mesure (création, modification, relevé à la
// demande, suppression, ticket et non-conformité proposés sur clic). Tout passe par le droit de
// modifier la mesure (dans son entité), plus le droit de voir l'indicateur pour choisir ou régler
// la règle (ControlAutoTest). Pas de fiche propre : retour à l'onglet de la mesure. Le jeton CSRF
// est vérifié par GLPI sur chaque envoi.
Session::checkRight(Control::$rightname, UPDATE);

if (isset($_POST['add'])) {
    $control = new Control();
    $control->check((int) ($_POST['plugin_grcmanager_controls_id'] ?? 0), UPDATE);
    if (ControlAutoTest::createFor($control, $_POST) > 0) {
        Session::addMessageAfterRedirect(htmlescape(__('Automated test added.', 'grcmanager')));
    }
    Html::redirect(ControlAutoTest::getControlTabURL($control->getID()));
}

$test = new ControlAutoTest();
$test->check((int) ($_POST['id'] ?? 0), UPDATE);
$controlsId = (int) $test->fields['plugin_grcmanager_controls_id'];

if (isset($_POST['update'])) {
    if ($test->updateRule($_POST)) {
        Session::addMessageAfterRedirect(htmlescape(__('Automated test saved.', 'grcmanager')));
    }
} elseif (isset($_POST['evaluate'])) {
    // Relevé à la demande : dernière valeur enregistrée de l'indicateur, sans relancer sa source.
    $test->evaluate(false);
    Session::addMessageAfterRedirect(htmlescape(__('Automated test checked.', 'grcmanager')));
} elseif (isset($_POST['archive_history'])) {
    // Issue #2012 : historique joint aux preuves de la mesure, donc au dossier de preuves.
    $control = $test->getControl();
    if ($control === null || !ControlAutoTest::canArchive($control)) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $archived = $test->archiveHistory();
    Session::addMessageAfterRedirect(htmlescape(match (true) {
        $archived['created'] => __(
            'History added to the documents of the control: it is now part of the evidence pack.',
            'grcmanager'
        ),
        $archived['id'] > 0  => __('This history is already among the evidence of the control.', 'grcmanager'),
        default              => __('No history was added to the evidence.', 'grcmanager'),
    }), false, $archived['id'] > 0 ? INFO : ERROR);
} elseif (isset($_POST['create_ticket'])) {
    Session::checkRight(Ticket::$rightname, CREATE);
    $ticketsId = $test->createTicket();
    if ($ticketsId > 0) {
        Html::redirect(Ticket::getFormURLWithID($ticketsId));
    }
    Session::addMessageAfterRedirect(
        htmlescape(__('The automated test is not failing: no ticket was created.', 'grcmanager')),
        false,
        WARNING
    );
} elseif (isset($_POST['open_nonconformity'])) {
    if (!Nonconformity::canCreate()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $ncId = $test->openNonconformity();
    if ($ncId > 0) {
        Html::redirect(Nonconformity::getFormURLWithID($ncId));
    }
    Session::addMessageAfterRedirect(
        htmlescape(__('The automated test is not failing: no non-conformity was opened.', 'grcmanager')),
        false,
        WARNING
    );
} elseif (isset($_POST['purge'])) {
    $test->check($test->getID(), PURGE);
    $test->delete(['id' => $test->getID()], true);
}

Html::redirect(ControlAutoTest::getControlTabURL($controlsId));
