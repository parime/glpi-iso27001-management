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

use GlpiPlugin\Grcmanager\Services\Dora\ClassificationAnswers;
use GlpiPlugin\Grcmanager\Services\Dora\MajorIncidentRules as Rules;

/**
 * Issue #1894 : libellés et questions de l'onglet « Classification DORA ». Les questions sont rédigées
 * par nous d'après le règlement délégué (UE) 2024/1772 ; chaque groupe cite son article.
 */
final class DoraClassificationForm
{
    public const SOURCE_URL = 'https://eur-lex.europa.eu/eli/reg_del/2024/1772/oj';
    public const REPORT_SOURCE_URL = 'https://eur-lex.europa.eu/eli/reg_impl/2025/302/oj';

    /** @return array<string, string> */
    public static function stateLabels(): array
    {
        return [
            Rules::UNKNOWN => __('Unknown', 'grcmanager'),
            Rules::YES     => __('Yes'),
            Rules::NO      => __('No'),
        ];
    }

    /** @return array<string, string> */
    public static function verdictLabels(): array
    {
        return [
            Rules::MAJOR           => __('Major incident', 'grcmanager'),
            Rules::NOT_MAJOR       => __('Not a major incident', 'grcmanager'),
            Rules::SIGNIFICANT     => __('Significant cyber threat', 'grcmanager'),
            Rules::NOT_SIGNIFICANT => __('Not a significant cyber threat', 'grcmanager'),
            Rules::UNKNOWN         => __('Cannot conclude yet', 'grcmanager'),
        ];
    }

    /**
     * Décisions possibles selon le type d'évaluation.
     *
     * @return array<string, string>
     */
    public static function decisions(string $kind): array
    {
        $keys = $kind === ClassificationAnswers::THREAT
            ? [Rules::SIGNIFICANT, Rules::NOT_SIGNIFICANT]
            : [Rules::MAJOR, Rules::NOT_MAJOR];

        return array_intersect_key(self::verdictLabels(), array_flip($keys));
    }

    /** @return array<string, string> explication de la conclusion proposée */
    public static function reasonLabels(): array
    {
        return [
            Rules::REASON_ACCESS => __(
                'Critical services are affected, and a successful malicious and unauthorised access may lead to '
                    . 'data losses (article 8.1 a).',
                'grcmanager'
            ),
            Rules::REASON_TWO_THRESHOLDS => __(
                'Critical services are affected and at least two other thresholds are reached (article 8.1 b).',
                'grcmanager'
            ),
            Rules::REASON_NO_CRITICAL_SERVICE => __(
                'No critical service is affected: this condition is mandatory (article 8.1).',
                'grcmanager'
            ),
            Rules::REASON_NOT_ENOUGH => __(
                'Fewer than two thresholds can be reached, and no malicious access may lead to data losses '
                    . '(article 8.1).',
                'grcmanager'
            ),
            Rules::REASON_MISSING => __(
                'The missing answers can still change the result: complete the criteria marked "Unknown".',
                'grcmanager'
            ),
            Rules::REASON_ASSESS_ALONE => __(
                'The rule on recurring incidents does not apply here (article 8.2): assess each incident on its own.',
                'grcmanager'
            ),
            Rules::REASON_RECURRENCE_MISSING => __(
                'Taken together, the incidents reach the thresholds, but the conditions of recurring incidents are '
                    . 'not all known (article 8.2).',
                'grcmanager'
            ),
        ];
    }

