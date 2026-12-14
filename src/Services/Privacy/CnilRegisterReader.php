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
 * Issue #1494 : lecture d'un registre au format du modèle de la CNIL (classeur lu par
 * \GlpiPlugin\Grcmanager\Services\Export\OdsReader), sans dépendance à GLPI (testée unitairement).
 *
 * Reconnaît le fichier de la CNIL rempli (« registre-traitement-simplifie.ods » du 18/02/2020, en
 * français) et les exports de GRC dans la langue de la personne : les lignes sont repérées par le
 * libellé de leur première colonne (accents, casse et ponctuation ignorés ; pour un cadre du modèle,
 * dernière ligne de la cellule, après le texte d'aide), les valeurs par leur colonne dans le modèle.
 * Les fiches et lignes d'exemple de la CNIL sont ignorées. Rien n'est écrit ici.
 */
final class CnilRegisterReader
{
    /**
     * Libellés français du modèle de la CNIL, normalisés ; un libellé de ligne reconnu par son début.
     *
     * @var array<string, list<string>>
     */
    private const MODEL_LABELS = [
        'list.controller'         => ['coordonnees du responsable'],
        'list.representative'     => ['coordonnees du representant'],
        'list.dpo'                => ['coordonnees du delegue'],
        'list.name'               => ['nom du traitement'],
        'ref'                     => ['n ref'],
        'sheet.joint_controllers' => ['responsable s conjoint s'],
        'sheet.main_purpose'      => ['finalite principale'],
        'sheet.categories'        => ['categories de donnees personnelles concernees'],
        'sheet.sensitive'         => ['donnees sensibles'],
        'sheet.subjects'          => ['categories de personnes concernees'],
        'sheet.recipients'        => ['destinataires'],
        'sheet.security'          => ['mesures de securite'],
        'sheet.transfers'         => ['transferts hors ue'],
    ];

    /** @var array<string, string> lignes numérotées : clé => début du libellé français */
    private const MODEL_NUMBERED = [
        'sheet.sub_purpose' => 'sous finalite',
        'sheet.subject_n'   => 'categorie de personnes',
        'sheet.recipient_n' => 'destinataire',
        'sheet.security_n'  => 'mesure de securite',
        'sheet.transfer_n'  => 'organisme destinataire',
    ];

    /** @var array<string, list<string>> catégorie de données GRC => débuts des libellés du modèle */
    private const MODEL_CATEGORIES = [
        'identity'          => ['etat civil'],
        'personal_life'     => ['vie personnelle'],
        'professional_life' => ['vie professionnelle'],
        'financial'         => ['informations d ordre economique'],
        'connection'        => ['donnees de connexion'],
        'location'          => ['donnees de localisation'],
        'national_id'       => ['numero de securite sociale', 'nir'],
    ];

    /** @var array<string, list<string>> */
    private const MODEL_SENSITIVE = [
        'racial_ethnic' => ['donnees revelant l origine'],
        'political'     => ['donnees revelant les opinions politiques'],
        'religious'     => ['donnees revelant les convictions'],
        'trade_union'   => ['donnees revelant l appartenance syndicale'],
        'genetic'       => ['donnees genetiques'],
        'biometric'     => ['donnees biometriques'],
        'health'        => ['donnees concernant la sante'],
        'sex_life'      => ['donnees concernant la vie sexuelle'],
        'criminal'      => ['donnees relatives a des condamnations'],
    ];

    /** @var array<string, list<string>> liste « Catégories de personnes » du modèle */
    private const MODEL_SUBJECTS = [
        'employees'         => ['salaries', 'services internes'],
        'customers'         => ['clients'],
        'supplier_contacts' => ['fournisseurs', 'prestataires'],
        'prospects'         => ['prospects'],
        'candidates'        => ['candidats'],
        'other'             => ['autres'],
    ];

    /** @var array<string, list<string>> liste « Garanties » du modèle */
    private const MODEL_SAFEGUARDS = [
        'scc'        => ['clauses contractuelles types'],
        'bcr'        => ['regles d entreprise contraignantes'],
        'adequacy'   => ['pays adequat'],
        'derogation' => ['derogations'],
    ];

    /** Sections d'une fiche (clé du libellé => section). */
    private const SECTIONS = [
        'sheet.categories' => 'categories',
        'sheet.sensitive'  => 'sensitive',
        'sheet.subjects'   => 'subjects',
        'sheet.recipients' => 'recipients',
        'sheet.security'   => 'security',
        'sheet.transfers'  => 'transfers',
    ];

    /**
     * Texte comparable : minuscules, sans accents ni ponctuation, espaces simples.
     */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = strtr($text, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'ą' => 'a', 'ç' => 'c', 'ć' => 'c',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'ę' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i',
            'ï' => 'i', 'ł' => 'l', 'ñ' => 'n', 'ń' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o',
            'õ' => 'o', 'ś' => 's', 'ß' => 'ss', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y',
            'ÿ' => 'y', 'ź' => 'z', 'ż' => 'z', 'œ' => 'oe', 'æ' => 'ae',
        ]);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }

    /**
     * Registre lu : acteurs (onglet de la liste) et fiches, une par traitement, en champs de GRC.
     *
     * @param array<string, list<list<string>>> $sheets   OdsReader::read()
     * @param array<string, string>            $labels   libellés traduits (CnilRegisterExport::labels())
     * @param array<string, string>            $subjects catégories de personnes de GRC (clé => libellé)
     * @return array{actors: array<string, array<string, string>>, records: list<array<string, mixed>>}
     */
    public static function parse(array $sheets, array $labels, array $subjects = []): array
    {
        $reader = new self($labels, $subjects);
        $actors = [];
        $records = [];
        foreach ($sheets as $rows) {
            if ($reader->isListSheet($rows)) {
                $actors = $actors ?: $reader->listActors($rows);
                foreach ($reader->listRecords($rows) as $record) {
                    $records = self::merge($records, $record, false);
                }
                continue;
            }
            $record = $reader->sheetRecord($rows);
            if ($record !== null) {
                $records = self::merge($records, $record, true);
            }
        }

        return ['actors' => $actors, 'records' => array_values($records)];
    }

    /**
     * Fiche ajoutée au registre lu : une fiche et sa ligne de la liste (même référence, sinon même
     * nom) n'en font qu'une, la fiche l'emportant.
     *
     * @param array<string, array<string, mixed>> $records
     * @param array<string, mixed>                $record
     * @return array<string, array<string, mixed>>
     */
    private static function merge(array $records, array $record, bool $isSheet): array
    {
        $key = self::recordKey($record);
        $current = $records[$key] ?? [];
        $records[$key] = $isSheet ? $record + $current : $current + $record;

        return $records;
    }

    /**
     * @param array<string, mixed> $record
     */
    public static function recordKey(array $record): string
    {
        $reference = self::normalize((string) ($record['reference'] ?? ''));

        return $reference !== '' ? 'ref:' . $reference : 'name:' . self::normalize((string) ($record['name'] ?? ''));
    }

    /** @var array<string, list<string>> */
    private array $variants = [];

    /** @var array<string, string> clé => expression des lignes numérotées */
    private array $numbered = [];

    /** @var array<string, list<string>> */
    private array $categories;

    /** @var array<string, list<string>> */
    private array $sensitive;

    /** @var array<string, list<string>> */
    private array $subjects;

    /** @var array<string, list<string>> */
    private array $safeguards;

    /**
     * @param array<string, string> $labels
     * @param array<string, string> $subjects
     */
    private function __construct(array $labels, array $subjects)
    {
        foreach (self::MODEL_LABELS as $key => $variants) {
            $this->variants[$key] = self::withLabel($variants, $labels[$key] ?? '');
        }
        foreach (self::MODEL_NUMBERED as $key => $prefix) {
            $patterns = [preg_quote($prefix, '/')];
            $label = self::normalize(str_replace('%d', 'NUMBERPLACEHOLDER', $labels[$key] ?? ''));
            if ($label !== '') {
                $patterns[] = str_replace('numberplaceholder', '\d+', preg_quote($label, '/'));
            }
            $this->numbered[$key] = '/^(?:' . implode('|', $patterns) . ')(?: \d+)?$/';
        }
        $sensitiveKeys = array_values(array_diff(ProcessingActivityRules::SENSITIVE_DATA, ['national_id']));
        $categoryKeys = array_merge(ProcessingActivityRules::DATA_CATEGORIES, ['national_id']);
        $this->categories = self::catalog(self::MODEL_CATEGORIES, $categoryKeys, $labels, 'data.');
        $this->sensitive = self::catalog(self::MODEL_SENSITIVE, $sensitiveKeys, $labels, 'data.');
        $safeguardKeys = array_keys(self::MODEL_SAFEGUARDS);
        $this->safeguards = self::catalog(self::MODEL_SAFEGUARDS, $safeguardKeys, $labels, 'safeguard.');
        $this->subjects = self::MODEL_SUBJECTS;
        foreach ($subjects as $key => $label) {
            $this->subjects[$key] = self::withLabel($this->subjects[$key] ?? [], $label);
        }
    }

    /**
     * @param list<string> $variants
     * @return list<string>
     */
    private static function withLabel(array $variants, string $label): array
    {
        $label = self::normalize($label);

        return $label !== '' ? array_values(array_unique(array_merge($variants, [$label]))) : $variants;
    }

    /**
     * Catalogue de reconnaissance : pour chaque clé de GRC, libellés du modèle et libellé traduit.
     *
     * @param array<string, list<string>> $model
     * @param list<string>                $keys
     * @param array<string, string>       $labels
     * @return array<string, list<string>>
     */
    private static function catalog(array $model, array $keys, array $labels, string $prefix): array
    {
        $catalog = [];
        foreach ($keys as $key) {
            $catalog[$key] = self::withLabel($model[$key] ?? [], $labels[$prefix . $key] ?? '');
        }

        return $catalog;
    }

    /**
     * Clé du catalogue dont un libellé correspond au texte (égalité, ou début de libellé).
     *
     * @param array<string, list<string>> $catalog
     */
    private static function match(array $catalog, string $text): string
    {
        $text = self::normalize($text);
        if ($text === '') {
            return '';
        }
        foreach ($catalog as $key => $variants) {
            foreach ($variants as $variant) {
                if ($text === $variant || ($variant !== '' && str_starts_with($text, $variant . ' '))) {
                    return $key;
                }
            }
        }

        return '';
    }

    private function is(string $key, string $text): bool
    {
        return self::match([$key => $this->variants[$key] ?? []], $text) === $key;
    }

    private function isNumbered(string $key, string $text): bool
    {
        return preg_match($this->numbered[$key], self::normalize($text)) === 1;
    }

    /** Dernière ligne non vide d'une cellule (titre d'un cadre après son texte d'aide). */
    private static function lastLine(string $text): string
    {
        $lines = CnilRegisterLayout::lines($text);

        return $lines === [] ? '' : $lines[array_key_last($lines)];
    }

    /**
     * @param list<string> $row
     */
    private static function cell(array $row, int $index): string
    {
        return trim($row[$index] ?? '');
    }

    /**
     * @param list<list<string>> $rows
     */
    private function isListSheet(array $rows): bool
    {
        foreach ($rows as $row) {
            if ($this->is('list.name', self::cell($row, 0)) && $this->is('ref', self::cell($row, 1))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Coordonnées en tête de la liste : Nom, Prénom, Adresse, Adresse mél, puis Code postal, Ville,
     * Téléphone (colonnes 3, 5, 7, 9 de la ligne et de la suivante) ; pour le DPO, la société.
     *
     * @param list<list<string>> $rows
     * @return array<string, array<string, string>>
     */
    private function listActors(array $rows): array
    {
        $roles = [
            'list.controller'     => RegisterActors::ROLE_CONTROLLER,
            'list.representative' => RegisterActors::ROLE_REPRESENTATIVE,
            'list.dpo'            => RegisterActors::ROLE_DPO,
        ];
        $actors = [];
        foreach ($rows as $index => $row) {
            $first = CnilRegisterLayout::lines(self::cell($row, 0))[0] ?? '';
            foreach ($roles as $key => $role) {
                if (isset($actors[$role]) || !$this->is($key, $first)) {
                    continue;
                }
                $next = $rows[$index + 1] ?? [];
                $actor = RegisterActors::blank();
                $actor['lastname'] = self::cell($row, 2);
                $actor['firstname'] = self::cell($row, 4);
                $actor['postcode'] = self::cell($next, 2);
                $actor['town'] = self::cell($next, 4);
                $actor['phone'] = self::cell($next, 6);
                if ($role === RegisterActors::ROLE_DPO) {
                    $actor['company'] = self::cell($row, 6);
                    $actor['address'] = self::cell($row, 8);
                    $actor['email'] = self::cell($next, 8);
                } else {
                    $actor['address'] = self::cell($row, 6);
                    $actor['email'] = self::cell($row, 8);
                }
                $actors[$role] = $actor;
            }
        }

        return $actors;
    }

    /**
     * Lignes de la liste sous l'en-tête « Nom du traitement | N° / RÉF » : nom, référence,
     * finalités (colonne 5). Lignes d'exemple de la CNIL ignorées.
     *
     * @param list<list<string>> $rows
     * @return list<array<string, mixed>>
     */
    private function listRecords(array $rows): array
    {
        $records = [];
        $started = false;
        foreach ($rows as $row) {
            if (!$started) {
                $started = $this->is('list.name', self::cell($row, 0)) && $this->is('ref', self::cell($row, 1));
                continue;
            }
            $name = self::cell($row, 0);
            if ($name === '' || self::isExample($name, self::cell($row, 1))) {
                continue;
            }
            $records[] = array_filter([
                'name'      => $name,
                'reference' => self::cell($row, 1),
                'purpose'   => self::cell($row, 4),
            ], static fn (string $value): bool => $value !== '');
        }

        return $records;
    }

    /** Ligne ou fiche d'exemple du modèle de la CNIL (« (EXEMPLE) ... », référence « 1 - Exemple »). */
    private static function isExample(string $name, string $reference): bool
    {
        return str_starts_with(self::normalize($name), 'exemple ')
            || preg_match('/\b(exemple|example)\b/', self::normalize($reference)) === 1;
    }

    /**
     * Fiche de registre d'un traitement, ou null si la feuille n'en est pas une (tutoriel, listes,
     * modèle vide, exemple).
     *
     * @param list<list<string>> $rows
     * @return array<string, mixed>|null
     */
    private function sheetRecord(array $rows): ?array
    {
        $fields = ['name' => '', 'reference' => ''];
        $collected = array_fill_keys(array_values(self::SECTIONS), []);
        $subPurposes = [];
        $section = '';
        foreach ($rows as $row) {
            $label = self::cell($row, 0);
            $value = self::cell($row, 1);
            if ($label === '' && array_filter($row) === []) {
                $section = '';
                continue;
            }
            $header = $this->sectionOf(self::lastLine($label));
            if ($header !== '') {
                $section = $header;
                continue;
            }
            if ($this->is('list.name', $label)) {
                $fields['name'] = $value;
            } elseif ($this->is('ref', $label)) {
                $fields['reference'] = $value;
            } elseif ($this->is('sheet.joint_controllers', self::lastLine($label))) {
                $fields['controller_name'] = $value;
            } elseif ($this->is('sheet.main_purpose', $label)) {
                $fields['purpose'] = $value;
            } elseif ($this->isNumbered('sheet.sub_purpose', $label)) {
                $subPurposes[] = $value;
            } elseif ($section !== '') {
                $collected[$section][] = $row;
            }
        }
        if ($fields['name'] === '' || self::isExample($fields['name'], $fields['reference'])) {
            return null;
        }
        $record = array_merge($fields, $this->dataFields($collected['categories'], $collected['sensitive']));
        $record['sub_purposes'] = implode("\n", array_filter($subPurposes, static fn (string $v): bool => $v !== ''));
        $record['data_subjects'] = $this->subjectKeys($collected['subjects']);
        $record['recipients'] = implode("\n", $this->joinedCells($collected['recipients'], [1, 2, 3, 4]));
        $record['security_measures'] = implode("\n", $this->joinedCells($collected['security'], [1, 2, 3, 4]));
        $record += $this->transferFields($collected['transfers']);
        if (trim((string) ($record['controller_name'] ?? '')) !== '') {
            $record['role'] = 'joint_controller';
        }

        return array_filter($record, static fn (mixed $value): bool => $value !== '' && $value !== []);
    }

    private function sectionOf(string $text): string
    {
        foreach (self::SECTIONS as $key => $section) {
            if ($this->is($key, $text)) {
                return $section;
            }
        }

        return '';
    }

    /**
     * Catégories de données et données sensibles cochées : une ligne du modèle compte si sa
     * description ou sa durée de conservation est remplie (le modèle les liste toutes).
     *
     * @param list<list<string>> $categoryRows
     * @param list<list<string>> $sensitiveRows
     * @return array<string, mixed>
     */
    private function dataFields(array $categoryRows, array $sensitiveRows): array
    {
        $categories = [];
        $sensitive = [];
        $details = [];
        $retentions = [];
        foreach ([[$categoryRows, $this->categories, false], [$sensitiveRows, $this->sensitive, true]] as $set) {
            [$rows, $catalog, $isSensitive] = $set;
            foreach ($rows as $row) {
                $description = self::cell($row, 1);
                $retention = self::cell($row, 4);
                $key = self::match($catalog, self::cell($row, 0));
                if ($key === '' || ($description === '' && $retention === '')) {
                    continue;
                }
                if ($key === 'national_id' || $isSensitive) {
                    $sensitive[] = $key;
                } else {
                    $categories[] = $key;
                }
                if ($description !== '') {
                    $details[] = $description;
                }
                if ($retention !== '') {
                    $retentions[self::cell($row, 0)] = $retention;
                }
            }
        }
        $unique = array_values(array_unique($retentions));
        $retention = count($unique) <= 1
            ? ($unique[0] ?? '')
            : implode("\n", array_map(
                static fn (string $label, string $value): string => $label . ' : ' . $value,
                array_keys($retentions),
                $retentions
            ));

        return [
            'data_categories'  => array_values(array_unique($categories)),
            'sensitive_data'   => array_values(array_unique($sensitive)),
            'data_details'     => implode("\n", array_values(array_unique($details))),
            'retention_period' => $retention,
        ];
    }

    /**
     * @param list<list<string>> $rows
     * @return list<string>
     */
    private function subjectKeys(array $rows): array
    {
        $keys = [];
        foreach ($rows as $row) {
            $text = self::cell($row, 1);
            if ($text === '' || !$this->isNumbered('sheet.subject_n', self::cell($row, 0))) {
                continue;
            }
            $keys[] = self::match($this->subjects, $text) ?: 'other';
        }

        return array_values(array_unique($keys));
    }

    /**
     * Texte des lignes numérotées d'un cadre (« Destinataire 1 », « Mesure de sécurité 2 ») : cellules
     * remplies jointes par « - ».
     *
     * @param list<list<string>> $rows
     * @param list<int>          $columns
     * @return list<string>
     */
    private function joinedCells(array $rows, array $columns): array
    {
        $lines = [];
        foreach ($rows as $row) {
            $parts = array_filter(array_map(static fn (int $i): string => self::cell($row, $i), $columns));
            if ($parts !== [] && self::cell($row, 0) !== '') {
                $lines[] = implode(' - ', $parts);
            }
        }

        return $lines;
    }

    /**
     * Transferts hors UE : destinataire, pays, type de garanties, liens vers la documentation.
     *
     * @param list<list<string>> $rows
     * @return array<string, mixed>
     */
    private function transferFields(array $rows): array
    {
        $countries = [];
        $documentation = [];
        $safeguard = '';
        $any = false;
        foreach ($rows as $row) {
            $recipient = self::cell($row, 1);
            $country = self::cell($row, 2);
            $guarantee = self::cell($row, 3);
            $links = self::cell($row, 5);
            if ($recipient === '' && $country === '' && $guarantee === '' && $links === '') {
                continue;
            }
            $any = true;
            if ($country !== '') {
                $countries[] = $country;
            }
            if ($guarantee !== '' && $safeguard === '') {
                $safeguard = self::match($this->safeguards, $guarantee) ?: 'other';
            }
            $line = implode(' - ', array_filter([$recipient, $links]));
            if ($line !== '') {
                $documentation[] = $line;
            }
        }
        if (!$any) {
            return [];
        }

        return [
            'transfers_outside_eu'   => 1,
            'transfer_countries'     => mb_substr(implode(', ', array_unique($countries)), 0, 255),
            'transfer_safeguards'    => $safeguard,
            'transfer_documentation' => implode("\n", $documentation),
        ];
    }
}
