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

namespace GlpiPlugin\Grcmanager\ImportUndo;

use CommonDBTM;
use GlpiPlugin\Grcmanager\PhishingCampaign;
use GlpiPlugin\Grcmanager\PhishingResult;
use GlpiPlugin\Grcmanager\Services\Phishing\PhishingRules;
use GlpiPlugin\Grcmanager\TabLink;

/**
 * Résultats d'une simulation d'hameçonnage. Annuler vide la campagne : résultats par personne supprimés, taux effacés.
 *
 * Seulement si la campagne n'avait pas encore de résultats. Sinon, ceux du fichier précédent ont été remplacés et ne
 * reviennent pas : ce sont des données personnelles, le journal n'en garde aucune copie.
 */
final class PhishingType extends ImportedType
{
    public const NOTE_REPLACED = 'replaced';

    protected function itemtype(): string
    {
        return PhishingCampaign::class;
    }

    public function pageUrl(?CommonDBTM $owner): string
    {
        return $owner instanceof PhishingCampaign
            ? TabLink::forItem(PhishingCampaign::class, (int) $owner->getID(), PhishingResult::class)
            : PhishingCampaign::getSearchURL();
    }

    public function canOpen(?CommonDBTM $owner): bool
    {
        return $owner instanceof PhishingCampaign && PhishingResult::canImport($owner);
    }

    public function canUndo(?CommonDBTM $owner): bool
    {
        return $owner instanceof PhishingCampaign && $this->can((int) $owner->getID(), UPDATE);
    }

    /** Vider une campagne supprime des résultats : droit de la supprimer, et droit d'y importer. */
    public function can(int $id, int $right): bool
    {
        $campaign = new PhishingCampaign();

        return $campaign->can($id, $right)
            && ($right === READ || ($campaign->can($id, PURGE) && PhishingResult::canImport($campaign)));
    }

    public function noteLabel(string $note): string
    {
        return $note === self::NOTE_REPLACED ? __(
            'This file replaced earlier results, which are personal data and were not kept. To correct the campaign, '
                . 'import the right file.',
            'grcmanager'
        ) : '';
    }

    public function undoWarning(): string
    {
        return __(
            'The results per person of this file are deleted for good. The campaign itself stays, without results.',
            'grcmanager'
        );
    }

    public function values(array $ids): array
    {
        $fields = array_merge(
            array_map(static fn (string $step): string => 'nb_' . $step, PhishingRules::STEPS),
            ['nb_unmatched', 'group_counts', 'import_file', 'date_import']
        );

        return array_map(
            static fn (array $row): array => array_intersect_key($row, array_flip($fields)),
            $this->rows($ids)
        );
    }

    /** Tout ou rien : un autre fichier importé, ou des résultats supprimés depuis, et la campagne reste telle quelle. */
    public function held(array $row, array $current, array $restore, array $touched): array
    {
        return $touched !== [] || !empty($row['date_anonymized'])
            ? array_fill_keys(array_keys($restore), self::HELD_TOUCHED) : [];
    }

    public function restore(int $id, array $values): bool
    {
        $campaign = new PhishingCampaign();

        return $campaign->getFromDB($id) && PhishingResult::clearImport($campaign, $values);
    }

    public function fieldLabel(string $field): string
    {
        return match ($field) {
            'import_file'  => __('File', 'grcmanager'),
            'nb_sent'      => __('Email received', 'grcmanager'),
            'nb_clicked'   => __('Link clicked', 'grcmanager'),
            'nb_submitted' => __('Data entered', 'grcmanager'),
            'nb_reported'  => __('Reported', 'grcmanager'),
            default        => '',
        };
    }
}
