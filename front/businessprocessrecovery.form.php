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

// Issue #1114 : point d'envoi des formulaires de l'onglet (POST), sans écran propre ; ouvert
// directement, il répond « requête invalide » au lieu de renvoyer vers l'accueil.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// Issue #377, troisième étape : temps de reprise mesuré d'un processus (onglet « Stratégie de
// reprise », ou salle de crise). Ajouter ou retirer un test exige de pouvoir modifier le processus
// (droit de la continuité et entité) ; le rattacher à un exercice exige de pouvoir lire son incident.
Session::checkRight(\GlpiPlugin\Grcmanager\BusinessProcess::$rightname, UPDATE);
$process = new \GlpiPlugin\Grcmanager\BusinessProcess();
$recovery = new \GlpiPlugin\Grcmanager\BusinessProcessRecovery();

if (isset($_POST['add'])) {
    $process->check((int) ($_POST['plugin_grcmanager_businessprocesses_id'] ?? 0), UPDATE);
    $exerciseId = (int) ($_POST[\GlpiPlugin\Grcmanager\BusinessProcessRecovery::EXERCISE_FIELD] ?? 0);
    // Exercice illisible (droit des incidents, entité) : introuvable pour la personne.
    if ($exerciseId > 0 && \GlpiPlugin\Grcmanager\BusinessProcessRecovery::readableExercise($exerciseId) === null) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    // Issue #733 : élément testé, parmi les dépendances lisibles du processus.
    $asset = is_string($_POST['asset'] ?? null) ? trim($_POST['asset']) : '';
    $assets = \GlpiPlugin\Grcmanager\BusinessProcessRecovery::assetChoices($process);
    if ($asset !== '' && !array_key_exists($asset, $assets)) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $testsId = (int) $recovery->add([
        'plugin_grcmanager_businessprocesses_id'                   => (int) $process->getID(),
        \GlpiPlugin\Grcmanager\BusinessProcessRecovery::EXERCISE_FIELD => $exerciseId,
        'test_date'                                                => (string) ($_POST['test_date'] ?? ''),
        'measured_minutes'                                         => $_POST['measured_minutes'] ?? 0,
        // Issue #733 : perte de données mesurée, type d'exercice et élément testé.
        'measured_rpo_minutes'                                     => $_POST['measured_rpo_minutes'] ?? null,
        'exercise_type'                                            => (string) ($_POST['exercise_type'] ?? ''),
        'asset'                                                    => $asset,
        'comment'                                                  => (string) ($_POST['comment'] ?? ''),
    ]);
    // Issue #1647 : preuve envoyée avec le test (facultative).
    if ($testsId > 0 && $recovery->getFromDB($testsId)) {
        $recovery->attachUploadedEvidence($_FILES['evidence_file'] ?? null);
    }
} elseif (isset($_POST['attach_evidence'])) {
    // Issue #1647 : preuve jointe ensuite à un test enregistré.
    if (!$recovery->getFromDB((int) ($_POST['id'] ?? 0))) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $process->check((int) $recovery->fields['plugin_grcmanager_businessprocesses_id'], UPDATE);
    if (!$recovery->canAttachEvidence()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    if (!$recovery->attachUploadedEvidence($_FILES['evidence_file'] ?? null)) {
        Session::addMessageAfterRedirect(
            htmlescape(__('Choose the file to attach.', 'grcmanager')),
            false,
            ERROR
        );
    }
} elseif (isset($_POST['remove_evidence'])) {
    if (!$recovery->getFromDB((int) ($_POST['id'] ?? 0))) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $process->check((int) $recovery->fields['plugin_grcmanager_businessprocesses_id'], UPDATE);
    // Seule une preuve de ce test se retire ici ; un autre document est introuvable.
    if (!$recovery->removeEvidence((int) ($_POST['documents_id'] ?? 0))) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
} elseif (isset($_POST['purge'])) {
    if (!$recovery->getFromDB((int) ($_POST['id'] ?? 0))) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    $process->check((int) $recovery->fields['plugin_grcmanager_businessprocesses_id'], UPDATE);
    $recovery->delete(['id' => (int) $recovery->getID()], true);
}

Html::back();

