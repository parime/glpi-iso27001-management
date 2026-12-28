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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDisposal;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Html;
use Session;

/**
 * Issue #1907 : référentiel des durées de conservation (RGPD). Lecture et modification suivent le droit
 * du registre des traitements et l'entité de chaque ligne ; la consultation et la liste des données à
 * échéance sont dans la rubrique « Vie privée (RGPD) ».
 */
final class RetentionScheduleBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-retention-schedule-config';

    /** Paramètre de l'adresse qui choisit la ligne à modifier. */
    public const RULE_PARAM = 'retention_rule';

    /** Champs repris du formulaire : tout autre champ envoyé est ignoré. */
    private const FIELDS = [
        'name', 'reference', 'reference_url', 'start_point', 'duration_value', 'duration_unit', 'final_action',
        'source', 'documentcategories_id', 'last_review_date', 'comment',
    ];

    public static function tab(): string
    {
        return 'people';
    }

    public static function order(): int
    {
        return 95;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_retention_schedule.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        // Issue #1531 : réglage du RGPD, proposé seulement quand la norme est active.
        return parent::canView() && ActiveStandards::isActive(StandardRules::GDPR) && RetentionRule::canView();
    }

    /** Onglet de la configuration, ligne ouverte (0 : aucune), puis le bloc. */
    public static function url(int $ruleId = 0): string
    {
        return ConfigTabs::url(self::tab()) . ($ruleId > 0 ? '&' . self::RULE_PARAM . '=' . $ruleId : '')
            . '#' . self::ANCHOR;
    }

    public static function data(): array
    {
        $id = is_numeric($_GET[self::RULE_PARAM] ?? null) ? (int) $_GET[self::RULE_PARAM] : 0;
        $rule = new RetentionRule();
        // Ligne absente ou d'une entité non modifiable : formulaire d'ajout, sans rien en dire.
        $editing = $id > 0 && $rule->can($id, UPDATE);
        if (!$editing) {
            $rule = new RetentionRule();
            $rule->getEmpty();
        }

        return [
            'retention' => [
                'rows'         => RetentionRule::viewRows(),
                'rule'         => $rule->fields,
                'editing'      => $editing,
                'can_create'   => (bool) RetentionRule::canCreate(),
                'can_purge'    => $editing && $rule->can($id, PURGE),
                'units'        => RetentionRule::getUnits(),
                'actions'      => RetentionRule::getFinalActions(),
                'sources'      => RetentionRule::getSources(),
                'new_url'      => self::url(),
                'disposal'     => RetentionDisposal::isEnabled(),
                'can_dispose'  => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)
                    && (bool) RetentionRule::canUpdate(),
            ],
        ];
    }

    public static function handle(): bool
    {
        $action = array_values(array_intersect(
            [
                'load_retention_starter', 'add_retention_rule', 'update_retention_rule', 'purge_retention_rule',
                'update_retention_disposal',
            ],
            array_keys($_POST)
        ))[0] ?? '';
        if ($action === '') {
            return false;
        }
        Session::checkRight(RetentionRule::RIGHTNAME, READ);
        ActiveStandards::checkFor(RetentionRule::class);
        $rule = new RetentionRule();
        $id = (int) ($_POST['id'] ?? 0);
        $input = array_intersect_key($_POST, array_flip(self::FIELDS));
        $input['is_recursive'] = empty($_POST['is_recursive']) ? 0 : 1;
        $target = 0;

        switch ($action) {
            case 'update_retention_disposal':
                Session::checkRight(Installer::RIGHT_NAME, UPDATE);
                Session::checkRight(RetentionRule::RIGHTNAME, UPDATE);
                RetentionDisposal::setEnabled(!empty($_POST['disposal_enabled']));
                self::message(__('Settings saved.', 'grcmanager'));
                break;
            case 'load_retention_starter':
                Session::checkRight(RetentionRule::RIGHTNAME, CREATE);
                $added = RetentionRule::loadStarterSet();
                self::message(sprintf(
                    _n('%d line added to the schedule.', '%d lines added to the schedule.', $added, 'grcmanager'),
                    $added
                ));
                break;
            case 'add_retention_rule':
                $input['entities_id'] = Session::getActiveEntity();
                $rule->check(-1, CREATE, $input);
                if ($rule->add($input)) {
                    self::message(__('Retention period added.', 'grcmanager'));
                }
                break;
            case 'update_retention_rule':
                $rule->check($id, UPDATE);
                if ($rule->update(['id' => $id] + $input)) {
                    self::message(__('Retention period saved.', 'grcmanager'));
                } else {
                    $target = $id;
                }
                break;
            default:
                $rule->check($id, PURGE);
                if ($rule->delete(['id' => $id], true)) {
                    self::message(__('Retention period removed from the schedule.', 'grcmanager'));
                }
        }
        Html::redirect(self::url($target));
    }

    private static function message(string $text): void
    {
        Session::addMessageAfterRedirect(htmlescape($text));
    }
}
