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

namespace GlpiPlugin\Grcmanager\Services\Scanner;

/**
 * Issue #2017 : dossier surveillé des rapports de tests d'intrusion illisible ou refusé. Le motif donne le
 * message traduit (ScanFolder::reasonLabel()).
 */
final class ScanFolderException extends \RuntimeException
{
    public const DENIED = 'folder_denied';
    public const LINK = 'folder_link';
    public const MISSING = 'folder_missing';
    public const UNREADABLE = 'folder_unreadable';
    public const TOO_MANY = 'too_many';
    public const BUSY = 'busy';
    /** Motif propre à un fichier : lui seul est refusé. */
    public const FILE_UNREADABLE = 'file_unreadable';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
