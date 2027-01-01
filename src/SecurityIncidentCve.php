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

namespace GlpiPlugin\Grcmanager;

use CommonGLPI;
use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\SecurityIncidentCveBase;
use GlpiPlugin\Grcmanager\Services\Cve\InventoryCveMatcher;
use GlpiPlugin\Grcmanager\Services\Cve\NvdConfig;
use GlpiPlugin\Grcmanager\Services\Cve\NvdCveEnrichmentService;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilityRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;
use Html;
use ITILFollowup;
use PluginGrcmanagerSecurityIncident;
use Session;

/**
 * One CVE reference associated to a PluginGrcmanagerSecurityIncident: several per
 * incident, native reference feature ported from the sibling plugin `glpi-vulnerability-manager`'s
 * own `cve_id varchar(20)` column precedent (see this plugin's own project plan). Deliberately a
 * standalone plugin table, no dependency on `glpi-vulnerability-manager` itself (that plugin is
 * being retired).
 *
 * Uses `PluginGrcmanagerSecurityIncident`'s own right rather than a dedicated one: a CVE
 * reference has no meaningful access boundary of its own, separate from the incident it documents.
 *
 * Optional NVD enrichment (score, severity, description, patch links: see
 * GlpiPlugin\Grcmanager\Services\Cve\NvdCveEnrichmentService, front/config.php) is triggered right
 * after a successful add via post_addItem(), the standard CommonDBTM lifecycle hook, so every add
 * path (single identifier, or the multi-line textarea in front/securityincidentcve.form.php) gets
 * it for free rather than each caller remembering to trigger it itself.
 */
class SecurityIncidentCve extends SecurityIncidentCveBase
{
    public const RIGHTNAME = 'plugin_grcmanager_securityincident';

    // Same literal as PluginGrcmanagerSecurityIncident::$rightname: a static property of
    // another class cannot be used as a property default value (not a constant expression), so
    public static function getTypeName($nb = 0)
    {
        return _n('CVE reference', 'CVE references', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-bug';
    }

    /**
     * Best-effort synchronous enrichment right after a successful add: a single lightweight NVD
     * call, same cost as PluginVersion's own inline HTTP call elsewhere in this plugin. A
     * network failure here is captured as `fetch_status = 'error'` by
     * NvdCveEnrichmentService::fetchForCve() itself (never an exception), so it can never abort or
     * roll back the CVE reference that was just successfully added; the daily Cron
     * (cronRefreshNvdData() below) catches it up later.
     */
    public function post_addItem()
    {
        parent::post_addItem();

        if (NvdConfig::load()['enable_nvd_enrichment']) {
            NvdCveEnrichmentService::fetchForCve($this->fields['cve_id']);
        }
    }

    /**
     * @param string $name
     * @return array{description?: string}
     */
    public static function cronInfo($name): array
    {
        return $name === 'refreshnvddata'
            ? ['description' => __('Updates the CVE data of the security incidents from the NVD', 'grcmanager')]
            : [];
    }

    /**
     * Cron entry point (registered in src/Install/Installer.php) : rattrape les CVE jamais
     * enrichies avec succès et rafraîchit celles dont la donnée commence à dater : voir
     * NvdCveEnrichmentService::refreshDue(). No-op explicite (retourne 0 sans requête réseau) si
     * l'enrichissement est désactivé, plutôt que de laisser le Cron tourner pour rien.
     */
    public static function cronRefreshNvdData(CronTask $task): int
    {
        if (!NvdConfig::load()['enable_nvd_enrichment']) {
            return 0;
        }

        global $DB;

        $trackedCveIds = [];
        foreach ($DB->request(['SELECT' => ['cve_id'], 'FROM' => self::getTable(), 'DISTINCT' => true]) as $row) {
            $trackedCveIds[] = $row['cve_id'];
        }

        $refreshed = NvdCveEnrichmentService::refreshDue($trackedCveIds);
        $task->addVolume($refreshed);
        $task->log(sprintf(
            __('%1$d CVE(s) refreshed from the NVD out of %2$d tracked.', 'grcmanager'),
            $refreshed,
            count($trackedCveIds)
        ));

        return $refreshed > 0 ? 1 : 0;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!($item instanceof PluginGrcmanagerSecurityIncident) || !PluginGrcmanagerSecurityIncident::canView()) {
            return '';
        }

        $count = $item->isNewID($item->getID()) ? 0 : countElementsInTable(
            self::getTable(),
            ['plugin_grcmanager_securityincidents_id' => $item->getID()]
        );

        return self::createTabEntry(_n('CVE', 'CVEs', $count, 'grcmanager'), $count, $item::class);
    }

