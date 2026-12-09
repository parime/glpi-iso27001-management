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
use GlpiPlugin\Grcmanager\Config\Tab\FrameworksTab;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\CustomRequirement;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalProfileImport;
use Html;
use Session;

/**
 * Issue #1382 : application d'un profil OSCAL 1.2.3 (JSON) à un référentiel personnalisé déjà
 * importé (issue #1369 pour le catalogue OSCAL, #537 pour le CSV). Même parcours que l'import du
 * catalogue (CustomFrameworkImportBlock) : analyse validée contre le schéma du NIST, aperçu de ce qui
 * sera retenu, exclu, changé ou ignoré, puis application confirmée et journalisée. Rien n'est
 * enregistré avant la confirmation. Droits : ceux d'une nouvelle version du catalogue (modification
 * des référentiels personnalisés) ; la lecture seule voit les profils appliqués, sans formulaire.
 * Le profil ne remplace jamais une justification ni un statut déjà évalué (OscalProfileImport).
 * Issue #1432 : profil en JSON, XML ou YAML, envoyé avec les profils qu'il importe (plusieurs fichiers,
 * OscalProfileImport::resolve) ; aucune adresse citée par un import n'est ouverte.
 */
final class OscalProfileImportBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-oscal-profile-import';

    private const SESSION_KEY = 'grcmanager_oscal_profile_import';

    /** Lignes de l'aperçu au plus (celles qui changent d'abord). */
    private const MAX_PREVIEW = 300;

    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function after(): string
    {
        return 'CustomFrameworkImport';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_oscal_profile_import.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(CustomFramework::RIGHTNAME, READ);
    }

    /** Adresse du bloc ; $framework : référentiel présélectionné. */
    public static function url(int $framework = 0): string
    {
        return ConfigTabs::url(FrameworksTab::key()) . ($framework > 0 ? '&cf_profile=' . $framework : '')
            . '#' . self::ANCHOR;
    }

    public static function data(): array
    {
        $pending = $_SESSION[self::SESSION_KEY] ?? null;
        $analysis = is_array($pending) && is_array($pending['view'] ?? null) ? $pending['view'] : null;
        $frameworks = [];
        foreach (CustomFramework::getList() as $row) {
            $frameworks[] = [
                'id'       => (int) $row['id'],
                'name'     => (string) $row['name'],
                'version'  => (string) $row['version'],
                'profile'  => (string) ($row['profile_title'] ?? ''),
                'applied'  => !empty($row['date_profile']) ? Html::convDateTime((string) $row['date_profile']) : '',
            ];
        }

        return ['profile_import' => [
            'frameworks'    => $frameworks,
            'selected'      => (int) ($_GET['cf_profile'] ?? 0),
            'analysis'      => $analysis,
            'can_update'    => (bool) Session::haveRight(CustomFramework::RIGHTNAME, UPDATE),
            'oscal_version' => OscalBuilder::OSCAL_VERSION,
            'max_files'     => OscalProfileImport::MAX_FILES,
            'statuses'      => CustomRequirement::getStatuses(),
        ]];
    }

    public static function handle(): bool
    {
        if (isset($_POST['analyse_oscal_profile'])) {
            self::analyse();
        }
        if (isset($_POST['confirm_oscal_profile'])) {
            self::confirm();
        }
        if (isset($_POST['cancel_oscal_profile'])) {
            unset($_SESSION[self::SESSION_KEY]);
            Html::redirect(self::url());
        }

        return false;
    }

    /** Analyse du profil : rien n'est enregistré, le plan attend la confirmation en session. */
    private static function analyse(): void
    {
        Session::checkRight(CustomFramework::RIGHTNAME, UPDATE);
        unset($_SESSION[self::SESSION_KEY]);
        $frameworkId = (int) ($_POST['framework'] ?? 0);
        $framework = new CustomFramework();
        if ($frameworkId <= 0 || !$framework->getFromDB($frameworkId)) {
            self::fail(__('Choose the framework the profile applies to.', 'grcmanager'), 0);
            return;
        }
        $files = self::uploadedFiles($_FILES['profile_file'] ?? null);
        if ($files === null) {
            self::fail(sprintf(
                __(
                    'Choose the OSCAL profile and the profiles it imports: %d files of 2 MB at most.',
                    'grcmanager'
                ),
                OscalProfileImport::MAX_FILES
            ), $frameworkId);
            return;
        }
        $parsed = OscalProfileImport::resolve($files);
        $fileName = $files[0]['name'];
        unset($files);
        $errors = [];
        foreach ($parsed['errors'] as $error) {
            $errors[] = $error + ['message' => CustomFramework::errorLabel($error['reason'], $error['detail'])];
        }
        $plan = $parsed['errors'] === []
            ? OscalProfileImport::plan(CustomFramework::profileRequirements($frameworkId), $parsed) : null;
        $token = bin2hex(random_bytes(16));
        $_SESSION[self::SESSION_KEY] = [
            'token'     => $token,
            'framework' => $frameworkId,
            'profile'   => $parsed,
            'view'      => [
                'token'          => $token,
                'framework'      => $frameworkId,
                'framework_name' => (string) $framework->fields['name'],
                'title'          => $parsed['title'] !== ''
                    ? $parsed['title'] : basename($fileName),
                'version'        => $parsed['version'],
                'errors'         => $errors,
                'sources'        => array_slice($parsed['sources'] ?? [], 0, 50),
                'alters'         => $parsed['alters'],
                'summary'        => $plan['summary'] ?? null,
                'steps'          => $plan !== null
                    ? array_slice(self::steps($plan['steps']), 0, self::MAX_PREVIEW) : [],
                'hidden'         => $plan !== null ? max(0, count($plan['steps']) - self::MAX_PREVIEW) : 0,
                'unknown_ids'    => $plan !== null ? array_slice($plan['unknown_ids'], 0, 50) : [],
                'unknown_count'  => $plan !== null ? count($plan['unknown_ids']) : 0,
                'unknown_params' => $plan !== null ? array_slice($plan['unknown_params'], 0, 50) : [],
                'unavailable_ids' => $plan !== null ? array_slice($plan['unavailable_ids'], 0, 50) : [],
                // Aucune mesure du profil dans le référentiel : mauvais référentiel, rien à appliquer
                // (sinon toutes ses exigences seraient proposées « non applicables »).
                'applicable'     => $plan !== null && $plan['summary']['selected'] > 0,
            ],
        ];
        Html::redirect(self::url($frameworkId));
    }

    /** Application confirmée du profil, recalculée sur l'état présent du référentiel. */
    private static function confirm(): void
    {
        Session::checkRight(CustomFramework::RIGHTNAME, UPDATE);
        $token = (string) ($_POST['import_token'] ?? '');
        $pending = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);
        if (!is_array($pending) || !hash_equals((string) ($pending['token'] ?? ''), $token)) {
            self::fail(__('This analysis has expired: choose the file again.', 'grcmanager'), 0);
            return;
        }
        $frameworkId = (int) $pending['framework'];
        $framework = new CustomFramework();
        if (!$framework->getFromDB($frameworkId)) {
            Html::redirect(self::url());
        }
        $plan = CustomFramework::applyProfile($frameworkId, $pending['profile']);
        if ($plan === null) {
            self::fail(
                __('No control of this profile belongs to the chosen framework: nothing was changed.', 'grcmanager'),
                $frameworkId
            );
            return;
        }
        $summary = $plan['summary'];
        AuditLog::record('custom_framework_profile_import', CustomFramework::class, $frameworkId, 0, 'success', [
            'profile'        => (string) $pending['profile']['title'],
            'version'        => (string) $pending['profile']['version'],
            'summary'        => $summary,
            'unknown_ids'    => count($plan['unknown_ids']),
            'unknown_params' => count($plan['unknown_params']),
        ]);
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __(
                'Profile applied: %1$d selected, %2$d excluded, %3$d not applicable, %4$d justifications to write.',
                'grcmanager'
            ),
            $summary['selected'],
            $summary['excluded'],
            $summary['not_applicable'],
            $summary['justify']
        )));
        Html::redirect(CustomFramework::getFormURL() . '?id=' . $frameworkId);
    }

    /**
     * Fichiers envoyés (un ou plusieurs) : nom et contenu ; null si aucun, trop nombreux ou trop gros.
     *
     * @return list<array{name: string, content: string}>|null
     */
    private static function uploadedFiles(mixed $upload): ?array
    {
        if (!is_array($upload)) {
            return null;
        }
        // Un seul fichier (« profile_file ») ou plusieurs (« profile_file[] »).
        $names = (array) ($upload['name'] ?? []);
        $tmp = (array) ($upload['tmp_name'] ?? []);
        $errors = (array) ($upload['error'] ?? []);
        $sizes = (array) ($upload['size'] ?? []);
        $files = [];
        foreach ($names as $key => $name) {
            $error = (int) ($errors[$key] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $path = (string) ($tmp[$key] ?? '');
            if (
                $error !== UPLOAD_ERR_OK || !is_uploaded_file($path) || (int) ($sizes[$key] ?? 0) > 2 * 1024 * 1024
                || count($files) >= OscalProfileImport::MAX_FILES
            ) {
                return null;
            }
            $files[] = [
                'name'    => mb_substr(basename((string) $name), 0, 255),
                'content' => (string) file_get_contents($path),
            ];
        }

        return $files === [] ? null : $files;
    }

    private static function fail(string $message, int $frameworkId): void
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
        Html::redirect(self::url($frameworkId));
    }


    /**
     * Lignes de l'aperçu, celles qui changent d'abord.
     *
     * @param list<array<string, mixed>> $steps
     * @return list<array<string, mixed>>
     */
    private static function steps(array $steps): array
    {
        usort($steps, static fn (array $a, array $b): int => (int) $b['changed'] <=> (int) $a['changed']);
        $out = [];
        foreach ($steps as $step) {
            $out[] = [
                'code'          => $step['code'],
                'title'         => $step['title'],
                'selected'      => $step['selection'] === OscalProfileImport::SELECTED,
                'status_before' => $step['status_before'],
                'status'        => $step['status'],
                'justify'       => $step['justify'],
                'values'        => array_values($step['values']),
                'changed'       => $step['changed'],
            ];
        }

        return $out;
    }
}
