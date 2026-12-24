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
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\AccountActivity\AccountActivityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Export\Csv;
use Html;
use Log;
use PluginGrcmanagerSecurityIncident;
use Session;
use User;

/**
 * Issue #1823 : extrait figé de l'activité d'un compte, joint à un incident de sécurité comme preuve.
 *
 * L'extrait reprend les filtres de la vue et les mêmes règles de lecture (une ligne que la personne
 * ne peut pas lire est comptée, jamais nommée), au plus Rules::EXTRACT_MAX lignes par source. Il est
 * écrit en CSV et en PDF ; le PDF porte l'empreinte SHA-256 du CSV. Les deux documents sont joints
 * à l'incident : SecurityIncidentEvidence les inscrit au registre des preuves (empreinte de chaque
 * fichier, entrée « seal » du journal d'audit) et RestrictedDocument les réserve aux lecteurs de
 * l'incident.
 */
final class AccountActivityExtract
{
    /**
     * Lignes de l'extrait, par source.
     *
     * @param array{from: string, to: string, itemtype: string, action: string} $filters
     * @return array<string, array{total: int, rows: list<array<string, mixed>>, hidden: int, truncated: bool}>
     */
    public static function collect(User $user, array $filters): array
    {
        $extract = [];
        foreach (Rules::sources($filters['action'], $filters['itemtype']) as $source) {
            $read = AccountActivity::read($source, $user, $filters, 0, Rules::EXTRACT_MAX);
            $extract[$source] = $read + ['truncated' => $read['total'] > Rules::EXTRACT_MAX];
        }

        return $extract;
    }

