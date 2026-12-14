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

namespace GlpiPlugin\Grcmanager\Services\Privacy;

/**
 * Issue #1494 : disposition du registre des traitements selon le modèle de la CNIL, sans dépendance
 * à GLPI (testée unitairement). Modèle suivi : « Modèle de registre simplifié »
 * (registre-traitement-simplifie.ods), fichier du 18 février 2020 proposé par la page
 * https://www.cnil.fr/fr/RGPD-le-registre-des-activites-de-traitement : onglet « Liste des
 * traitements » (coordonnées du responsable, du représentant et du DPO, puis une ligne par
 * traitement) et une « fiche de registre » par traitement (description, acteurs, finalités,
 * catégories de données, données sensibles, personnes concernées, destinataires, mesures de
 * sécurité, transferts hors UE), aux mêmes lignes et colonnes.
 *
 * Les libellés sont traduits par l'appelant
 * (\GlpiPlugin\Grcmanager\Services\PrivacyRegister\CnilRegisterExport::labels()) ; une clé absente
 * est écrite telle quelle.
 */
final class CnilRegisterLayout
{
    public const MODEL_PAGE_URL = 'https://www.cnil.fr/fr/RGPD-le-registre-des-activites-de-traitement';

    public const MODEL_FILE_URL = 'https://www.cnil.fr/sites/default/files/atoms/files/'
        . 'registre-traitement-simplifie.ods';

    /** Date du fichier modèle de la CNIL (métadonnées du classeur et date de mise en ligne). */
    public const MODEL_DATE = '2020-02-18';

    /** Lignes « Sous-finalité » toujours présentes sur la fiche, comme dans le modèle. */
    public const SUB_PURPOSE_ROWS = 5;

    /** Lignes de titre de la feuille « Liste des traitements » (indices à partir de 0). */
    public const LIST_TITLE_ROWS = [6, 7];

    /**
     * Feuille « Liste des traitements ».
     *
     * @param array<string, array<string, string>> $actors  RegisterActorsStore::effective()
     * @param list<array<string, mixed>>           $records CnilRegisterExport::records()
     * @param array<string, string>                $l       libellés traduits
     * @return list<list<string|null>>
     */
    public static function listSheet(array $actors, array $records, array $l): array
    {
        $controller = $actors[RegisterActors::ROLE_CONTROLLER] ?? RegisterActors::blank();
        $representative = $actors[RegisterActors::ROLE_REPRESENTATIVE] ?? RegisterActors::blank();
        $dpo = $actors[RegisterActors::ROLE_DPO] ?? RegisterActors::blank();
        $rows = [
            self::contactRow(self::t($l, 'list.controller'), $controller, $l),
            self::cityRow($controller, $l),
            self::contactRow(self::t($l, 'list.representative'), $representative, $l),
            self::cityRow($representative, $l),
            [self::t($l, 'list.dpo'), self::t($l, 'f.lastname'), $dpo['lastname'], self::t($l, 'f.firstname'),
                $dpo['firstname'], self::t($l, 'f.dpo_company'), $dpo['company'], self::t($l, 'f.address'),
                $dpo['address']],
            [null, self::t($l, 'f.postcode'), $dpo['postcode'], self::t($l, 'f.town'), $dpo['town'],
                self::t($l, 'f.phone'), $dpo['phone'], self::t($l, 'f.email'), $dpo['email']],
            [self::t($l, 'list.identification'), null, null, null, self::t($l, 'list.purpose'), null, null,
                self::t($l, 'list.sensitive')],
            [self::t($l, 'list.name'), self::t($l, 'ref'), self::t($l, 'list.created'), self::t($l, 'list.updated'),
                null, null, null, self::t($l, 'list.yes_no')],
        ];
        foreach ($records as $record) {
            $purposes = array_values(array_filter(
                array_merge([(string) ($record['purpose'] ?? '')], self::strings($record['sub_purposes'] ?? [])),
                static fn (string $text): bool => trim($text) !== ''
            ));
            $sensitive = self::strings($record['sensitive'] ?? []) !== []
                || in_array('national_id', self::strings($record['categories'] ?? []), true);
            $rows[] = [
                (string) ($record['name'] ?? ''),
                (string) ($record['reference'] ?? ''),
                (string) ($record['created'] ?? ''),
                (string) ($record['updated'] ?? ''),
                implode(', ', $purposes),
                null,
                null,
                self::t($l, $sensitive ? 'yes' : 'no'),
            ];
        }

        return $rows;
    }

