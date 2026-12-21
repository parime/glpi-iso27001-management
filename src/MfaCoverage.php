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

use CommonGLPI;
use Config;
use CronTask;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\Block\EntraGraphConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\GoogleMfaConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\MfaRemoteAccessBlock;
use GlpiPlugin\Grcmanager\Config\Block\OktaMfaConnectorBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\MfaCoverageTables;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig;
use GlpiPlugin\Grcmanager\Services\Access\GoogleMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\MfaCoverageRules as Rules;
use GlpiPlugin\Grcmanager\Services\Access\MfaDirectoryReader;
use GlpiPlugin\Grcmanager\Services\Access\MfaScheduleConfig;
use GlpiPlugin\Grcmanager\Services\Access\OktaMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\UpnDomainRules;
use Group;
use Html;
use Session;
use User;

/**
 * Issue #852 : couverture de l'authentification multifacteur (MFA) par compte, pour les mesures
 * A.8.5 (authentification sécurisée) et A.5.17 (informations d'authentification).
 *
 * - Double authentification native de GLPI (application TOTP) lue sur chaque compte : le plugin
 *   regarde seulement si elle est activée, il ne lit jamais le secret.
 * - Import CSV générique des méthodes enregistrées chez le fournisseur d'identité (Entra ID, Okta,
 *   Google Workspace, solution sur site), rapproché des comptes GLPI (identifiant, e-mail, UPN).
 * - Lecture directe, en lecture seule : Entra ID par Microsoft Graph (EntraGraphClient), Okta
 *   (OktaMfaClient) et Google Workspace (GoogleWorkspaceMfaClient), sur clic ou par la tâche
 *   automatique « mfasync » (#917), désactivée par défaut et activée fournisseur par fournisseur.
 * - Taux global, des administrateurs (profils qui modifient la configuration ou les profils de GLPI,
 *   ou rôle d'administrateur déclaré par le fournisseur) et des comptes à accès distant (groupes
 *   choisis ou colonne de l'import) ; écarts : administrateur ou accès distant sans MFA, méthode
 *   faible seule (SMS, appel, e-mail), compte exclu sans justification.
 *
 * Mêmes comptes que l'hygiène des comptes : actifs, avec une habilitation dans les entités de la
 * session ; droit du plugin et lecture native des utilisateurs. Rien n'est modifié dans GLPI.
 */