    /**
     * Issue #172 : suivi privé sur les incidents ouverts dont une CVE devient activement exploitée
     * (catalogue CISA KEV) ou dont la probabilité d'exploitation (EPSS) grimpe. La priorité de
     * l'incident n'est jamais modifiée : l'équipe décide.
     *
     * @return int Suivis ajoutés.
     */
    public static function alertExploitation(): int
    {
        global $DB;

        $table = self::getTable();
        $incidents = PluginGrcmanagerSecurityIncident::getTable();
        $rows = iterator_to_array($DB->request([
            'SELECT'     => [
                "$table.id", "$table.cve_id", "$table.epss_alerted", "$table.kev_alerted",
                "$table.plugin_grcmanager_securityincidents_id",
            ],
            'FROM'       => $table,
            'INNER JOIN' => [
                $incidents => ['FKEY' => [$table => 'plugin_grcmanager_securityincidents_id', $incidents => 'id']],
            ],
            'WHERE'      => [
                "$incidents.is_deleted" => 0,
                'NOT'                   => ["$incidents.status" => array_merge(
                    PluginGrcmanagerSecurityIncident::getSolvedStatusArray(),
                    PluginGrcmanagerSecurityIncident::getClosedStatusArray()
                )],
            ],
        ]), false);
        $signals = ParkVulnerabilitySync::signalsFor(array_values(array_unique(array_column($rows, 'cve_id'))));
        $added = 0;
        foreach ($rows as $row) {
            $signal = $signals[(string) $row['cve_id']] ?? null;
            if ($signal === null) {
                continue;
            }
            $alerts = ParkVulnerabilityRules::exploitationAlerts(
                $signal['epss'],
                (int) $row['epss_alerted'],
                $signal['is_kev'],
                (bool) $row['kev_alerted']
            );
            if ($alerts === []) {
                continue;
            }
            $lines = [];
            if (in_array('kev', $alerts, true)) {
                $lines[] = sprintf(
                    __('%s is listed in the CISA KEV catalog: it is actively exploited.', 'grcmanager'),
                    $row['cve_id']
                ) . ($signal['kev_due'] !== '' ? ' ' . sprintf(
                    __('Remediation due date set by CISA: %s.', 'grcmanager'),
                    Html::convDate($signal['kev_due'])
                ) : '');
            }
            if (in_array('epss', $alerts, true)) {
                $lines[] = sprintf(
                    __('Probability of exploitation of %1$s within 30 days (FIRST EPSS): %2$d %%.', 'grcmanager'),
                    $row['cve_id'],
                    (int) round((float) $signal['epss'] * 100)
                );
            }
            $lines[] = __('Review the incident priority: it is not changed automatically.', 'grcmanager');
            $added += (new ITILFollowup())->add([
                'itemtype'   => PluginGrcmanagerSecurityIncident::class,
                'items_id'   => (int) $row['plugin_grcmanager_securityincidents_id'],
                'is_private' => 1,
                'content'    => TemplateRenderer::getInstance()->render(
                    '@grcmanager/incident_exploitation_followup.html.twig',
                    ['lines' => $lines]
                ),
            ]) ? 1 : 0;
            $DB->update($table, [
                'epss_alerted' => in_array('epss', $alerts, true)
                    ? (int) round((float) $signal['epss'] * 100) : (int) $row['epss_alerted'],
                'kev_alerted'  => (int) ($signal['is_kev'] || (bool) $row['kev_alerted']),
            ], ['id' => (int) $row['id']]);
        }

        return $added;
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!($item instanceof PluginGrcmanagerSecurityIncident)) {
            return false;
        }

        $cves = [];
        $enrichmentByCveId = [];
        $matchedAssetsByCveId = [];
        if (!$item->isNewID($item->getID())) {
            $cve = new self();
            $cves = $cve->find(['plugin_grcmanager_securityincidents_id' => $item->getID()], ['cve_id ASC']);

            foreach ($cves as $row) {
                $enrichment = NvdCveEnrichmentService::getForCve($row['cve_id']);
                $enrichmentByCveId[$row['cve_id']] = $enrichment;

                if ($enrichment !== null && count($enrichment['affected_cpes']) > 0) {
                    $matchedAssetsByCveId[$row['cve_id']] =
                        InventoryCveMatcher::findMatchingAssets($enrichment['affected_cpes']);
                }
            }
        }

        $nvdConfig = NvdConfig::load();

        TemplateRenderer::getInstance()->display('@grcmanager/tabs/cve.html.twig', [
           // Issue #163 : plan d'action déjà ouvert pour chaque CVE, ou bouton pour le proposer.
           'capa_by_cve_id'    => array_combine(
               array_column($cves, 'cve_id'),
               array_map(
                   static fn (array $row): int => Nonconformity::findForIncidentCve(
                       (int) $item->getID(),
                       (string) $row['cve_id']
                   ),
                   array_values($cves)
               )
           ) ?: [],
           'can_capa'          => Nonconformity::canCreate(),
           'capa_url'          => Nonconformity::getFormURL(),
           // Issue #172 : badges KEV et EPSS, mis à jour par la tâche des vulnérabilités du parc.
           'signals_by_cve_id' => ParkVulnerabilitySync::signalsFor(array_values(array_column($cves, 'cve_id'))),
           'epss_priority'     => ParkVulnerabilityRules::PRIORITY_EPSS,
           'item' => $item,
           'cves' => $cves,
           'can_edit' => $item->can($item->getID(), UPDATE),
           'nvd_enrichment_enabled' => $nvdConfig['enable_nvd_enrichment'],
           'cvss_alert_threshold'   => $nvdConfig['cvss_alert_threshold'],
           'enrichment_by_cve_id'   => $enrichmentByCveId,
           'matched_assets_by_cve_id' => $matchedAssetsByCveId,
        ]);

