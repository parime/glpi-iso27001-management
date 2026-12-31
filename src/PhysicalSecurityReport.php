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
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Physical\PhysicalSecurityRules as Rules;
use Html;

/**
 * Issue #2004 : rapport PDF de l'évaluation d'un site archivé comme preuve sur les mesures A.7.x.
 *
 * - Seulement sur demande, pour une évaluation terminée ; joint aux mesures réellement évaluées (ni « non
 *   évaluée », ni « non applicable ») de la SoA suivie par l'entité de l'évaluation.
 * - Droits : lecture de l'évaluation, création de documents dans GLPI, modification de chaque mesure. Une
 *   mesure que la personne ne peut pas modifier est laissée de côté.
 * - Le document se lit avec le droit de lire l'évaluation (RestrictedDocument), comme ses photos.
 */
final class PhysicalSecurityReport
{
    public const ERROR_NOT_READY = 'not_ready';
    public const ERROR_NO_CONTROL = 'no_control';
    public const ERROR_FAILED = 'failed';

    /** Début du nom des fichiers archivés. */
    private const FILE_PREFIX = 'securite-physique-';

    public static function canArchive(): bool
    {
        return PhysicalSecurityAssessment::canView() && Control::canUpdate() && Document::canCreate();
    }

    /**
     * Codes des mesures évaluées, si l'évaluation est terminée.
     *
     * @return list<string>
     */
    public static function archivableCodes(PhysicalSecurityAssessment $assessment): array
    {
        return Rules::evidenceCodes(
            (string) ($assessment->fields['status'] ?? ''),
            array_column(PhysicalSecurityCheck::getLines($assessment->getID()), 'state', 'code')
        );
    }

    /**
     * @return array{error: string, documents_id: int, controls: int}
     */
    public static function archive(PhysicalSecurityAssessment $assessment): array
    {
        $failure = static fn (string $error): array => ['error' => $error, 'documents_id' => 0, 'controls' => 0];
        if (!self::canArchive() || !$assessment->can($assessment->getID(), READ)) {
            return $failure(self::ERROR_FAILED);
        }
        $codes = self::archivableCodes($assessment);
        if ($codes === []) {
            return $failure(self::ERROR_NOT_READY);
        }
        $controlIds = self::editableControlIds((int) $assessment->fields['entities_id'], $codes);
        if ($controlIds === []) {
            return $failure(self::ERROR_NO_CONTROL);
        }
        $documentsId = self::createDocument($assessment);
        if ($documentsId <= 0) {
            return $failure(self::ERROR_FAILED);
        }
        // Avant tout lien : le document n'est jamais lisible avec le seul droit Documents de GLPI.
        RestrictedDocument::register($documentsId, $assessment);
        $linked = 0;
        foreach ($controlIds as $controlId) {
            $linked += (int) (bool) (new Document_Item())->add([
                'documents_id' => $documentsId,
                'itemtype'     => Control::class,
                'items_id'     => $controlId,
            ]);
        }

        return ['error' => '', 'documents_id' => $documentsId, 'controls' => $linked];
    }

    /**
     * @param list<string> $codes
     * @return list<int>
     */
    private static function editableControlIds(int $entityId, array $codes): array
    {
        return array_values(array_filter(
            array_intersect_key(EntityPerimeter::controlIdsByCode($entityId), array_flip($codes)),
            static fn (int $id): bool => (new Control())->can($id, UPDATE)
        ));
    }