    /** @return array<string, string> critères, dans l'ordre du règlement (champ 2.5 de la notification) */
    public static function criteriaLabels(): array
    {
        return [
            'clients'     => __('Clients, financial counterparts and transactions', 'grcmanager'),
            'reputation'  => __('Reputational impact', 'grcmanager'),
            'duration'    => __('Duration and service downtime', 'grcmanager'),
            'geography'   => __('Geographical spread', 'grcmanager'),
            'data'        => __('Data losses', 'grcmanager'),
            'critical'    => __('Critical services affected', 'grcmanager'),
            'economic'    => __('Economic impact', 'grcmanager'),
            'recurrence'  => __('Recurring incidents', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function thresholdLabels(): array
    {
        return [
            'clients_percent'            => __('Clients affected (% of the service\'s clients)', 'grcmanager'),
            'clients_number'             => __('Clients affected (number)', 'grcmanager'),
            'counterparts_percent'       => __('Financial counterparts affected (%)', 'grcmanager'),
            'transactions_percent'       => __('Transactions affected (% of the daily average number)', 'grcmanager'),
            'transactions_value_percent' => __('Transactions affected (% of the daily average value)', 'grcmanager'),
            'duration_hours'             => __('Duration of the incident (hours)', 'grcmanager'),
            'downtime_hours'             => __('Service downtime (hours)', 'grcmanager'),
            'cost_eur'                   => __('Costs and losses (EUR)', 'grcmanager'),
        ];
    }

    /**
     * Libellé de chaque condition comparée au texte (explication critère par critère).
     *
     * @return array<string, string>
     */
    public static function conditionLabels(): array
    {
        $labels = [];
        foreach (ClassificationAnswers::KINDS as $kind) {
            foreach (self::sections($kind) as $section) {
                $labels += array_map(static fn (array $field): string => $field['label'], $section['fields']);
            }
        }

        return [
            'data_harm'        => __(
                'Data affected, with harm to the objectives or legal obligations of the entity',
                'grcmanager'
            ),
            'duration'         => __('Duration of the incident (hours)', 'grcmanager'),
            'downtime'         => __(
                'Downtime of a service supporting a critical or important function (hours)',
                'grcmanager'
            ),
            'member_states'    => __('Number of Member States affected', 'grcmanager'),
            'cost_total'       => __('Costs and losses (EUR)', 'grcmanager'),
            'recurring_count'  => __('Number of similar incidents in six months', 'grcmanager'),
            'recurring_exempt' => __('The entity is subject to the rule on recurring incidents', 'grcmanager'),
        ] + self::thresholdLabels() + $labels;
    }

    /**
     * Questions de l'onglet.
     *
     * @return array<string, array{title: string, article: string, icon: string, help: string,
     *     fields: array<string, array{label: string, type: string, help?: string}>}>
     */
    public static function sections(string $kind): array
    {
        return $kind === ClassificationAnswers::THREAT ? self::threatSections() : self::incidentSections();
    }

    /**
     * @return array<string, array{title: string, article: string, icon: string, help: string,
     *     fields: array<string, array{label: string, type: string, help?: string}>}>
     */
    private static function incidentSections(): array
    {
        $titles = self::criteriaLabels();
        $state = static fn (string $label): array => ['label' => $label, 'type' => 'state'];
        $amount = static fn (string $label, string $type = 'integer'): array => ['label' => $label, 'type' => $type];
        $percentHelp = __('Only if the numbers are not known.', 'grcmanager');

        return [
            'critical'   => [
                'title'   => $titles['critical'],
                'article' => '6',
                'icon'    => 'ti ti-heartbeat',
                'help'    => __(
                    'Mandatory condition: without a critical service affected, the incident is not major.',
                    'grcmanager'
                ),
                'fields'  => [
                    'functions'          => [
                        'label' => __('Functions of the DORA register affected', 'grcmanager'),
                        'type'  => 'ids',
                        'help'  => __('Optional: names the affected functions in the reports.', 'grcmanager'),
                    ],
                    'critical_functions' => $state(__(
                        'Does it affect ICT services or systems that support a critical or important '
                            . 'function?',
                        'grcmanager'
                    )),
                    'critical_services'  => $state(__(
                        'Does it affect a financial service that requires an authorisation or registration, '
                            . 'or that is supervised?',
                        'grcmanager'
                    )),
                    'critical_access'    => $state(__(
                        'Did someone gain malicious and unauthorised access to your network or information '
                            . 'systems?',
                        'grcmanager'
                    )),
                ],
            ],
            'clients'    => [
                'title'   => $titles['clients'],
                'article' => '1, 9.1',
                'icon'    => 'ti ti-users',
                'help'    => __(
                    'One threshold is enough: more than 10 % of the clients of the service, more than 100 '
                        . '000 clients, more than 30 % of the counterparts, more than 10 % of the daily '
                        . 'transactions (number or value), or an important client or counterpart affected. If the '
                        . 'exact numbers are not known, estimate them from comparable periods.',
                    'grcmanager'
                ),
                'fields'  => [
                    'clients_affected'           => $amount(__('Clients affected', 'grcmanager')),
                    'clients_total'              => $amount(__('All clients of the affected service', 'grcmanager')),
                    'clients_percent'            => $amount(__(
                        'or share of the clients (%)',
                        'grcmanager'
                    ), 'percent') + ['help' => $percentHelp],
                    'counterparts_affected'      => $amount(__('Financial counterparts affected', 'grcmanager')),
                    'counterparts_total'         => $amount(__(
                        'All counterparts linked to the affected service',
                        'grcmanager'
                    )),
                    'counterparts_percent'       => $amount(__(
                        'or share of the counterparts (%)',
                        'grcmanager'
                    ), 'percent') + ['help' => $percentHelp],
                    'transactions_affected'      => $amount(__('Transactions affected', 'grcmanager')),
                    'transactions_daily'         => $amount(__(
                        'Transactions of the service on an average day',
                        'grcmanager'
                    )),
                    'transactions_percent'       => $amount(__(
                        'or share of an average day (%)',
                        'grcmanager'
                    ), 'number') + ['help' => $percentHelp],
                    'transactions_value'         => $amount(__(
                        'Value of the transactions affected (EUR)',
                        'grcmanager'
                    ), 'number'),
                    'transactions_daily_value'   => $amount(__(
                        'Value of the transactions on an average day (EUR)',
                        'grcmanager'
                    ), 'number'),
                    'transactions_value_percent' => $amount(__(
                        'or share of the average daily value (%)',
                        'grcmanager'
                    ), 'number') + ['help' => $percentHelp],
                    'relevant_clients'           => $state(__(
                        'Is an important client or counterpart affected (for its own objectives or for the '
                            . 'market)?',
                        'grcmanager'
                    )),
                    'numbers_estimated'          => $amount(__('These numbers are estimates', 'grcmanager'), 'flag'),
                ],
            ],
            'reputation' => [
                'title'   => $titles['reputation'],
                'article' => '2, 9.2',
                'icon'    => 'ti ti-speakerphone',
                'help'    => __('One "yes" is enough to reach the threshold.', 'grcmanager'),
                'fields'  => [
                    'rep_media'      => $state(__('Did the media report the incident?', 'grcmanager')),
                    'rep_complaints' => $state(__(
                        'Did several clients or counterparts complain repeatedly?',
                        'grcmanager'
                    )),
                    'rep_regulatory' => $state(__(
                        'Will the entity miss regulatory requirements, or is it likely to?',
                        'grcmanager'
                    )),
                    'rep_loss'       => $state(__(
                        'Will the entity lose clients or counterparts, or is it likely to, with a material '
                            . 'effect on its business?',
                        'grcmanager'
                    )),
                    'rep_context'    => $amount(__('Context (media, complaints, requirements)', 'grcmanager'), 'text'),
                ],
            ],
            'duration'   => [
                'title'   => $titles['duration'],
                'article' => '3, 9.3',
                'icon'    => 'ti ti-clock-hour-4',
                'help'    => __(
                    'Threshold reached if the incident lasts more than 24 hours, or if a service supporting '
                        . 'a critical or important function is down for more than 2 hours. Enter 0 if no service '
                        . 'was interrupted.',
                    'grcmanager'
                ),
                'fields'  => [
                    'occurred_at'         => $amount(__(
                        'The incident started on',
                        'grcmanager'
                    ), 'date') + [
                        'help' => __(
                            'Leave empty if unknown: the duration is then counted from the detection.',
                            'grcmanager'
                        ),
                    ],
                    'duration_minutes'    => $amount(__('Duration of the incident', 'grcmanager'), 'duration'),
                    'duration_ongoing'    => $amount(__('The incident is not solved yet', 'grcmanager'), 'flag'),
                    'downtime_minutes'    => $amount(__('Service downtime', 'grcmanager'), 'duration'),
                    'downtime_ongoing'    => $amount(__('The service is not restored yet', 'grcmanager'), 'flag'),
                    'durations_estimated' => $amount(__('These durations are estimates', 'grcmanager'), 'flag'),
                ],
            ],
            'geography'  => [
                'title'   => $titles['geography'],
                'article' => '4, 9.4',
                'icon'    => 'ti ti-world',
                'help'    => __(
                    'Threshold reached if the incident has an impact in two Member States or more: clients '
                        . 'or counterparts, branches or entities of the group, market infrastructures or shared '
                        . 'providers.',
                    'grcmanager'
                ),
                'fields'  => [
                    'member_states'   => $amount(__('Member States affected', 'grcmanager'), 'states'),
                    'states_complete' => $amount(__(
                        'This list is complete: no other Member State is affected',
                        'grcmanager'
                    ), 'flag'),
                    'geo_context'     => $amount(__('Impact in the other Member States', 'grcmanager'), 'text'),
                ],
            ],
            'data'       => [
                'title'   => $titles['data'],
                'article' => '5, 9.5',
                'icon'    => 'ti ti-database-off',
                'help'    => __(
                    'Two separate thresholds: data affected with harm to the entity, or a malicious access '
                        . 'that may lead to data losses. The second one is enough on its own when a critical '
                        . 'service is affected.',
                    'grcmanager'
                ),
                'fields'  => [
                    'data_availability'    => $state(__(
                        'Availability: data temporarily or permanently inaccessible?',
                        'grcmanager'
                    )),
                    'data_authenticity'    => $state(__(
                        'Authenticity: is the source of the data no longer trustworthy?',
                        'grcmanager'
                    )),
                    'data_integrity'       => $state(__(
                        'Integrity: data changed without authorisation, now wrong or incomplete?',
                        'grcmanager'
                    )),
                    'data_confidentiality' => $state(__(
                        'Confidentiality: data read by or disclosed to an unauthorised person?',
                        'grcmanager'
                    )),
                    'data_harm'            => $state(__(
                        'Does it harm, or will it harm, the objectives of the entity or its ability to meet '
                            . 'its legal obligations?',
                        'grcmanager'
                    )),
                    'data_access'          => $state(__(
                        'Did a successful malicious and unauthorised access occur that may lead to data '
                            . 'losses?',
                        'grcmanager'
                    )),
                    'data_context'         => $amount(__('Description of the data losses', 'grcmanager'), 'text'),
                ],
            ],
            'economic'   => [
                'title'   => $titles['economic'],
                'article' => '7, 9.6',
                'icon'    => 'ti ti-coin-euro',
                'help'    => __(
                    'Threshold reached above EUR 100 000, incurred or likely. Add up stolen funds, '
                        . 'replacement of equipment, staff costs, contractual penalties, compensation of clients, '
                        . 'lost revenue, communication and advice. Do not deduct recoveries; leave out day-to-day '
                        . 'costs, improvements made afterwards and insurance premiums.',
                    'grcmanager'
                ),
                'fields'  => [
                    'cost_total'     => $amount(__(
                        'Costs and losses, incurred or likely (EUR)',
                        'grcmanager'
                    ), 'number'),
                    'cost_recovered' => $amount(__('Amounts recovered (EUR)', 'grcmanager'), 'number'),
                ],
            ],
            'recurrence' => [
                'title'   => $titles['recurrence'],
                'article' => '8.2',
                'icon'    => 'ti ti-repeat',
                'help'    => __(
                    'Incidents that are not major on their own can be major together. Choose "several '
                        . 'similar incidents" and give the answers above for all of them. This rule does not apply '
                        . 'to microenterprises nor to the entities with a simplified framework (article 16.1 of '
                        . 'DORA).',
                    'grcmanager'
                ),
                'fields'  => [
                    'scope'            => $amount(__('The answers cover', 'grcmanager'), 'scope'),
                    'recurring_count'  => $amount(__('Number of similar incidents in six months', 'grcmanager')),
                    'recurring_cause'  => $state(__('Do they have the same apparent root cause?', 'grcmanager')),
                    'recurring_exempt' => $state(__(
                        'Is the entity a microenterprise or under the simplified framework?',
                        'grcmanager'
                    )),
                ],
            ],
            'report'     => [
                'title'   => __('Other information for the reports', 'grcmanager'),
                'article' => '',
                'icon'    => 'ti ti-file-text',
                'help'    => __('Without effect on the classification.', 'grcmanager'),
                'fields'  => [
                    'continuity_plan'  => $state(__('Was the business continuity plan activated?', 'grcmanager')),
                    'client_interests' => $state(__('Are the financial interests of clients affected?', 'grcmanager')),
                ],
            ],
        ];
    }

    /**
     * Cybermenace importante (article 10), notification volontaire (article 19.2 de DORA).
     *
     * @return array<string, array{title: string, article: string, icon: string, help: string,
     *     fields: array<string, array{label: string, type: string, help?: string}>}>
     */
    private static function threatSections(): array
    {
        $field = static fn (string $label, string $type = 'state'): array => ['label' => $label, 'type' => $type];

        return [
            'threat_functions'   => [
                'title'   => __('Possible targets', 'grcmanager'),
                'article' => '10 a)',
                'icon'    => 'ti ti-target',
                'help'    => '',
                'fields'  => [
                    'threat_functions' => $field(__(
                        'Could the threat affect a critical or important function, or other financial '
                            . 'entities, providers, clients or counterparts?',
                        'grcmanager'
                    )),
                ],
            ],
            'threat_probability' => [
                'title'   => __('Probability', 'grcmanager'),
                'article' => '10 b)',
                'icon'    => 'ti ti-chart-arrows-vertical',
                'help'    => __(
                    'Consider the exploitable vulnerabilities, the capabilities and intent of the attackers, '
                        . 'and the persistence of the threat.',
                    'grcmanager'
                ),
                'fields'  => [
                    'threat_probability' => $field(__(
                        'Is the threat highly likely to materialise, at your entity or at another one?',
                        'grcmanager'
                    )),
                ],
            ],
            'threat_thresholds'  => [
                'title'   => __('Possible effects', 'grcmanager'),
                'article' => '10 c)',
                'icon'    => 'ti ti-bolt',
                'help'    => __('One "yes" is enough.', 'grcmanager'),
                'fields'  => [
                    'threat_critical'  => $field(__('Would critical services be affected (article 6)?', 'grcmanager')),
                    'threat_clients'   => $field(__(
                        'Would the clients, counterparts and transactions threshold be reached (article 9.1)?',
                        'grcmanager'
                    )),
                    'threat_geography' => $field(__(
                        'Would two Member States or more be affected (article 9.4)?',
                        'grcmanager'
                    )),
                ],
            ],
            'threat_report'      => [
                'title'   => __('Other information for the reports', 'grcmanager'),
                'article' => '',
                'icon'    => 'ti ti-file-text',
                'help'    => __('Without effect on the classification.', 'grcmanager'),
                'fields'  => [
                    'threat_active'      => $field(__('Is the threat still active?', 'grcmanager')),
                    'threat_description' => $field(__('Description of the threat', 'grcmanager'), 'text'),
                    'threat_impact'      => $field(__(
                        'Possible impact on the entity, its clients or counterparts',
                        'grcmanager'
                    ), 'text'),
                    'threat_actions'     => $field(__('Actions taken to prevent it', 'grcmanager'), 'text'),
                    'threat_informed'    => $field(__('Other entities or authorities informed', 'grcmanager'), 'text'),
                ],
            ],
        ];
    }

    /** @return array<string, string> */
    public static function scopeLabels(): array
    {
        return [
            Rules::SCOPE_SINGLE    => __('This incident alone', 'grcmanager'),
            Rules::SCOPE_RECURRING => __('Several similar incidents', 'grcmanager'),
        ];
    }

    /** @return array<string, string> rapports proposés (règlement d'exécution (UE) 2025/302) */
    public static function reportLabels(string $kind): array
    {
        return $kind === ClassificationAnswers::THREAT
            ? ['threat' => __('Voluntary notification of a significant cyber threat', 'grcmanager')]
            : [
                'initial'          => __('Initial notification', 'grcmanager'),
                'intermediate'     => __('Intermediate report', 'grcmanager'),
                'final'            => __('Final report', 'grcmanager'),
                'reclassification' => __('Major incident reclassified as non-major', 'grcmanager'),
            ];
    }
}
