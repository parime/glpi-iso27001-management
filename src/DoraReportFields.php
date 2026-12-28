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

/**
 * Issue #1894 : champs des modèles de déclaration du règlement d'exécution (UE) 2025/302 : annexe I
 * (incident majeur : notification initiale, rapports intermédiaire et final) et annexe III (cybermenace
 * importante), avec leur caractère obligatoire (annexes II et IV).
 *
 * Texte vérifié : https://eur-lex.europa.eu/eli/reg_impl/2025/302/oj ; aucune modification au 28/12/2026,
 * un rectificatif de forme de la version française (JO L 90707 du 11.9.2025), repris dans la traduction.
 * Libellés : versions linguistiques officielles (réutilisation autorisée avec mention de la source,
 * décision 2011/833/UE). Le contenu suit aussi les articles 1 à 6 du règlement délégué (UE) 2025/301.
 */
final class DoraReportFields
{
    /** Groupes de champs (premier chiffre du numéro) demandés par chaque rapport. */
    public const REPORTS = [
        'initial'          => [1, 2],
        'intermediate'     => [1, 2, 3],
        'final'            => [1, 2, 3, 4],
        // Article 5 du règlement 2025/302 : champs « type de soumission » et « autres informations ».
        'reclassification' => [1, 2],
    ];

    /** Champs obligatoires seulement dans le cas décrit par l'annexe II. */
    private const CONDITIONAL = [
        '1.5', '1.6', '1.13', '1.14', '2.6', '2.8', '2.10', '3.1', '3.3', '3.8', '3.9', '3.10', '3.11', '3.13',
        '3.14', '3.16', '3.17', '3.18', '3.19', '3.20', '3.21', '3.24', '3.25', '3.26', '3.29', '3.32', '3.34',
        '3.35', '4.4', '4.10', '4.11', '4.15', '4.16',
    ];

    /** Même chose pour l'annexe IV (cybermenaces). */
    private const THREAT_CONDITIONAL = ['3', '4', '5', '9', '10', '11', '18', '19', '20'];

    /** @return array<string, string> numéro => libellé du champ (annexe I) */
    public static function incidentFields(): array
    {
        return [
            '1.1' => __('Type of submission', 'grcmanager'),
            '1.2' => __('Name of the entity submitting the report', 'grcmanager'),
            '1.3' => __('Identification code of the entity submitting the report', 'grcmanager'),
            '1.4' => __('Type of financial entity affected', 'grcmanager'),
            '1.5' => __('Name of the financial entity affected', 'grcmanager'),
            '1.6' => __('LEI code of the financial entity affected', 'grcmanager'),
            '1.7' => __('Primary contact person name', 'grcmanager'),
            '1.8' => __('Primary contact person email', 'grcmanager'),
            '1.9' => __('Primary contact person telephone', 'grcmanager'),
            '1.10' => __('Second contact person name', 'grcmanager'),
            '1.11' => __('Second contact person email', 'grcmanager'),
            '1.12' => __('Second contact person telephone', 'grcmanager'),
            '1.13' => __('Name of the ultimate parent undertaking', 'grcmanager'),
            '1.14' => __('LEI code of the ultimate parent undertaking', 'grcmanager'),
            '1.15' => __('Reporting currency', 'grcmanager'),
            '2.1' => __('Incident reference code assigned by the financial entity', 'grcmanager'),
            '2.2' => __('Date and time of detection of the major ICT-related incident', 'grcmanager'),
            '2.3' => __('Date and time of classification of the ICT-related incident as major', 'grcmanager'),
            '2.4' => __('Description of the major ICT-related incident', 'grcmanager'),
            '2.5' => __('Classification criteria that triggered the incident report', 'grcmanager'),
            '2.6' => __('Materiality thresholds for the classification criterion ‘Geographical spread’', 'grcmanager'),
            '2.7' => __('Discovery of the major ICT-related incident', 'grcmanager'),
            '2.8' => __(
                'Indication whether the major ICT-related incident originates from a third-party provider or '
                    . 'another financial entity',
                'grcmanager'
            ),
            '2.9' => __('Activation of business continuity plan, if activated', 'grcmanager'),
            '2.10' => __('Other relevant information', 'grcmanager'),
            '3.1' => __('Incident reference code provided by the competent authority', 'grcmanager'),
            '3.2' => __('Date and time of occurrence of the major ICT-related incident', 'grcmanager'),
            '3.3' => __('Date and time when services, activities or operations have been recovered', 'grcmanager'),
            '3.4' => __('Number of clients affected', 'grcmanager'),
            '3.5' => __('Percentage of clients affected', 'grcmanager'),
            '3.6' => __('Number of financial counterparts affected', 'grcmanager'),
            '3.7' => __('Percentage of financial counterparts affected', 'grcmanager'),
            '3.8' => __('Impact on relevant clients or financial counterparts', 'grcmanager'),
            '3.9' => __('Number of affected transactions', 'grcmanager'),
            '3.10' => __('Percentage of affected transactions', 'grcmanager'),
            '3.11' => __('Value of affected transactions', 'grcmanager'),
            '3.12' => __(
                'Information on whether the numbers are actual or estimates, or whether there has not been '
                    . 'any impact',
                'grcmanager'
            ),
            '3.13' => __('Reputational impact', 'grcmanager'),
            '3.14' => __('Contextual information about the reputational impact', 'grcmanager'),
            '3.15' => __('Duration of the major ICT-related incident', 'grcmanager'),
            '3.16' => __('Service downtime', 'grcmanager'),
            '3.17' => __(
                'Information on whether the numbers for duration and service downtime are actual or estimates',
                'grcmanager'
            ),
            '3.18' => __('Types of impact in the Member States', 'grcmanager'),
            '3.19' => __(
                'Description of how the major ICT-related incident has an impact in other Member States',
                'grcmanager'
            ),
            '3.20' => __('Materiality thresholds for the classification criterion ‘Data losses’', 'grcmanager'),
            '3.21' => __('Description of the data losses', 'grcmanager'),
            '3.22' => __('Classification criterion ‘Critical services affected’', 'grcmanager'),
            '3.23' => __('Type of the major ICT-related incident', 'grcmanager'),
            '3.24' => __('Other types of incidents', 'grcmanager'),
            '3.25' => __('Threats and techniques used by the threat actor', 'grcmanager'),
            '3.26' => __('Other types of techniques', 'grcmanager'),
            '3.27' => __('Information about affected functional areas and business processes', 'grcmanager'),
            '3.28' => __('Affected infrastructure components supporting business processes', 'grcmanager'),
            '3.29' => __(
                'Information about affected infrastructure components supporting business processes',
                'grcmanager'
            ),
            '3.30' => __('Impact on the financial interest of clients', 'grcmanager'),
            '3.31' => __('Reporting to other authorities', 'grcmanager'),
            '3.32' => __('Specification of ‘other’ authorities', 'grcmanager'),
            '3.33' => __(
                'Temporary actions/measures taken or planned to be taken to recover from the incident',
                'grcmanager'
            ),
            '3.34' => __(
                'Description of any temporary actions and measures taken or planned to be taken to recover '
                    . 'from the incident',
                'grcmanager'
            ),
            '3.35' => __('Indicators of compromise', 'grcmanager'),
            '4.1' => __('High-level classification of root causes of the incident', 'grcmanager'),
            '4.2' => __('Detailed classification of root causes of the incident', 'grcmanager'),
            '4.3' => __('Additional classification of root causes of the incident', 'grcmanager'),
            '4.4' => __('Other types of root cause types', 'grcmanager'),
            '4.5' => __('Information about the root causes of the incident', 'grcmanager'),
            '4.6' => __('Incident resolution summary', 'grcmanager'),
            '4.7' => __('Date and time when the incident root cause was addressed', 'grcmanager'),
            '4.8' => __('Date and time when the incident was resolved', 'grcmanager'),
            '4.9' => __(
                'Information if the permanent resolution date of the incident differs from the initially '
                    . 'planned implementation date',
                'grcmanager'
            ),
            '4.10' => __('Assessment of risk to critical functions for resolution purposes', 'grcmanager'),
            '4.11' => __('Information relevant for resolution authorities', 'grcmanager'),
            '4.12' => __('Materiality threshold for the classification criterion ‘Economic impact’', 'grcmanager'),
            '4.13' => __('Amount of gross direct and indirect costs and losses', 'grcmanager'),
            '4.14' => __('Amount of financial recoveries', 'grcmanager'),
            '4.15' => __('Information on whether the non-major incidents have been recurring', 'grcmanager'),
            '4.16' => __('Date and time of occurrence of recurring incidents', 'grcmanager'),
        ];
    }

