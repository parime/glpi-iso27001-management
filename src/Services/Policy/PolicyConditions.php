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

namespace GlpiPlugin\Grcmanager\Services\Policy;

use Entity;
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\ExternalAttackSurface;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig;
use GlpiPlugin\Grcmanager\Services\Access\GoogleMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\OktaMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\PrivilegedVaultConfig;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig;
use GlpiPlugin\Grcmanager\Services\Breach\BreachMonitorConfig;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Incident\CraReportingConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConfig;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\UptimeKumaConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalSettings;
use GlpiPlugin\Grcmanager\Services\Training\MantraConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConfig;
use GlpiPlugin\Grcmanager\ServiceStatus;
use GlpiPlugin\Grcmanager\SupplierPosture;
use GlpiPlugin\Grcmanager\TrustCenter;
use Session;
use Throwable;

/**
 * Issue #882 : liste fermée des conditions d'un bloc de politique et leur état actuel. Les
 * référentiels sont ceux de la configuration (onglet Référentiels, intégrés et personnalisés) ; les
 * connecteurs sont ceux de l'onglet Connecteurs, « configurés » quand leur adresse et leur secret
 * sont enregistrés (même test que leur bloc de configuration). Aucun réglage nouveau.
 *
 * Issue #1429 : modules de GRC activables (liste fermée, même test que leur bloc de configuration) et
 * entités (« entity:12 » l'entité seule, « entity_tree:12 » avec ses sous-entités). Une condition
 * d'entité se résout selon une entité de contexte : celle du lecteur pour le texte qu'il lit, celle
 * choisie dans l'aperçu ; sans entité de contexte, ses repères restent en attente dans le texte rendu
 * (texte figé à l'approbation, PDF de la demande, où le paragraphe est signalé comme réservé).
 *
 * NOTE : dépend de la configuration de GLPI (hors phpstan, comme FrameworkConfig) ; le rendu est
 * testé dans PolicyConditionalText.
 */
final class PolicyConditions
{
    /** @var array<string, bool>|null état lu une fois par requête */
    private static ?array $state = null;

    /**
     * Connecteurs proposés : clé => nom du produit (nom propre, non traduit).
     *
     * @return array<string, string>
     */
    public static function connectorLabels(): array
    {
        return [
            'entra_id'         => 'Microsoft Entra ID',
            'google_workspace' => 'Google Workspace',
            'okta'             => 'Okta',
            'bitwarden'        => 'Bitwarden',
            'veeam'            => 'Veeam Backup & Replication',
            'code_hosting'     => 'GitHub / GitLab / Forgejo',
            'sentinelone'      => 'SentinelOne',
            'log_platform'     => 'Graylog / Elastic / Splunk',
            'monitoring'       => 'Zabbix / LibreNMS / PRTG / OpManager / Centreon',
            'uptime_kuma'      => 'Uptime Kuma',
            'mantra'           => 'Mantra',
            'virtualization'   => 'VMware vCenter / Proxmox VE',
        ];
    }

    /**
     * Issue #1429 : modules activables proposés : clé => libellé (celui de leur réglage).
     *
     * @return array<string, string>
     */
    public static function moduleLabels(): array
    {
        return [
            'policy_approval'   => __('Policy approval', 'grcmanager'),
            'rating_validation' => __('Rating validation', 'grcmanager'),
            'trust_center'      => __('Trust center', 'grcmanager'),
            'supplier_posture'  => __('External posture of suppliers', 'grcmanager'),
            'service_status'    => __('Service status', 'grcmanager'),
            'attack_surface'    => __('External attack surface', 'grcmanager'),
            'breach_exposure'   => __('Data breach exposure', 'grcmanager'),
            'cra_reporting'     => __('CRA reporting', 'grcmanager'),
            'ai_systems'        => __('AI systems', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, callable(): bool>
     */
    private static function moduleChecks(): array
    {
        return [
            'policy_approval'   => static fn (): bool => PolicyApprovalConfig::isEnabled(),
            'rating_validation' => static fn (): bool => RatingApprovalSettings::isEnabled(),
            'trust_center'      => static fn (): bool => TrustCenter::isEnabled(),
            'supplier_posture'  => static fn (): bool => SupplierPosture::isEnabled(),
            'service_status'    => static fn (): bool => ServiceStatus::isEnabled(),
            'attack_surface'    => static fn (): bool => ExternalAttackSurface::isEnabled(),
            'breach_exposure'   => static fn (): bool => BreachMonitorConfig::isEnabled(),
            'cra_reporting'     => static fn (): bool => CraReportingConfig::isEnabled(),
            'ai_systems'        => static fn (): bool => AiSystem::isModuleEnabled(),
        ];
    }

    /**
     * Issue #1429 : entités proposées dans l'éditeur et l'aperçu : celles de la session, par nom
     * complet.
     *
     * @return array<int, string>
     */
    public static function entityChoices(): array
    {
        global $DB;

        $active = array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? []));
        if ($active === []) {
            return [];
        }
        $choices = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'completename'],
                'FROM'   => Entity::getTable(),
                'WHERE'  => ['id' => $active],
                'ORDER'  => ['completename'],
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row['completename'];
        }

