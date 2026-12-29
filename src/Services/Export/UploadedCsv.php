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

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Services\Export;

/**
 * Issue #1902 : contenu d'un fichier CSV envoyé par un formulaire, en UTF-8. Le fichier n'est pas gardé.
 */
final class UploadedCsv
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    /** Contenu du fichier envoyé dans le champ $field ; null s'il manque, est vide ou dépasse 2 Mo. */
    public static function read(string $field): ?string
    {
        $file = $_FILES[$field] ?? null;
        if (
            !is_array($file) || !is_string($file['tmp_name'] ?? null)
            || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_uploaded_file($file['tmp_name']) || (int) $file['size'] > self::MAX_BYTES
        ) {
            return null;
        }
        $content = (string) file_get_contents($file['tmp_name']);

        return mb_check_encoding($content, 'UTF-8')
            ? $content
            : (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }
}
