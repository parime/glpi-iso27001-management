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
use Document;
use GlpiPlugin\Grcmanager\Config\Block\TrustCenterBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\TrustCenterTables as Tables;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use GlpiPlugin\Grcmanager\Services\Questionnaire\AnswerLibraryRules;
use GlpiPlugin\Grcmanager\Services\TrustCenter\TrustCenterRules as Rules;
use Session;

/**
 * Issue #874 : page de confiance (Trust Center) servie par GLPI, désactivée par défaut.
 *
 * - Exploitation : GRC > Organisation du SMSI, onglet « Page de confiance » (front/trustcenter.php) :
 *   choix des éléments publiés, liens d'accès accordés et révoqués, consultations.
 * - Réglages : configuration du plugin, onglet Général (TrustCenterBlock) : activation, adresse
 *   publique, nom affiché, durée par défaut des liens d'accès.
 * - Page publique : front/trustcenter.public.php, sans session GLPI. Elle ne montre que les éléments
 *   publiés ; le contenu d'un élément réservé seulement avec un jeton actif de la bonne entité. Ni
 *   entité, ni utilisateur, ni identifiant n'y apparaît.
 */
class TrustCenter extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ORGANISATION;
    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'trust_center_enabled';
    public const PUBLIC_URL_KEY = 'trust_center_public_url';
    public const TOKEN_DAYS_KEY = 'trust_center_token_days';
    public const TITLE_KEY = 'trust_center_title';

    /** Limites de la page publique par fenêtre de 10 minutes : par adresse IP, par jeton, jetons faux. */
    public const LIMIT_IP = 120;
    public const LIMIT_TOKEN = 60;
    public const LIMIT_BAD_TOKEN = 20;

    /** Consultations montrées sur la page d'exploitation. */
    public const RECENT_ACCESSES = 50;

    public static function getTypeName($nb = 0)
    {
        return __('Trust center', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-world-check';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canManage(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/trustcenter.php';
    }

    /**
     * Onglet de la rubrique « Organisation du SMSI », seulement quand la page est activée.
     *
     * @return array<string, string>|false
     */
    public static function getMenuContent()
    {
        if (!self::isEnabled() || !self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    public static function isEnabled(): bool
    {
        return !empty(self::settings()['enabled']);
    }

    /**
     * @return array{enabled: bool, public_url: string, token_days: int, title: string}
     */
    public static function settings(): array
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [
            self::ENABLED_KEY, self::PUBLIC_URL_KEY, self::TOKEN_DAYS_KEY, self::TITLE_KEY,
        ]);

        return [
            'enabled'    => !empty($values[self::ENABLED_KEY]),
            'public_url' => (string) (Rules::normalizePublicAddress($values[self::PUBLIC_URL_KEY] ?? '') ?? ''),
            'token_days' => Rules::normalizeDays($values[self::TOKEN_DAYS_KEY] ?? null),
            'title'      => Rules::cleanText($values[self::TITLE_KEY] ?? '', Rules::MAX_NAME),
        ];
    }

    public static function defaultTokenDays(): int
    {
        return self::settings()['token_days'];
    }

    /**
     * Enregistre les réglages ; renvoie un message d'erreur, ou null.
     *
     * @param array<string, mixed> $input
     */
    public static function saveSettings(array $input): ?string
    {
        $address = Rules::normalizePublicAddress($input[self::PUBLIC_URL_KEY] ?? '');
        if ($address === null) {
            return __(
                'The public address must start with https:// or http://, without spaces or parameters.',
                'grcmanager'
            );
        }
        $values = [
            self::ENABLED_KEY    => empty($input[self::ENABLED_KEY]) ? 0 : 1,
            self::PUBLIC_URL_KEY => $address,
            self::TOKEN_DAYS_KEY => Rules::normalizeDays($input[self::TOKEN_DAYS_KEY] ?? null),
            self::TITLE_KEY      => Rules::cleanText($input[self::TITLE_KEY] ?? '', Rules::MAX_NAME),
        ];
        Config::setConfigurationValues(self::CONFIG_CONTEXT, $values);
        AuditLog::record('config_change', self::class, 0, 0, 'success', $values);

        return null;
    }

    /**
     * Adresse de la page publique (adresse publique réglée, sinon celle de GLPI), avec ses paramètres.
     *
     * @param array<string, string> $query
     */
    public static function publicURL(array $query = []): string
    {
        global $CFG_GLPI;

        $base = self::settings()['public_url'];
        if ($base === '') {
            $base = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/');
        }

        return $base . '/plugins/grcmanager/front/trustcenter.public.php'
            . ($query === [] ? '' : '?' . http_build_query($query));
    }

    /**
     * Limitation de débit de la page publique (compteurs du portail fournisseur, clés distinctes).
     */
    public static function hit(string $key, int $limit): bool
    {
        return SupplierEvaluationLink::hit('trust-center|' . $key, $limit);
    }

    /**
     * Données de la page d'exploitation, limitées aux entités de la session. Lecture seule.
     *
     * @return array<string, mixed>
     */
    public static function managementData(): array
    {
        global $DB;

        $today = date('Y-m-d');
        $now = date('Y-m-d H:i:s');
        $kinds = TrustCenterItem::getKinds();
        $icons = TrustCenterItem::getKindIcons();
        $items = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::ITEMS,
                'WHERE' => getEntitiesRestrictCriteria(Tables::ITEMS, '', '', false),
                'ORDER' => ['kind', 'name'],
            ]) as $row
        ) {
            $sourceValid = TrustCenterItem::sourceValid($row);
            $items[] = [
                'id'              => (int) $row['id'],
                'kind'            => (string) $row['kind'],
                'kind_label'      => $kinds[$row['kind']] ?? (string) $row['kind'],
                'icon'            => $icons[$row['kind']] ?? 'ti-file',
                'name'            => (string) $row['name'],
                'description'     => (string) ($row['description'] ?? ''),
                'audience'        => Rules::normalizeAudience($row['audience']),
                'published'       => !empty($row['is_published']),
                'shown'           => Rules::isShown($row, $sourceValid, $today),
                'source_valid'    => $sourceValid,
                'date_expiration' => (string) ($row['date_expiration'] ?? ''),
                'has_document'    => (int) $row['documents_id'] > 0,
                'entity'          => \Dropdown::getDropdownName('glpi_entities', (int) $row['entities_id']),
            ];
        }
        $tokens = [];
        $tokenNames = [];
        foreach (
            $DB->request([
                'FROM'  => TrustCenterToken::getTable(),
                'WHERE' => getEntitiesRestrictCriteria(TrustCenterToken::getTable(), '', '', false),
                'ORDER' => 'id DESC',
            ]) as $row
        ) {
            $tokenNames[(int) $row['id']] = (string) $row['name'];
            $tokens[] = [
                'id'               => (int) $row['id'],
                'name'             => (string) $row['name'],
                'nda_reference'    => (string) $row['nda_reference'],
                'status'           => Rules::tokenStatus($row, $now),
                'date_creation'    => (string) $row['date_creation'],
                'date_expiration'  => (string) $row['date_expiration'],
                'access_count'     => (int) $row['access_count'],
                'date_last_access' => (string) ($row['date_last_access'] ?? ''),
                'author'           => getUserName((int) $row['users_id']),
                'entity'           => \Dropdown::getDropdownName('glpi_entities', (int) $row['entities_id']),
            ];
        }
        $itemNames = array_column($items, 'name', 'id');
        $accesses = [];
        if ($tokenNames !== []) {
            foreach (
                $DB->request([
                    'FROM'  => Tables::ACCESSES,
                    'WHERE' => [Tables::TOKEN_FK => array_keys($tokenNames)],
                    'ORDER' => 'id DESC',
                    'LIMIT' => self::RECENT_ACCESSES,
                ]) as $row
            ) {
                $itemId = (int) $row[Tables::ITEM_FK];
                $accesses[] = [
                    'date'      => (string) $row['date_creation'],
                    'recipient' => $tokenNames[(int) $row[Tables::TOKEN_FK]] ?? '',
                    'event'     => (string) $row['event'],
                    'item'      => $itemId > 0 ? (string) ($itemNames[$itemId] ?? '') : '',
                ];
            }
        }
        $created = self::canManage() ? TrustCenterToken::pullCreated() : null;
        $settings = self::settings();

        return [
            'enabled'      => $settings['enabled'],
            'can_manage'   => self::canManage(),
            'can_document' => (bool) Document::canView(),
            'action'       => self::getSearchURL(),
            'public_url'   => self::publicURL(),
            'config_url'   => Session::haveRight('config', UPDATE) && Session::haveRight(self::RIGHTNAME, UPDATE)
                ? ConfigTabs::anchorUrl(TrustCenterBlock::ANCHOR) : '',
            'kinds'        => $kinds,
            'kind_icons'   => $icons,
            'items'        => $items,
            'tokens'       => $tokens,
            'accesses'     => $accesses,
            'policies'     => self::approvedPolicies(),
            'answers'      => self::validatedAnswers(),
            'token_days'   => $settings['token_days'],
            'max_days'     => Rules::MAX_DAYS,
            'new_link'     => $created !== null ? self::publicURL(['t' => $created['token']]) : '',
            'entity_label' => \Dropdown::getDropdownName('glpi_entities', Session::getActiveEntity()),
        ];
    }

    /**
     * Politiques approuvées que l'utilisateur peut lire (id => titre).
     *
     * @return array<int, string>
     */
    public static function approvedPolicies(): array
    {
        global $DB;

        if (!Policy::canView()) {
            return [];
        }
        $policies = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title', 'version'],
                'FROM'   => Policy::getTable(),
                'WHERE'  => ['status' => PolicyLifecycle::STATUS_APPROVED],
                'ORDER'  => 'title',
            ]) as $row
        ) {
            $policies[(int) $row['id']] = sprintf('%s (%s)', $row['title'], $row['version']);
        }

        return $policies;
    }

    /**
     * Réponses validées de la bibliothèque (#544) dans les entités de la session (id => sujet).
     *
     * @return array<int, string>
     */
    public static function validatedAnswers(): array
    {
        global $DB;

        if (!QuestionnaireAnswer::canView()) {
            return [];
        }
        $table = QuestionnaireAnswer::getTable();
        $answers = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => $table,
                'WHERE'  => [
                    'status' => AnswerLibraryRules::STATUS_VALIDATED,
                ] + getEntitiesRestrictCriteria($table, '', '', true),
                'ORDER'  => 'name',
            ]) as $row
        ) {
            $answers[(int) $row['id']] = (string) $row['name'];
        }

        return $answers;
    }

    /**
     * Données de la page publique : seulement les éléments publiés et toujours valables. Un élément
     * réservé n'y est que nommé, sauf avec un jeton actif dont les entités couvrent la sienne.
     *
     * @param list<int>|null $tokenEntities
     * @param array<string, mixed>|null $token
     * @return array<string, mixed>
     */
    public static function publicData(?array $tokenEntities, ?array $token = null, string $clearToken = ''): array
    {
        $today = date('Y-m-d');
        $sections = array_fill_keys(Rules::KINDS, []);
        $reserved = [];
        foreach (self::publishedRows() as $row) {
            if (!Rules::isShown($row, TrustCenterItem::sourceValid($row), $today)) {
                continue;
            }
            if (!Rules::isOpen($row, $tokenEntities)) {
                $reserved[] = ['kind' => (string) $row['kind'], 'name' => (string) $row['name']];
                continue;
            }
            $sections[$row['kind']][] = self::publicEntry($row, $clearToken);
        }
        $settings = self::settings();

        return [
            'state'      => 'page',
            'title'      => $settings['title'] !== '' ? $settings['title'] : self::getTypeName(),
            'sections'   => array_filter($sections),
            'kinds'      => TrustCenterItem::getKinds(),
            'kind_icons' => TrustCenterItem::getKindIcons(),
            'reserved'   => $reserved,
            'has_token'  => $token !== null,
            'recipient'  => $token !== null ? (string) $token['name'] : '',
            'expires'    => $token !== null ? \Html::convDateTime((string) $token['date_expiration']) : '',
        ];
    }

    /**
     * Élément montré et ouvert dont la clé est donnée, avec un document à télécharger, ou null.
     *
     * @param list<int>|null $tokenEntities
     * @return array{row: array<string, mixed>, path: string, name: string, mime: string}|null
     */
    public static function download(mixed $key, ?array $tokenEntities): ?array
    {
        global $DB;

        if (!Rules::isKey($key)) {
            return null;
        }
        $row = $DB->request([
            'FROM'  => Tables::ITEMS,
            'WHERE' => ['public_key' => (string) $key, 'is_published' => 1],
            'LIMIT' => 1,
        ])->current();
        if (
            !is_array($row) || (int) $row['documents_id'] <= 0
            || !Rules::isShown($row, TrustCenterItem::sourceValid($row), date('Y-m-d'))
            || !Rules::isOpen($row, $tokenEntities)
        ) {
            return null;
        }
        $path = TrustCenterItem::documentPath((int) $row['documents_id']);
        $document = new Document();
        if ($path === null || !$document->getFromDB((int) $row['documents_id'])) {
            return null;
        }

        return [
            'row'  => $row,
            'path' => $path,
            'name' => Rules::downloadName($document->fields['filename'] ?? ''),
            'mime' => (string) ($document->fields['mime'] ?? ''),
        ];
    }

    /**
     * Envoie un fichier rendu par download(), en pièce jointe : jamais affiché ni interprété par le
     * navigateur. Le chemin vient de la fiche Document de GLPI, jamais de la requête.
     *
     * @param array{row: array<string, mixed>, path: string, name: string, mime: string} $download
     */
    public static function send(array $download): void
    {
        $path = TrustCenterItem::documentPath((int) $download['row']['documents_id']);
        if ($path === null) {
            http_response_code(404);

            return;
        }
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $download['name'] . '"');
        header('Content-Length: ' . (string) filesize($path));
        readfile($path);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function publishedRows(): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request([
            'FROM'  => Tables::ITEMS,
            'WHERE' => ['is_published' => 1],
            'ORDER' => ['name', 'id'],
        ]), false));
    }

    /**
     * Contenu public d'un élément ouvert : seulement les champs prévus, jamais d'identifiant.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function publicEntry(array $row, string $clearToken): array
    {
        $entry = [
            'name'        => (string) $row['name'],
            'description' => (string) ($row['description'] ?? ''),
            'restricted'  => Rules::normalizeAudience($row['audience']) === Rules::AUDIENCE_NDA,
            'download'    => '',
        ];
        if ((int) $row['documents_id'] > 0) {
            $query = ['d' => (string) $row['public_key']];
            if ($entry['restricted'] && $clearToken !== '') {
                $query['t'] = $clearToken;
            }
            $entry['download'] = self::publicURL($query);
        }
        switch ($row['kind']) {
            case Rules::KIND_CERTIFICATE:
                $entry['issuer'] = (string) $row['issuer'];
                $entry['valid_until'] = (string) ($row['date_expiration'] ?? '') !== ''
                    ? \Html::convDate((string) $row['date_expiration']) : '';
                break;
            case Rules::KIND_POLICY:
                $policy = TrustCenterItem::source($row) ?? [];
                $entry['version'] = (string) ($policy['version'] ?? '');
                $entry['approved_on'] = (string) ($policy['approval_date'] ?? '') !== ''
                    ? \Html::convDate((string) $policy['approval_date']) : '';
                break;
            case Rules::KIND_ANSWER:
                $answer = TrustCenterItem::source($row) ?? [];
                $entry['question'] = (string) ($answer['question'] ?? '');
                $entry['answer'] = (string) ($answer['answer'] ?? '');
                break;
            case Rules::KIND_SOA_SUMMARY:
                $summary = Control::themeSummary((int) $row['entities_id']);
                $entry['lines'] = array_map(static fn (array $line): array => [
                    'label'       => (string) $line['label'],
                    'applicable'  => (int) $line['applicable'],
                    'excluded'    => (int) $line['excluded'],
                    'implemented' => (int) $line['implemented'],
                ], $summary['lines']);
                $entry['totals'] = [
                    'applicable'  => (int) ($summary['totals']['applicable'] ?? 0),
                    'excluded'    => (int) ($summary['totals']['excluded'] ?? 0),
                    'implemented' => (int) ($summary['totals']['implemented'] ?? 0),
                ];
                break;
        }

        return $entry;
    }
}
