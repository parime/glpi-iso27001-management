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

use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Dora\ClassificationAnswers;
use GlpiPlugin\Grcmanager\Services\Dora\MajorIncidentRules as Rules;
use GlpiPlugin\Grcmanager\Services\Incident\MitreAttack;
use Glpi\Application\View\TemplateRenderer;
use Html;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1894 : contenu des notifications DORA (modèles du règlement d'exécution (UE) 2025/302),
 * prérempli depuis l'incident, son évaluation et l'entité du registre DORA. Aide à remplir l'outil de
 * l'autorité : rien n'est envoyé, et un champ que GRC ne connaît pas est montré « à compléter ».
 *
 * Dates en UTC (ISO 8601), durées en JJ:HH:MM et pourcentages à une décimale, comme le demande
 * l'annexe II.
 */
final class DoraIncidentReport
{
    public const FILLED = 'filled';
    /** Valeur reprise d'une donnée proche de GRC : à relire avant de la déclarer. */
    public const TO_CHECK = 'to_check';
    public const MISSING = 'missing';
    /** Champ vide, demandé seulement dans certains cas. */
    public const OPTIONAL = 'optional';

    /** Champs repris d'une donnée proche, jamais de la même notion que le modèle. */
    private const APPROXIMATE = ['1.4', '2.7', '3.3', '3.25', '3.27', '3.29', '3.31', '3.34', '4.6', '4.13'];

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::FILLED   => __('Prefilled', 'grcmanager'),
            self::TO_CHECK => __('Prefilled, to check', 'grcmanager'),
            self::MISSING  => __('To complete', 'grcmanager'),
            self::OPTIONAL => __('If applicable', 'grcmanager'),
        ];
    }

    public static function exists(string $report): bool
    {
        return $report === 'threat' || isset(DoraReportFields::REPORTS[$report]);
    }

    /**
     * @return list<array{number: string, label: string, required: bool, value: string, status: string}>
     */
    public static function rows(PluginGrcmanagerSecurityIncident $incident, string $report): array
    {
        $threat = $report === 'threat';
        $kind = $threat ? ClassificationAnswers::THREAT : ClassificationAnswers::INCIDENT;
        $history = DoraClassification::history((int) $incident->getID(), $kind);
        $answers = (array) ($history[0]['answers'] ?? []);
        $decision = DoraClassification::decisionOf($history);
        $values = $threat
            ? self::threatValues($incident, $answers)
            : self::incidentValues($incident, $report, $answers, $decision);

        $rows = [];
        foreach (DoraReportFields::fields($report) as $number => $field) {
            $number = (string) $number;
            $value = trim((string) ($values[$number] ?? ''));
            $rows[] = [
                'number'   => $number,
                'label'    => $field['label'],
                'required' => $field['required'],
                'value'    => $value,
                'status'   => match (true) {
                    $value === '' && $field['required'] => self::MISSING,
                    $value === ''                       => self::OPTIONAL,
                    !$threat && in_array($number, self::APPROXIMATE, true) => self::TO_CHECK,
                    default                             => self::FILLED,
                },
            ];
        }

        return $rows;
    }

    /** @return list<list<string>> en-tête compris */
    public static function csvRows(PluginGrcmanagerSecurityIncident $incident, string $report): array
    {
        $status = self::statusLabels();
        $lines = [[
            __('Field', 'grcmanager'),
            __('Information requested', 'grcmanager'),
            __('Mandatory', 'grcmanager'),
            __('Value', 'grcmanager'),
            __('Status', 'grcmanager'),
        ]];
        foreach (self::rows($incident, $report) as $row) {
            $lines[] = [
                $row['number'],
                $row['label'],
                $row['required'] ? __('Yes') : __('If applicable', 'grcmanager'),
                $row['value'],
                $status[$row['status']],
            ];
        }

        return $lines;
    }

    public static function pdf(PluginGrcmanagerSecurityIncident $incident, string $report): string
    {
        $kind = $report === 'threat' ? ClassificationAnswers::THREAT : ClassificationAnswers::INCIDENT;

        return PdfRenderer::renderHtmlToPdf(TemplateRenderer::getInstance()->render(
            '@grcmanager/pdf/dora_incident_report.html.twig',
            [
                'report_title'       => 'DORA - ' . DoraClassificationForm::reportLabels($kind)[$report],
                'generated_at_label' => sprintf(
                    __('Generated on %s', 'grcmanager'),
                    Html::convDateTime(date('Y-m-d H:i:s'))
                ),
                'incident_name'      => (string) $incident->fields['name'],
                'rows'               => self::rows($incident, $report),
                'statuses'           => self::statusLabels(),
                'source'             => DoraClassificationForm::REPORT_SOURCE_URL,
            ]
        ));
    }

    /**
     * Annexe I.
     *
     * @param array<string, mixed> $answers
     * @param array<string, mixed>|null $decision
     * @return array<string, string>
     */
    private static function incidentValues(
        PluginGrcmanagerSecurityIncident $incident,
        string $report,
        array $answers,
        ?array $decision
    ): array {
        $fields = $incident->fields;
        $data = SecurityIncidentPostMortem::collect($incident, true);
        $evaluation = Rules::evaluate($answers);
        $entity = DoraRegister::getSettings();
        $list = static fn (array $lines): string => implode(' ; ', array_filter($lines));
        $byIncident = ['plugin_grcmanager_securityincidents_id' => (int) $incident->getID()];
        $criteria = DoraClassificationForm::criteriaLabels();
        $reached = array_filter(
            ['clients', 'reputation', 'duration', 'geography', 'data', 'critical', 'economic'],
            static fn (string $key): bool => $evaluation['criteria'][$key]['state'] === Rules::YES
        );
        $yes = static fn (array $keys): string => $list(array_map(
            static fn (string $key): string => ($answers[$key] ?? '') === Rules::YES
                ? DoraClassificationForm::conditionLabels()[$key] : '',
            $keys
        ));
        $functions = array_column(array_intersect_key(
            DoraClassification::readableFunctions(),
            array_flip((array) ($answers['functions'] ?? []))
        ), 'name');
        $techniques = array_map(
            static fn (array $row): string => MitreAttack::fullName((string) $row['technique']),
            (new SecurityIncidentTechnique())->find($byIncident)
        );
        $actions = array_map(
            static fn (array $row): string => $list([
                self::utc($row['date']),
                (string) $row['target'],
                (string) $row['finding'],
            ]),
            (new SecurityIncidentAction())->find($byIncident, ['date ASC'])
        );
        $iocs = array_map(
            static fn (array $row): string => $row['type'] . ' ' . $row['value'],
            array_filter(
                (new SecurityIncidentIoc())->find($byIncident),
                static fn (array $row): bool => $row['verdict'] !== 'benign'
            )
        );
        $solution = array_filter(
            $data['timeline'],
            static fn (array $event): bool => $event['icon'] === 'ti-circle-check'
        );
        $recurring = ($answers['scope'] ?? '') === Rules::SCOPE_RECURRING;

        return self::entityValues($entity) + [
            '1.1'  => DoraClassificationForm::reportLabels(ClassificationAnswers::INCIDENT)[$report],
            '2.1'  => (string) $fields['reference'],
            '2.2'  => self::utc($fields['date']),
            '2.3'  => self::utc($fields['dora_classified_at'] ?? null),
            '2.4'  => $data['incident']['description'],
            '2.5'  => $list(array_map(static fn (string $key): string => $criteria[$key], $reached)),
            '2.6'  => implode(', ', (array) ($answers['member_states'] ?? [])),
            '2.7'  => (string) ($fields['source'] ?? '') === ''
                ? '' : (PluginGrcmanagerSecurityIncident::getSources()[$fields['source']] ?? ''),
            '2.9'  => self::state($answers, 'continuity_plan'),
            '2.10' => $report === 'reclassification' && ($decision['decision'] ?? '') === Rules::NOT_MAJOR
                ? (string) $decision['justification'] : '',
            '3.2'  => self::utc($answers['occurred_at'] ?? null),
            '3.3'  => self::utc($fields['recovered_at'] ?? null),
            '3.4'  => self::number($answers['clients_affected'] ?? null),
            '3.5'  => self::percent($answers, 'clients_affected', 'clients_total', 'clients_percent'),
            '3.6'  => self::number($answers['counterparts_affected'] ?? null),
            '3.7'  => self::percent($answers, 'counterparts_affected', 'counterparts_total', 'counterparts_percent'),
            '3.8'  => self::state($answers, 'relevant_clients'),
            '3.9'  => self::number($answers['transactions_affected'] ?? null),
            '3.10' => self::percent($answers, 'transactions_affected', 'transactions_daily', 'transactions_percent'),
            '3.11' => self::number($answers['transactions_value'] ?? null),
            '3.12' => self::precision($answers, 'numbers_estimated', [
                'clients_affected', 'counterparts_affected', 'transactions_affected', 'transactions_value',
            ]),
            '3.13' => $yes(['rep_media', 'rep_complaints', 'rep_regulatory', 'rep_loss']),
            '3.14' => (string) ($answers['rep_context'] ?? ''),
            '3.15' => self::duration($answers, 'duration_minutes'),
            '3.16' => self::duration($answers, 'downtime_minutes'),
            '3.17' => self::precision($answers, 'durations_estimated', ['duration_minutes', 'downtime_minutes']),
            '3.19' => (string) ($answers['geo_context'] ?? ''),
            '3.20' => self::dataLosses($answers),
            '3.21' => (string) ($answers['data_context'] ?? ''),
            '3.22' => $yes(['critical_functions', 'critical_services', 'critical_access']),
            '3.25' => $list($techniques),
            '3.27' => $list($functions),
            '3.28' => $data['assets'] === [] ? '' : __('Yes'),
            '3.29' => $list($data['assets']),
            '3.30' => self::state($answers, 'client_interests'),
            '3.31' => self::authorities($fields),
            '3.33' => $actions === [] ? '' : __('Yes'),
            '3.34' => implode("\n", $actions),
            '3.35' => implode("\n", $iocs),
            '4.5'  => $data['incident']['root_cause'],
            '4.6'  => implode("\n", array_filter([
                ...array_column($solution, 'text'), $data['incident']['lessons'],
            ])),
            '4.8'  => self::utc($fields['solvedate'] ?? null),
            '4.12' => match ($evaluation['criteria']['economic']['state']) {
                Rules::YES => __('Threshold reached', 'grcmanager'),
                Rules::NO  => __('Threshold not reached', 'grcmanager'),
                default    => '',
            },
            '4.13' => isset($answers['cost_total']) ? self::number($answers['cost_total'])
                : ($data['cost'] > 0 ? self::number($data['cost']) : ''),
            '4.14' => self::number($answers['cost_recovered'] ?? null),
            '4.15' => $recurring
                ? __('Yes') . (isset($answers['recurring_count']) ? ' (' . $answers['recurring_count'] . ')' : '')
                : '',
        ];
    }

    /**
     * Annexe III.
     *
     * @param array<string, mixed> $answers
     * @return array<int|string, mixed> numéro du champ (converti en entier par PHP) => valeur
     */
    private static function threatValues(PluginGrcmanagerSecurityIncident $incident, array $answers): array
    {
        $entity = self::entityValues(DoraRegister::getSettings());
        $criteria = DoraClassificationForm::criteriaLabels();
        $description = (string) ($answers['threat_description'] ?? '');
        $iocs = array_map(
            static fn (array $row): string => $row['type'] . ' ' . $row['value'],
            array_filter(
                (new SecurityIncidentIoc())->find([
                    'plugin_grcmanager_securityincidents_id' => (int) $incident->getID(),
                ]),
                static fn (array $row): bool => $row['verdict'] !== 'benign'
            )
        );

        return [
            '1'  => $entity['1.2'],
            '2'  => $entity['1.3'],
            '3'  => $entity['1.4'],
            '12' => self::utc($incident->fields['date']),
            '13' => $description !== '' ? $description
                : SecurityIncidentPostMortem::collect($incident, true)['incident']['description'],
            '14' => (string) ($answers['threat_impact'] ?? ''),
            '15' => implode(' ; ', array_filter([
                ($answers['threat_clients'] ?? '') === Rules::YES ? $criteria['clients'] : '',
                ($answers['threat_geography'] ?? '') === Rules::YES ? $criteria['geography'] : '',
                ($answers['threat_critical'] ?? '') === Rules::YES ? $criteria['critical'] : '',
            ])),
            '16' => match ($answers['threat_active'] ?? '') {
                Rules::YES => __('Active', 'grcmanager'),
                Rules::NO  => __('Inactive', 'grcmanager'),
                default    => '',
            },
            '17' => (string) ($answers['threat_actions'] ?? ''),
            '18' => (string) ($answers['threat_informed'] ?? ''),
            '19' => implode("\n", $iocs),
        ];
    }

    /**
     * Entité qui tient le registre DORA (page de configuration du plugin, onglet Référentiels).
     *
     * @param array<string, mixed> $entity
     * @return array<string, string>
     */
    private static function entityValues(array $entity): array
    {
        return [
            '1.2'  => (string) $entity['name'],
            '1.3'  => (string) $entity['lei'],
            '1.4'  => (string) (DoraRegister::options('entity_type')[$entity['type']] ?? ''),
            '1.14' => (string) $entity['parent_lei'],
            // Les montants de l'évaluation sont saisis en euros, monnaie du seuil de l'article 9.6.
            '1.15' => 'EUR',
        ];
    }

    /** Date de GLPI (heure locale) en UTC, au format des modèles. */
    private static function utc(mixed $date): string
    {
        $time = is_string($date) && $date !== '' ? strtotime($date) : false;

        return $time === false ? '' : gmdate('Y-m-d\TH:i:s', $time);
    }

    private static function number(mixed $value): string
    {
        return is_numeric($value) ? (string) (0 + $value) : '';
    }

    /** @param array<string, mixed> $answers */
    private static function percent(array $answers, string $affected, string $total, string $percent): string
    {
        $share = Rules::share($answers, $affected, $total, $percent);

        return $share === null ? '' : number_format(round($share, 1), 1, '.', '');
    }

    /** @param array<string, mixed> $answers */
    private static function duration(array $answers, string $key): string
    {
        return isset($answers[$key]) ? ClassificationAnswers::duration((int) $answers[$key]) : '';
    }

    /** @param array<string, mixed> $answers */
    private static function state(array $answers, string $key): string
    {
        return match ($answers[$key] ?? '') {
            Rules::YES => __('Yes'),
            Rules::NO  => __('No'),
            default    => '',
        };
    }

    /**
     * Chiffres réels ou estimés ; vide si aucun n'est saisi.
     *
     * @param array<string, mixed> $answers
     * @param list<string> $keys
     */
    private static function precision(array $answers, string $flag, array $keys): string
    {
        if (array_intersect_key($answers, array_flip($keys)) === []) {
            return '';
        }

        return empty($answers[$flag]) ? __('Actual figures', 'grcmanager') : __('Estimates', 'grcmanager');
    }

    /** @param array<string, mixed> $answers */
    private static function dataLosses(array $answers): string
    {
        $axes = [
            'data_availability'    => __('Availability', 'grcmanager'),
            'data_authenticity'    => __('Authenticity', 'grcmanager'),
            'data_integrity'       => __('Integrity', 'grcmanager'),
            'data_confidentiality' => __('Confidentiality', 'grcmanager'),
        ];

        return implode(' ; ', array_filter(
            $axes,
            static fn (string $key): bool => ($answers[$key] ?? '') === Rules::YES,
            ARRAY_FILTER_USE_KEY
        ));
    }

    /**
     * Autres notifications déjà datées sur l'incident (délais réglementaires).
     *
     * @param array<string, mixed> $fields
     */
    private static function authorities(array $fields): string
    {
        $done = [
            __('Data protection authority (GDPR)', 'grcmanager') => ['gdpr_notification_at'],
            __('NIS2 authority or CSIRT', 'grcmanager') => ['nis2_early_warning_at', 'nis2_notification_at'],
        ];

        return implode(' ; ', array_keys(array_filter(
            $done,
            static fn (array $dates): bool => array_filter(
                $dates,
                static fn (string $date): bool => !empty($fields[$date])
            ) !== []
        )));
    }
}
