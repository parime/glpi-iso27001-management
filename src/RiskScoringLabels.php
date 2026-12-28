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

use GlpiPlugin\Grcmanager\Services\Risk\CvssVector;
use GlpiPlugin\Grcmanager\Services\Risk\OwaspRiskRating as Owasp;
use GlpiPlugin\Grcmanager\Services\Risk\ScoringProjection;

/**
 * Issue #1904 : textes des méthodes de cotation (RiskScoringMethod). Les libellés des facteurs et des
 * réponses sont rédigés par le plugin ; les notes viennent des méthodes (OwaspRiskRating, DreadRating).
 */
final class RiskScoringLabels
{
    /** @return array<string, string> */
    public static function methods(): array
    {
        return [
            ScoringProjection::CVSS  => __('CVSS 3.1 or 4.0', 'grcmanager'),
            ScoringProjection::OWASP => __('OWASP Risk Rating', 'grcmanager'),
            ScoringProjection::DREAD => __('DREAD', 'grcmanager'),
        ];
    }

    /** Ce que la méthode mesure et ses limites, affiché au-dessus de sa grille. */
    public static function limits(string $method): string
    {
        return match ($method) {
            ScoringProjection::CVSS => __(
                'A CVSS base score measures the severity of a vulnerability, not a risk: it knows nothing about '
                    . 'your business, your exposure or the probability of an attack. It is used here for the impact '
                    . 'only; the likelihood is proposed only when the vector gives the exploit maturity (metric E).',
                'grcmanager'
            ),
            ScoringProjection::OWASP => __(
                'For application risks. The ratings are estimates: when in doubt, choose the worst case. The '
                    . 'business impact, when it is known, replaces the technical impact.',
                'grcmanager'
            ),
            default => __(
                'A simple method created at Microsoft for the threats of an application. One of its authors '
                    . 'acknowledges that it has no scientific basis and that its total can mislead: use it to '
                    . 'compare threats with each other, not as an exact measure.',
                'grcmanager'
            ),
        };
    }

    /** Page officielle de la méthode. */
    public static function reference(string $method): string
    {
        return match ($method) {
            ScoringProjection::CVSS  => 'https://www.first.org/cvss/',
            ScoringProjection::OWASP => 'https://owasp.org/www-community/OWASP_Risk_Rating_Methodology',
            default                  => 'https://learn.microsoft.com/en-us/previous-versions/msp-n-p/'
                . 'ff648644(v=pandp.10)',
        };
    }

    /** @return array<string, string> gravité ou sévérité donnée par la méthode */
    public static function severities(): array
    {
        return [
            'none'     => __('None', 'grcmanager'),
            // « Note » dans le tableau de l'OWASP : le niveau sous « Low ».
            'note'     => __('Negligible', 'grcmanager'),
            'low'      => __('Low', 'grcmanager'),
            'medium'   => __('Medium', 'grcmanager'),
            'high'     => __('High', 'grcmanager'),
            'critical' => __('Critical', 'grcmanager'),
        ];
    }

    /** @return array<string, string> maturité de l'exploitation (métrique E de CVSS) */
    public static function threats(): array
    {
        return [
            CvssVector::THREAT_UNREPORTED => __('No known exploit', 'grcmanager'),
            CvssVector::THREAT_POC        => __('Proof of concept', 'grcmanager'),
            CvssVector::THREAT_ATTACKED   => __('Known attacks or working exploit', 'grcmanager'),
        ];
    }

    /** Raison d'une saisie refusée (ScoringProjection::evaluate()). */
    public static function error(string $error): string
    {
        return match ($error) {
            CvssVector::ERROR_FORMAT    => __(
                'This is not a CVSS vector. It starts with CVSS:3.1/ or CVSS:4.0/.',
                'grcmanager'
            ),
            CvssVector::ERROR_VERSION   => __('Only CVSS versions 3.1 and 4.0 are supported.', 'grcmanager'),
            CvssVector::ERROR_METRIC    => __('The CVSS vector contains an unknown metric or value.', 'grcmanager'),
            CvssVector::ERROR_DUPLICATE => __('The CVSS vector gives the same metric twice.', 'grcmanager'),
            CvssVector::ERROR_MISSING   => __('The CVSS vector does not give all the base metrics.', 'grcmanager'),
            CvssVector::ERROR_ORDER     => __(
                'The metrics of a CVSS 4.0 vector must follow the order of the specification.',
                'grcmanager'
            ),
            default                     => __(
                'Rate every factor. For OWASP, at least one of the two groups of impact must be complete.',
                'grcmanager'
            ),
        };
    }

    /** @return array<string, string> */
    public static function statuses(): array
    {
        return [
            'proposed'  => __('Not applied', 'grcmanager'),
            'applied'   => __('Applied', 'grcmanager'),
            'requested' => __('Sent for validation', 'grcmanager'),
        ];
    }

