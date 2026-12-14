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
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\Export\OdsReader;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\CnilRegisterImport;
use GlpiPlugin\Grcmanager\Services\PrivacyRegister\LegacyRegisterSource;

// Issue #1531 : page du RGPD, refusée avec un message clair tant que la norme n'est pas active.
\GlpiPlugin\Grcmanager\ActiveStandards::checkFor(ProcessingActivity::class);

// Issue #1494 : import d'un registre au format du modèle de la CNIL (classeur ODS). Envoi du fichier,
// aperçu ligne par ligne, application des lignes cochées. Droit de modifier le registre des
// traitements ; entité choisie parmi celles de la session, vérifiée à l'aperçu et à l'application.
// Jeton CSRF des formulaires vérifié par GLPI. Le fichier reçu n'est jamais gardé : seul le registre
// lu (borné) reste en session jusqu'à l'application ou l'annulation. Même aperçu pour la reprise
// du registre de dporegister ou de gdprropa, lu en lecture seule dans leurs tables.
Session::checkRight(ProcessingActivity::$rightname, UPDATE);

$pageUrl = ProcessingActivity::getImportURL();
$errors = [
    OdsReader::ERROR_SIZE    => sprintf(
        __('The file is too large (%d MB at most).', 'grcmanager'),
        intdiv(OdsReader::MAX_FILE_BYTES, 1048576)
    ),
    OdsReader::ERROR_TYPE    => __('The file is not an OpenDocument spreadsheet (.ods).', 'grcmanager'),
    OdsReader::ERROR_ARCHIVE => __('The spreadsheet could not be read: damaged or oversized file.', 'grcmanager'),
    OdsReader::ERROR_XML     => __('The spreadsheet contains content that is not accepted.', 'grcmanager'),
    OdsReader::ERROR_LIMITS  => __('The spreadsheet has too many sheets or rows.', 'grcmanager'),
    'upload'                 => __('No file was received.', 'grcmanager'),
    'empty'                  => __(
        'No processing activity and no contact details were recognised in this file.',
        'grcmanager'
    ),
    'entity'                 => __('You do not have access to this entity.', 'grcmanager'),
    'legacy'                 => __('No processing activity was found in this plugin for this entity.', 'grcmanager'),
];
$fail = static function (string $code) use ($errors, $pageUrl): void {
    Session::addMessageAfterRedirect(htmlescape($errors[$code] ?? $errors['upload']), false, ERROR);
    Html::redirect($pageUrl);
};

if (isset($_POST['preview_cnil_register'])) {
    unset($_SESSION[CnilRegisterImport::SESSION_KEY]);
    $entityId = (int) ($_POST['entities_id'] ?? -1);
    if ($entityId < 0 || !Session::haveAccessToEntity($entityId)) {
        $fail('entity');
    }
    $file = $_FILES['register_file'] ?? null;
    $tooLarge = is_array($file) && in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
    if (
        !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])
    ) {
        $fail($tooLarge ? OdsReader::ERROR_SIZE : 'upload');
    }
    // Lu depuis le fichier temporaire de PHP ; le nom du fichier reçu n'est jamais utilisé.
    $read = OdsReader::read($file['tmp_name']);
    if ($read['error'] !== '') {
        $fail($read['error']);
    }
    $document = CnilRegisterImport::read($read['sheets']);
    unset($read);
    if ($document === null) {
        $fail('empty');
    }
    $_SESSION[CnilRegisterImport::SESSION_KEY] = ['entities_id' => $entityId, 'document' => $document];
    Html::redirect($pageUrl);
}

if (isset($_POST['preview_legacy_register'])) {
    unset($_SESSION[CnilRegisterImport::SESSION_KEY]);
    $entityId = (int) ($_POST['entities_id'] ?? -1);
    if ($entityId < 0 || !Session::haveAccessToEntity($entityId)) {
        $fail('entity');
    }
    $source = (string) ($_POST['source'] ?? '');
    $document = in_array($source, LegacyRegisterSource::available(), true)
        ? LegacyRegisterSource::read($source, $entityId)
        : null;
    if ($document === null) {
        $fail('legacy');
    }
    $_SESSION[CnilRegisterImport::SESSION_KEY] = [
        'entities_id' => $entityId,
        'document'    => $document,
        'source'      => $source,
    ];
    Html::redirect($pageUrl);
}

if (isset($_POST['cancel_cnil_register'])) {
    unset($_SESSION[CnilRegisterImport::SESSION_KEY]);
    Html::redirect(ProcessingActivity::getSearchURL());
}

$pending = $_SESSION[CnilRegisterImport::SESSION_KEY] ?? null;
$pendingEntity = is_array($pending) ? (int) ($pending['entities_id'] ?? -1) : -1;
if (is_array($pending) && !Session::haveAccessToEntity($pendingEntity)) {
    unset($_SESSION[CnilRegisterImport::SESSION_KEY]);
    $fail('entity');
}

if (isset($_POST['apply_cnil_register'])) {
    if (!is_array($pending) || !is_array($pending['document'] ?? null)) {
        Html::redirect($pageUrl);
    }
    $keys = array_values(array_filter(is_array($_POST['keys'] ?? null) ? $_POST['keys'] : [], 'is_string'));
    $source = (string) ($pending['source'] ?? '');
    $allowedSources = [LegacyRegisterSource::DPOREGISTER, LegacyRegisterSource::GDPRROPA];
    $done = CnilRegisterImport::apply(
        $pending['document'],
        $pendingEntity,
        $keys,
        in_array($source, $allowedSources, true) ? $source : CnilRegisterImport::SOURCE_FILE
    );
    unset($_SESSION[CnilRegisterImport::SESSION_KEY]);
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __('Import done: %1$d activities created, %2$d updated, %3$d contact details saved.', 'grcmanager'),
        $done['created'],
        $done['updated'],
        $done['actors']
    )));
    Html::redirect(ProcessingActivity::getSearchURL());
}

$title = __('Import a register in the CNIL format', 'grcmanager');
\GlpiPlugin\Grcmanager\Menu::header(ProcessingActivity::class, $title, ProcessingActivity::getSearchURL());
TemplateRenderer::getInstance()->display('@grcmanager/processing_activity_import.html.twig', [
    'title'        => $title,
    'page_url'     => $pageUrl,
    'list_url'     => ProcessingActivity::getSearchURL(),
    'lines'        => is_array($pending) ? CnilRegisterImport::preview($pending['document'], $pendingEntity) : null,
    'entity_name'  => is_array($pending) ? CnilRegisterImport::entityName($pendingEntity) : '',
    'entity_id'    => Session::getActiveEntity(),
    'max_mb'       => intdiv(OdsReader::MAX_FILE_BYTES, 1048576),
    'sources'      => array_combine(
        LegacyRegisterSource::available(),
        array_map(LegacyRegisterSource::label(...), LegacyRegisterSource::available())
    ),
    'actions'      => [
        CnilRegisterImport::ACTION_CREATE    => __('New', 'grcmanager'),
        CnilRegisterImport::ACTION_UPDATE    => __('To complete', 'grcmanager'),
        CnilRegisterImport::ACTION_UNCHANGED => __('Identical', 'grcmanager'),
        CnilRegisterImport::ACTION_REFUSED   => __('Not allowed', 'grcmanager'),
    ],
]);
Html::footer();