    /** @return array<int|string, string> numéro (converti en entier par PHP) => libellé du champ (annexe III) */
    public static function threatFields(): array
    {
        return [
            '1' => __('Name of the entity submitting the notification', 'grcmanager'),
            '2' => __('Identification code of the entity submitting the notification', 'grcmanager'),
            '3' => __('Type of the financial entity submitting the notification', 'grcmanager'),
            '4' => __('Name of the financial entity', 'grcmanager'),
            '5' => __('LEI code of the financial entity', 'grcmanager'),
            '6' => __('Primary contact person name', 'grcmanager'),
            '7' => __('Primary contact person email', 'grcmanager'),
            '8' => __('Primary contact person telephone', 'grcmanager'),
            '9' => __('Second contact person name', 'grcmanager'),
            '10' => __('Second contact person email', 'grcmanager'),
            '11' => __('Second contact person telephone', 'grcmanager'),
            '12' => __('Date and time of detection of the cyber threat', 'grcmanager'),
            '13' => __('Description of the significant cyber threat', 'grcmanager'),
            '14' => __('Information about potential impact', 'grcmanager'),
            '15' => __('Potential incident classification criteria', 'grcmanager'),
            '16' => __('Status of the cyber threat', 'grcmanager'),
            '17' => __('Actions taken to prevent materialisation', 'grcmanager'),
            '18' => __('Notification to other stakeholders', 'grcmanager'),
            '19' => __('Indicators of compromise', 'grcmanager'),
            '20' => __('Other relevant information', 'grcmanager'),
        ];
    }

    /**
     * Champs d'un rapport : numéro => libellé et caractère obligatoire.
     *
     * @return array<string, array{label: string, required: bool}>
     */
    public static function fields(string $report): array
    {
        $threat = $report === 'threat';
        $groups = self::REPORTS[$report] ?? [];
        $fields = [];
        foreach ($threat ? self::threatFields() : self::incidentFields() as $number => $label) {
            $number = (string) $number;
            if ($threat || in_array((int) $number, $groups, true)) {
                $fields[$number] = [
                    'label'    => $label,
                    'required' => !in_array($number, $threat ? self::THREAT_CONDITIONAL : self::CONDITIONAL, true),
                ];
            }
        }

        return $fields;
    }
}
