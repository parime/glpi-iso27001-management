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
use Glpi\Exception\Http\BadRequestHttpException;
use GlpiPlugin\Grcmanager\CustomerQuestionnaire;
use GlpiPlugin\Grcmanager\CustomerQuestionnaireQuestion;
use GlpiPlugin\Grcmanager\QuestionnaireAnswer;
use GlpiPlugin\Grcmanager\Services\Control\EvidenceUploadRules;
use GlpiPlugin\Grcmanager\Services\Questionnaire\CustomerQuestionnaireCsv;

// Issue #544 : fichier du questionnaire d'un client. Export du questionnaire rempli (lecture du
// questionnaire), import du fichier du client en deux temps : aperçu (colonnes à vérifier), puis
// enregistrement sur confirmation (modification du questionnaire). Même mécanisme que le fichier de
// réponses d'un fournisseur (supplierevaluationfile.php). Jeton CSRF contrôlé par GLPI.
Session::checkRight(CustomerQuestionnaire::RIGHTNAME, READ);

$key = CustomerQuestionnaireQuestion::SESSION_KEY;
$questionnaire = new CustomerQuestionnaire();
$id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
if ($id <= 0) {
    throw new BadRequestHttpException();
}
if (!$questionnaire->getFromDB($id)) {
    Html::redirect(CustomerQuestionnaire::getSearchURL());
}

// Fichier en attente : seul un jeton aléatoire créé ici est gardé en session (clé à part), le chemin
// est reconstruit sous GLPI_TMP_DIR ; rien du chemin ne vient de la requête.
$pendingFile = static function () use ($key): string {
    $token = $_SESSION[$key . '_file'] ?? '';

    return is_string($token) && preg_match('/^[0-9a-f]{24}$/', $token) === 1
        ? GLPI_TMP_DIR . '/grcmanager-customer-' . $token . '.csv'
        : '';
};
$forget = static function () use ($key, $pendingFile): void {
    $real = realpath($pendingFile()) ?: '';
    if ($real !== '' && str_starts_with($real, (realpath(GLPI_TMP_DIR) ?: '/nonexistent') . DIRECTORY_SEPARATOR)) {
        // Chemin créé par le serveur (nom aléatoire gardé en session) et vérifié sous GLPI_TMP_DIR.
        // nosemgrep: php.lang.security.unlink-use.unlink-use
        @unlink($real);
    }
    unset($_SESSION[$key], $_SESSION[$key . '_file']);
};

if (isset($_GET['export'])) {
    $questionnaire->check($id, READ);
    $content = CustomerQuestionnaireQuestion::export($questionnaire);
    header('Content-Type: text/csv; charset=UTF-8');
    $fileName = CustomerQuestionnaireQuestion::fileName($questionnaire);
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('X-Content-Type-Options: nosniff');
    echo $content;

    return;
}

$questionnaire->check($id, UPDATE);
$back = CustomerQuestionnaire::getFormURLWithID($id);

if (isset($_POST['cancel'])) {
    $forget();
    Html::redirect($back);
}

if (isset($_POST['upload'])) {
    $forget();
    $file = $_FILES['questionnaire_file'] ?? null;
    if (
        !is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK
        || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])
    ) {
        Session::addMessageAfterRedirect(htmlescape(__('The file could not be received.', 'grcmanager')), false, ERROR);
        Html::redirect($back);
    }
    if ((int) $file['size'] > CustomerQuestionnaireCsv::MAX_BYTES) {
        Session::addMessageAfterRedirect(
            htmlescape(CustomerQuestionnaireQuestion::errorMessage(CustomerQuestionnaireCsv::ERROR_TOO_LARGE)),
            false,
            ERROR
        );
        Html::redirect($back);
    }
    $token = bin2hex(random_bytes(12));
    $stored = GLPI_TMP_DIR . '/grcmanager-customer-' . $token . '.csv';
    if (!move_uploaded_file($file['tmp_name'], $stored)) {
        Session::addMessageAfterRedirect(htmlescape(__('The file could not be received.', 'grcmanager')), false, ERROR);
        Html::redirect($back);
    }
    $name = EvidenceUploadRules::safeName(basename((string) ($file['name'] ?? ''))) ?? 'questionnaire.csv';
    $_SESSION[$key] = ['questionnaire' => $id, 'name' => $name];
    $_SESSION[$key . '_file'] = $token;
}

$pending = $_SESSION[$key] ?? null;
$pendingPath = $pendingFile();
$valid = is_array($pending) && (int) ($pending['questionnaire'] ?? 0) === $id && $pendingPath !== ''
    && str_starts_with(realpath($pendingPath) ?: '', (realpath(GLPI_TMP_DIR) ?: '/nonexistent') . DIRECTORY_SEPARATOR)
    && is_readable($pendingPath);
if (!$valid) {
    $forget();
    if (isset($_POST['confirm'])) {
        throw new BadRequestHttpException();
    }
    Html::redirect($back);
}

$wanted = isset($_POST['columns']) && is_array($_POST['columns']) ? $_POST['columns'] : null;
$analysis = CustomerQuestionnaireQuestion::analyse((string) file_get_contents($pendingPath), $wanted);

if (isset($_POST['confirm'])) {
    if ($analysis['error'] !== null) {
        $forget();
        Session::addMessageAfterRedirect(
            htmlescape(CustomerQuestionnaireQuestion::errorMessage((string) $analysis['error'])),
            false,
            ERROR
        );
        Html::redirect($back);
    }
    $result = CustomerQuestionnaireQuestion::import($questionnaire, $analysis, (string) $pending['name']);
    $forget();
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __('%1$d question(s) added, %2$d updated, %3$d unchanged.', 'grcmanager'),
        $result['added'],
        $result['updated'],
        $result['unchanged']
    )));
    Html::redirect(CustomerQuestionnaireQuestion::pageURL($id));
}

if ($analysis['error'] !== null && $analysis['header'] === []) {
    // Fichier illisible : rien à corriger dans l'aperçu.
    $forget();
    Session::addMessageAfterRedirect(
        htmlescape(CustomerQuestionnaireQuestion::errorMessage((string) $analysis['error'])),
        false,
        ERROR
    );
    Html::redirect($back);
}

\GlpiPlugin\Grcmanager\Menu::header(
    QuestionnaireAnswer::class,
    __('Import of the customer questionnaire', 'grcmanager')
);
\GlpiPlugin\Grcmanager\PageHelp::show('customerquestionnairefile');
TemplateRenderer::getInstance()->display(
    '@grcmanager/customer_questionnaire_import.html.twig',
    CustomerQuestionnaireQuestion::previewData($questionnaire, $analysis, (string) $pending['name'])
);
Html::footer();