    /** @return array<string, string> correspondances réglables (ScoringProjection::SCALES) */
    public static function scales(): array
    {
        return [
            'cvss_impact'      => __('CVSS: impact, from the severity score (0 to 10)', 'grcmanager'),
            'owasp_likelihood' => __('OWASP: likelihood (0 to 9)', 'grcmanager'),
            'owasp_impact'     => __('OWASP: impact (0 to 9)', 'grcmanager'),
            'dread_likelihood' => __(
                'DREAD: likelihood, from exploitability and discoverability (1 to 3)',
                'grcmanager'
            ),
            'dread_impact'     => __(
                'DREAD: impact, from damage, reproducibility and affected users (1 to 3)',
                'grcmanager'
            ),
        ];
    }

    /**
     * Grille de saisie d'une méthode : groupes, facteurs et réponses (note => libellé). Un groupe
     * « required » est toujours à remplir ; des deux groupes d'impact d'OWASP, un seul suffit.
     *
     * @return list<array{title: string, required: bool,
     *     factors: array<string, array{label: string, options: array<int, string>}>}>
     */
    public static function grid(string $method): array
    {
        return match ($method) {
            ScoringProjection::OWASP => [
                [
                    'title'    => __('Likelihood: attacker and vulnerability', 'grcmanager'),
                    'required' => true,
                    'factors'  => self::likelihood(),
                ],
                [
                    'title'    => __('Business impact (preferred when known)', 'grcmanager'),
                    'required' => false,
                    'factors'  => self::business(),
                ],
                [
                    'title'    => __('Technical impact', 'grcmanager'),
                    'required' => false,
                    'factors'  => self::technical(),
                ],
            ],
            ScoringProjection::DREAD => [
                [
                    'title'    => __('The five DREAD factors', 'grcmanager'),
                    'required' => true,
                    'factors'  => self::dread(),
                ],
            ],
            default => [],
        };
    }

    /**
     * @param list<int>    $values
     * @param list<string> $labels une réponse par note
     * @return array{label: string, options: array<int, string>}
     */
    private static function factor(string $label, array $values, array $labels): array
    {
        return ['label' => $label, 'options' => array_combine($values, $labels)];
    }

    /** @return array<string, array{label: string, options: array<int, string>}> */
    private static function likelihood(): array
    {
        $f = Owasp::FACTORS[Owasp::LIKELIHOOD];

        return [
            'skill' => self::factor(__('Technical skills of the attackers', 'grcmanager'), $f['skill'], [
                __('None', 'grcmanager'),
                __('A few', 'grcmanager'),
                __('Experienced computer user', 'grcmanager'),
                __('Network and programming', 'grcmanager'),
                __('Intrusion specialist', 'grcmanager'),
            ]),
            'motive' => self::factor(__('Motivation of the attackers', 'grcmanager'), $f['motive'], [
                __('Little or nothing to gain', 'grcmanager'),
                __('Possible gain', 'grcmanager'),
                __('Large gain', 'grcmanager'),
            ]),
            'opportunity' => self::factor(__('Access and means needed', 'grcmanager'), $f['opportunity'], [
                __('Complete access or costly means', 'grcmanager'),
                __('Privileged access or specific means', 'grcmanager'),
                __('Limited access or means', 'grcmanager'),
                __('None needed', 'grcmanager'),
            ]),
            'size' => self::factor(__('Who can attack', 'grcmanager'), $f['size'], [
                __('Developers or administrators', 'grcmanager'),
                __('Internal network users', 'grcmanager'),
                __('Partners', 'grcmanager'),
                __('Users with an account', 'grcmanager'),
                __('Anyone on the Internet', 'grcmanager'),
            ]),
            'discovery' => self::factor(__('Finding the vulnerability', 'grcmanager'), $f['discovery'], [
                __('Almost impossible', 'grcmanager'),
                __('Hard', 'grcmanager'),
                __('Easy', 'grcmanager'),
                __('Tools do it automatically', 'grcmanager'),
            ]),
            'exploit' => self::factor(__('Exploiting the vulnerability', 'grcmanager'), $f['exploit'], [
                __('In theory only', 'grcmanager'),
                __('Hard', 'grcmanager'),
                __('Easy', 'grcmanager'),
                __('Tools do it automatically', 'grcmanager'),
            ]),
            'awareness' => self::factor(__('Knowledge of the vulnerability', 'grcmanager'), $f['awareness'], [
                __('Not known', 'grcmanager'),
                __('Not visible', 'grcmanager'),
                __('Visible', 'grcmanager'),
                __('Published', 'grcmanager'),
            ]),
            'detection' => self::factor(__('Detection of an attack', 'grcmanager'), $f['detection'], [
                __('Detected by the application', 'grcmanager'),
                __('Logs kept and read', 'grcmanager'),
                __('Logs kept but not read', 'grcmanager'),
                __('No log', 'grcmanager'),
            ]),
        ];
    }

