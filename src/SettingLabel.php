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

use Dropdown;
use Entity;
use Group;
use GlpiPlugin\Grcmanager\Services\Settings\SettingsFile;
use Session;

/**
 * Nom et valeur d'un réglage écrits pour être lus, dans la comparaison d'un fichier de réglages (idée reprise de
 * Configuration GLPI Auto) : « Uptime Kuma : Adresse » au lieu de « uptimekuma_url », « Oui » au lieu de « 1 ».
 *
 * Un réglage est nommé par son module (début du nom technique) et par ce qu'il règle (fin du nom). Un réglage
 * inconnu est un « Autre réglage » : jamais un nom tiré du nom technique, qui resterait en anglais ; la page
 * montre toujours ce nom technique en dessous. Lecture seule : ce qui est comparé, appliqué et journalisé
 * reste la valeur enregistrée.
 */
final class SettingLabel
{
    /**
     * @param array<string, mixed> $line ligne de SettingsFile::compare()
     * @return array<string, mixed> la même, avec « label », « old_text » et « new_text »
     */
    public static function describe(array $line): array
    {
        $name = (string) ($line['name'] ?? '');
        $risk = ($line['section'] ?? '') === SettingsFile::SECTION_RISK;

        return $line + [
            'label'    => $risk ? self::riskLabel($name) : self::label($name),
            'old_text' => $risk ? (string) $line['old'] : self::value($name, (string) $line['old']),
            'new_text' => $risk ? (string) $line['new'] : self::value($name, (string) $line['new']),
        ];
    }

    private static function riskLabel(string $name): string
    {
        $part = match ($name) {
            'matrix' => __('Levels', 'grcmanager'),
            'labels' => __('Labels', 'grcmanager'),
            'size'   => __('Size', 'grcmanager'),
            default  => self::other(),
        };

        return self::joined(__('Risk matrix', 'grcmanager'), $part);
    }

    public static function label(string $key): string
    {
        $direct = self::direct()[$key] ?? '';
        if ($direct !== '') {
            return $direct;
        }
        // Issue #2058 : responsable d'une norme.
        foreach (StandardManagers::configurable() as $standard) {
            $part = match ($key) {
                StandardManagers::groupKey($standard) => Group::getTypeName(1),
                StandardManagers::emailKey($standard) => __('Generic e-mail address', 'grcmanager'),
                default                               => '',
            };
            if ($part !== '') {
                $manager = sprintf(__('Manager of %s', 'grcmanager'), ActiveStandards::label($standard));

                return self::joined($manager, $part);
            }
        }
        if ($key === AvailableStandards::HIDDEN_KEY) {
            return __('Other available standards: reminder hidden', 'grcmanager');
        }
        foreach (self::modules() as $prefix => $module) {
            if (!str_starts_with($key, $prefix . '_')) {
                continue;
            }
            $rest = substr($key, strlen($prefix) + 1);

            return self::joined($module, self::parts()[$rest] ?? self::other());
        }

        return self::other();
    }

    /** Réglage sans nom connu : le nom technique, affiché en dessous, suffit à le distinguer. */
    public static function other(): string
    {
        return __('Other setting', 'grcmanager');
    }

    private static function joined(string $module, string $part): string
    {
        return sprintf(__('%1$s: %2$s', 'grcmanager'), $module, $part);
    }

    /** Oui ou non, nom du groupe ou de l'entité, liste ; toute autre valeur telle quelle. */
    public static function value(string $key, string $value): string
    {
        if (preg_match('/_(enabled|verify_tls|allow_http|auto_read|bypass_proxy|private_networks)$/', $key) === 1) {
            return match ($value) {
                '1'     => __('Yes'),
                '0', '' => __('No'),
                default => $value,
            };
        }
        if (preg_match('/^\d+$/', $value) === 1) {
            if (preg_match('/(entities_id|_entity)$/', $key) === 1) {
                return self::entity((int) $value);
            }
            if (str_ends_with($key, 'groups_id')) {
                return self::group((int) $value);
            }
        }
        $list = str_starts_with($value, '[') ? json_decode($value, true) : null;
        if (is_array($list) && $list !== [] && array_filter($list, 'is_scalar') === $list) {
            return implode(', ', array_map('strval', $list));
        }

        return $value;
    }

