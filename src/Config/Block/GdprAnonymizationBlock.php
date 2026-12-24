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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\DataSubjectRequest;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Privacy\PersonalDataEraser;
use GlpiPlugin\Grcmanager\Services\Privacy\PersonalDataErasureRules;
use Html;
use Session;

/**
 * Issue #1824 : modèle du nouvel identifiant d'un compte anonymisé sur une demande d'effacement (RGPD).
 * Lu par qui voit les demandes d'exercice des droits, modifié avec le droit de modifier la
 * configuration et les demandes.
 */
final class GdprAnonymizationBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-gdpr-anonymization-config';

    public static function tab(): string
    {
        return 'people';
    }

    public static function order(): int
    {
        return 90;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_gdpr_anonymization.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return parent::canView() && DataSubjectRequest::canView();
    }

    public static function data(): array
    {
        return [
            'gdpr_anonymization' => [
                'pattern'     => PersonalDataEraser::pattern(),
                'default'     => PersonalDataErasureRules::DEFAULT_PATTERN,
                'max'         => PersonalDataErasureRules::MAX_PATTERN_LENGTH,
                'can_edit'    => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)
                    && DataSubjectRequest::canUpdate(),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_gdpr_anonymization'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight(DataSubjectRequest::$rightname, UPDATE);

        $pattern = $_POST['gdpr_anonymization_pattern'] ?? '';
        if (!PersonalDataErasureRules::isValidPattern($pattern)) {
            Session::addMessageAfterRedirect(
                htmlescape(__(
                    'The model must contain {id} once, and only letters, digits, spaces and the characters . _ @ -',
                    'grcmanager'
                )),
                false,
                ERROR
            );
        } elseif (PersonalDataEraser::savePattern($pattern)) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [PersonalDataEraser::PATTERN_KEY => PersonalDataEraser::pattern()],
            ]);
            Session::addMessageAfterRedirect(htmlescape(__('Model of the anonymized login saved.', 'grcmanager')));
        }
        Html::redirect(ConfigTabs::url('people', self::ANCHOR));
    }
}