    /** @return array<string, array{label: string, options: array<int, string>}> */
    private static function technical(): array
    {
        $f = Owasp::FACTORS[Owasp::TECHNICAL];

        return [
            'confidentiality' => self::factor(__('Data disclosed', 'grcmanager'), $f['confidentiality'], [
                __('A little, not sensitive', 'grcmanager'),
                __('A little critical data, or a lot that is not sensitive', 'grcmanager'),
                __('A lot of critical data', 'grcmanager'),
                __('All the data', 'grcmanager'),
            ]),
            'integrity' => self::factor(__('Data altered', 'grcmanager'), $f['integrity'], [
                __('A little, slightly', 'grcmanager'),
                __('A little, seriously', 'grcmanager'),
                __('A lot, slightly', 'grcmanager'),
                __('A lot, seriously', 'grcmanager'),
                __('All the data, unusable', 'grcmanager'),
            ]),
            'availability' => self::factor(__('Services interrupted', 'grcmanager'), $f['availability'], [
                __('A few secondary services', 'grcmanager'),
                __('A few main services, or many secondary ones', 'grcmanager'),
                __('Many main services', 'grcmanager'),
                __('All the services', 'grcmanager'),
            ]),
            'accountability' => self::factor(__('Tracing the attacker', 'grcmanager'), $f['accountability'], [
                __('Certain', 'grcmanager'),
                __('Perhaps possible', 'grcmanager'),
                __('Impossible', 'grcmanager'),
            ]),
        ];
    }

    /** @return array<string, array{label: string, options: array<int, string>}> */
    private static function business(): array
    {
        $f = Owasp::FACTORS[Owasp::BUSINESS];

        return [
            'financial' => self::factor(__('Financial loss', 'grcmanager'), $f['financial'], [
                __('Lower than the cost of the fix', 'grcmanager'),
                __('Small part of the annual profit', 'grcmanager'),
                __('Large part of the annual profit', 'grcmanager'),
                __('Threat to the survival of the organisation', 'grcmanager'),
            ]),
            'reputation' => self::factor(__('Harm to the reputation', 'grcmanager'), $f['reputation'], [
                __('Very small', 'grcmanager'),
                __('Major customers lost', 'grcmanager'),
                __('Trust lost', 'grcmanager'),
                __('Brand durably harmed', 'grcmanager'),
            ]),
            'compliance' => self::factor(__('Breach of obligations', 'grcmanager'), $f['compliance'], [
                __('Minor', 'grcmanager'),
                __('Clear', 'grcmanager'),
                __('Serious and public', 'grcmanager'),
            ]),
            'privacy' => self::factor(__('People whose personal data is disclosed', 'grcmanager'), $f['privacy'], [
                __('One person', 'grcmanager'),
                __('Hundreds', 'grcmanager'),
                __('Thousands', 'grcmanager'),
                __('Millions', 'grcmanager'),
            ]),
        ];
    }

    /** @return array<string, array{label: string, options: array<int, string>}> */
    private static function dread(): array
    {
        $values = [1, 2, 3];

        return [
            'damage' => self::factor(__('Damage: what the attacker obtains', 'grcmanager'), $values, [
                __('Information of little value', 'grcmanager'),
                __('Sensitive information', 'grcmanager'),
                __('Full control of the application', 'grcmanager'),
            ]),
            'reproducibility' => self::factor(
                __('Reproducibility: the attack works again', 'grcmanager'),
                $values,
                [
                    __('Rarely, even for an expert', 'grcmanager'),
                    __('Under certain conditions', 'grcmanager'),
                    __('Every time', 'grcmanager'),
                ]
            ),
            'exploitability' => self::factor(__('Exploitability: who can do it', 'grcmanager'), $values, [
                __('Only an expert', 'grcmanager'),
                __('A skilled person', 'grcmanager'),
                __('A beginner', 'grcmanager'),
            ]),
            'affected' => self::factor(__('Affected users', 'grcmanager'), $values, [
                __('Very few', 'grcmanager'),
                __('Some of them', 'grcmanager'),
                __('All, or the most important ones', 'grcmanager'),
            ]),
            'discoverability' => self::factor(__('Discoverability: finding the flaw', 'grcmanager'), $values, [
                __('Unlikely', 'grcmanager'),
                __('Possible with some thought', 'grcmanager'),
                __('Obvious or already published', 'grcmanager'),
            ]),
        ];
    }
}
