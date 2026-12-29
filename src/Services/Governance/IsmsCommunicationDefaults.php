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

namespace GlpiPlugin\Grcmanager\Services\Governance;

use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceRecurrenceRules as Recurrence;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationRules as Rules;

/**
 * Issue #1866 : plan de communication prérempli, proposé une seule fois à l'installation
 * (IsmsCommunicationTables::seedPlan()). Textes rédigés par ce projet, à adapter par chacun.
 */
final class IsmsCommunicationDefaults
{
    /**
     * Textes du plan : msgid => traduction de la session. L'installation lit la langue de l'instance
     * dans les catalogues (MoCatalog) à partir des mêmes msgid ; les écrire ici avec __() les fait
     * entrer dans les catalogues.
     *
     * @return array<string, string>
     */
    public static function texts(): array
    {
        return [
            'Security committee'
                => __('Security committee', 'grcmanager'),
            'Progress of the action plan, incidents, risks to decide on.'
                => __('Progress of the action plan, incidents, risks to decide on.', 'grcmanager'),
            'Members of the security committee'
                => __('Members of the security committee', 'grcmanager'),
            'Management review and security report'
                => __('Management review and security report', 'grcmanager'),
            'Results of the management system, resources needed, decisions expected from management.'
                => __(
                    'Results of the management system, resources needed, decisions expected from management.',
                    'grcmanager'
                ),
            'Top management'
                => __('Top management', 'grcmanager'),
            'Security awareness campaign'
                => __('Security awareness campaign', 'grcmanager'),
            'Good practices, current threats, how to report an incident.'
                => __('Good practices, current threats, how to report an incident.', 'grcmanager'),
            'All staff'
                => __('All staff', 'grcmanager'),
            'Publication of the policies'
                => __('Publication of the policies', 'grcmanager'),
            'Where to find the policies in force, what changed, what everyone must apply.'
                => __('Where to find the policies in force, what changed, what everyone must apply.', 'grcmanager'),
            'Information of the interested parties'
                => __('Information of the interested parties', 'grcmanager'),
            'Security commitments, contact in case of incident, changes that concern them.'
                => __('Security commitments, contact in case of incident, changes that concern them.', 'grcmanager'),
            'Customers, suppliers and authorities concerned'
                => __('Customers, suppliers and authorities concerned', 'grcmanager'),
        ];
    }

    /**
     * @param callable(string): string $translate
     * @return list<array{name: string, content: string, audience: string, direction: string, channel: string,
     *     period_unit: string, period_count: int}>
     */
    public static function rows(callable $translate): array
    {
        $definitions = [
            [
                'Security committee', 'Progress of the action plan, incidents, risks to decide on.',
                'Members of the security committee', Rules::DIRECTION_INTERNAL, 'meeting', Recurrence::UNIT_MONTH, 1,
            ],
            [
                'Management review and security report',
                'Results of the management system, resources needed, decisions expected from management.',
                'Top management', Rules::DIRECTION_INTERNAL, 'report', Recurrence::UNIT_YEAR, 1,
            ],
            [
                'Security awareness campaign', 'Good practices, current threats, how to report an incident.',
                'All staff', Rules::DIRECTION_INTERNAL, 'email', Recurrence::UNIT_MONTH, 3,
            ],
            [
                'Publication of the policies',
                'Where to find the policies in force, what changed, what everyone must apply.',
                'All staff', Rules::DIRECTION_INTERNAL, 'intranet', Recurrence::UNIT_YEAR, 1,
            ],
            [
                'Information of the interested parties',
                'Security commitments, contact in case of incident, changes that concern them.',
                'Customers, suppliers and authorities concerned', Rules::DIRECTION_EXTERNAL, 'email',
                Recurrence::UNIT_YEAR, 1,
            ],
        ];

        return array_map(static fn (array $d): array => [
            'name'         => $translate($d[0]),
            'content'      => $translate($d[1]),
            'audience'     => $translate($d[2]),
            'direction'    => $d[3],
            'channel'      => $d[4],
            'period_unit'  => $d[5],
            'period_count' => $d[6],
        ], $definitions);
    }
}