    private static function createDocument(PhysicalSecurityAssessment $assessment): int
    {
        $fileName = sprintf('%s%d-%s.pdf', self::FILE_PREFIX, $assessment->getID(), date('Ymd-His'));
        $path = GLPI_TMP_DIR . '/' . $fileName;
        $pdf = PdfRenderer::renderHtmlToPdf(PhysicalSecurityAssessment::renderPdf($assessment, true));
        if (file_put_contents($path, $pdf) === false) {
            return 0;
        }
        // Document::add() empile des messages techniques sans intérêt pour l'utilisateur.
        $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $documentsId = (int) (new Document())->add([
            'name'          => mb_substr(sprintf(
                __('Physical security report - %1$s (%2$s)', 'grcmanager'),
                PhysicalSecurityAssessment::siteName((int) $assessment->fields['locations_id']),
                (string) ($assessment->fields['assessment_date'] ?? date('Y-m-d'))
            ), 0, 255),
            'entities_id'   => (int) $assessment->fields['entities_id'],
            'is_recursive'  => (int) ($assessment->fields['is_recursive'] ?? 0),
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;

        return $documentsId;
    }

    /**
     * Rapports archivés de cette évaluation, le plus récent d'abord : documents réservés à ses lecteurs,
     * nés d'un archivage, encore joints à au moins une mesure.
     *
     * @return list<array{name: string, date: string, url: string, controls: int}>
     */
    public static function archives(PhysicalSecurityAssessment $assessment): array
    {
        global $DB;

        $documents = Document::getTable();
        $links = Document_Item::getTable();
        $restricted = RestrictedDocument::TABLE;
        $archives = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    "$documents.id", "$documents.name", "$documents.date_creation",
                    'COUNT' => "$links.id AS controls",
                ],
                'FROM'       => $documents,
                'INNER JOIN' => [
                    $restricted => ['FKEY' => [$restricted => 'documents_id', $documents => 'id']],
                    $links      => ['FKEY' => [$links => 'documents_id', $documents => 'id']],
                ],
                'WHERE'      => [
                    "$restricted.itemtype"  => PhysicalSecurityAssessment::class,
                    "$restricted.items_id"  => $assessment->getID(),
                    "$links.itemtype"       => Control::class,
                    "$documents.filename"   => ['LIKE', '%' . self::FILE_PREFIX . '%'],
                    "$documents.is_deleted" => 0,
                ],
                'GROUPBY'    => ["$documents.id", "$documents.name", "$documents.date_creation"],
                'ORDER'      => "$documents.id DESC",
            ]) as $row
        ) {
            $archives[] = [
                'name'     => (string) $row['name'],
                'date'     => (string) Html::convDateTime((string) $row['date_creation']),
                'url'      => Document::getFormURLWithID((int) $row['id']),
                'controls' => (int) $row['controls'],
            ];
        }

        return $archives;
    }

    public static function archiveCount(PhysicalSecurityAssessment $assessment): int
    {
        return count(self::archives($assessment));
    }

    /**
     * Encadré « Rapport pour l'auditeur » de l'onglet de la grille.
     *
     * @return array<string, mixed>
     */
    public static function cardData(PhysicalSecurityAssessment $assessment): array
    {
        return [
            'pdf_url'     => PhysicalSecurityAssessment::pdfURL($assessment->getID()),
            'can_archive' => self::canArchive(),
            'ready'       => self::archivableCodes($assessment) !== [],
            'archives'    => self::archives($assessment),
        ];
    }

    /**
     * @param array{error: string, documents_id: int, controls: int} $result
     */
    public static function message(array $result): string
    {
        return match ($result['error']) {
            ''                     => sprintf(
                _n(
                    'Report archived as evidence on %d control.',
                    'Report archived as evidence on %d controls.',
                    $result['controls'],
                    'grcmanager'
                ),
                $result['controls']
            ),
            self::ERROR_NOT_READY  => __(
                'To archive the report as evidence, assess at least one control and set the status of the '
                    . 'assessment to "Completed".',
                'grcmanager'
            ),
            self::ERROR_NO_CONTROL => __(
                'You cannot modify any of the assessed controls in the Statement of Applicability of this entity: '
                    . 'the report was not archived.',
                'grcmanager'
            ),
            default                => __('The report could not be archived.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Contenu du rapport archivé.

    /**
     * Lignes de la grille sans le titre ni l'état de leur non-conformité, lus avec un autre droit. Le numéro
     * vient de la grille elle-même : le rapport est le même quels que soient les droits de son auteur.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function withoutFindingTitles(array $rows, int $assessmentId): array
    {
        $linked = array_column(
            PhysicalSecurityCheck::getLines($assessmentId),
            'plugin_grcmanager_nonconformities_id',
            'code'
        );
        foreach ($rows as &$row) {
            $findingId = (int) ($linked[$row['code']] ?? 0);
            $row['finding_id'] = $findingId;
            $row['finding_title'] = $findingId > 0
                ? self::numbered(Nonconformity::getTypeName(1), $findingId) : '';
            $row['finding_status'] = '';
        }
        unset($row);

        return $rows;
    }

    public static function numbered(string $label, int $id): string
    {
        return sprintf('%s #%d', $label, $id);
    }
}