    private static function entity(int $id): string
    {
        return (new Entity())->getFromDB($id) && Session::haveAccessToEntity($id)
            ? (string) Dropdown::getDropdownName('glpi_entities', $id)
            : self::unnamed($id);
    }

    private static function group(int $id): string
    {
        if ($id === 0) {
            return '';
        }
        $group = new Group();

        return $group->can($id, READ) ? (string) $group->fields['completename'] : self::unnamed($id);
    }

    /** Élément absent, ou que la personne ne peut pas lire : son numéro seulement. */
    private static function unnamed(int $id): string
    {
        return sprintf(__('ID %d', 'grcmanager'), $id);
    }

    /** @return array<string, string> réglages dont le nom technique ne dit pas le module */
    private static function direct(): array
    {
        return [
            'active_standards'             => __('Active standards', 'grcmanager'),
            'active_standards_confirmed'   => __('Choose the standards to manage', 'grcmanager'),
            'gdpr_dpo_contact'             => __('Data protection officer (DPO)', 'grcmanager'),
            'ciso_groups_id'               => CisoGroupWording::notificationTarget(),
            'ciso_email'                   => CisoGroupWording::notificationAddress(),
            BackupAlert::CONFIG_KEY        => __('Alert when an expected backup has not arrived', 'grcmanager'),
            ConnectorAlert::CONFIG_KEY     => __('Be warned when a connector fails', 'grcmanager'),
            'notification_branding_color'  => __('Color of the notifications', 'grcmanager'),
            'audit_closure_needs_review'         => __('Review of the audit worksheets', 'grcmanager'),
            'audit_cycle_start'                  => __('Default certification cycle', 'grcmanager'),
            'auditor_training_ids'               => __('Trainings that qualify an internal auditor', 'grcmanager'),
            'ai_act_incident_reporting'          => __('Serious incidents of AI systems (AI Act)', 'grcmanager'),
            'backup_coverage_settings'           => __('Backup coverage', 'grcmanager'),
            'backup_profiles'                    => __('Expected backup profiles by type of asset', 'grcmanager'),
            'calendar_token_lifetime_days'       => __('Calendar subscription links', 'grcmanager'),
            'cga_audit_settings'                 => __(
                'GLPI configuration audit (Configuration GLPI Auto)',
                'grcmanager'
            ),
            'consistency_rules'                  => __('Consistency checks', 'grcmanager'),
            'controlautotest_escalation_days'    => __('Automated tests of the controls', 'grcmanager'),
            'controltest_reminder_ciso'          => __('Effectiveness test reminders', 'grcmanager'),
            'controltest_review'                 => __('Review of effectiveness tests', 'grcmanager'),
            'cra_reporting_enabled'              => __(
                'CRA reporting (manufacturers of products with digital elements)',
                'grcmanager'
            ),
            'data_disclosure_retention_years'    => __(
                'How long to keep the register of data disclosures',
                'grcmanager'
            ),
            'delegation_types'                   => __('Delegation during an absence', 'grcmanager'),
            'direction_groups_id'                => __('Management group', 'grcmanager'),
            'disk_encryption_rule'               => __('Which computers must be encrypted?', 'grcmanager'),
            'dora_classification_thresholds'     => __('Classification of ICT-related incidents (DORA)', 'grcmanager'),
            'dora_register'                      => __('Financial entity maintaining the register', 'grcmanager'),
            'dora_testing'                       => __(
                'Our entity has been designated to carry out threat-led penetration tests',
                'grcmanager'
            ),
            'evidencepack_max_mb'                => __('Maximum size of the archive (MB)', 'grcmanager'),
            'frameworks_disabled'                => __('Compliance frameworks', 'grcmanager'),
            'gdpr_anonymization_pattern'         => __('GDPR: login of an anonymized account', 'grcmanager'),
            'http_allow_private_networks'        => __('Allow internal addresses', 'grcmanager'),
            'kri_alert_level'                    => __('Risk indicator (KRI) alerts', 'grcmanager'),
            'log_coverage_settings'              => __('Which assets must send their logs?', 'grcmanager'),
            'mail_domain_dns_server'             => __('IP address of the DNS server', 'grcmanager'),
            'maturity_scale_labels'              => __('Maturity scale by control', 'grcmanager'),
            'mfa_remote_groups'                  => __('Which accounts have remote access?', 'grcmanager'),
            'network_flow_crypto_policy'         => __('VPN cryptography policy', 'grcmanager'),
            'notifications_minimal'              => __('Sensitive registers', 'grcmanager'),
            'operating_procedure_domains'        => __('Expected domains of operating procedures', 'grcmanager'),
            'patch_lag_targets'                  => __('Target delays by criticality', 'grcmanager'),
            'pentest_retest_required'            => __('Penetration tests and application scans', 'grcmanager'),
            'phishing_retention_months'          => __(
                'Phishing simulations: retention of the results per person',
                'grcmanager'
            ),
            'policy_consultation_retention_days' => __('Retention period (days)', 'grcmanager'),
            'policy_library_types'               => __('Types of policies in "My policies"', 'grcmanager'),
            'recovery_exercise_types'            => __('Types of recovery exercise', 'grcmanager'),
            'recovery_needs_steps'               => __('Steps of the recovery needs', 'grcmanager'),
            'retention_disposal_enabled'         => __('Allow the disposal of due data', 'grcmanager'),
            'sbom_license_policy'                => __('Licences of SBOM components', 'grcmanager'),
            'secnumcloud_perspective'            => __('SecNumCloud: your role', 'grcmanager'),
            'supplier_criticality_rubric'        => __('Inherent criticality of suppliers', 'grcmanager'),
            'supplier_portal_enabled'            => __('Supplier answer by secure link', 'grcmanager'),
            'supplier_report_enabled'            => __('Risk and incident reports from suppliers', 'grcmanager'),
            'swift_campaign'                     => __('Yearly attestation campaign', 'grcmanager'),
            'training_min_respondents'           => __('Minimum number of respondents', 'grcmanager'),
            'vault_rotation_months'              => __('How often must shared passwords be changed?', 'grcmanager'),
            'document_download_log'              => __('Log the downloads of all documents', 'grcmanager'),
        ];
    }

