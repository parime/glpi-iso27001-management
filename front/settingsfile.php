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
use GlpiPlugin\Grcmanager\Config\Block\SettingsFileBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Settings\SettingsFile;
use GlpiPlugin\Grcmanager\Services\Settings\SettingsFileStore;

// Issue #1450 : réglages du plugin en fichier YAML. Export (téléchargement), envoi d'un fichier puis
// aperçu des différences, application des lignes cochées. Droit de modifier la configuration du
// plugin pour tout ; l'application exige aussi les droits vérifiés par SettingsFileStore::canApply().
// Jeton CSRF des formulaires vérifié par GLPI.
Session::checkRight(Installer::RIGHT_NAME, UPDATE);

$configUrl = ConfigTabs::anchorUrl(SettingsFileBlock::ANCHOR);
$pageUrl = SettingsFileBlock::pageUrl();
$errors = SettingsFileStore::errorLabels();

if (isset($_POST['export_settings_file'])) {
    $yaml = SettingsFileStore::export();
    header('Content-Type: application/yaml; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . SettingsFileStore::fileName() . '"');
    header('Content-Length: ' . strlen($yaml));
    header('X-Content-Type-Options: nosniff');
    echo $yaml;
    exit;
}

if (isset($_POST['preview_settings_file'])) {
    unset($_SESSION[SettingsFileStore::SESSION_KEY]);
    $file = $_FILES['settings_file'] ?? null;
    $tooLarge = is_array($file) && in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
    if (
        !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])
    ) {
        $error = $errors[$tooLarge ? SettingsFile::ERROR_SIZE : 'upload'];
        Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
        Html::redirect($configUrl);
    }
    if ((int) $file['size'] > SettingsFile::MAX_BYTES) {
        Session::addMessageAfterRedirect(htmlescape($errors[SettingsFile::ERROR_SIZE]), false, ERROR);
        Html::redirect($configUrl);
    }
    // Lu depuis le fichier temporaire de PHP, une unité de plus que la limite pour la détecter ; le
    // nom du fichier reçu n'est jamais utilisé.
    $content = (string) file_get_contents($file['tmp_name'], false, null, 0, SettingsFile::MAX_BYTES + 1);
    $preview = SettingsFileStore::preview($content);
    unset($content);
    if ($preview['error'] !== '') {
        Session::addMessageAfterRedirect(htmlescape($errors[$preview['error']] ?? $errors['upload']), false, ERROR);
        Html::redirect($configUrl);
    }
    // Seul le document lu est gardé (borné par la taille du fichier), jamais le fichier.
    $_SESSION[SettingsFileStore::SESSION_KEY] = ['document' => $preview['document']];
    Html::redirect($pageUrl);
}

if (isset($_POST['cancel_settings_file'])) {
    unset($_SESSION[SettingsFileStore::SESSION_KEY]);
    Html::redirect($configUrl);
}

if (isset($_POST['apply_settings_file'])) {
    $pending = $_SESSION[SettingsFileStore::SESSION_KEY]['document'] ?? null;
    if (!SettingsFileStore::canApply()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    if (!is_array($pending)) {
        Html::redirect($configUrl);
    }
    $keys = array_values(array_filter(
        is_array($_POST['keys'] ?? null) ? $_POST['keys'] : [],
        'is_string'
    ));
    $changed = SettingsFileStore::apply($pending, $keys);
    unset($_SESSION[SettingsFileStore::SESSION_KEY]);
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        _n(
            '%d setting changed (see the audit log).',
            '%d settings changed (see the audit log).',
            $changed,
            'grcmanager'
        ),
        $changed
    )));
    Html::redirect($configUrl);
}

// Aperçu de l'import en attente, ou rappel de la marche à suivre quand aucun fichier n'a été envoyé.
$pending = $_SESSION[SettingsFileStore::SESSION_KEY]['document'] ?? null;
$diff = is_array($pending) ? SettingsFileStore::diff($pending) : null;
if ($diff !== null) {
    $diff['lines'] = array_map(\GlpiPlugin\Grcmanager\SettingLabel::describe(...), $diff['lines']);
}

$title = __('Import a settings file', 'grcmanager');
Html::header($title, $_SERVER['PHP_SELF'], 'config', 'plugin');
\GlpiPlugin\Grcmanager\Menu::pageTitle($title);
TemplateRenderer::getInstance()->display('@grcmanager/settings_file_preview.html.twig', [
    'title'         => $title,
    'page_url'      => $pageUrl,
    'config_url'    => $configUrl,
    'diff'          => $diff,
    'can_apply'     => SettingsFileStore::canApply(),
    'reasons'       => SettingsFileStore::reasonLabels(),
    'status_change' => SettingsFile::STATUS_CHANGE,
    'max_kb'        => intdiv(SettingsFile::MAX_BYTES, 1024),
]);
Html::footer();
