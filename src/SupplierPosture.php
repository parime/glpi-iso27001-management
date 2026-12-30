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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\SupplierPostureTables;
use GlpiPlugin\Grcmanager\Services\MailDomain\DnsReader;
use GlpiPlugin\Grcmanager\Services\MailDomain\SystemDnsReader;
use GlpiPlugin\Grcmanager\Services\SupplierPosture\PostureProbe;
use GlpiPlugin\Grcmanager\Services\SupplierPosture\SupplierPostureRules as Rules;
use GlpiPlugin\Grcmanager\Services\SupplierPosture\SystemPostureProbe;
use Html;
use Session;
use Supplier;

/**
 * Issue #875 : posture externe PASSIVE des fournisseurs GLPI, pour les mesures A.5.19 à A.5.22
 * (sécurité dans les relations avec les fournisseurs, accords, chaîne d'approvisionnement, suivi
 * des services des fournisseurs).
 *
 * - Un domaine par fournisseur, saisi sur la fiche Fournisseur (onglet Sécurité) ou sur
 *   l'évaluation du fournisseur (onglet « Posture externe »).
 * - Lecture passive seulement : DNS publics (SPF, DMARC, MX, CAA), certificat présenté par le port
 *   443 (poignée de main TLS, aucune requête HTTP), date d'expiration du domaine dans le RDAP
 *   public. Aucun balayage de ports, aucune page lue, aucune authentification.
 * - Désactivée par défaut (onglet Connecteurs de la configuration) : sans activation, aucune
 *   connexion n'est ouverte, ni sur clic ni par la tâche automatique.
 * - Revue périodique par une tâche automatique, avec un budget de domaines par exécution.
 * - Écarts avec gravité et conseil, preuve sur les mesures. Rien n'est modifié dans GLPI (ni
 *   statut, ni niveau de risque) : la personne décide.
 *
 * Droits : ceux des risques fournisseurs (registre sensible) ; lecture pour voir, modification pour
 * saisir le domaine et lancer la lecture ; fournisseur visible dans les entités de la session.
 */
class SupplierPosture extends CommonGLPI
{
    public const RIGHTNAME = SupplierRisk::RIGHTNAME;

    public const CRON_NAME = 'supplierposture';

    /** Mesures dont la fiche affiche la preuve. */
    public const CONTROLS = ['A.5.19', 'A.5.20', 'A.5.21', 'A.5.22'];

    public const ENABLED_KEY = 'supplier_posture_enabled';
    public const BUDGET_KEY = 'supplier_posture_budget';

    /** Domaines lus par exécution de la tâche automatique, par défaut et au plus. */
    public const DEFAULT_BUDGET = 20;
    public const MAX_BUDGET = 200;

    /** Une lecture plus ancienne est refaite par la tâche automatique (jours). */
    public const REVIEW_DAYS = 30;

    public static function getTypeName($nb = 0)
    {
        return __('External posture', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-world-search';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canManage(): bool
    {
        return self::canView() && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    // ------------------------------------------------------------------ Réglages.

    public static function isEnabled(): bool
    {
        $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::ENABLED_KEY]);

        return !empty($values[self::ENABLED_KEY]);
    }

    public static function budget(): int
    {
        $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::BUDGET_KEY]);
        $budget = (int) ($values[self::BUDGET_KEY] ?? 0);