    /** @return array<string, string> début du nom technique => module, du plus précis au plus court */
    private static function modules(): array
    {
        return [
            'codesecurity_forgejo' => 'Forgejo',
            'codesecurity_github'  => 'GitHub',
            'codesecurity_gitlab'  => 'GitLab',
            'codesecurity'         => CodeSecurity::getTypeName(),
            'endpoint_defender'    => 'Microsoft Defender',
            'endpoint_intune'      => 'Microsoft Intune',
            'endpoint'             => EndpointCompliance::getTypeName(),
            'vault_bitwarden'      => 'Bitwarden',
            'mfa_google'           => 'Google Workspace',
            'mfa_graph'            => 'Microsoft Entra ID',
            'mfa_okta'             => 'Okta',
            'backup_watch'         => __('Backup coverage: watched folder', 'grcmanager'),
            'configscan_watch'     => __('Configuration compliance: watched folder', 'grcmanager'),
            'attack_surface'       => ExternalAttackSurface::getTypeName(),
            'supplier_posture'     => SupplierPosture::getTypeName(),
            'service_status'       => ServiceStatus::getTypeName(),
            'trust_center'         => TrustCenter::getTypeName(),
            'crisis_alert'         => __('Crisis alert', 'grcmanager'),
            'policy_approval'      => __('Policy approval', 'grcmanager'),
            'virtualization'       => Virtualization::getTypeName(),
            'whistleblowing'       => __('Whistleblowing channel', 'grcmanager'),
            'endoflife'            => EndOfLife::getTypeName(),
            'uptimekuma'           => 'Uptime Kuma',
            'sentinelone'          => 'SentinelOne',
            'tenablesc'            => 'Tenable Security Center',
            'opmanager'            => 'OpManager',
            'librenms'             => 'LibreNMS',
            'centreon'             => 'Centreon',
            'trendv1'              => 'Trend Vision One',
            'proxmox'              => 'Proxmox VE',
            'vcenter'              => 'VMware vCenter',
            'channel'              => __('Team channel', 'grcmanager'),
            'zabbix'               => 'Zabbix',
            'sophos'               => 'Sophos Central',
            'falcon'               => 'CrowdStrike Falcon',
            'dtrack'               => 'Dependency-Track',
            'mantra'               => 'Mantra',
            'veeam'                => 'Veeam Backup & Replication',
            'hibp'                 => 'Have I Been Pwned',
            'eset'                 => 'ESET PROTECT',
            'prtg'                 => 'PRTG',
            'park'                 => ParkVulnerability::getTypeName(),
            'mcp'                  => __('MCP server', 'grcmanager'),
            'accreditation'          => __('Security accreditation', 'grcmanager'),
            'active_fleet'           => __('Active equipment', 'grcmanager'),
            'breach'                 => __('Data breach monitoring', 'grcmanager'),
            'xon'                    => 'XposedOrNot',
            'compliance'             => ComplianceAudit::getTypeName(),
            'continuity_plan'        => __('Continuity and recovery plans', 'grcmanager'),
            'document_download'      => __('Document downloads log', 'grcmanager'),
            'dpo'                    => __('Data protection officer (DPO)', 'grcmanager'),
            'system_manager'         => __('Management system manager', 'grcmanager'),
            'energy_baseline'        => __('Normalised energy baselines (ISO 50001)', 'grcmanager'),
            'evidence_source'        => __('Evidence: watched sources', 'grcmanager'),
            'financial_estimate'     => __('Financial estimate of the risks', 'grcmanager'),
            'isms_change'            => IsmsChange::getTypeName(),
            'isms_communication'     => __('Communication plan reminders', 'grcmanager'),
            'isms_resources'         => __('ISMS resources', 'grcmanager'),
            'isms_resource'          => __('ISMS resources', 'grcmanager'),
            'isms_scope'             => __('ISMS scope', 'grcmanager'),
            'license'                => __('Watched commercial publishers', 'grcmanager'),
            'logapi'                 => __(
                'Read the log platforms directly (Graylog, Elastic / OpenSearch, Splunk)',
                'grcmanager'
            ),
            'loss'                   => __('Loss history criteria', 'grcmanager'),
            'montecarlo'             => __('Monte Carlo simulation of the losses', 'grcmanager'),
            'nist80053'              => __('US frameworks: NIST SP 800-53 and CMMC', 'grcmanager'),
            'cmmc'                   => __('US frameworks: NIST SP 800-53 and CMMC', 'grcmanager'),
            'personnel_compliance'   => __('Personnel security compliance', 'grcmanager'),
            'project_security'       => __('Security in projects', 'grcmanager'),
            'readiness'              => __('Certification readiness', 'grcmanager'),
            'regulatory_watch'       => __('Regulatory watch', 'grcmanager'),
            'responsibility'         => ResponsibilityActivity::getTypeName(),
            'risk_rating_approval'   => __('Validation of rating changes', 'grcmanager'),
            'risk_residual_suggestion' => __('Suggested residual risk', 'grcmanager'),
            'risk_scoring'           => __('Rating methods', 'grcmanager'),
            'service_agreement'      => __('Service agreements: suggested values', 'grcmanager'),
            'service_assurance'      => __('Availability and capacity of the services', 'grcmanager'),
            'training_reminder'      => __('Training programmes: default reminders', 'grcmanager'),
        ];
    }

