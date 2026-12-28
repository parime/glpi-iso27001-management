<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\RegulatoryFeedItemBase;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Install\RegulatoryWatchTables;
use GlpiPlugin\Grcmanager\Services\Cve\SafeUrl;
use GlpiPlugin\Grcmanager\Services\Regulatory\RegulatoryFeedRules as Rules;
use GlpiPlugin\Grcmanager\Services\Regulatory\RegulatoryWatchConfig;
use Html;
use Session;

/**
 * Issue #1869 : éléments lus dans les sources publiques de la veille réglementaire, en attente de tri
 * sur la page du registre. Une personne suit un élément (il devient une évolution à qualifier, dans son
 * entité) ou l'écarte ; rien n'entre seul dans le registre. Un élément écarté peut être repris.
 *
 * La lecture est une tâche automatique, en sortie seulement, par Compat\Http (proxy de GLPI, https,
 * adresses internes refusées, délai court) ; elle ne lit rien tant qu'aucune source n'est cochée dans la
 * configuration. Ces informations sont publiques et communes à toutes les entités : il faut le droit de
 * la rubrique, sans limite d'entité.
 */
class RegulatoryFeedItem extends RegulatoryFeedItemBase
{
    public const RIGHTNAME = SectionRights::REGULATION;

    public const CRON_NAME = 'Regulatoryfeed';

    public const STATUS_NEW = 'new';
    public const STATUS_DISMISSED = 'dismissed';
    public const STATUS_FOLLOWED = 'followed';

    /** Secondes laissées à chaque source. */
    private const TIMEOUT = 10;

    /** Un élément non suivi quitte la liste ce nombre de jours après sa dernière présence dans le flux. */
    private const KEEP_DAYS = 180;

    private const DISPLAY_LIMIT = 50;

    public static function getTable($classname = null)
    {
        return RegulatoryWatchTables::FEED_ITEMS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Publication to sort', 'Publications to sort', $nb, 'grcmanager');
    }

    // ------------------------------------------------------------------
    // Tâche automatique
    // ------------------------------------------------------------------

    /** @return array{description: string} */
    public static function cronInfo($name): array
    {
        return [
            'description' => __(
                'Reads the public sources ticked for the regulatory watch (none by default)',
                'grcmanager'
            ),
        ];
    }

    public static function cronRegulatoryfeed(CronTask $task): int
    {
        $sources = RegulatoryWatchConfig::sources();
        if ($sources === []) {
            return 0;
        }
        $new = 0;
        foreach ($sources as $source) {
            $new += self::readSource($source);
        }
        self::purgeOld(date('Y-m-d'));
        $task->addVolume($new);

        return 1;
    }

    /**
     * Lit une source cochée et enregistre ses nouveaux éléments ; renvoie leur nombre.
     *
     * @param (callable(string, ?string): string)|null $fetch transport de test (adresse, erreur par référence)
     */
    public static function readSource(string $source, ?callable $fetch = null): int
    {
        $definition = Rules::SOURCES[$source] ?? null;
        if ($definition === null) {
            return 0;
        }
        $error = null;
        if ($fetch !== null) {
            $xml = $fetch($definition['url'], $error);
        } else {
            $headers = ['Accept' => 'application/rss+xml, application/xml;q=0.9'];
            $xml = Http::send('GET', $definition['url'], $headers, $error, self::TIMEOUT)['body'];
        }
        $items = $error === null ? Rules::parse($xml, $source, RegulatoryWatchConfig::keywords(), $error) : [];
        if ($error !== null) {
            RegulatoryWatchConfig::saveState($source, false, 0, $error);

            return 0;
        }
        $new = self::store($source, $items);
        RegulatoryWatchConfig::saveState($source, true, $new, '');

        return $new;
    }

    /** @param list<array{hash: string, title: string, link: string, summary: string, published: string|null}> $items */
    private static function store(string $source, array $items): int
    {
        global $DB;

        $new = 0;
        foreach ($items as $item) {
            $known = $DB->request([
                'SELECT' => ['id'], 'FROM' => self::getTable(), 'WHERE' => ['hash' => $item['hash']],
            ])->current();
            if ($known !== null) {
                $DB->update(self::getTable(), ['last_seen' => date('Y-m-d')], ['id' => (int) $known['id']]);
                continue;
            }
            $DB->insert(self::getTable(), [
                'source'        => $source,
                'hash'          => $item['hash'],
                'name'          => $item['title'],
                'link'          => $item['link'],
                'summary'       => $item['summary'],
                'published'     => $item['published'],
                'last_seen'     => date('Y-m-d'),
                'status'        => self::STATUS_NEW,
                'date_creation' => date('Y-m-d H:i:s'),
            ]);
            $new++;
        }

        return $new;
    }