        return $budget > 0 ? min($budget, self::MAX_BUDGET) : self::DEFAULT_BUDGET;
    }

    /**
     * Enregistre l'activation et le budget (droit de modifier la configuration du plugin, vérifié
     * par l'appelant), journalisé ; la tâche automatique suit l'interrupteur.
     */
    public static function saveSettings(bool $enabled, int $budget): void
    {
        $budget = max(1, min(self::MAX_BUDGET, $budget));
        $changes = [];
        if ($enabled !== self::isEnabled()) {
            $changes[self::ENABLED_KEY] = $enabled ? 1 : 0;
        }
        if ($budget !== self::budget()) {
            $changes[self::BUDGET_KEY] = $budget;
        }
        if ($changes === []) {
            return;
        }
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, $changes);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        $task = new CronTask();
        if ($task->getFromDBbyName(self::class, self::CRON_NAME)) {
            $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
            $current = (int) $task->fields['state'];
            if ($current !== $state && !($enabled && $current === CronTask::STATE_RUNNING)) {
                $task->update(['id' => $task->getID(), 'state' => $state]);
            }
        }
    }

    // ------------------------------------------------------------------ Libellés.

    /**
     * Libellé et conseil de chaque écart, du point de vue du client du fournisseur.
     *
     * @return array<string, array{label: string, advice: string}>
     */
    public static function findingInfos(): array
    {
        $mail = MailDomainSecurity::findingInfos();
        $spoofing = __(
            'E-mails pretending to come from this supplier can be used against your staff (fake invoices, '
                . 'changed bank details). Ask the supplier to fix it, and warn the people who pay its invoices.',
            'grcmanager'
        );
        $infos = [];
        $mailCodes = [
            'unresolved', 'spf_missing', 'spf_multiple', 'spf_pass_all', 'spf_neutral', 'spf_softfail',
            'dmarc_missing', 'dmarc_invalid', 'dmarc_none',
        ];
        foreach ($mailCodes as $code) {
            $infos[$code] = [
                'label'  => $mail[$code]['label'],
                'advice' => $code === 'unresolved'
                    ? __('Check the domain of the supplier: it may be misspelt or no longer used.', 'grcmanager')
                    : $spoofing,
            ];
        }

        return $infos + [
            'tls_untrusted' => [
                'label'  => __(
                    'The certificate of the website is not trusted (unknown authority or wrong name).',
                    'grcmanager'
                ),
                'advice' => __(
                    'Ask the supplier to install a certificate issued by a recognised authority for this name.',
                    'grcmanager'
                ),
            ],
            'tls_expired' => [
                'label'  => __('The certificate of the website has expired.', 'grcmanager'),
                'advice' => __(
                    'Tell the supplier: an expired certificate often shows that its services are poorly maintained.',
                    'grcmanager'
                ),
            ],
            'tls_old_protocol' => [
                'label'  => __('The website negotiates an outdated protocol (TLS 1.1 or older).', 'grcmanager'),
                'advice' => __(
                    'Ask the supplier to accept only TLS 1.2 and TLS 1.3 (RFC 8996 retires the older versions).',
                    'grcmanager'
                ),
            ],
            'tls_expiring' => [
                'label'  => __('The certificate of the website expires within 30 days.', 'grcmanager'),
                'advice' => __('Check again after its renewal date.', 'grcmanager'),
            ],
            'tls_unreachable' => [
                'label'  => __('No secure website answered on port 443 (domain or www).', 'grcmanager'),
                'advice' => __(
                    'Normal if the supplier publishes no website under this domain; otherwise ask it why.',
                    'grcmanager'
                ),
            ],
            'tls_internal' => [
                'label'  => __(
                    'The website points to an internal address: not checked (outgoing connection policy).',
                    'grcmanager'
                ),
                'advice' => __(
                    'Check the domain entered; internal addresses are refused by the outgoing connection policy.',
                    'grcmanager'
                ),
            ],
            'domain_expired' => [
                'label'  => __('The registration of the domain has expired.', 'grcmanager'),
                'advice' => __(
                    'Warn the supplier at once: an expired domain can be bought by someone else, who would then '
                        . 'receive its e-mails.',
                    'grcmanager'
                ),
            ],
            'domain_expiring' => [
                'label'  => __('The registration of the domain expires within 30 days.', 'grcmanager'),
                'advice' => __('Remind the supplier to renew it, or to enable automatic renewal.', 'grcmanager'),
            ],
            'domain_expiry_unknown' => [
                'label'  => __('Expiry date of the domain not published by the registry (RDAP).', 'grcmanager'),
                'advice' => __(
                    'Some registries do not publish it: ask the supplier in its questionnaire if needed.',
                    'grcmanager'
                ),
            ],
            'caa_missing' => [
                'label'  => __(
                    'No CAA record: any certification authority may issue certificates for the domain.',
                    'grcmanager'
                ),
                'advice' => __('A good practice to suggest to the supplier, not a requirement.', 'grcmanager'),
            ],
        ];
    }

    /**
     * Message d'une action refusée.
     */
    public static function errorMessage(string $code): string
    {
        return match ($code) {
            'name'      => __(
                'Enter a domain name only, for example example.org (no e-mail address, no https://).',
                'grcmanager'
            ),
            'disabled'  => __(
                'The external posture of suppliers is disabled: enable it in Setup > Plugins > GRC Manager, '
                    . 'Connectors tab.',
                'grcmanager'
            ),
            'no_domain' => __('Enter the domain of the supplier first.', 'grcmanager'),
            'not_found' => __('Supplier not found.', 'grcmanager'),
            default     => __('You do not have the right to change the supplier risks.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Domaine du fournisseur.

    /**
     * Fournisseur visible par la personne (entités de la session), ou null.
     */
    private static function supplier(int $suppliersId): ?Supplier
    {
        $supplier = new Supplier();
        if ($suppliersId <= 0 || !$supplier->can($suppliersId, READ)) {
            return null;
        }

        return $supplier;
    }

    /**
     * Issue #1433 : date de la dernière lecture de la posture (AAAA-MM-JJ hh:mm:ss), vide si jamais
     * lue ; à n'appeler qu'après view(), qui vérifie les droits et la visibilité du fournisseur.
     */
    public static function lastCheck(int $suppliersId): string
    {
        return (string) (self::row($suppliersId)['last_check'] ?? '');
    }

    /**
     * Ligne de posture d'un fournisseur (sans contrôle de droits), ou null.
     *
     * @return array<string, mixed>|null
     */
    private static function row(int $suppliersId): ?array
    {
        global $DB;

        foreach (
            $DB->request([
                'FROM'  => SupplierPostureTables::POSTURES,
                'WHERE' => ['suppliers_id' => $suppliersId],
                'LIMIT' => 1,
            ]) as $row
        ) {
            return $row;
        }

        return null;
    }

    /**
     * Enregistre le domaine d'un fournisseur ; un domaine vide le retire. Renvoie '' ou un code d'erreur.
     */
    public static function saveDomain(int $suppliersId, string $value): string
    {
        global $DB;

        if (!self::canManage()) {
            return 'rights';
        }
        $supplier = self::supplier($suppliersId);
        if ($supplier === null) {
            return 'not_found';
        }
        $row = self::row($suppliersId);
        if (trim($value) === '') {
            if ($row !== null) {
                $DB->delete(SupplierPostureTables::POSTURES, ['id' => $row['id']]);
                AuditLog::record('purge', self::class, (int) $row['id'], 0, 'success', [
                    'supplier' => $suppliersId,
                ], (int) $supplier->fields['entities_id']);
            }

            return '';
        }
        $domain = Rules::domainFrom($value);
        if ($domain === null) {
            return 'name';
        }
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        if ($row === null) {
            $DB->insert(SupplierPostureTables::POSTURES, [
                'suppliers_id'  => $suppliersId,
                'entities_id'   => (int) $supplier->fields['entities_id'],
                'domain'        => $domain,
                'users_id'      => (int) Session::getLoginUserID(),
                'date_creation' => $now,
                'date_mod'      => $now,
            ]);
            AuditLog::record('create', self::class, (int) $DB->insertId(), 0, 'success', ['domain' => $domain]);
        } elseif ($row['domain'] !== $domain) {
            $DB->update(SupplierPostureTables::POSTURES, [
                'domain' => $domain, 'last_check' => null, 'result' => null, 'worst' => '', 'date_mod' => $now,
                'entities_id' => (int) $supplier->fields['entities_id'],
            ], ['id' => $row['id']]);
            AuditLog::record('update', self::class, (int) $row['id'], 0, 'success', ['domain' => $domain]);
        }

        return '';
    }

    /**
     * « Vérifier maintenant » : lecture passive du domaine d'un fournisseur. '' ou un code d'erreur.
     */
    public static function checkSupplier(
        int $suppliersId,
        ?DnsReader $dns = null,
        ?PostureProbe $probe = null
    ): string {
        if (!self::canManage()) {
            return 'rights';
        }
        if (!self::isEnabled()) {
            return 'disabled';
        }
        if (self::supplier($suppliersId) === null) {
            return 'not_found';
        }
        $row = self::row($suppliersId);
        if ($row === null || (string) $row['domain'] === '') {
            return 'no_domain';
        }
        self::checkRow($row, $dns, $probe);
        AuditLog::record('verify', self::class, (int) $row['id'], 0, 'success', ['domain' => $row['domain']]);

        return '';
    }

    /**
     * Lit et enregistre une ligne (sans contrôle de droits : appelants contrôlés).
     *
     * @param array<string, mixed> $row
     */
    private static function checkRow(array $row, ?DnsReader $dns, ?PostureProbe $probe): void
    {
        global $DB;

        $result = self::read((string) $row['domain'], $dns, $probe);
        $today = substr(Session::getCurrentTime() ?? date('Y-m-d H:i:s'), 0, 10);
        $DB->update(SupplierPostureTables::POSTURES, [
            'last_check' => Session::getCurrentTime() ?? date('Y-m-d H:i:s'),
            'result'     => (string) json_encode($result, JSON_UNESCAPED_SLASHES),
            'worst'      => Rules::worst(Rules::findings($result, $today)),
        ], ['id' => $row['id']]);
    }

    /**
     * Questions passives sur un domaine : rien d'autre que des informations publiques.
     *
     * @return array<string, mixed>
     */
    public static function read(string $domain, ?DnsReader $dns = null, ?PostureProbe $probe = null): array
    {
        $dns ??= new SystemDnsReader(MailDomainSecurity::dnsServer());
        $probe ??= new SystemPostureProbe();
        if (!$dns->exists($domain)) {
            return Rules::analyse(['resolved' => false, 'mx' => [], 'txt' => [], 'dmarc' => [], 'caa' => []], [], []);
        }
        $tls = $probe->tls($domain);
        if ($tls['status'] === 'unreachable') {
            $www = $probe->tls('www.' . $domain);
            if ($www['status'] !== 'unreachable') {
                $tls = $www;
            }
        }

        return Rules::analyse([
            'resolved' => true,
            'mx'       => $dns->mx($domain),
            'txt'      => $dns->txt($domain),
            'dmarc'    => $dns->txt('_dmarc.' . $domain),
            'caa'      => $probe->caa($domain),
        ], $tls, $probe->rdap($domain));
    }

    // ------------------------------------------------------------------ Tâche automatique.

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'External posture of suppliers: periodic passive check of their domains (DNS, certificate, RDAP)',
                'grcmanager'
            )]
            : [];
    }

    /**
     * Revue périodique : domaines jamais lus ou lus il y a plus de REVIEW_DAYS jours, les plus
     * anciens d'abord, au plus budget() par exécution. Rien si la fonction est désactivée.
     */
    public static function cronSupplierposture(CronTask $task): int
    {
        $count = self::review();
        $task->addVolume($count);

        return $count > 0 ? 1 : 0;
    }

    /**
     * Domaines dus lus par la revue périodique (toutes entités : tâche sans session).
     */
    public static function review(?DnsReader $dns = null, ?PostureProbe $probe = null): int
    {
        global $DB;

        if (!self::isEnabled()) {
            return 0;
        }
        $limit = date('Y-m-d H:i:s', time() - self::REVIEW_DAYS * DAY_TIMESTAMP);
        $count = 0;
        $table = SupplierPostureTables::POSTURES;
        foreach (
            $DB->request([
                'SELECT'     => [SupplierPostureTables::POSTURES . '.*'],
                'FROM'       => SupplierPostureTables::POSTURES,
                'INNER JOIN' => self::activeSupplierJoin(),
                'WHERE'      => [
                    'NOT' => [SupplierPostureTables::POSTURES . '.domain' => ''],
                    'OR'  => [
                        [SupplierPostureTables::POSTURES . '.last_check' => null],
                        [SupplierPostureTables::POSTURES . '.last_check' => ['<', $limit]],
                    ],
                ],
                'ORDER'      => [$table . '.last_check ASC', $table . '.id ASC'],
                'LIMIT' => self::budget(),
            ]) as $row
        ) {
            self::checkRow($row, $dns, $probe);
            $count++;
        }

        return $count;
    }

    // ------------------------------------------------------------------ Affichage.

    /**
     * Données du bloc « Posture externe » d'un fournisseur (fiche Fournisseur, évaluation).
     *
     * @return array<string, mixed>|null null sans droit, fournisseur invisible ou module désactivé
     *     (le bloc n'apparaît alors nulle part, charte section 9)
     */
    public static function view(int $suppliersId, string $back = ''): ?array
    {
        if (!self::canView() || !self::isEnabled()) {
            return null;
        }
        $supplier = self::supplier($suppliersId);
        if ($supplier === null) {
            return null;
        }
        $row = self::row($suppliersId);
        $result = null;
        if ($row !== null && is_string($row['result'] ?? null) && $row['result'] !== '') {
            $decoded = json_decode($row['result'], true);
            $result = is_array($decoded) ? $decoded : null;
        }
        $today = substr(Session::getCurrentTime() ?? date('Y-m-d H:i:s'), 0, 10);
        $infos = self::findingInfos();
        $findings = [];
        foreach (Rules::findings($result, $today) as $finding) {
            $findings[] = $finding + [
                'label'  => $infos[$finding['code']]['label'] ?? $finding['code'],
                'advice' => $infos[$finding['code']]['advice'] ?? '',
            ];
        }
        $suggestion = '';
        foreach (['website', 'email'] as $field) {
            if ($suggestion === '') {
                $suggestion = (string) Rules::domainFrom((string) ($supplier->fields[$field] ?? ''));
            }
        }

        return [
            'suppliers_id'     => $suppliersId,
            'can_manage'       => self::canManage(),
            'domain'           => (string) ($row['domain'] ?? ''),
            'suggestion'       => $suggestion,
            'checked'          => $result !== null,
            'last_check_label' => $row !== null && $row['last_check'] !== null
                ? (string) Html::convDateTime((string) $row['last_check']) : '',
            'checks'           => self::checks($result, $today),
            'findings'         => $findings,
            'worst'            => $result === null ? 'secondary' : Rules::worst($findings),
            'severities'       => MailDomainSecurity::severityInfos(),
            'action'           => self::actionUrl(),
            'back'             => $back,
            'review_days'      => self::REVIEW_DAYS,
        ];
    }

    /**
     * Lignes du tableau de lecture (badge par contrôle) : aucun HTML.
     *
     * @param array<string, mixed>|null $result
     * @return list<array{key: string, label: string, color: string, icon: string, text: string, detail: string}>
     */
    private static function checks(?array $result, string $today): array
    {
        $line = static fn (
            string $key,
            string $label,
            string $color,
            string $icon,
            string $text,
            string $detail = ''
        ): array => [
            'key' => $key, 'label' => $label, 'color' => $color, 'icon' => $icon, 'text' => $text,
            'detail' => $detail,
        ];
        $labels = [
            'spf'    => __('Senders allowed (SPF)', 'grcmanager'),
            'dmarc'  => __('Policy against fake e-mails (DMARC)', 'grcmanager'),
            'mx'     => __('Mail servers (MX)', 'grcmanager'),
            'tls'    => __('Certificate of the website (port 443)', 'grcmanager'),
            'domain' => __('Expiry of the domain (RDAP)', 'grcmanager'),
            'caa'    => __('Authorised certification authorities (CAA)', 'grcmanager'),
        ];
        if ($result === null || empty($result['resolved'])) {
            $lines = [];
            foreach ($labels as $key => $label) {
                $lines[] = $result === null
                    ? $line($key, $label, 'secondary', 'ti ti-help-circle', __('Not checked yet', 'grcmanager'))
                    : $line($key, $label, 'danger', 'ti ti-world-off', __('Domain not found', 'grcmanager'));
            }

            return $lines;
        }
        $spf = is_array($result['spf'] ?? null) ? $result['spf'] : [];
        $all = (string) ($spf['all'] ?? '');
        $spfState = (string) ($spf['status'] ?? '');
        [$color, $icon, $text] = match (true) {
            $spfState === 'missing'  => ['danger', 'ti ti-x', __('Missing', 'grcmanager')],
            $spfState === 'multiple' => ['danger', 'ti ti-copy', __('Several records', 'grcmanager')],
            $all === '-all'          => ['success', 'ti ti-lock', __('Strict (-all)', 'grcmanager')],
            $all === '~all'          => ['info', 'ti ti-lock-open', __('Lenient (~all)', 'grcmanager')],
            $all === '+all'          => ['danger', 'ti ti-lock-off', __('Anyone (+all)', 'grcmanager')],
            $all === 'redirect'      => ['info', 'ti ti-arrow-forward', __('Redirected', 'grcmanager')],
            default                  => ['warning', 'ti ti-question-mark', __('Neutral', 'grcmanager')],
        };
        $lines = [$line('spf', $labels['spf'], $color, $icon, $text, (string) ($spf['record'] ?? ''))];

        $dmarc = is_array($result['dmarc'] ?? null) ? $result['dmarc'] : [];
        $dmarcState = (string) ($dmarc['status'] ?? '');
        $policy = (string) ($dmarc['policy'] ?? '');
        [$color, $icon, $text] = match (true) {
            $dmarcState === 'missing' => ['danger', 'ti ti-x', __('Missing', 'grcmanager')],
            $dmarcState !== 'ok'      => ['danger', 'ti ti-alert-octagon', __('Invalid', 'grcmanager')],
            $policy === 'reject'      => ['success', 'ti ti-shield-check', __('Reject (reject)', 'grcmanager')],
            $policy === 'quarantine'  => ['success', 'ti ti-shield', __('Quarantine (quarantine)', 'grcmanager')],
            default                   => ['warning', 'ti ti-eye', __('Monitoring (none)', 'grcmanager')],
        };
        $lines[] = $line('dmarc', $labels['dmarc'], $color, $icon, $text, (string) ($dmarc['record'] ?? ''));

        $mx = is_array($result['mx'] ?? null) ? array_map('strval', $result['mx']) : [];
        $lines[] = $mx === []
            ? $line('mx', $labels['mx'], 'secondary', 'ti ti-mail-off', __('None', 'grcmanager'))
            : $line('mx', $labels['mx'], 'info', 'ti ti-mail', (string) count($mx), implode(', ', $mx));

        $tls = is_array($result['tls'] ?? null) ? $result['tls'] : [];
        $tlsState = (string) ($tls['status'] ?? '');
        $protocol = (string) ($tls['protocol'] ?? '');
        $detail = implode(' - ', array_filter([
            (string) ($tls['host'] ?? ''),
            (string) ($tls['issuer'] ?? ''),
            $protocol,
        ]));
        $state = match (true) {
            $tlsState === 'internal' => [
                'secondary', 'ti ti-lock-access-off', __('Internal address, not checked', 'grcmanager'),
            ],
            $tlsState !== 'ok'       => ['warning', 'ti ti-plug-connected-x', __('No answer', 'grcmanager')],
            empty($tls['trusted'])   => ['danger', 'ti ti-certificate-off', __('Not trusted', 'grcmanager')],
            in_array($protocol, Rules::OLD_PROTOCOLS, true) => [
                'danger', 'ti ti-lock-off', __('Outdated protocol', 'grcmanager'),
            ],
            default                  => null,
        };
        $lines[] = $state !== null
            ? $line('tls', $labels['tls'], $state[0], $state[1], $state[2], $detail)
            : self::expiryLine(
                $line,
                'tls',
                $labels['tls'],
                'ti ti-certificate',
                is_string($tls['expires'] ?? null) ? $tls['expires'] : null,
                $today,
                $detail
            );
        $rdap = is_array($result['rdap'] ?? null) ? $result['rdap'] : [];
        $lines[] = self::expiryLine(
            $line,
            'domain',
            $labels['domain'],
            'ti ti-calendar-due',
            is_string($rdap['expires'] ?? null) ? $rdap['expires'] : null,
            $today,
            ''
        );
        $caa = is_array($result['caa'] ?? null) ? array_map('strval', $result['caa']) : [];
        $lines[] = $caa === []
            ? $line('caa', $labels['caa'], 'secondary', 'ti ti-minus', __('Not published', 'grcmanager'))
            : $line(
                'caa',
                $labels['caa'],
                'success',
                'ti ti-check',
                __('Published', 'grcmanager'),
                implode(', ', $caa)
            );

        return $lines;
    }

    /**
     * @param callable(string, string, string, string, string, string=): array{key: string, label: string,
     *     color: string, icon: string, text: string, detail: string} $line
     * @return array{key: string, label: string, color: string, icon: string, text: string, detail: string}
     */
    private static function expiryLine(
        callable $line,
        string $key,
        string $label,
        string $icon,
        ?string $date,
        string $today,
        string $detail
    ): array {
        $shown = $date === null ? '' : (string) Html::convDate($date);

        [$color, $text] = match (Rules::expiry($date, $today)) {
            'expired' => ['danger', sprintf(__('Expired on %s', 'grcmanager'), $shown)],
            'soon'    => ['warning', sprintf(__('Expires on %s', 'grcmanager'), $shown)],
            'ok'      => ['success', sprintf(__('Valid until %s', 'grcmanager'), $shown)],
            default   => ['secondary', __('Unknown', 'grcmanager')],
        };

        return $line($key, $label, $color, $icon, $text, $detail);
    }

    /**
     * Jointure sur les fournisseurs encore présents (ni supprimés ni à la corbeille) : la ligne d'un
     * fournisseur purgé n'est plus relue ni comptée.
     *
     * @return array<string, mixed>
     */
    private static function activeSupplierJoin(): array
    {
        return [
            Supplier::getTable() => [
                'ON' => [
                    Supplier::getTable()             => 'id',
                    SupplierPostureTables::POSTURES => 'suppliers_id',
                    ['AND' => [Supplier::getTable() . '.is_deleted' => 0]],
                ],
            ],
        ];
    }

    public static function actionUrl(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/supplierposture.php';
    }

    // ------------------------------------------------------------------ Onglet de l'évaluation.

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        // Module désactivé : l'onglet n'apparaît pas (charte, section 9).
        if (!$item instanceof SupplierEvaluation || $item->isNewItem() || !self::canView() || !self::isEnabled()) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(), 0, $item::class, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !$item instanceof SupplierEvaluation || $item->isNewItem() || !self::isEnabled()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        $risk = $item->getRisk();
        $view = $risk !== null
            ? self::view((int) $risk->fields['suppliers_id'], SupplierEvaluation::getFormURLWithID($item->getID()))
            : null;
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/supplier_posture.html.twig', [
            'posture' => $view,
        ]);

        return true;
    }

    // ------------------------------------------------------------------ Preuve.

    /**
     * Preuve des mesures A.5.19 à A.5.22 : fournisseurs suivis dans les entités de la personne.
     *
     * @return array{sources: list<array<string, mixed>>}|null
     */
    public static function evidence(string $code): ?array
    {
        global $DB;

        if (!in_array($code, self::CONTROLS, true) || !self::canView() || !self::isEnabled()) {
            return null;
        }
        $summary = ['total' => 0, 'checked' => 0, 'danger' => 0, 'success' => 0];
        $table = SupplierPostureTables::POSTURES;
        foreach (
            $DB->request([
                'SELECT'     => [$table . '.last_check', $table . '.worst'],
                'FROM'       => SupplierPostureTables::POSTURES,
                'INNER JOIN' => self::activeSupplierJoin(),
                'WHERE'      => getEntitiesRestrictCriteria(SupplierPostureTables::POSTURES),
            ]) as $row
        ) {
            $summary['total']++;
            if ($row['last_check'] !== null) {
                $summary['checked']++;
                $summary['danger'] += $row['worst'] === Rules::SEVERITY_DANGER ? 1 : 0;
                $summary['success'] += $row['worst'] === 'success' ? 1 : 0;
            }
        }
        $source = [
            'key'    => 'supplier_posture',
            'icon'   => self::getIcon(),
            'label'  => __('External posture of suppliers', 'grcmanager'),
            'badges' => [],
            'note'   => '',
            'url'    => Supplier::getSearchURL(),
            'link'   => __('Suppliers', 'grcmanager'),
        ];
        if ($summary['total'] === 0) {
            $source['badges'][] = [
                'color' => 'secondary', 'icon' => 'ti ti-world-off',
                'text'  => __('No supplier domain entered yet', 'grcmanager'),
            ];

            return ['sources' => [$source]];
        }
        $source['badges'][] = [
            'color' => $summary['checked'] === $summary['total'] ? 'success' : 'warning',
            'icon'  => 'ti ti-world-search',
            'text'  => sprintf(
                __('%1$d of %2$d supplier domain(s) checked', 'grcmanager'),
                $summary['checked'],
                $summary['total']
            ),
        ];
        $source['badges'][] = [
            'color' => $summary['danger'] > 0 ? 'danger' : 'success',
            'icon'  => 'ti ti-alert-octagon',
            'text'  => sprintf(__('%d supplier(s) with a gap to fix', 'grcmanager'), $summary['danger']),
        ];

        return ['sources' => [$source]];
    }
}
