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

use GlpiPlugin\Grcmanager\Services\Standard\Iso37301Catalog;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1880 : page « Exigences d'ISO 37301 » de la rubrique « Conformité (ISO 37301) » : évaluation
 * des articles 4 à 10 par entité et obligations de conformité à compléter (registre existant). Voir
 * StandardRequirements pour le fonctionnement et les droits, Iso37301Catalog pour les numéros.
 */
final class Iso37301Requirements extends StandardRequirements
{
    public const RIGHTNAME = SectionRights::COMPLIANCE;

    /** Obligations à compléter affichées au plus sur la page. */
    private const MAX_OBLIGATIONS = 20;

    public static function activeStandard(): string
    {
        return StandardRules::ISO37301;
    }

    public static function catalog(): string
    {
        return Iso37301Catalog::class;
    }

    protected static function pagePath(): string
    {
        return '/plugins/grcmanager/front/iso37301requirement.php';
    }

    protected static function formPath(): string
    {
        return '/plugins/grcmanager/front/iso37301requirement.form.php';
    }

    public static function getTypeName($nb = 0)
    {
        return __('ISO 37301 requirements', 'grcmanager');
    }

    public static function getMenuName()
    {
        return self::getTypeName();
    }

    public static function data(mixed $selected = null): array
    {
        return parent::data($selected) + ['obligations' => self::obligations()];
    }

    /**
     * Obligations de conformité lisibles par la session : nombre, et celles auxquelles il manque un
     * propriétaire, une évaluation, un risque (avec le droit des risques) ou un contrôle. Null sans
     * l'accès au registre.
     *
     * @return array{total: int, gap_count: int, rows: list<array{title: string, url: string, gaps: list<string>}>,
     *     labels: array<string, string>, list_url: string}|null
     */
    public static function obligations(): ?array
    {
        if (!ComplianceObligation::canView()) {
            return null;
        }
        $gaps = ComplianceObligation::withGaps();
        $statuses = ComplianceObligation::getComplianceStatuses();

        return [
            'total'     => $gaps['total'],
            'gap_count' => count($gaps['rows']),
            'rows'      => array_slice($gaps['rows'], 0, self::MAX_OBLIGATIONS),
            'labels'    => [
                'owner'   => __('No owner', 'grcmanager'),
                'risk'    => __('No linked risk', 'grcmanager'),
                'control' => __('No control', 'grcmanager'),
            ] + $statuses,
            'list_url'  => ComplianceObligation::getSearchURL(),
        ];
    }

    /**
     * Carte du tableau de bord : obligations à compléter.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function obligationsCard(array $params = []): array
    {
        $obligations = self::canView() ? self::obligations() : null;

        return [
            'number' => $obligations['gap_count'] ?? 0,
            'url'    => $obligations === null ? '' : self::getSearchURL() . '#grc-compliance-obligations',
            'label'  => $params['label'] ?? __('Compliance obligations to complete', 'grcmanager'),
            'icon'   => ComplianceObligation::getIcon(),
        ];
    }

    public static function titles(): array
    {
        return [
            '4.1'   => __('Know the internal and external issues that affect compliance', 'grcmanager'),
            '4.2'   => __('Know the interested parties and what they expect in terms of compliance', 'grcmanager'),
            '4.3'   => __(
                'Set the boundaries of the compliance management system: entities, activities, sites',
                'grcmanager'
            ),
            '4.4'   => __('Set up, run and keep improving the compliance management system', 'grcmanager'),
            '4.5'   => __(
                'Keep the list of compliance obligations up to date and know their effect on the activities',
                'grcmanager'
            ),
            '4.6'   => __(
                'Assess the risks of not meeting the obligations, and review them when things change',
                'grcmanager'
            ),
            '5.1.1' => __(
                'The governing body and top management show their commitment and back the system',
                'grcmanager'
            ),
            '5.1.2' => __(
                'Build a compliance culture at every level, starting with the example set by managers',
                'grcmanager'
            ),
            '5.1.3' => __(
                'Give the compliance function direct access to the governing body, independence and authority',
                'grcmanager'
            ),
            '5.2'   => __('Write, approve and share a compliance policy', 'grcmanager'),
            '5.3.1' => __('State what the governing body and top management answer for in compliance', 'grcmanager'),
            '5.3.2' => __('Appoint the compliance function and define what it is in charge of', 'grcmanager'),
            '5.3.3' => __('State what managers answer for within their own teams', 'grcmanager'),
            '5.3.4' => __('State what every person must do: respect the rules, report, get trained', 'grcmanager'),
            '6.1'   => __('Plan how to handle risks and opportunities, and check that the actions work', 'grcmanager'),
            '6.2'   => __('Set compliance objectives and plan how to reach them', 'grcmanager'),
            '6.3'   => __('Prepare changes to the system instead of undergoing them', 'grcmanager'),
            '7.1'   => __('Provide the people, budget and tools the system needs', 'grcmanager'),
            '7.2.1' => __('Make sure the people who influence compliance are competent', 'grcmanager'),
            '7.2.2' => __('Take compliance into account when hiring, promoting and managing staff', 'grcmanager'),
            '7.2.3' => __('Train staff on the obligations and risks of their job, regularly', 'grcmanager'),
            '7.3'   => __(
                'Make everyone aware of the policy, of their role and of how to report a concern',
                'grcmanager'
            ),
            '7.4'   => __('Decide what to communicate about compliance, to whom, when and how', 'grcmanager'),
            '7.5.1' => __('Keep the documents the system needs', 'grcmanager'),
            '7.5.2' => __('Identify, review and approve documents', 'grcmanager'),
            '7.5.3' => __('Control the documents: access, versions, retention', 'grcmanager'),
            '8.1'   => __('Run the activities under set criteria, including outsourced ones', 'grcmanager'),
            '8.2'   => __(
                'Put in place controls and procedures that make the obligations met in daily work',
                'grcmanager'
            ),
            '8.3'   => __(
                'Offer a channel to report a concern in confidence, without fear of retaliation',
                'grcmanager'
            ),
            '8.4'   => __(
                'Handle reports with fair and independent investigations, and keep a record of them',
                'grcmanager'
            ),
            '9.1.1' => __('Monitor the system and check that the obligations are met', 'grcmanager'),
            '9.1.2' => __(
                'Collect feedback on compliance from staff, customers, suppliers and authorities',
                'grcmanager'
            ),
            '9.1.3' => __('Choose indicators that show how compliance evolves', 'grcmanager'),
            '9.1.4' => __('Report on compliance to management, including breaches and their follow-up', 'grcmanager'),
            '9.1.5' => __('Keep accurate records of the compliance activities', 'grcmanager'),
            '9.2.1' => __('Carry out internal audits of the system at planned intervals', 'grcmanager'),
            '9.2.2' => __(
                'Plan the audits: frequency, methods, auditors who do not audit their own work',
                'grcmanager'
            ),
            '9.3.1' => __('Top management and the governing body review the system at planned intervals', 'grcmanager'),
            '9.3.2' => __(
                'Prepare the review: past actions, changes, obligations, risks, audits, reports',
                'grcmanager'
            ),
            '9.3.3' => __('Record the decisions of the review and the improvements decided', 'grcmanager'),
            '10.1'  => __('Keep improving the system', 'grcmanager'),
            '10.2'  => __(
                'Handle breaches and nonconformities: correct, find the cause, prevent recurrence',
                'grcmanager'
            ),
        ];
    }
}
