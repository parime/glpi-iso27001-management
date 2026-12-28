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

use GlpiPlugin\Grcmanager\Services\Standard\Iso37001Catalog;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1881 : page « Exigences d'ISO 37001 » de la rubrique « Anticorruption » : évaluation des
 * articles 4 à 10 par entité. Voir StandardRequirements pour le fonctionnement et les droits,
 * Iso37001Catalog pour les numéros.
 */
final class Iso37001Requirements extends AntiBriberyRequirements
{
    public static function activeStandard(): string
    {
        return StandardRules::ISO37001;
    }

    public static function catalog(): string
    {
        return Iso37001Catalog::class;
    }

    protected static function pagePath(): string
    {
        return '/plugins/grcmanager/front/iso37001requirement.php';
    }

    protected static function formPath(): string
    {
        return '/plugins/grcmanager/front/iso37001requirement.form.php';
    }

    public static function getTypeName($nb = 0)
    {
        return __('ISO 37001 requirements', 'grcmanager');
    }

    public static function getMenuName()
    {
        return self::getTypeName();
    }

    public static function titles(): array
    {
        return [
            '4.1' => __('Know the internal and external issues that expose the organisation to bribery', 'grcmanager'),
            '4.2' => __('Know the interested parties and what they expect in the fight against bribery', 'grcmanager'),
            '4.3' => __(
                'Set the boundaries of the anti-bribery management system: entities, activities, sites',
                'grcmanager'
            ),
            '4.4' => __('Set up, run and keep improving the anti-bribery management system', 'grcmanager'),
            '4.5' => __('Assess the bribery risks, rank them and review them regularly', 'grcmanager'),
            '5.1.1' => __('The governing body approves the policy and oversees the system', 'grcmanager'),
            '5.1.2' => __('Top management carries the system and gives it the means it needs', 'grcmanager'),
            '5.1.3' => __(
                'Build a culture that rejects bribery, starting with the example set by managers',
                'grcmanager'
            ),
            '5.2' => __('Write, approve and share a policy that forbids bribery', 'grcmanager'),
            '5.3.1' => __('Say who answers for what, at every level', 'grcmanager'),
            '5.3.2' => __(
                'Appoint an anti-bribery function with competence, independence and direct access to management',
                'grcmanager'
            ),
            '5.3.3' => __(
                'Frame delegated decisions where the bribery risk is not low, and avoid conflicts of interest',
                'grcmanager'
            ),
            '6.1' => __(
                'Plan how to handle bribery risks and opportunities, and check that the actions work',
                'grcmanager'
            ),
            '6.2' => __('Set anti-bribery objectives and plan how to reach them', 'grcmanager'),
            '6.3' => __('Prepare changes to the anti-bribery system instead of undergoing them', 'grcmanager'),
            '7.1' => __('Provide the people, budget and tools the anti-bribery system needs', 'grcmanager'),
            '7.2.1' => __('Make sure the people who influence the anti-bribery results are competent', 'grcmanager'),
            '7.2.2' => __(
                'Take bribery risk into account when hiring, moving, rewarding and disciplining staff',
                'grcmanager'
            ),
            '7.3.1' => __('Make staff aware of the policy, of their role and of how to report a concern', 'grcmanager'),
            '7.3.2' => __('Train staff according to the bribery risks of their job', 'grcmanager'),
            '7.3.3' => __('Train or inform the business partners who present a bribery risk', 'grcmanager'),
            '7.3.4' => __('Plan the awareness and training actions, keep records and update them', 'grcmanager'),
            '7.4' => __(
                'Decide what to communicate about the fight against bribery, to whom, when and how',
                'grcmanager'
            ),
            '7.5.1' => __('Keep the documents the anti-bribery system needs', 'grcmanager'),
            '7.5.2' => __('Identify, review and approve the anti-bribery documents', 'grcmanager'),
            '7.5.3' => __('Control the anti-bribery documents: access, versions, retention', 'grcmanager'),
            '8.1' => __(
                'Run the activities exposed to bribery under set criteria, including outsourced ones',
                'grcmanager'
            ),
            '8.2' => __(
                'Look closely at the transactions, partners and positions whose bribery risk is not low',
                'grcmanager'
            ),
            '8.3' => __(
                'Put financial controls in place: separate duties, approvals, traceable payments',
                'grcmanager'
            ),
            '8.4' => __(
                'Put controls in place in purchasing, sales, human resources and other sensitive processes',
                'grcmanager'
            ),
            '8.5' => __(
                'Ask controlled entities and business partners for controls in keeping with their risk',
                'grcmanager'
            ),
            '8.6' => __('Get anti-bribery commitments from the partners who present a risk', 'grcmanager'),
            '8.7' => __('Set rules on gifts, hospitality, donations and similar benefits', 'grcmanager'),
            '8.8' => __(
                'Decide what to do when the controls of a partner or project are not enough: change, suspend, stop',
                'grcmanager'
            ),
            '8.9' => __(
                'Let people report a suspicion in good faith, in confidence and without retaliation',
                'grcmanager'
            ),
            '8.10' => __('Investigate suspicions with independent people and take the measures needed', 'grcmanager'),
            '9.1' => __('Monitor and measure how well the anti-bribery system works', 'grcmanager'),
            '9.2.1' => __('Audit the anti-bribery system at planned intervals', 'grcmanager'),
            '9.2.2' => __('Plan the anti-bribery audits: frequency, methods, responsibilities', 'grcmanager'),
            '9.2.3' => __('Adapt the audits to the risk and look for signs of bribery and weak controls', 'grcmanager'),
            '9.2.4' => __('Entrust the audits to people who do not audit their own work', 'grcmanager'),
            '9.3.1' => __(
                'Top management and the governing body review the anti-bribery system at planned intervals',
                'grcmanager'
            ),
            '9.3.2' => __(
                'Prepare the anti-bribery review: past actions, changes, risks, audits, reports',
                'grcmanager'
            ),
            '9.3.3' => __('Record the decisions of the anti-bribery review and follow them up', 'grcmanager'),
            '9.4' => __(
                'The anti-bribery function checks that the system is suitable and applied, and reports on it',
                'grcmanager'
            ),
            '10.1' => __('Keep improving the anti-bribery system', 'grcmanager'),
            '10.2' => __(
                'Handle anti-bribery nonconformities: correct, find the cause, prevent recurrence',
                'grcmanager'
            ),
        ];
    }
}