    /** @return list<string> */
    public static function csvHeaders(): array
    {
        return [
            __('Source', 'grcmanager'),
            __('Date', 'grcmanager'),
            __('Action', 'grcmanager'),
            __('Item type', 'grcmanager'),
            __('Item', 'grcmanager'),
            __('Field', 'grcmanager'),
            __('Old value', 'grcmanager'),
            __('New value', 'grcmanager'),
            __('Details', 'grcmanager'),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return list<string>
     */
    public static function csvRow(array $row): array
    {
        $source = (string) ($row['source'] ?? '');

        return [
            AccountActivity::sourceLabels()[$source] ?? $source,
            (string) ($row['date'] ?? ''),
            (string) ($row['action'] ?? ''),
            (string) ($row['type'] ?? ''),
            (string) ($row['name'] ?? ''),
            (string) ($row['field'] ?? ''),
            (string) ($row['old'] ?? ''),
            (string) ($row['new'] ?? ''),
            (string) ($row['account'] ?? $row['message'] ?? $row['restricted_source'] ?? ''),
        ];
    }

    /**
     * CSV de l'extrait (UTF-8 avec BOM, séparateur « ; », cellules neutralisées), suivi d'une ligne
     * par source pour les lignes non détaillées et les lignes au-delà du plafond.
     *
     * @param array<string, array{total: int, rows: list<array<string, mixed>>, hidden: int, truncated: bool}> $extract
     */
    public static function csv(array $extract): string
    {
        $out = fopen('php://temp', 'w+');
        if ($out === false) {
            return '';
        }
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, Csv::neutralizeRow(self::csvHeaders()), ';', '"', '');
        foreach ($extract as $part) {
            foreach ($part['rows'] as $row) {
                fputcsv($out, Csv::neutralizeRow(self::csvRow($row)), ';', '"', '');
            }
        }
        foreach ($extract as $source => $part) {
            $label = AccountActivity::sourceLabels()[$source] ?? $source;
            if ($part['hidden'] > 0) {
                fputcsv($out, Csv::neutralizeRow([$label, '', sprintf(
                    __('%d line(s) about items you cannot read, not detailed', 'grcmanager'),
                    $part['hidden']
                )]), ';', '"', '');
            }
            if ($part['truncated']) {
                fputcsv($out, Csv::neutralizeRow([$label, '', sprintf(
                    __('%1$d line(s) in total, only the %2$d most recent are in this extract', 'grcmanager'),
                    $part['total'],
                    Rules::EXTRACT_MAX
                )]), ';', '"', '');
            }
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * HTML du PDF de l'extrait, avec l'empreinte du CSV.
     *
     * @param array{from: string, to: string, itemtype: string, action: string} $filters
     * @param array<string, array{total: int, rows: list<array<string, mixed>>, hidden: int, truncated: bool}> $extract
     */
    public static function renderHtml(
        User $user,
        array $filters,
        array $extract,
        string $hash,
        PluginGrcmanagerSecurityIncident $incident
    ): string {
        $reference = (string) ($incident->fields['reference'] ?? '');

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/account_activity.html.twig', [
            'report_title' => sprintf(__('Account activity: %s', 'grcmanager'), (string) $user->fields['name']),
            'generated_at' => Html::convDateTime($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')),
            'generated_by' => getUserName((int) Session::getLoginUserID()),
            'account'      => (string) $user->getFriendlyName() . ' (' . (string) $user->fields['name'] . ')',
            'incident'     => ($reference !== '' ? $reference : '#' . $incident->getID())
                . ' - ' . (string) $incident->fields['name'],
            'filters'      => $filters,
            'itemtype'     => $filters['itemtype'] !== '' && class_exists($filters['itemtype'])
                && is_a($filters['itemtype'], \CommonGLPI::class, true)
                ? (string) $filters['itemtype']::getTypeName(1) : '',
            'action'       => AccountActivity::actionLabels()[$filters['action']] ?? '',
            'extract'      => $extract,
            'sources'      => AccountActivity::sourceLabels(),
            'max'          => Rules::EXTRACT_MAX,
            'hash'         => $hash,
        ]);
    }

    /**
     * Joint l'extrait (CSV et PDF) à l'incident. Renvoie l'empreinte du CSV et les documents créés,
     * ou null en cas d'échec. Le droit de modifier l'incident est vérifié par l'appelant.
     *
     * @param array{from: string, to: string, itemtype: string, action: string} $filters
     * @return array{hash: string, documents: list<int>}|null
     */
    public static function attach(PluginGrcmanagerSecurityIncident $incident, User $user, array $filters): ?array
    {
        if ($incident->isNewItem() || !$incident->canUpdateItem()) {
            return null;
        }
        $extract = self::collect($user, $filters);
        $csv = self::csv($extract);
        $hash = hash('sha256', $csv);
        $base = sprintf(
            'activite-%s-%s-%s-%s',
            self::slug((string) $user->fields['name']),
            $filters['from'],
            $filters['to'],
            substr($hash, 0, 8)
        );
        $title = sprintf(
            __('Account activity extract - %1$s (%2$s to %3$s)', 'grcmanager'),
            (string) $user->fields['name'],
            $filters['from'],
            $filters['to']
        );
        $files = [
            $base . '.csv' => $csv,
            $base . '.pdf' => PdfRenderer::renderHtmlToPdf(
                self::renderHtml($user, $filters, $extract, $hash, $incident),
                'landscape'
            ),
        ];
        $documents = [];
        foreach ($files as $fileName => $content) {
            $documentsId = self::document($incident, $fileName, $content, $title);
            if ($documentsId <= 0) {
                return null;
            }
            $documents[] = $documentsId;
        }
        Log::history(
            (int) $incident->getID(),
            PluginGrcmanagerSecurityIncident::class,
            [0, '', sprintf(
                __('Account activity extract of %1$s attached (SHA-256 %2$s)', 'grcmanager'),
                (string) $user->fields['name'],
                $hash
            )],
            '',
            Log::HISTORY_LOG_SIMPLE_MESSAGE
        );
        AuditLog::record('export', AccountActivity::class, (int) $user->getID(), (int) $incident->getID(), 'success', [
            'account'   => (string) $user->fields['name'],
            'from'      => $filters['from'],
            'to'        => $filters['to'],
            'itemtype'  => $filters['itemtype'],
            'action'    => $filters['action'],
            'sha256'    => $hash,
            'documents' => $documents,
        ]);

        return ['hash' => $hash, 'documents' => $documents];
    }

    /** Nom de fichier sûr tiré de l'identifiant de connexion. */
    public static function slug(string $login): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9._-]+/', '-', strtolower($login)), '-.');

        return $slug === '' ? 'compte' : substr($slug, 0, 60);
    }

    /**
     * Document joint à l'incident, lisible seulement par les lecteurs de l'incident. L'ajout du lien
     * inscrit le fichier au registre des preuves (SecurityIncidentEvidence::onDocumentLinked()).
     */
    private static function document(
        PluginGrcmanagerSecurityIncident $incident,
        string $fileName,
        string $content,
        string $title
    ): int {
        if (file_put_contents(GLPI_TMP_DIR . '/' . $fileName, $content) === false) {
            return 0;
        }
        // Document::add() empile des messages techniques sans intérêt pour l'utilisateur.
        $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $documentsId = (int) (new Document())->add([
            'name'          => $title,
            'entities_id'   => (int) $incident->fields['entities_id'],
            'is_recursive'  => 0,
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;
        if ($documentsId <= 0) {
            if (is_file(GLPI_TMP_DIR . '/' . $fileName)) {
                // Nom construit ici (slug, dates, empreinte), jamais issu de la requete.
                unlink(GLPI_TMP_DIR . '/' . $fileName); // nosemgrep: php.lang.security.unlink-use.unlink-use
            }

            return 0;
        }
        RestrictedDocument::register($documentsId, $incident);
        (new Document_Item())->add([
            'documents_id' => $documentsId,
            'itemtype'     => PluginGrcmanagerSecurityIncident::class,
            'items_id'     => (int) $incident->getID(),
        ]);

        return $documentsId;
    }
}
