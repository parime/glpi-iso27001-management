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
 * Issue #1494 : traitement d'un autre plugin de registre (dporegister, gdprropa) traduit en champs
 * de la fiche GRC. Les lectures en base sont faites ailleurs (LegacyRegisterSource) ; ici, seulement
 * la correspondance, sans GLPI.
 *
 * Fiche brute attendue : name, purpose, legal (textes), categories (name, comment, sensitive,
 * retention, recipient, transfer, countries), subjects, security, joint (noms), retention (texte de
 * la fiche), items (itemtype, items_id).
 */
final class LegacyRegisterMapper
{
    /** Longueur des champs courts de la fiche GRC. */
    private const SHORT = 255;

    /**
     * Durée de conservation lisible (« 5 ans ») d'après une valeur et une échelle (y, m, d).
     *
     * @param array<string, string> $units échelle => format avec %d
     */
    public static function retention(int $value, string $scale, array $units): string
    {
        if ($value <= 0 || !isset($units[$scale])) {
            return '';
        }

        return sprintf($units[$scale], $value);
    }

    /**
     * Clé de la liste GRC dont le libellé correspond au nom (égalité, ou l'un commence par l'autre),
     * sinon la clé de repli.
     *
     * @param array<string, string> $labels clé => libellé
     */
    public static function match(string $name, array $labels, string $fallback): string
    {
        $name = CnilRegisterReader::normalize($name);
        if ($name === '') {
            return $fallback;
        }
        foreach ($labels as $key => $label) {
            $label = CnilRegisterReader::normalize($label);
            $key = (string) $key;
            if ($label === '') {
                continue;
            }
            if (
                $name === $label || $name === CnilRegisterReader::normalize($key)
                || (mb_strlen($name) >= 4 && str_starts_with($label, $name . ' '))
                || str_starts_with($name, $label . ' ')
            ) {
                return $key;
            }
        }

        return $fallback;
    }

    /**
     * Lignes non vides et distinctes, jointes par un retour à la ligne.
     *
     * @param iterable<mixed> $parts
     */
    public static function lines(iterable $parts): string
    {
        $lines = [];
        foreach ($parts as $part) {
            $part = trim(is_scalar($part) ? (string) $part : '');
            if ($part !== '') {
                $lines[$part] = true;
            }
        }

        return implode("\n", array_keys($lines));
    }

    /**
     * Fiche GRC (champs de l'import) d'après la fiche brute d'un autre plugin.
     *
     * @param array<string, mixed>                 $raw
     * @param array<string, array<string, string>> $labels subjects, categories, sensitive : clé => libellé
     * @return array<string, mixed>
     */
    public static function record(array $raw, array $labels): array
    {
        $categories = [];
        $sensitive = [];
        $details = [];
        $retentions = [];
        $recipients = [];
        $countries = [];
        $transfer = false;
        foreach (self::list($raw['categories'] ?? []) as $category) {
            $name = trim((string) ($category['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $key = !empty($category['sensitive']) ? self::match($name, $labels['sensitive'] ?? [], '') : '';
            if ($key !== '') {
                $sensitive[] = $key;
            } else {
                $categories[] = self::match($name, $labels['categories'] ?? [], 'other');
            }
            $comment = trim((string) ($category['comment'] ?? ''));
            $details[] = $comment !== '' ? $name . ' : ' . $comment : $name;
            $retention = trim((string) ($category['retention'] ?? ''));
            if ($retention !== '') {
                $retentions[] = $name . ' : ' . $retention;
            }
            $recipients[] = (string) ($category['recipient'] ?? '');
            if (!empty($category['transfer'])) {
                $transfer = true;
                $countries[] = trim((string) ($category['countries'] ?? ''));
            }
        }
        $subjects = [];
        foreach (self::list($raw['subjects'] ?? []) as $subject) {
            if (is_scalar($subject) && trim((string) $subject) !== '') {
                $subjects[] = self::match((string) $subject, $labels['subjects'] ?? [], 'other');
            }
        }
        $joint = self::lines(self::list($raw['joint'] ?? []));
        $legal = self::lines(self::list($raw['legal'] ?? []));
        $record = [
            'name'               => mb_substr(trim((string) ($raw['name'] ?? '')), 0, self::SHORT),
            'purpose'            => self::lines([$raw['purpose'] ?? '']),
            'legal_basis_detail' => mb_substr(str_replace("\n", '; ', $legal), 0, self::SHORT),
            'data_subjects'      => array_values(array_unique($subjects)),
            'data_categories'    => array_values(array_unique($categories)),
            'sensitive_data'     => array_values(array_unique($sensitive)),
            'data_details'       => self::lines($details),
            'retention_period'   => self::lines(array_merge([(string) ($raw['retention'] ?? '')], $retentions)),
            'recipients'         => self::lines($recipients),
            'security_measures'  => self::lines(self::list($raw['security'] ?? [])),
            'controller_name'    => mb_substr(str_replace("\n", ', ', $joint), 0, self::SHORT),
        ];
        if ($transfer) {
            $record['transfers_outside_eu'] = 1;
            $record['transfer_countries'] = mb_substr(
                implode(', ', array_unique(array_filter($countries, static fn (string $c): bool => $c !== ''))),
                0,
                self::SHORT
            );
        }
        if ($joint !== '') {
            $record['role'] = 'joint_controller';
        }
        $items = [];
        foreach (self::list($raw['items'] ?? []) as $item) {
            $itemtype = is_array($item) ? (string) ($item['itemtype'] ?? '') : '';
            $id = is_array($item) ? (int) ($item['items_id'] ?? 0) : 0;
            if ($itemtype !== '' && $id > 0) {
                $items[$itemtype . ':' . $id] = ['itemtype' => $itemtype, 'items_id' => $id];
            }
        }
        if ($items !== []) {
            $record['_items'] = array_values($items);
        }

        return array_filter($record, static fn (mixed $value): bool => $value !== '' && $value !== []);
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }
}