    /** Éléments jamais suivis et disparus du flux depuis longtemps : la liste de tri reste courte. */
    public static function purgeOld(string $today): void
    {
        global $DB;

        $limit = (new \DateTimeImmutable($today))->modify('-' . self::KEEP_DAYS . ' days')->format('Y-m-d');
        $DB->delete(self::getTable(), [
            'status'    => [self::STATUS_NEW, self::STATUS_DISMISSED],
            'last_seen' => ['<', $limit],
        ]);
    }

    // ------------------------------------------------------------------
    // Tri par une personne
    // ------------------------------------------------------------------

    /**
     * Suit l'élément : crée l'évolution à qualifier dans l'entité active, au nom de la personne. Un
     * élément déjà suivi mène à son évolution si la session peut la lire. Le résumé du flux n'est pas
     * recopié : c'est à la personne de rédiger le sien. Renvoie l'évolution, 0 en cas de refus.
     */
    public function follow(): int
    {
        $existing = (int) $this->fields['plugin_grcmanager_regulatorychanges_id'];
        if (FormPreset::readableId(RegulatoryChange::class, $existing) > 0) {
            return $existing;
        }
        $source = (string) $this->fields['source'];
        $change = new RegulatoryChange();
        $id = (int) $change->add([
            'name'             => (string) $this->fields['name'],
            'authority'        => Rules::SOURCES[$source]['label'] ?? '',
            'url'              => (string) $this->fields['link'],
            'date_publication' => $this->fields['published'],
            'users_id'         => (int) Session::getLoginUserID(),
            'entities_id'      => EntityPerimeter::activeEntity(),
            'origin'           => $source,
        ]);
        if ($id > 0) {
            $this->sort(self::STATUS_FOLLOWED, $id);
        }

        return $id;
    }

    /** Écarte l'élément, ou le remet à trier ($dismissed faux) ; un élément suivi ne change pas. */
    public function dismiss(bool $dismissed): bool
    {
        if ((string) $this->fields['status'] === self::STATUS_FOLLOWED) {
            return false;
        }

        return $this->sort($dismissed ? self::STATUS_DISMISSED : self::STATUS_NEW, 0);
    }

    private function sort(string $status, int $changeId): bool
    {
        return (bool) $this->update([
            'id'                                     => (int) $this->getID(),
            'status'                                 => $status,
            'users_id'                               => (int) Session::getLoginUserID(),
            'date_triage'                            => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
            'plugin_grcmanager_regulatorychanges_id' => $changeId,
        ]);
    }

    /** Cadre « Publications à trier » du registre : rien si aucune source n'est lue et rien n'attend. */
    public static function showInbox(bool $dismissed = false): void
    {
        global $DB;

        $counts = [];
        foreach ([self::STATUS_NEW, self::STATUS_DISMISSED] as $status) {
            $counts[$status] = countElementsInTable(self::getTable(), ['status' => $status]);
        }
        if (!self::canView() || (array_sum($counts) === 0 && RegulatoryWatchConfig::sources() === [])) {
            return;
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['status' => $dismissed ? self::STATUS_DISMISSED : self::STATUS_NEW],
                'ORDER' => ['published DESC', 'id DESC'],
                'LIMIT' => self::DISPLAY_LIMIT,
            ]) as $row
        ) {
            $hosts = Rules::SOURCES[$row['source']]['hosts'] ?? [];
            $rows[] = [
                'id'        => (int) $row['id'],
                'name'      => (string) $row['name'],
                'summary'   => (string) $row['summary'],
                'source'    => Rules::SOURCES[$row['source']]['label'] ?? (string) $row['source'],
                // Vérifié à la lecture du flux et de nouveau ici : https, sur un hôte de la source.
                'link'      => SafeUrl::isWebUrl((string) $row['link'], true, $hosts) ? (string) $row['link'] : '',
                'published' => Html::convDate($row['published']),
                'user'      => (int) $row['users_id'] > 0 ? getUserName((int) $row['users_id']) : '',
            ];
        }
        TemplateRenderer::getInstance()->display('@grcmanager/regulatory_feed_inbox.html.twig', [
            'rows'       => $rows,
            'dismissed'  => $dismissed,
            'counts'     => ['new' => $counts[self::STATUS_NEW], 'dismissed' => $counts[self::STATUS_DISMISSED]],
            'list_url'   => RegulatoryChange::getSearchURL(),
            'action'     => self::getFormURL(),
            'can_follow' => (bool) RegulatoryChange::canCreate(),
            'can_sort'   => (bool) self::canUpdate(),
        ]);
    }
}
