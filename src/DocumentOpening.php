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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Services\Evidence\DocumentStateRules as Rules;
use Session;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Issue #2056 : réponse du plugin à l'ouverture d'un document dont les droits ont déjà été vérifiés :
 * le fichier, l'adresse du lien web, ou une page qui explique que le document n'est pas disponible.
 */
final class DocumentOpening
{
    /**
     * Adresse d'ouverture d'un lien web servi sans page propre (front/document.open.php).
     *
     * @param array<string, int|string> $query
     */
    public static function getURL(array $query): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/document.open.php?' . http_build_query($query);
    }

    /** Réponse pour un document dont l'état n'est pas « absent » (DocumentState::of()). */
    public static function respond(Document $document): Response
    {
        if (DocumentState::of($document->fields) === Rules::LINK) {
            // Adresse lue dans la fiche du document et limitée à http(s), jamais dans la requête.
            return new RedirectResponse(Rules::webLink((string) $document->fields['link']), 302, [
                'Referrer-Policy' => 'no-referrer',
                'Cache-Control'   => 'no-store',
            ]);
        }

        return $document->getAsResponse();
    }

    /** Même trace qu'un téléchargement par GLPI : registre des documents restreints, sinon journal facultatif. */
    public static function record(int $documentsId): void
    {
        $usersId = (int) Session::getLoginUserID();
        $source = RestrictedDocument::sourceOf($documentsId);
        if ($source !== null) {
            DocumentAccess::log($documentsId, $source['itemtype'], $source['items_id'], $usersId);

            return;
        }
        DocumentDownload::recordOpening($documentsId);
    }

    /** Marche à suivre pour un PDF figé à l'approbation, absent ou qui ne correspond plus à son empreinte. */
    public static function frozenHelp(): string
    {
        return __(
            'The frozen PDF of this version is no longer on the server, or it was changed after the approval. '
                . 'Ask your GLPI administrator to restore it from a backup.',
            'grcmanager'
        );
    }

    /**
     * Page affichée quand l'adresse d'un document absent est quand même ouverte.
     *
     * @param string $help      marche à suivre (vide : restauration par l'administrateur)
     * @param string $backUrl   page d'où vient la personne
     * @param string $backLabel titre de cette page
     */
    public static function showMissing(string $name, string $help, string $backUrl, string $backLabel): void
    {
        $title = __('Document not available', 'grcmanager');
        http_response_code(404);
        AuditorAccess::header($title, $backUrl);
        TemplateRenderer::getInstance()->display('@grcmanager/document_missing.html.twig', [
            'name'       => $name,
            'help'       => $help,
            'back_url'   => $backUrl,
            'back_label' => $backLabel,
        ]);
        AuditorAccess::footer();
    }
}
