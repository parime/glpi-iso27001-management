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

namespace GlpiPlugin\Grcmanager;

use Document;
use GlpiPlugin\Grcmanager\Services\Evidence\DocumentStateRules as Rules;

/**
 * Issue #2056 : seul endroit du plugin qui dit si un document s'ouvre (fichier présent, lien web) ou non
 * (fichier absent du disque, aucune adresse utilisable), pour ne jamais proposer un lien mort.
 *
 * Une instance sert à une liste : les documents annoncés par load() sont lus en une requête (LinkedItems).
 * L'état d'un document n'est donné qu'à qui peut l'ouvrir ; pour les autres, le lien reste celui d'avant.
 *
 * Forme donnée aux gabarits (`_document_link.html.twig`) : `state`, `url` (vide si absent), `host` (lien web).
 */
final class DocumentState
{
    private LinkedItems $items;

    public function __construct(?LinkedItems $items = null)
    {
        $this->items = $items ?? new LinkedItems();
    }

    /**
     * @param iterable<int|string|null> $ids
     */
    public function load(iterable $ids): self
    {
        $this->items->load(Document::class, $ids);

        return $this;
    }

    /**
     * Chemin du fichier sur le disque, ou chaîne vide s'il n'y est pas.
     *
     * @param array<string, mixed>|null $fields ligne du document (`filepath`)
     */
    public static function path(?array $fields): string
    {
        $relative = Rules::relativePath((string) ($fields['filepath'] ?? ''));
        $path = $relative === '' ? '' : GLPI_DOC_DIR . '/' . $relative;

        return $path !== '' && is_file($path) ? $path : '';
    }

    /**
     * @param array<string, mixed>|null $fields ligne du document (`filepath`, `link`)
     */
    public static function of(?array $fields): string
    {
        return Rules::state(self::path($fields) !== '', (string) ($fields['link'] ?? ''));
    }

    /**
     * Document que la personne a le droit d'ouvrir à l'adresse $url du plugin : l'appelant l'a vérifié.
     *
     * @param array<string, mixed>|null $fields ligne du document (`filepath`, `link`)
     * @return array{state: string, url: string, host: string}
     */
    public static function describe(?array $fields, string $url): array
    {
        $state = self::of($fields);

        return [
            'state' => $state,
            'url'   => $state === Rules::MISSING ? '' : $url,
            'host'  => $state === Rules::LINK ? Rules::host((string) $fields['link']) : '',
        ];
    }

    /**
     * PDF figé par le plugin : toujours un fichier, jamais une adresse. Null si aucun n'a été produit.
     *
     * @return array{state: string, url: string, host: string}|null
     */
    public function frozen(int $documentsId, string $url): ?array
    {
        if ($documentsId <= 0) {
            return null;
        }
        $filepath = $this->items->get(Document::class, $documentsId)->fields['filepath'] ?? '';

        return self::describe(['filepath' => $filepath], $url);
    }

    /**
     * Document servi par GLPI (front/document.send.php). Null si aucun document n'est donné.
     *
     * Les droits sont ceux de GLPI (Document::canViewFile()). Ils ne sont demandés que pour un document
     * sans fichier : avec un fichier, le lien est le même pour tous et GLPI répond au clic.
     *
     * @param array<string, int|string> $context objet par lequel le document se lit (`itemtype`, `items_id`)
     * @param bool $readable l'appelant a déjà vérifié que la personne peut lire ce document
     * @return array{state: string, url: string, host: string}|null
     */
    public function download(int $documentsId, array $context = [], bool $readable = false): ?array
    {
        if ($documentsId <= 0) {
            return null;
        }
        $query = ['docid' => $documentsId] + $context;
        $file = ['state' => Rules::FILE, 'url' => self::coreURL($query), 'host' => ''];
        $document = $this->items->get(Document::class, $documentsId);
        if ($document === null) {
            return ['state' => Rules::MISSING, 'url' => '', 'host' => ''];
        }
        if (
            self::of($document->fields) === Rules::FILE
            || !($readable || $this->items->can(Document::class, $documentsId) || $document->canViewFile($context))
        ) {
            return $file;
        }

        return self::describe($document->fields, DocumentOpening::getURL($query));
    }

    /**
     * @param array<string, int|string> $query
     */
    public static function coreURL(array $query): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/front/document.send.php?' . http_build_query($query);
    }
}