class MfaCoverage extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ACCESS;

    public const REMOTE_GROUPS_KEY = 'mfa_remote_groups';

    /** #917 : tâche automatique de lecture des fournisseurs d'identité (désactivée par défaut). */
    public const CRON_NAME = 'mfasync';

    /** Comptes listés au plus sur la page (écarts d'abord). */
    public const MAX_ROWS = 300;

    /** @var list<array<string, mixed>>|null comptes calculés pendant la requête (session) */
    private static ?array $memo = null;

    public static function getTypeName($nb = 0)
    {
        return __('MFA coverage', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-check';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/mfacoverage.php';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ) && (bool) Session::haveRight(User::$rightname, READ);
    }

    /**
     * Import, effacement d'un import et choix des groupes d'accès distant.
     */
    public static function canManage(): bool
    {
        return self::canView() && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        // Sous-page de la rubrique « Revue des accès » (Menu::sections()).
        return [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    public static function reset(): void
    {
        self::$memo = null;
    }

    // ------------------------------------------------------------------ Libellés.

    /**
     * @return array<string, string>
     */
    public static function providerLabels(): array
    {
        return [
            'entra'     => __('Microsoft Entra ID', 'grcmanager'),
            'okta'      => __('Okta', 'grcmanager'),
            'google'    => __('Google Workspace', 'grcmanager'),
            'onpremise' => __('On-premises MFA solution', 'grcmanager'),
            'other'     => __('Other identity provider', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function levelInfos(): array
    {
        return [
            Rules::LEVEL_STRONG => [
                'label' => __('MFA', 'grcmanager'),
                'color' => 'success',
                'icon'  => 'ti ti-shield-check',
            ],
            Rules::LEVEL_WEAK   => [
                'label' => __('Weak method only', 'grcmanager'),
                'color' => 'warning',
                'icon'  => 'ti ti-message-2',
            ],
            Rules::LEVEL_NONE   => [
                'label' => __('No MFA', 'grcmanager'),
                'color' => 'danger',
                'icon'  => 'ti ti-shield-x',
            ],
        ];
    }

    /**
     * @return array<string, array{label: string, color: string}>
     */
    public static function gapInfos(): array
    {
        return [
            Rules::GAP_ADMIN_NO_MFA       => [
                'label' => __('Administrator without MFA', 'grcmanager'),
                'color' => 'danger',
            ],
            Rules::GAP_REMOTE_NO_MFA      => [
                'label' => __('Remote access without MFA', 'grcmanager'),
                'color' => 'danger',
            ],
            Rules::GAP_WEAK_ONLY          => [
                'label' => __('SMS, call or email only', 'grcmanager'),
                'color' => 'warning',
            ],
            Rules::GAP_EXCLUDED_NO_REASON => [
                'label' => __('Excluded without justification', 'grcmanager'),
                'color' => 'warning',
            ],
        ];
    }

    public static function importErrorMessage(string $code): string
    {
        return match ($code) {
            'missing_account' => __(
                'No account column found: the file needs a header with a column such as login, '
                    . 'userPrincipalName or email.',
                'grcmanager'
            ),
            'missing_methods' => __(
                'No method column found: the file needs a column such as methodsRegistered, methods or '
                    . 'isMfaRegistered.',
                'grcmanager'
            ),
            default           => __('The file could not be read.', 'grcmanager'),
        };
    }

    /**
     * Message d'une erreur de lecture par Microsoft Graph (jamais le secret ni le jeton).
     */
    public static function graphErrorMessage(string $code): string
    {
        return match ($code) {
            EntraGraphClient::ERROR_CONFIG       => __(
                'Enter the tenant, the application (client) ID and the client secret first.',
                'grcmanager'
            ),
            EntraGraphClient::ERROR_UNAUTHORIZED => __(
                'Microsoft Entra ID refused the tenant, the application ID or the client secret.',
                'grcmanager'
            ),
            EntraGraphClient::ERROR_FORBIDDEN    => __(
                'Access refused by Microsoft Graph: grant the AuditLog.Read.All application permission with '
                    . 'admin consent (the report requires an Entra ID P1 or P2 licence).',
                'grcmanager'
            ),
            // #1086 : « Authentication_RequestFromNonPremiumTenantOrB2CTenant ».
            EntraGraphClient::ERROR_LICENSE      => __(
                'Your Microsoft subscription does not include the MFA report: it requires a Microsoft Entra ID '
                    . 'P1 or P2 licence. Meanwhile, import the CSV export of the MFA methods. If you have this '
                    . 'licence, Microsoft also advises granting the Directory.Read.All permission.',
                'grcmanager'
            ),
            EntraGraphClient::ERROR_RATE_LIMITED => __(
                'Microsoft Graph asks to slow down: try again in a few minutes.',
                'grcmanager'
            ),
            EntraGraphClient::ERROR_TOO_LARGE    => __(
                'Too many accounts to read in one click: import the CSV export of the report instead.',
                'grcmanager'
            ),
            EntraGraphClient::ERROR_UNREACHABLE  => __(
                'Microsoft Graph could not be reached: check the network access or the GLPI proxy.',
                'grcmanager'
            ),
            default                              => __('Microsoft Graph returned an unexpected answer.', 'grcmanager'),
        };
    }

    /**
     * #917 : message d'une erreur de lecture directe, selon le fournisseur (jamais le secret ni le jeton).
     */
    public static function providerErrorMessage(string $provider, string $code): string
    {
        if ($provider === 'entra') {
            return self::graphErrorMessage($code);
        }
        $okta = $provider === 'okta';

        return match ($code) {
            MfaDirectoryReader::ERROR_CONFIG       => $okta
                ? __('Enter the Okta domain and the API token first.', 'grcmanager')
                : __('Enter the service account key and the administrator address first.', 'grcmanager'),
            MfaDirectoryReader::ERROR_UNAUTHORIZED => $okta
                ? __('Okta refused the API token.', 'grcmanager')
                : __(
                    'Google refused the service account: check the key, the domain-wide delegation of its client '
                        . 'ID with the admin.directory.user.readonly scope, and the administrator address.',
                    'grcmanager'
                ),
            MfaDirectoryReader::ERROR_FORBIDDEN    => $okta
                ? __(
                    'Access refused by Okta: the API token must belong to an administrator allowed to read the '
                        . 'users and their factors.',
                    'grcmanager'
                )
                : __(
                    'Access refused by Google: the administrator must be allowed to read the users of the account.',
                    'grcmanager'
                ),
            MfaDirectoryReader::ERROR_KEY          => __(
                'The private key of the service account cannot be used: paste the JSON key again (the openssl PHP '
                    . 'extension is required).',
                'grcmanager'
            ),
            MfaDirectoryReader::ERROR_RATE_LIMITED => __(
                'The identity provider asks to slow down: try again in a few minutes.',
                'grcmanager'
            ),
            MfaDirectoryReader::ERROR_TOO_LARGE    => __(
                'Too many accounts to read in one click: enable the scheduled reading or import a CSV export.',
                'grcmanager'
            ),
            MfaDirectoryReader::ERROR_UNREACHABLE  => __(
                'The identity provider could not be reached: check the network access or the GLPI proxy.',
                'grcmanager'
            ),
            default                                => __(
                'The identity provider returned an unexpected answer.',
                'grcmanager'
            ),
        };
    }

    // ------------------------------------------------------------------ Réglages.

    /**
     * Groupes GLPI dont les membres ont un accès distant (VPN, bureau à distance…).
     *
     * @return list<int>
     */
    public static function getRemoteGroups(): array
    {
        $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::REMOTE_GROUPS_KEY]);
        $groups = json_decode((string) ($values[self::REMOTE_GROUPS_KEY] ?? ''), true);

        return is_array($groups) ? self::ids($groups) : [];
    }

    /**
     * @param array<mixed> $groups
     * @return list<int> groupes enregistrés (existants seulement)
     */
    public static function setRemoteGroups(array $groups): array
    {
        global $DB;

        $ids = self::ids($groups);
        $existing = [];
        if ($ids !== []) {
            foreach ($DB->request(['SELECT' => 'id', 'FROM' => Group::getTable(), 'WHERE' => ['id' => $ids]]) as $row) {
                $existing[] = (int) $row['id'];
            }
            sort($existing);
        }
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::REMOTE_GROUPS_KEY => json_encode($existing)]);
        self::reset();

        return $existing;
    }

    /**
     * @param array<mixed> $values
     * @return list<int> identifiants positifs, sans doublon
     */
    private static function ids(array $values): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', $values),
            static fn (int $id): bool => $id > 0
        )));
    }

    // ------------------------------------------------------------------ Calculs.

    /**
     * Profils « administrateur » : ceux qui modifient la configuration générale ou les profils de
     * GLPI (ils peuvent se donner tous les droits).
     *
     * @return list<int>
     */
    public static function privilegedProfiles(): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['profiles_id', 'rights'],
                'FROM'   => 'glpi_profilerights',
                'WHERE'  => ['name' => ['config', 'profile']],
            ]) as $row
        ) {
            if (((int) $row['rights'] & UPDATE) === UPDATE) {
                $ids[(int) $row['profiles_id']] = (int) $row['profiles_id'];
            }
        }

        return array_values($ids);
    }

    /**
     * Comptes actifs ayant une habilitation dans les entités données (celles de la session par
     * défaut), avec leur niveau de MFA et leurs écarts. Sans session (tâche planifiée), passer le
     * périmètre.
     *
     * @param list<int>|null $entities
     * @return list<array<string, mixed>>
     */
    public static function accounts(?array $entities = null): array
    {
        if ($entities === null) {
            if (!self::canView()) {
                return [];
            }

            return self::$memo ??= self::compute(getEntitiesRestrictCriteria('glpi_profiles_users', '', '', true));
        }

        return $entities === [] ? [] : self::compute(['glpi_profiles_users.entities_id' => $entities]);
    }

    /**
     * @param array<mixed> $entityCriteria
     * @return list<array<string, mixed>>
     */
    private static function compute(array $entityCriteria): array
    {
        global $DB;

        $users = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'glpi_users.id', 'glpi_users.name', 'glpi_users.firstname', 'glpi_users.realname',
                    'glpi_users.2fa_unenforced',
                ],
                'DISTINCT'   => true,
                'FROM'       => 'glpi_users',
                'INNER JOIN' => [
                    'glpi_profiles_users' => ['ON' => ['glpi_profiles_users' => 'users_id', 'glpi_users' => 'id']],
                ],
                'WHERE'      => ['glpi_users.is_active' => 1, 'glpi_users.is_deleted' => 0] + $entityCriteria,
                'ORDER'      => ['glpi_users.realname', 'glpi_users.firstname', 'glpi_users.name'],
            ]) as $row
        ) {
            $users[(int) $row['id']] = $row;
        }
        if ($users === []) {
            return [];
        }
        $ids = array_keys($users);

        // Administrateurs : profil privilégié dans le périmètre.
        $admins = [];
        $privileged = self::privilegedProfiles();
        if ($privileged !== []) {
            foreach (
                $DB->request([
                    'SELECT' => ['glpi_profiles_users.users_id'],
                    'FROM'   => 'glpi_profiles_users',
                    'WHERE'  => [
                        'glpi_profiles_users.users_id'    => $ids,
                        'glpi_profiles_users.profiles_id' => $privileged,
                    ] + $entityCriteria,
                ]) as $row
            ) {
                $admins[(int) $row['users_id']] = true;
            }
        }

        // Double authentification native : activée ou non, sans jamais lire le secret.
        $totp = [];
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_users',
                'WHERE'  => ['id' => $ids, 'NOT' => ['2fa' => null], ['2fa' => ['<>', '']]],
            ]) as $row
        ) {
            $totp[(int) $row['id']] = true;
        }

        // Accès distant : membres des groupes choisis.
        $remote = [];
        $groups = self::getRemoteGroups();
        if ($groups !== []) {
            foreach (
                $DB->request([
                    'SELECT' => ['users_id'],
                    'FROM'   => 'glpi_groups_users',
                    'WHERE'  => ['users_id' => $ids, 'groups_id' => $groups],
                ]) as $row
            ) {
                $remote[(int) $row['users_id']] = true;
            }
        }

        // Méthodes importées, rapprochées des comptes.
        // #1544 : sans les comptes d'Entra ID hors des domaines UPN autorisés.
        $imported = [];
        $domains = EntraGraphConfig::upnDomains();
        foreach ($DB->request(['FROM' => MfaCoverageTables::ACCOUNTS, 'WHERE' => ['users_id' => $ids]]) as $row) {
            if (self::inScope($row, $domains)) {
                $imported[(int) $row['users_id']][] = $row;
            }
        }

        $providers = self::providerLabels();
        $accounts = [];
        foreach ($users as $id => $user) {
            $methods = [];
            $sources = [];
            $registered = false;
            $isAdmin = isset($admins[$id]);
            $isRemote = isset($remote[$id]);
            $excluded = false;
            $reasons = [];
            if (isset($totp[$id])) {
                $methods[] = Rules::GLPI_TOTP;
                $sources[] = __('GLPI two-factor authentication', 'grcmanager');
            }
            foreach ($imported[$id] ?? [] as $row) {
                $sources[] = $providers[(string) $row['provider']] ?? (string) $row['provider'];
                foreach (array_filter(explode(',', (string) $row['methods'])) as $method) {
                    $methods[] = $method;
                }
                $registered = $registered || (bool) $row['is_mfa_registered'];
                $isAdmin = $isAdmin || (bool) $row['is_admin'];
                $isRemote = $isRemote || (bool) $row['is_remote'];
                if ((bool) $row['is_excluded']) {
                    $excluded = true;
                    if (trim((string) $row['exclusion_reason']) !== '') {
                        $reasons[] = trim((string) $row['exclusion_reason']);
                    }
                }
            }
            $level = Rules::level(array_values(array_unique($methods)), $registered);
            $account = [
                'level'       => $level,
                'is_admin'    => $isAdmin,
                'is_remote'   => $isRemote,
                'is_excluded' => $excluded,
                'reason'      => implode(' ; ', array_unique($reasons)),
            ];
            $accounts[] = $account + [
                'id'             => $id,
                'name'           => (string) $user['name'],
                'fullname'       => formatUserName(
                    $id,
                    (string) $user['name'],
                    (string) $user['realname'],
                    (string) $user['firstname']
                ),
                'methods'        => array_values(array_unique(array_map(
                    static fn (string $method): string => $method === Rules::GLPI_TOTP
                        ? __('GLPI authenticator app', 'grcmanager')
                        : $method,
                    $methods
                ))),
                'weak_methods'   => array_values(array_filter(
                    array_unique($methods),
                    static fn (string $method): bool => Rules::methodClass($method) === Rules::METHOD_WEAK
                )),
                'sources'        => array_values(array_unique($sources)),
                'glpi_totp'      => isset($totp[$id]),
                'unenforced'     => (bool) ($user['2fa_unenforced'] ?? false),
                'gaps'           => Rules::gaps($account),
            ];
        }

        return $accounts;
    }

    /**
     * @param list<array<string, mixed>>|null $accounts
     * @return array{all: array<string, mixed>, admins: array<string, mixed>, remote: array<string, mixed>,
     *     gaps: array<string, int>, gap_accounts: int, admins_without_mfa: int}
     */
    public static function summary(?array $accounts = null): array
    {
        $accounts ??= self::accounts();
        $gaps = array_fill_keys(array_keys(self::gapInfos()), 0);
        $gapAccounts = 0;
        foreach ($accounts as $account) {
            foreach ($account['gaps'] as $gap) {
                $gaps[$gap] = ($gaps[$gap] ?? 0) + 1;
            }
            $gapAccounts += $account['gaps'] !== [] ? 1 : 0;
        }

        return [
            'all'                => Rules::summary($accounts),
            'admins'             => Rules::summary(array_values(array_filter(
                $accounts,
                static fn (array $account): bool => (bool) $account['is_admin']
            ))),
            'remote'             => Rules::summary(array_values(array_filter(
                $accounts,
                static fn (array $account): bool => (bool) $account['is_remote']
            ))),
            'gaps'               => $gaps,
            'gap_accounts'       => $gapAccounts,
            'admins_without_mfa' => $gaps[Rules::GAP_ADMIN_NO_MFA],
        ];
    }

    /**
     * KRI « administrateurs sans MFA » sur un périmètre d'entités (sans session).
     *
     * @param list<int> $perimeter
     */
    public static function adminsWithoutMfa(array $perimeter): float
    {
        return (float) self::summary(self::accounts($perimeter))['admins_without_mfa'];
    }

    /**
     * Comptes importés qu'aucun compte GLPI ne reconnaît, dans les entités de la session.
     *
     * @return list<array<string, mixed>>
     */
    public static function unmatched(): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $providers = self::providerLabels();
        $domains = EntraGraphConfig::upnDomains();
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => MfaCoverageTables::ACCOUNTS,
                'WHERE' => ['users_id' => 0] + getEntitiesRestrictCriteria(MfaCoverageTables::ACCOUNTS),
                'ORDER' => ['provider', 'account'],
                'LIMIT' => self::MAX_ROWS,
            ]) as $row
        ) {
            if (!self::inScope($row, $domains)) {
                continue;
            }
            $methods = array_values(array_filter(explode(',', (string) $row['methods'])));
            $rows[] = [
                'provider' => $providers[(string) $row['provider']] ?? (string) $row['provider'],
                'account'  => (string) $row['account'],
                'email'    => (string) $row['email'],
                'methods'  => $methods,
                'level'    => Rules::level($methods, (bool) $row['is_mfa_registered']),
                'is_admin' => (bool) $row['is_admin'],
            ];
        }

        return $rows;
    }

    /**
     * Derniers imports par fournisseur, dans les entités de la session.
     *
     * @return list<array{provider: string, label: string, count: int, matched: int, date: string}>
     */
    public static function imports(): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $providers = self::providerLabels();
        $domains = EntraGraphConfig::upnDomains();
        $imports = [];
        foreach (
            $DB->request([
                'FROM'  => MfaCoverageTables::ACCOUNTS,
                'WHERE' => getEntitiesRestrictCriteria(MfaCoverageTables::ACCOUNTS),
            ]) as $row
        ) {
            if (!self::inScope($row, $domains)) {
                continue;
            }
            $provider = (string) $row['provider'];
            $imports[$provider] ??= [
                'provider' => $provider,
                'label'    => $providers[$provider] ?? $provider,
                'count'    => 0,
                'matched'  => 0,
                'date'     => '',
            ];
            $imports[$provider]['count']++;
            $imports[$provider]['matched'] += (int) $row['users_id'] > 0 ? 1 : 0;
            $imports[$provider]['date'] = max($imports[$provider]['date'], (string) $row['date_import']);
        }
        foreach ($imports as &$import) {
            $import['date'] = $import['date'] !== '' ? (string) Html::convDateTime($import['date']) : '';
        }
        unset($import);

        return array_values($imports);
    }

    /**
     * #917 : date du dernier import ou de la dernière lecture d'un fournisseur, '' s'il n'y en a pas.
     */
    public static function lastRead(string $provider): string
    {
        foreach (self::imports() as $import) {
            if ($import['provider'] === $provider) {
                return $import['date'];
            }
        }

        return '';
    }

    /**
     * Comptes GLPI visibles, pour le rapprochement : identifiant et adresses en minuscules. Sans
     * session (tâche automatique, #917), ceux de l'entité donnée et de ses sous-entités.
     *
     * @return array{logins: array<string, int>, emails: array<string, int>}
     */
    private static function lookup(?int $entity = null): array
    {
        global $DB;

        $criteria = $entity === null
            ? getEntitiesRestrictCriteria('glpi_profiles_users', '', '', true)
            : [
                'glpi_profiles_users.entities_id' => array_values(
                    array_map('intval', getSonsOf('glpi_entities', $entity))
                ),
            ];

        $logins = [];
        foreach (
            $DB->request([
                'SELECT'     => ['glpi_users.id', 'glpi_users.name'],
                'DISTINCT'   => true,
                'FROM'       => 'glpi_users',
                'INNER JOIN' => [
                    'glpi_profiles_users' => ['ON' => ['glpi_profiles_users' => 'users_id', 'glpi_users' => 'id']],
                ],
                'WHERE'      => ['glpi_users.is_deleted' => 0] + $criteria,
            ]) as $row
        ) {
            $logins[mb_strtolower((string) $row['name'])] = (int) $row['id'];
        }
        $emails = [];
        if ($logins !== []) {
            foreach (
                $DB->request([
                    'SELECT' => ['users_id', 'email'],
                    'FROM'   => 'glpi_useremails',
                    'WHERE'  => ['users_id' => array_values($logins)],
                ]) as $row
            ) {
                $emails[mb_strtolower((string) $row['email'])] = (int) $row['users_id'];
            }
        }

        return ['logins' => $logins, 'emails' => $emails];
    }

    /**
     * Importe un export CSV d'un fournisseur : remplace les lignes de ce fournisseur dans l'entité
     * active, rapproche chaque ligne d'un compte GLPI visible. Rien n'est modifié dans GLPI.
     *
     * @return array{imported: int, matched: int, unmatched: int, errors: list<string>, truncated: bool}
     */
    public static function import(string $provider, string $raw): array
    {
        $result = ['imported' => 0, 'matched' => 0, 'unmatched' => 0, 'errors' => [], 'truncated' => false];
        if (!self::canManage()) {
            $result['errors'][] = 'rights';

            return $result;
        }
        $provider = Rules::normalizeProvider($provider);
        $parsed = Rules::parseCsv($raw);
        if ($parsed['errors'] !== []) {
            $result['errors'] = $parsed['errors'];

            return $result;
        }

        $scoped = self::scope($provider, $parsed['rows']);

        return self::store($provider, $scoped['rows'], $parsed['truncated'], 'csv', null, $scoped['excluded']);
    }

    /**
     * #1544 : comptes d'Entra ID hors des domaines UPN autorisés (réglage du connecteur) écartés avant
     * l'enregistrement ; les autres fournisseurs ne sont pas filtrés.
     *
     * @template T of array{account: string}
     * @param list<T> $rows
     * @return array{rows: list<T>, excluded: int}
     */
    private static function scope(string $provider, array $rows): array
    {
        return $provider === 'entra'
            ? UpnDomainRules::filter($rows, EntraGraphConfig::upnDomains())
            : ['rows' => $rows, 'excluded' => 0];
    }

    /**
     * #1544 : une ligne déjà importée compte-t-elle dans les indicateurs ? Non pour un compte d'Entra
     * ID hors des domaines UPN autorisés (importé avant le réglage, par exemple).
     *
     * @param array<string, mixed> $row ligne de MfaCoverageTables::ACCOUNTS
     * @param list<string> $domains
     */
    private static function inScope(array $row, array $domains): bool
    {
        return (string) $row['provider'] !== 'entra' || UpnDomainRules::allows((string) $row['account'], $domains);
    }

    /**
     * Lit le rapport des méthodes d'Entra ID par Microsoft Graph et le range comme un import du
     * fournisseur Entra ID (remplace le précédent dans l'entité active). Lecture complète
     * seulement : une lecture interrompue ne remplace rien.
     *
     * @return array{imported: int, matched: int, unmatched: int, errors: list<string>, truncated: bool,
     *     graph_error: string, notes: array<string, int>}
     */
    public static function importFromGraph(?EntraGraphClient $client = null): array
    {
        return self::importFromProvider($client ?? EntraGraphConfig::client());
    }

    /**
     * #917 : lecture directe d'un fournisseur (Graph, Okta, Google Workspace) sur clic, rangée comme un
     * import de ce fournisseur dans l'entité active. Droit de modifier. Une lecture interrompue ou en
     * erreur ne remplace rien.
     *
     * @return array{imported: int, matched: int, unmatched: int, errors: list<string>, truncated: bool,
     *     graph_error: string, notes: array<string, int>}
     */
    public static function importFromProvider(MfaDirectoryReader $reader): array
    {
        $empty = ['imported' => 0, 'matched' => 0, 'unmatched' => 0, 'errors' => [], 'truncated' => false];
        if (!self::canManage()) {
            return ['errors' => ['rights'], 'graph_error' => '', 'notes' => []] + $empty;
        }

        return self::readAndStore($reader, null);
    }

    /**
     * @return array{imported: int, matched: int, unmatched: int, errors: list<string>, truncated: bool,
     *     graph_error: string, notes: array<string, int>}
     */
    private static function readAndStore(MfaDirectoryReader $reader, ?int $entity): array
    {
        $empty = ['imported' => 0, 'matched' => 0, 'unmatched' => 0, 'errors' => [], 'truncated' => false];
        $read = $reader->readAccounts($entity !== null);
        if ($read['error'] !== '' || !$read['complete']) {
            return [
                'graph_error' => $read['error'] !== '' ? $read['error'] : MfaDirectoryReader::ERROR_TOO_LARGE,
                'notes'       => [],
            ] + $empty;
        }
        $source = $entity === null ? 'api' : 'scheduled';
        if ($reader->provider() === 'entra') {
            // Source historique du journal d'audit (#852) pour la lecture sur clic.
            $source = $entity === null ? 'graph' : 'graph_scheduled';
        }

        $scoped = self::scope($reader->provider(), $read['rows']);
        $notes = $read['notes'];
        if ($scoped['excluded'] > 0) {
            // #1544 : comptes hors des domaines UPN autorisés, signalés à l'administrateur.
            $notes['out_of_scope'] = $scoped['excluded'];
        }

        return self::store($reader->provider(), $scoped['rows'], false, $source, $entity, $scoped['excluded'])
            + ['graph_error' => '', 'notes' => $notes];
    }

    /**
     * #917 : lecteur configuré d'un fournisseur lisible directement, null sinon.
     */
    public static function reader(string $provider): ?MfaDirectoryReader
    {
        return match ($provider) {
            'entra'  => EntraGraphConfig::isConfigured() ? EntraGraphConfig::client() : null,
            'okta'   => OktaMfaConfig::isConfigured() ? OktaMfaConfig::client() : null,
            'google' => GoogleMfaConfig::isConfigured() ? GoogleMfaConfig::client() : null,
            default  => null,
        };
    }

    /**
     * Range les lignes d'un fournisseur dans l'entité active (remplace les précédentes) et les
     * rapproche des comptes GLPI visibles.
     *
     * @param list<array{account: string, email: string, methods: list<string>, mfa: ?bool,
     *     admin: ?bool, remote: ?bool, excluded: bool, reason: string}> $rows
     * @return array{imported: int, matched: int, unmatched: int, errors: list<string>, truncated: bool}
     */
    private static function store(
        string $provider,
        array $rows,
        bool $truncated,
        string $source,
        ?int $entity = null,
        int $outOfScope = 0
    ): array {
        global $DB;

        $result = ['imported' => 0, 'matched' => 0, 'unmatched' => 0, 'errors' => [], 'truncated' => false];
        $lookup = self::lookup($entity);
        $entity ??= (int) Session::getActiveEntity();
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $DB->delete(MfaCoverageTables::ACCOUNTS, ['provider' => $provider, 'entities_id' => $entity]);
        foreach ($rows as $row) {
            $usersId = Rules::match($row['account'], $row['email'], $lookup['logins'], $lookup['emails']);
            $DB->insert(MfaCoverageTables::ACCOUNTS, [
                'entities_id'       => $entity,
                'provider'          => $provider,
                'account'           => $row['account'],
                'email'             => $row['email'],
                'users_id'          => $usersId,
                'methods'           => mb_substr(implode(',', $row['methods']), 0, 60000),
                'is_mfa_registered' => $row['mfa'] === true ? 1 : 0,
                'is_admin'          => $row['admin'] === true ? 1 : 0,
                'is_remote'         => $row['remote'] === true ? 1 : 0,
                'is_excluded'       => $row['excluded'] ? 1 : 0,
                'exclusion_reason'  => $row['reason'],
                // 0 pour la tâche automatique (aucune personne connectée).
                'users_id_import'   => (int) Session::getLoginUserID(),
                'date_import'       => $now,
            ]);
            $result['imported']++;
            $result[$usersId > 0 ? 'matched' : 'unmatched']++;
        }
        $result['truncated'] = $truncated;
        AuditLog::record('import', self::class, 0, 0, 'success', [
            'provider' => $provider,
            'source'   => $source,
            'imported' => $result['imported'],
            'matched'  => $result['matched'],
        ] + ($outOfScope > 0 ? ['out_of_scope' => $outOfScope] : []));
        self::reset();

        return $result;
    }

    /**
     * Efface l'import d'un fournisseur dans l'entité active.
     */
    public static function clear(string $provider): bool
    {
        global $DB;

        if (!self::canManage()) {
            return false;
        }
        $provider = Rules::normalizeProvider($provider);
        $ok = $DB->delete(MfaCoverageTables::ACCOUNTS, [
            'provider'    => $provider,
            'entities_id' => (int) Session::getActiveEntity(),
        ]);
        AuditLog::record('purge', self::class, 0, 0, 'success', ['provider' => $provider]);
        self::reset();

        return (bool) $ok;
    }

    // ------------------------------------------------------------------ Tâche automatique (#917).

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'MFA coverage: reads the registered methods from Microsoft Graph, Okta and Google Workspace '
                    . '(read only)',
                'grcmanager'
            )]
            : [];
    }

    /**
     * Lit chaque fournisseur dont la lecture automatique est activée et range le résultat dans
     * l'entité choisie pour lui. Codes d'erreur seulement dans le journal de la tâche.
     */
    public static function cronMfasync(CronTask $task): int
    {
        $volume = 0;
        $done = false;
        foreach (MfaScheduleConfig::PROVIDERS as $provider) {
            if (!MfaScheduleConfig::isEnabled($provider)) {
                continue;
            }
            $reader = self::reader($provider);
            if ($reader === null) {
                $task->log($provider . ': ' . MfaDirectoryReader::ERROR_CONFIG);
                continue;
            }
            $result = self::readScheduled($reader, MfaScheduleConfig::entity($provider));
            if ($result['graph_error'] !== '') {
                $task->log($provider . ': ' . $result['graph_error']);
                continue;
            }
            $done = true;
            $volume += $result['imported'];
            $task->log(sprintf('%s: %d / %d', $provider, $result['matched'], $result['imported']));
        }
        $task->addVolume($volume);

        return $done ? 1 : 0;
    }

    /**
     * Lecture de la tâche automatique, sans session : rangée dans $entity (rapprochement avec les
     * comptes de cette entité et de ses sous-entités). Utilisée aussi par les tests.
     *
     * @return array{imported: int, matched: int, unmatched: int, errors: list<string>, truncated: bool,
     *     graph_error: string, notes: array<string, int>}
     */
    public static function readScheduled(MfaDirectoryReader $reader, int $entity): array
    {
        return self::readAndStore($reader, max(0, $entity));
    }

    /** La tâche automatique tourne dès qu'un fournisseur est lu automatiquement. */
    public static function syncCron(): void
    {
        $task = new CronTask();
        if (!$task->getFromDBbyName(self::class, self::CRON_NAME)) {
            return;
        }
        $state = MfaScheduleConfig::anyEnabled() ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
        if ((int) $task->fields['state'] !== CronTask::STATE_RUNNING && (int) $task->fields['state'] !== $state) {
            $task->update(['id' => (int) $task->fields['id'], 'state' => $state]);
        }
    }

    /**
     * État de la tâche automatique : active, fréquence (secondes) et lien vers sa fiche.
     *
     * @return array{active: bool, frequency: int, url: string}
     */
    public static function cronState(): array
    {
        $task = new CronTask();
        if (!$task->getFromDBbyName(self::class, self::CRON_NAME)) {
            return ['active' => false, 'frequency' => DAY_TIMESTAMP, 'url' => ''];
        }

        return [
            'active'    => (int) $task->fields['state'] !== CronTask::STATE_DISABLE,
            'frequency' => (int) $task->fields['frequency'],
            'url'       => CronTask::getFormURLWithID((int) $task->fields['id']),
        ];
    }

    // ------------------------------------------------------------------ Page.

    /**
     * @return array<string, mixed>
     */
    public static function pageData(): array
    {
        global $CFG_GLPI;

        $accounts = self::accounts();
        $listed = $accounts;
        $rank = static fn (array $row): int => $row['gaps'] !== []
            ? 0
            : ($row['level'] === Rules::LEVEL_NONE ? 1 : 2);
        usort(
            $listed,
            static fn (array $a, array $b): int => [$rank($a), !$a['is_admin'], $a['fullname']]
                <=> [$rank($b), !$b['is_admin'], $b['fullname']]
        );
        $shown = array_slice($listed, 0, self::MAX_ROWS);
        foreach ($shown as &$row) {
            $row['url'] = User::getFormURLWithID((int) $row['id']);
        }
        unset($row);
        $remoteGroups = self::getRemoteGroups();

        return [
            'summary'        => self::summary($accounts),
            'levels'         => self::levelInfos(),
            'gap_infos'      => self::gapInfos(),
            'rows'           => $shown,
            'total_rows'     => count($listed),
            'unmatched'      => self::unmatched(),
            'imports'        => self::imports(),
            'providers'      => self::providerLabels(),
            'remote_names'   => array_map(
                static fn (int $id): string => (string) Dropdown::getDropdownName(Group::getTable(), $id),
                $remoteGroups
            ),
            'glpi_enforced'  => (int) ($CFG_GLPI['2fa_enforced'] ?? 0) === 1,
            // Lecture d'Entra ID par Microsoft Graph : la connexion se règle dans la configuration (#1043).
            'graph'          => [
                'tenant'     => EntraGraphConfig::tenant(),
                'configured' => EntraGraphConfig::isConfigured(),
                'scheduled'  => MfaScheduleConfig::isEnabled('entra'),
            ],
            // #917 : lecture directe d'Okta et de Google Workspace, réglée dans la configuration.
            'direct'         => [
                'okta'   => [
                    'label'      => __('Okta', 'grcmanager'),
                    'icon'       => 'ti ti-shield-lock',
                    'configured' => OktaMfaConfig::isConfigured(),
                    'target'     => OktaMfaConfig::domain(),
                    'scheduled'  => MfaScheduleConfig::isEnabled('okta'),
                    'url'        => ConfigTabs::anchorUrl(OktaMfaConnectorBlock::ANCHOR),
                ],
                'google' => [
                    'label'      => __('Google Workspace', 'grcmanager'),
                    'icon'       => 'ti ti-brand-google',
                    'configured' => GoogleMfaConfig::isConfigured(),
                    'target'     => GoogleMfaConfig::admin(),
                    'scheduled'  => MfaScheduleConfig::isEnabled('google'),
                    'url'        => ConfigTabs::anchorUrl(GoogleMfaConnectorBlock::ANCHOR),
                ],
            ],
            'connector_url'  => ConfigTabs::anchorUrl(EntraGraphConnectorBlock::ANCHOR),
            'remote_url'     => ConfigTabs::anchorUrl(MfaRemoteAccessBlock::ANCHOR),
            'can_manage'     => self::canManage(),
            'action'         => self::getSearchURL(),
            'hygiene_url'    => AccountHygiene::getSearchURL(),
            'review_url'     => AccessReview::getSearchURL(),
            'personnel_url'  => PersonnelCompliance::getSearchURL(),
        ];
    }

    public static function showPage(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/mfa_coverage.html.twig', self::pageData());
    }

    // ------------------------------------------------------------------ Preuves, tableau de bord.

    /**
     * Preuve des mesures A.8.5 et A.5.17 : taux, administrateurs, accès distants, écarts.
     *
     * @return array{rate: ?int, admin_rate: ?int, remote_rate: ?int, accounts: int, admins_without_mfa: int,
     *     gaps: int, date: string, url: string}|null
     */
    public static function evidence(string $code): ?array
    {
        if (!in_array($code, ['A.8.5', 'A.5.17'], true) || !self::canView()) {
            return null;
        }
        $summary = self::summary();

        return [
            'rate'               => $summary['all']['rate'],
            'admin_rate'         => $summary['admins']['rate'],
            'remote_rate'        => $summary['remote']['rate'],
            'accounts'           => (int) $summary['all']['total'],
            'admins_without_mfa' => $summary['admins_without_mfa'],
            'gaps'               => $summary['gap_accounts'],
            'date'               => (string) Html::convDateTime(Session::getCurrentTime() ?? date('Y-m-d H:i:s')),
            'url'                => self::getSearchURL(),
        ];
    }

    /**
     * Carte du tableau de bord : administrateurs protégés par MFA (%).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function dashboardCard(array $params = []): array
    {
        $rate = self::canView() ? self::summary()['admins']['rate'] : null;

        return [
            'number' => $rate ?? 0,
            'url'    => self::getSearchURL(),
            'label'  => $params['label'] ?? __('Administrators protected by MFA (%)', 'grcmanager'),
            'icon'   => self::getIcon(),
        ];
    }

    /**
     * Préparation à la certification : constat, null sans les droits ou sans compte.
     */
    public static function readinessFact(): ?string
    {
        if (!self::canView()) {
            return null;
        }
        $summary = self::summary();
        if ($summary['all']['rate'] === null) {
            return null;
        }

        return sprintf(
            __('MFA: %1$d%% of the accounts, %2$d administrator(s) without MFA', 'grcmanager'),
            $summary['all']['rate'],
            $summary['admins_without_mfa']
        );
    }
}