        return true;
    }

    /**
     * Same "trust nothing free-text beyond a shape check" reasoning as every sibling plugin in
     * this author's own ecosystem: a CVE ID has a fixed, well-known shape (`CVE-YYYY-NNNN...`),
     * reject anything else rather than storing an arbitrary string under a field whose whole
     * purpose is cross-referencing a real, externally-verifiable identifier.
     */
    public function prepareInputForAdd($input)
    {
        // Revue de sécurité 2.11.0 : avant toute autre vérification (le message « déjà
        // référencée » révélerait les CVE d'un incident d'une autre entité).
        if (!self::canEditIncident((int) ($input['plugin_grcmanager_securityincidents_id'] ?? 0))) {
            return false;
        }
        $input = $this->prepareInput($input);

        if ($input === false) {
            return false;
        }

        // `UNIQUE(plugin_grcmanager_securityincidents_id, cve_id)` in the database: without this
        // check, re-submitting an already-linked CVE (e.g. the multi-line textarea re-processing
        // an identifier already added earlier) reaches CommonDBTM::add()'s raw INSERT and surfaces
        // as an uncaught RuntimeException (HTTP 500, confirmed live against a real GLPI instance)
        // instead of a normal validation message.
        $alreadyLinked = countElementsInTable(self::getTable(), [
            'plugin_grcmanager_securityincidents_id' => $input['plugin_grcmanager_securityincidents_id'] ?? 0,
            'cve_id' => $input['cve_id'],
        ]) > 0;

        if ($alreadyLinked) {
            Session::addMessageAfterRedirect(
                sprintf(__('%s is already referenced on this incident.', 'grcmanager'), htmlescape($input['cve_id'])),
                false,
                ERROR
            );

            return false;
        }

        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        // L'incident d'une référence ne change jamais.
        unset($input['plugin_grcmanager_securityincidents_id']);

        return $this->prepareInput($input);
    }

    /**
     * Revue de sécurité 2.11.0 : la table n'a pas d'entité, et le droit des incidents seul ne dit
     * rien de l'incident visé. Ajouter, retirer ou rafraîchir une référence exige de pouvoir
     * modifier son incident (entité, et acteur pour un droit « mes incidents »).
     */
    public static function canEditIncident(int $incidentsId): bool
    {
        $incident = new PluginGrcmanagerSecurityIncident();

        return $incidentsId > 0 && $incident->can($incidentsId, UPDATE);
    }

    public function canViewItem(): bool
    {
        $incident = new PluginGrcmanagerSecurityIncident();

        return $incident->can((int) ($this->fields['plugin_grcmanager_securityincidents_id'] ?? 0), READ);
    }

    public function canCreateItem(): bool
    {
        return self::canEditIncident((int) ($this->input['plugin_grcmanager_securityincidents_id'] ?? 0));
    }

    public function canUpdateItem(): bool
    {
        return self::canEditIncident((int) ($this->fields['plugin_grcmanager_securityincidents_id'] ?? 0));
    }

    public function canPurgeItem(): bool
    {
        return $this->canUpdateItem();
    }

    /**
     * Splits a textarea's raw content (one identifier per line, and/or comma-separated) into a
     * deduplicated list of uppercased candidate identifiers: shape validation of each one still
     * happens per-row in `prepareInput()` when it's actually added, this only tokenizes the input.
     *
     * @return list<string>
     */
    public static function splitIdentifiers(string $raw): array
    {
        $tokens = preg_split('/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_map('strtoupper', $tokens)));
    }

    /**
     * @return array<string, mixed>|false
     */
    private function prepareInput(array $input)
    {
        if (isset($input['cve_id'])) {
            $cveId = strtoupper(trim((string) $input['cve_id']));
            if (!preg_match('/^CVE-\d{4}-\d{4,}$/', $cveId)) {
                Session::addMessageAfterRedirect(
                    sprintf(
                        __('"%s" is not a valid CVE identifier (expected format: CVE-YYYY-NNNN).', 'grcmanager'),
                        // Message affiché sans échappement par GLPI : la saisie refusée est échappée.
                        htmlescape((string) $input['cve_id'])
                    ),
                    false,
                    ERROR
                );

                return false;
            }
            $input['cve_id'] = $cveId;
        }

        return $input;
    }
}