        return $choices;
    }

    /** Issue #1429 : l'entité de contexte demandée est-elle une entité de la session ? */
    public static function canUseEntity(int $entityId): bool
    {
        return $entityId >= 0 && Session::haveAccessToEntity($entityId);
    }

    /**
     * @return array<string, callable(): bool>
     */
    private static function connectorChecks(): array
    {
        return [
            'entra_id'         => static fn (): bool => EntraGraphConfig::isConfigured(),
            'google_workspace' => static fn (): bool => GoogleMfaConfig::isConfigured(),
            'okta'             => static fn (): bool => OktaMfaConfig::isConfigured(),
            'bitwarden'        => static fn (): bool => PrivilegedVaultConfig::isConfigured(),
            'veeam'            => static fn (): bool => VeeamConfig::isConfigured(),
            'code_hosting'     => static fn (): bool => CodeSecurityConfig::isConfigured(),
            'sentinelone'      => static fn (): bool => SentinelOneConfig::isConfigured(),
            'log_platform'     => static fn (): bool => LogApiConfig::configured() !== [],
            'monitoring'       => static fn (): bool => ZabbixConfig::isConfigured(),
            'uptime_kuma'      => static fn (): bool => UptimeKumaConfig::isConfigured(),
            'mantra'           => static fn (): bool => MantraConfig::isConfigured(),
            'virtualization'   => static fn (): bool => VirtualizationConfig::configuredSources() !== [],
        ];
    }

    /**
     * Conditions proposées dans l'éditeur, par type : identifiant (« framework:nis2 ») => libellé.
     *
     * @return array<string, array<string, string>>
     */
    public static function choices(): array
    {
        $choices = [
            PolicyConditionalText::TYPE_FRAMEWORK => [],
            PolicyConditionalText::TYPE_CONNECTOR => [],
            PolicyConditionalText::TYPE_MODULE    => [],
        ];
        foreach (FrameworkConfig::frameworks() as $key => $label) {
            $choices[PolicyConditionalText::TYPE_FRAMEWORK][
                PolicyConditionalText::conditionId(PolicyConditionalText::TYPE_FRAMEWORK, (string) $key)
            ] = $label;
        }
        foreach (self::connectorLabels() as $key => $label) {
            $choices[PolicyConditionalText::TYPE_CONNECTOR][
                PolicyConditionalText::conditionId(PolicyConditionalText::TYPE_CONNECTOR, $key)
            ] = $label;
        }
        foreach (self::moduleLabels() as $key => $label) {
            $choices[PolicyConditionalText::TYPE_MODULE][
                PolicyConditionalText::conditionId(PolicyConditionalText::TYPE_MODULE, $key)
            ] = $label;
        }

        return $choices;
    }

    /** Libellé d'une condition, sa clé brute si elle est inconnue. */
    public static function label(string $type, string $key): string
    {
        if (in_array($type, PolicyConditionalText::ENTITY_TYPES, true)) {
            $entity = new Entity();
            $name = ctype_digit($key) && $entity->getFromDB((int) $key)
                ? (string) $entity->fields['completename']
                : $key;

            return $type === PolicyConditionalText::TYPE_ENTITY_TREE
                ? sprintf(__('%s and its sub-entities', 'grcmanager'), $name)
                : $name;
        }

        return self::choices()[$type][PolicyConditionalText::conditionId($type, $key)] ?? $key;
    }

    /**
     * État actuel : identifiant => vrai (référentiel activé, connecteur configuré) ou faux.
     *
     * @return array<string, bool>
     */
    public static function state(): array
    {
        if (self::$state !== null) {
            return self::$state;
        }
        $state = [];
        $enabled = FrameworkConfig::enabled();
        foreach (FrameworkConfig::keys() as $key) {
            $state[PolicyConditionalText::conditionId(PolicyConditionalText::TYPE_FRAMEWORK, $key)]
                = in_array($key, $enabled, true);
        }
        foreach (self::connectorChecks() as $key => $check) {
            try {
                $configured = $check();
            } catch (Throwable) {
                // Réglage illisible : le connecteur n'est pas considéré comme configuré.
                $configured = false;
            }
            $state[PolicyConditionalText::conditionId(PolicyConditionalText::TYPE_CONNECTOR, $key)] = $configured;
        }
        foreach (self::moduleChecks() as $key => $check) {
            try {
                $enabledModule = $check();
            } catch (Throwable) {
                $enabledModule = false;
            }
            $state[PolicyConditionalText::conditionId(PolicyConditionalText::TYPE_MODULE, $key)] = $enabledModule;
        }

        return self::$state = $state;
    }

    /**
     * Issue #1429 : état complété des conditions d'entité citées par le texte, pour une entité de
     * contexte. Une entité qui n'existe plus reste absente de l'état : son bloc est inconnu.
     *
     * @return array<string, bool>
     */
    public static function stateFor(string $text, int $entityId): array
    {
        $state = self::state();
        foreach (PolicyConditionalText::conditions($text) as $id) {
            [$type, $key] = explode(':', $id, 2);
            if (!in_array($type, PolicyConditionalText::ENTITY_TYPES, true) || !ctype_digit($key)) {
                continue;
            }
            $target = (int) $key;
            if (!(new Entity())->getFromDB($target)) {
                continue;
            }
            $state[$id] = $type === PolicyConditionalText::TYPE_ENTITY
                ? $entityId === $target
                : in_array($entityId, array_map('intval', getSonsOf(Entity::getTable(), $target)), true);
        }

        return $state;
    }

    /** Relit l'état à la prochaine demande (tests, enregistrement d'un réglage). */
    public static function reset(): void
    {
        self::$state = null;
    }

    /**
     * Texte rendu selon l'état actuel. Sans entité de contexte, les blocs d'entité restent en attente
     * (repères gardés) ; avec, ils sont résolus.
     */
    public static function renderText(string $text, ?int $entityId = null): string
    {
        if (!PolicyConditionalText::hasMarkers($text)) {
            return $text;
        }

        return $entityId === null
            ? PolicyConditionalText::renderText($text, self::state(), PolicyConditionalText::ENTITY_TYPES)
            : PolicyConditionalText::renderText($text, self::stateFor($text, $entityId));
    }

    /**
     * Aperçu pour l'auteur : blocs avec leur libellé et leur raison, erreurs, texte rendu, nombre de
     * blocs masqués. Sans entité de contexte, les blocs d'entité sont en attente.
     *
     * @return array{text: string, blocks: list<array<string, mixed>>,
     *     errors: list<array{error: string, line: int}>, hidden: int}
     */
    public static function preview(string $text, ?int $entityId = null): array
    {
        $result = $entityId === null
            ? PolicyConditionalText::render($text, self::state(), PolicyConditionalText::ENTITY_TYPES)
            : PolicyConditionalText::render($text, self::stateFor($text, $entityId));
        $hidden = PolicyConditionalText::hiddenCount($result['blocks']);
        foreach ($result['blocks'] as &$block) {
            $block['label'] = self::label($block['type'], $block['key']);
        }
        unset($block);

        return $result + ['hidden' => $hidden];
    }

    /**
     * Issue #1429 : texte rendu dont les blocs d'entité sont en attente, prêt pour un document lu par
     * les approbateurs : chaque paragraphe réservé à une entité est encadré par son libellé.
     *
     * @return list<array{kind: string, text?: string, label?: string, negated?: bool}>
     */
    public static function documentLines(string $renderedText): array
    {
        $lines = [];
        foreach (PolicyConditionalText::lines($renderedText) as $line) {
            if ($line['kind'] === 'open') {
                $line['label'] = self::label($line['type'], $line['key']);
            }
            $lines[] = $line;
        }

        return $lines;
    }
}
