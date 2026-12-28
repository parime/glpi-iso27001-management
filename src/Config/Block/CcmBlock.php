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
use GlpiPlugin\Grcmanager\CcmAnswer;
use GlpiPlugin\Grcmanager\CcmCatalog;
use GlpiPlugin\Grcmanager\CcmRegister;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Ccm\CcmRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use Html;
use Session;

/**
 * Issue #1875 : catalogue CCM / CAIQ importé par l'organisation, et entités qui y répondent avec leur
 * service cloud. Affiché quand le référentiel est coché.
 */
final class CcmBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 80;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_ccm.html.twig';
    }

    public static function anchors(): array
    {
        return [CcmRules::CONFIG_ANCHOR];
    }

    public static function data(): array
    {
        return ['ccm' => !CcmAnswer::isFrameworkEnabled() ? null : [
            'framework'  => CcmCatalog::framework(),
            'candidates' => CcmCatalog::candidates(),
            'entities'   => CcmAnswer::configRows(),
            'models'     => CcmRules::MODELS,
            'import_url' => CcmRegister::importUrl(),
            'bundle_url' => CcmRules::BUNDLE_URL,
            'source'     => CcmRegister::source(),
        ]];
    }

    /**
     * Catalogue puis entités de la session. Les fiches manquantes sont créées à chaque enregistrement
     * (nouvelle version du fichier) ; aucune n'est supprimée.
     */
    public static function handle(): bool
    {
        if (!isset($_POST['update_ccm'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        FrameworkConfig::checkEnabled(FrameworkSelection::CSA_CCM);

        $changes = [];
        $wanted = (int) ($_POST['ccm_framework'] ?? 0);
        if ($wanted !== CcmCatalog::framework()['id']) {
            $error = CcmCatalog::choose($wanted, ($_POST['ccm_allowed'] ?? '') === '1');
            if ($error !== '') {
                Session::addMessageAfterRedirect(htmlescape(self::errorLabel($error)), false, ERROR);
                Html::back(); // never : redirige vers l'onglet
            }
            $changes[CcmCatalog::CONFIG_KEY] = $wanted;
        }
        $created = 0;
        foreach ((array) ($_POST['ccm_model'] ?? []) as $id => $value) {
            $entityId = (int) $id;
            $model = CcmRules::normalizeCategory($value);
            if (!Session::haveAccessToEntity($entityId)) {
                continue;
            }
            if (CcmAnswer::categoryOf($entityId) !== $model) {
                $changes['ccm_entity_' . $entityId] = $model;
            }
            $created += CcmAnswer::setCategory($entityId, $model);
        }
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('CSA CCM: settings saved, %d question(s) added to the registers.', 'grcmanager'),
            $created
        )));
        Html::back(); // never : redirige vers l'onglet
    }

    private static function errorLabel(string $error): string
    {
        return $error === CcmCatalog::ERROR_LICENCE
            ? __('Confirm that your organisation is allowed to use this file.', 'grcmanager')
            : __(
                'This framework does not have the structure of the CCM: import the OSCAL catalog (JSON) of the official '
                    . 'bundle, which holds the controls and their questions.',
                'grcmanager'
            );
    }
}
