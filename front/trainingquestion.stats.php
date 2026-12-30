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
use GlpiPlugin\Grcmanager\Services\Export\Csv;
use GlpiPlugin\Grcmanager\Services\Training\QuestionStatsRules;
use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\TrainingQuestion;
use GlpiPlugin\Grcmanager\TrainingQuestionStats;

/**
 * Issue #1384 : statistiques par question de la banque d'une formation (taux de réussite, réponses
 * fausses les plus choisies, questions jamais posées), filtrées par période, entité et session, et
 * leur export CSV. Ouverte depuis l'onglet « Banque de questions » ; droit de lecture des
 * formations, dans les entités de la session. Taux agrégés seulement, rien de nominatif.
 */
Session::checkRight(Training::$rightname, READ);

$requested = (int) ($_GET['trainings_id'] ?? 0);
if ($requested <= 0) {
    // Page d'une banque de questions, ouverte depuis son onglet : sans formation, la requête est
    // invalide (même règle que les points d'envoi des formulaires de l'onglet, issue #1114).
    throw new \Glpi\Exception\Http\BadRequestHttpException();
}
$bankId = TrainingQuestion::bankTrainingId($requested);
$bank = new Training();
if ($bankId <= 0 || !$bank->getFromDB($bankId) || !$bank->can($bank->getID(), READ)) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$scope = TrainingQuestionStats::scope($bankId);
$filters = TrainingQuestionStats::filters($_GET, $scope);
$report = TrainingQuestionStats::report($bankId, $filters);

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    $filename = 'statistiques-questions-' . $bankId . '-' . date('Y-m-d') . '.csv';
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8, pour qu'Excel affiche correctement les accents.
    foreach (TrainingQuestionStats::csvRows($report) as $line) {
        fputcsv($out, Csv::neutralizeRow($line), ';');
    }
    fclose($out);
    exit;
}

$title = __('Statistics per question', 'grcmanager');
\GlpiPlugin\Grcmanager\Menu::header(Training::class, $title);

global $CFG_GLPI;
$action = $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/trainingquestion.stats.php';
$entities = TrainingQuestionStats::entityOptions($scope);
$query = array_filter([
    'trainings_id' => $bankId,
    'date_from'    => $filters['date_from'],
    'date_to'      => $filters['date_to'],
    'entities_id'  => $filters['entities_id'] >= 0 ? $filters['entities_id'] : null,
    'sessions_id'  => $filters['sessions_id'] > 0 ? $filters['sessions_id'] : null,
], static fn ($value): bool => $value !== null && $value !== '');

TemplateRenderer::getInstance()->display('@grcmanager/training_question_stats.html.twig', [
    'bank_id'       => $bankId,
    'bank_title'    => (string) $bank->fields['title'],
    'bank_url'      => Training::getFormURLWithID($bankId),
    'action'        => $action,
    'filters'       => $filters,
    'entities'      => $entities,
    'show_entities' => count($entities) > 1,
    'sessions'      => $scope,
    'report'        => $report,
    'export_url'    => $action . '?' . http_build_query($query + ['export' => 'csv']),
    'good_rate'     => QuestionStatsRules::GOOD_RATE,
    'weak_rate'     => QuestionStatsRules::WEAK_RATE,
]);

Html::footer();
