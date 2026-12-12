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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\RiskRatingRequest;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalRules;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalSettings;
use GlpiPlugin\Grcmanager\Services\Security\SecureRandom;
use Html;
use Session;

/**
 * Issue #885 : validation en plusieurs étapes des modifications de cotation (onglet « Risques »,
 * à côté de la matrice de risque qui règle la méthode de cotation) : activation, désactivée par
 * défaut, nombre d'étapes et groupe valideur de chaque étape. Réglages seulement : les demandes se
 * suivent sur la fiche du risque et dans « Mon espace GRC ».
 */
final class RiskRatingApprovalBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-risk-rating-approval-config';

    public static function tab(): string
    {
        return 'risks';
    }

    public static function order(): int
    {
        return 12;
    }

    public static function after(): string
    {
        return 'RiskMatrix';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_risk_rating_approval.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $settings = RatingApprovalSettings::load();
        $groups = $settings['groups'];
        $steps = [];
        for ($step = 1; $step <= RatingApprovalRules::MAX_STEPS; $step++) {
            $rand = SecureRandom::domSuffix();
            $label = sprintf(__('Validating group of step %d', 'grcmanager'), $step);
            $steps[] = [
                'number'   => $step,
                'label'    => $label,
                'id'       => 'dropdown_risk_rating_approval_group_' . $step . $rand,
                'group_dropdown' => \Group::dropdown([
                    'name'        => 'risk_rating_approval_group_' . $step,
                    'value'       => $groups[$step - 1] ?? 0,
                    'entity'      => 0,
                    'entity_sons' => true,
                    'width'       => '100%',
                    'display'     => false,
                    'rand'        => $rand,
                    'aria_label'  => $label,
                ]),
            ];
        }

        return [
            'risk_rating_approval' => [
                'enabled'   => $settings['enabled'],
                'steps'     => max(RatingApprovalRules::MIN_STEPS, count($groups)),
                'max_steps' => RatingApprovalRules::MAX_STEPS,
                'groups'    => $steps,
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_risk_rating_approval'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $enabled = !empty($_POST['risk_rating_approval_enabled']);
        $steps = RatingApprovalRules::sanitizeSteps($_POST['risk_rating_approval_steps'] ?? 1);
        $byStep = [];
        for ($step = 1; $step <= RatingApprovalRules::MAX_STEPS; $step++) {
            $byStep[$step] = $_POST['risk_rating_approval_group_' . $step] ?? 0;
        }
        $groups = RatingApprovalRules::stepGroups($steps, $byStep);
        if ($groups === null) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Choose a validating group for each step.', 'grcmanager')),
                false,
                ERROR
            );
            Html::back(); // never : redirige vers l'onglet
        }
        $wasEnabled = RatingApprovalSettings::isEnabled();
        RatingApprovalSettings::save($enabled, $groups);
        Session::addMessageAfterRedirect(htmlescape(__('Rating validation settings saved.', 'grcmanager')));
        if ($wasEnabled && !$enabled) {
            $cancelled = RiskRatingRequest::cancelAllPending();
            if ($cancelled > 0) {
                Session::addMessageAfterRedirect(htmlescape(sprintf(
                    _n(
                        '%d rating change awaiting validation was cancelled.',
                        '%d rating changes awaiting validation were cancelled.',
                        $cancelled,
                        'grcmanager'
                    ),
                    $cancelled
                )), false, WARNING);
            }
        }
        Html::back(); // never : redirige vers l'onglet
    }
}