    /**
     * Fiche de registre d'un traitement, et indices de ses lignes de titre.
     *
     * @param array<string, mixed>                 $record CnilRegisterExport::records()
     * @param array<string, array<string, string>> $actors RegisterActorsStore::effective() de son entité
     * @param array<string, string>                $l
     * @return array{rows: list<list<string|null>>, titles: list<int>}
     */
    public static function recordSheet(array $record, array $actors, array $l): array
    {
        $reference = (string) ($record['reference'] ?? '');
        $sheet = new CnilSheetBuilder();
        $sheet->title([self::t($l, 'sheet.title'), null, null, null, null, null, null, $reference]);
        $sheet->blank();
        $sheet->title([self::t($l, 'sheet.description')]);
        $sheet->row([self::t($l, 'list.name'), (string) ($record['name'] ?? '')]);
        $sheet->row([self::t($l, 'ref'), $reference]);
        $sheet->row([self::t($l, 'sheet.created'), (string) ($record['created'] ?? '')]);
        $sheet->row([self::t($l, 'sheet.updated'), (string) ($record['updated'] ?? '')]);
        $sheet->blank();

        self::actorsSection($sheet, $record, $actors, $l);

        $sheet->blank();
        $sheet->title([self::t($l, 'sheet.purposes')]);
        $sheet->row([self::t($l, 'sheet.main_purpose'), (string) ($record['purpose'] ?? '')]);
        $subPurposes = self::strings($record['sub_purposes'] ?? []);
        $count = max(self::SUB_PURPOSE_ROWS, count($subPurposes));
        for ($i = 0; $i < $count; $i++) {
            $sheet->row([sprintf(self::t($l, 'sheet.sub_purpose'), $i + 1), $subPurposes[$i] ?? null]);
        }

        self::dataSections($sheet, $record, $l);
        self::numberedSection(
            $sheet,
            [self::t($l, 'sheet.subjects'), self::t($l, 'description'), null, null, self::t($l, 'details')],
            self::t($l, 'sheet.subject_n'),
            array_map(static fn (string $label): array => [$label], self::strings($record['subjects'] ?? []))
        );
        self::numberedSection(
            $sheet,
            [self::t($l, 'sheet.recipients'), self::t($l, 'sheet.recipient_type'), null, null, self::t($l, 'details')],
            self::t($l, 'sheet.recipient_n'),
            array_map(
                static fn (string $text): array => [null, null, null, $text],
                self::strings($record['recipients'] ?? [])
            )
        );
        self::numberedSection(
            $sheet,
            [self::t($l, 'sheet.security')],
            self::t($l, 'sheet.security_n'),
            array_map(static fn (string $text): array => [$text], self::strings($record['security'] ?? []))
        );
        $transfers = [];
        if (!empty($record['transfers'])) {
            $safeguard = (string) ($record['safeguard'] ?? '');
            $transfers[] = [
                (string) ($record['transfer_recipient'] ?? ''),
                (string) ($record['transfer_countries'] ?? ''),
                $safeguard !== '' ? self::t($l, 'safeguard.' . $safeguard) : '',
                null,
                (string) ($record['transfer_documentation'] ?? ''),
            ];
        }
        self::numberedSection(
            $sheet,
            [self::t($l, 'sheet.transfers'), self::t($l, 'sheet.transfer_recipient'), self::t($l, 'col.country'),
                self::t($l, 'sheet.safeguards'), null, self::t($l, 'sheet.documentation')],
            self::t($l, 'sheet.transfer_n'),
            $transfers
        );

        return ['rows' => $sheet->rows(), 'titles' => $sheet->titles()];
    }