    /** @return array<string, string> fin du nom technique => ce qui est réglé */
    private static function parts(): array
    {
        $entity = _n('Entity', 'Entities', 1);
        $address = __('Address', 'grcmanager');

        return [
            'enabled'          => __('Enabled', 'grcmanager'),
            'auto_read'        => __('Automatic reading', 'grcmanager'),
            'schedule_enabled' => __('Automatic reading', 'grcmanager'),
            'url'              => $address,
            'server'           => $address,
            'public_url'       => $address,
            'email'            => _n('Email', 'Emails', 1),
            'entities_id'      => $entity,
            'entity'           => $entity,
            'schedule_entity'  => $entity,
            'region'           => __('Region', 'grcmanager'),
            'cloud'            => __('Region', 'grcmanager'),
            'timeout'          => __('Maximum wait (seconds)', 'grcmanager'),
            'client_id'        => __('Client ID', 'grcmanager'),
            'username'         => __('Login', 'grcmanager'),
            'user'             => __('Login', 'grcmanager'),
            'verify_tls'       => __('Certificate check', 'grcmanager'),
            'allow_http'       => __('Unencrypted connection allowed', 'grcmanager'),
            'checks'           => __('Data read', 'grcmanager'),
            'dir'              => __('Folder', 'grcmanager'),
            'source'           => __('Source', 'grcmanager'),
            'title'            => __('Title', 'grcmanager'),
            'digest_frequency' => __('Report frequency', 'grcmanager'),
            'warning_days'     => __('Warning (days before)', 'grcmanager'),
            'token_days'       => __('Validity of a link (days)', 'grcmanager'),
            'nms_type'         => __('NMS type', 'grcmanager'),
            'api_key'          => __('API key', 'grcmanager'),
            'api_token'        => __('API token', 'grcmanager'),
            'token'            => __('Token', 'grcmanager'),
            'token_id'         => __('Identifier', 'grcmanager'),
            'token_secret'     => __('Token', 'grcmanager'),
            'ticket_pending'   => __('Group tickets', 'grcmanager'),
            'client_secret'    => __('Client secret', 'grcmanager'),
            'secret'           => __('Client secret', 'grcmanager'),
            'access_key'       => __('Access key', 'grcmanager'),
            'secret_key'       => __('Secret key', 'grcmanager'),
            'tenant'           => __('Tenant (directory) ID or domain', 'grcmanager'),
            'upn_domains'      => __('Allowed UPN domains', 'grcmanager'),
            'domain'           => __('Okta domain', 'grcmanager'),
            'domains'          => __('Work email domains to monitor', 'grcmanager'),
            'admin'            => __('Administrator address', 'grcmanager'),
            'customer'         => __('Customer ID (optional)', 'grcmanager'),
            'account'          => __('Service account', 'grcmanager'),
            'key'              => __('JSON key of the service account', 'grcmanager'),
            'company_id'       => __('Company ID', 'grcmanager'),
            'labels'           => __('Security labels', 'grcmanager'),
            'status_pages'     => __('Public status pages (optional)', 'grcmanager'),
            'repositories'     => __('Repositories', 'grcmanager'),
            'api_version'      => __('REST API revision', 'grcmanager'),
            'bypass_proxy'     => __('Do not use the GLPI proxy', 'grcmanager'),
            'provider'         => __('Provider', 'grcmanager'),
            'is_recursive'     => __('Also its sub-entities', 'grcmanager'),
            'with_title'       => __('Add the title of the record to the message', 'grcmanager'),
            'settings'         => __('Settings', 'grcmanager'),
            'budget'           => __('Domains searched per run of the automatic task', 'grcmanager'),
            'libraries'        => __('Allowed SharePoint libraries', 'grcmanager'),
            'max_mb'           => __('Maximum file size (MB)', 'grcmanager'),
            'lookback_days'    => __('Period read (days)', 'grcmanager'),
            'reminder_days'    => __('Reminder (days before)', 'grcmanager'),
            'validity_months'  => __('Default validity (months)', 'grcmanager'),
            'users_id_authority' => __('Accreditation authority', 'grcmanager'),
            'authority_title'  => __('Accreditation authority: job title', 'grcmanager'),
            'include_unset'    => __('Also count equipment without status', 'grcmanager'),
            'states'           => __('Statuses counted', 'grcmanager'),
            'excluded_states'  => __('Excluded statuses', 'grcmanager'),
            'review_months'    => __('Review frequency (months)', 'grcmanager'),
            'prefill'          => __('Prefilled content', 'grcmanager'),
            'retention_days'   => __('Retention period (days)', 'grcmanager'),
            'excluded_users'   => __('Excluded accounts', 'grcmanager'),
            'groups_id'        => _n('Group', 'Groups', 1),
            'contact_note'     => __('Contact details to rework', 'grcmanager'),
            'min_r2'           => __('Lowest accepted R² (%)', 'grcmanager'),
            'currency'         => __('Currency', 'grcmanager'),
            'approvers'        => __('Approvers', 'grcmanager'),
            'groups'           => _n('Group', 'Groups', 2),
            'attachment_required' => __('Proof required', 'grcmanager'),
            'lead_days'        => __('Days of notice before the due date', 'grcmanager'),
            'start_month'      => __('First month of the budget year', 'grcmanager'),
            'working_days'     => __('Working days a year for one person', 'grcmanager'),
            'expiring_days'    => __('Warn before a license expires (days, 0 to turn off)', 'grcmanager'),
            'watch_publishers' => __('Watched publishers (one per line)', 'grcmanager'),
            'watch_ignored'    => __('Ignored software (part of the name, one per line)', 'grcmanager'),
            'expiry_alert_enabled' => __('Alert before a software license expires', 'grcmanager'),
            'impact_amount_bounds' => __('Economic impact criteria (largest loss)', 'grcmanager'),
            'probability_frequency_bounds' => __('Likelihood criteria (events per year)', 'grcmanager'),
            'iterations'       => __('Simulated years', 'grcmanager'),
            'seed'             => __('Seed of the random draws', 'grcmanager'),
            'baseline'         => __('Baseline', 'grcmanager'),
            'framework'        => __('Imported framework', 'grcmanager'),
            'level'            => __('Level required by your contracts', 'grcmanager'),
            'days'             => __('Deadline for newcomers (days)', 'grcmanager'),
            'weights'          => __('Weight of each criterion (0 = ignored)', 'grcmanager'),
            'types'            => __('Projects to qualify', 'grcmanager'),
            'questions'        => __('Questions', 'grcmanager'),
            'requirements'     => __('Requirements', 'grcmanager'),
            'offered_activities' => __('Activities', 'grcmanager'),
            'delay'            => __('Deadline (days)', 'grcmanager'),
            'auto'             => __('Automatic', 'grcmanager'),
            'sources'          => __('Sources', 'grcmanager'),
            'keywords'         => __('Keywords (one per line)', 'grcmanager'),
            'max_steps'        => __('Maximum reduction of the probability (levels)', 'grcmanager'),
            'mapping'          => __('Levels', 'grcmanager'),
            'methods'          => __('Methods', 'grcmanager'),
            'quorum'           => __('Default approval rule', 'grcmanager'),
            'report_months'    => __('A report every (months)', 'grcmanager'),
            'target_rate'      => __('Tickets in time (%)', 'grcmanager'),
            'target'           => __('Target proposed for a new service (%)', 'grcmanager'),
            'count'            => __('Number of reminders', 'grcmanager'),
            'delay_days'       => __('Days between two reminders', 'grcmanager'),
            'auto_operational' => __('Automatic return to operational', 'grcmanager'),
            'back_message'     => __('Message when a service is back to operational', 'grcmanager'),
            'processes'        => __('Services shown', 'grcmanager'),
            'subscriptions'    => __('Subscriptions', 'grcmanager'),
            'intro'            => __('Text shown at the top of the public page (optional)', 'grcmanager'),
            'scope'            => __('Data exposed', 'grcmanager'),
            'rate_limit'       => __('Calls allowed per minute and per token', 'grcmanager'),
            'person_names'     => __('Give the names of people (owners, auditors, managers)', 'grcmanager'),
            'target_date'      => __('Target date of the certification audit', 'grcmanager'),
            'certified_date'   => __('Certification date', 'grcmanager'),
            'coverage_target'  => __('Coverage target (%)', 'grcmanager'),
            'training_target'  => __('Training target (%)', 'grcmanager'),
            'alert_days'       => __('Alert (days)', 'grcmanager'),
            'owner'            => __('Owner', 'grcmanager'),
            'digest_min_cvss'  => __('Include vulnerabilities from CVSS', 'grcmanager'),
            'sla_context'      => __('Adjust the level to the context of the machines', 'grcmanager'),
            'ticket_cvss'      => __('Ticket: CVSS of at least', 'grcmanager'),
            'ticket_epss'      => __('Ticket: EPSS of at least', 'grcmanager'),
            'ticket_grouping'  => __('Group tickets', 'grcmanager'),
            'ticket_kev'       => __('Actively exploited vulnerability (CISA KEV catalog)', 'grcmanager'),
            'ticket_max_items' => __('Machines linked to a ticket, at most', 'grcmanager'),
            'tickets_enabled'  => __(
                'Automatically create a ticket for each vulnerability above a threshold',
                'grcmanager'
            ),
            'update_delay_days' => __('Deployment delay (days)', 'grcmanager'),
            'vendor_versions'  => __(
                'Compare Chrome and Edge with the versions published by Google and Microsoft',
                'grcmanager'
            ),
            'distro_fixes'     => __('Take the Debian and Ubuntu security fixes into account', 'grcmanager'),
            'cna_records'      => __(
                'Use the CVE records when NVD does not describe the affected versions',
                'grcmanager'
            ),
            'park_vulnerabilities' => __('Add to the fleet vulnerability tracking', 'grcmanager'),
            'password'         => __('Password'),
        ];
    }
}