    /**
     * Cadre « Acteurs » : responsable, DPO, société du DPO, représentant, responsables conjoints.
     * Sous-traitant : le responsable est celui pour qui l'organisme agit (nom saisi sur la fiche).
     *
     * @param array<string, mixed>                 $record
     * @param array<string, array<string, string>> $actors
     * @param array<string, string>                $l
     */
    private static function actorsSection(CnilSheetBuilder $sheet, array $record, array $actors, array $l): void
    {
        $role = (string) ($record['role'] ?? 'controller');
        $named = trim((string) ($record['controller_name'] ?? ''));
        $controller = $actors[RegisterActors::ROLE_CONTROLLER] ?? RegisterActors::blank();
        if ($role === 'processor') {
            $controller = ['lastname' => $named] + RegisterActors::blank();
        }
        $dpo = $actors[RegisterActors::ROLE_DPO] ?? RegisterActors::blank();
        $sheet->title([self::t($l, 'sheet.actors'), self::t($l, 'col.name'), self::t($l, 'col.address'),
            self::t($l, 'col.postcode'), self::t($l, 'col.town'), self::t($l, 'col.country'), self::t($l, 'col.phone'),
            self::t($l, 'col.email')]);
        $sheet->row(self::actorRow(self::t($l, 'sheet.controller'), $controller));
        $sheet->row(self::actorRow(self::t($l, 'sheet.dpo'), $dpo));
        $sheet->row([self::t($l, 'sheet.dpo_company'), $dpo['company'] ?? '']);
        $sheet->row(self::actorRow(
            self::t($l, 'sheet.representative'),
            $actors[RegisterActors::ROLE_REPRESENTATIVE] ?? RegisterActors::blank()
        ));
        $sheet->row([self::t($l, 'sheet.joint_controllers'), $role === 'joint_controller' ? $named : '']);
    }

    /**
     * Catégories de données (le numéro de sécurité sociale y figure, comme dans le modèle) et
     * données sensibles, avec la description et la durée de conservation de la fiche.
     *
     * @param array<string, mixed>  $record
     * @param array<string, string> $l
     */
    private static function dataSections(CnilSheetBuilder $sheet, array $record, array $l): void
    {
        $retention = (string) ($record['retention'] ?? '');
        $details = (string) ($record['data_details'] ?? '');
        foreach (['categories' => 'sheet.categories', 'sensitive' => 'sheet.sensitive'] as $field => $title) {
            $sheet->blank();
            $sheet->title(
                [self::t($l, $title), self::t($l, 'description'), null, null, self::t($l, 'sheet.retention')]
            );
            foreach (self::strings($record[$field] ?? []) as $index => $key) {
                $description = $field === 'categories' && $index === 0 ? $details : '';
                $sheet->row([self::t($l, 'data.' . $key), $description, null, null, $retention]);
            }
        }
    }

    /**
     * Cadre numéroté (« Destinataire 1 », « Mesure de sécurité 2 »...) : au moins une ligne vide.
     *
     * @param list<string|null>       $header
     * @param list<list<string|null>> $lines  cellules après le libellé numéroté
     */
    private static function numberedSection(CnilSheetBuilder $sheet, array $header, string $label, array $lines): void
    {
        $sheet->blank();
        $sheet->title($header);
        foreach ($lines === [] ? [[]] : $lines as $index => $cells) {
            $sheet->row(array_merge([sprintf($label, $index + 1)], $cells));
        }
    }

    /**
     * @param array<string, string> $actor
     * @return list<string|null>
     */
    private static function actorRow(string $label, array $actor): array
    {
        return [$label, RegisterActors::displayName($actor), $actor['address'] ?? '', $actor['postcode'] ?? '',
            $actor['town'] ?? '', $actor['country'] ?? '', $actor['phone'] ?? '', $actor['email'] ?? ''];
    }

    /**
     * @param array<string, string> $actor
     * @param array<string, string> $l
     * @return list<string|null>
     */
    private static function contactRow(string $title, array $actor, array $l): array
    {
        return [$title, self::t($l, 'f.lastname'), $actor['lastname'] ?? '', self::t($l, 'f.firstname'),
            $actor['firstname'] ?? '', self::t($l, 'f.address'), $actor['address'] ?? '', self::t($l, 'f.email'),
            $actor['email'] ?? ''];
    }

    /**
     * @param array<string, string> $actor
     * @param array<string, string> $l
     * @return list<string|null>
     */
    private static function cityRow(array $actor, array $l): array
    {
        return [null, self::t($l, 'f.postcode'), $actor['postcode'] ?? '', self::t($l, 'f.town'),
            $actor['town'] ?? '', self::t($l, 'f.phone'), $actor['phone'] ?? ''];
    }

    /**
     * Lignes non vides d'un texte saisi (sous-finalités, destinataires, mesures).
     *
     * @return list<string>
     */
    public static function lines(string $text): array
    {
        $lines = array_map('trim', preg_split('/\r\n|\r|\n/', $text) ?: []);

        return array_values(array_filter($lines, static fn (string $line): bool => $line !== ''));
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $values): array
    {
        return is_array($values) ? array_values(array_map('strval', array_filter($values, 'is_scalar'))) : [];
    }

    /**
     * @param array<string, string> $l
     */
    private static function t(array $l, string $key): string
    {
        return $l[$key] ?? $key;
    }
}
