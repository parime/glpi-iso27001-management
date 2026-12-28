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

use CommonDBTM;
use CommonGLPI;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Services\Dora\RegisterRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Html;
use Log;
use Session;
use User;

/**
 * Issue #1893 : constats d'un test de résilience ou d'un TLPT, suivis par les non-conformités du plugin
 * (gravité, responsable, échéance, action corrective) au lieu d'un registre à part. DORA (article 24,
 * paragraphe 5) demande de classer, prioriser et corriger chaque faiblesse, puis de vérifier qu'elle l'est :
 * c'est le statut « vérifiée » de la non-conformité.
 *
 * Une non-conformité se lit avec son propre droit : sans lui, l'onglet n'en donne que le nombre. Pour un
 * TLPT, les constats ne s'enregistrent qu'à partir de la clôture : avant, l'équipe bleue ne doit pas savoir
 * que le test a lieu.
 */
final class DoraTestFindings extends CommonGLPI
{
    /** Fiches acceptées par front/doratestfinding.form.php : clé envoyée => classe. */
    public const ITEMTYPES = ['test' => DoraTest::class, 'tlpt' => DoraTlpt::class];

    public static function getTypeName($nb = 0)
    {
        return __('Findings and remediation', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-alert-octagon';
    }

    /** @return string */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!self::isTestItem($item) || $item->isNewItem() || !$item::canView()) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(),
            count(DoraTestLinks::ids($item, Nonconformity::class)),
            $item::class,
            self::getIcon()
        );
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!self::isTestItem($item) || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        self::showForItem($item);

        return true;
    }

    /** @phpstan-assert-if-true DoraTest|DoraTlpt $item */
    private static function isTestItem(CommonGLPI $item): bool
    {
        return $item instanceof DoraTest || $item instanceof DoraTlpt;
    }

    /** Peut-on enregistrer un constat : fiche modifiable, et test réalisé (TLPT : phase de clôture) ? */
    public static function canAdd(DoraTest|DoraTlpt $item): bool
    {
        return !$item->isNewItem() && $item->findingsOpen() && (bool) $item->can((int) $item->getID(), UPDATE);
    }

    private static function showForItem(DoraTest|DoraTlpt $item): void
    {
        $ids = DoraTestLinks::ids($item, Nonconformity::class);
        $rows = self::rows($ids);
        $canAdd = self::canAdd($item);
        $choices = $canAdd ? array_diff_key(
            NonconformingOutput::nonconformityChoices(),
            array_fill_keys($ids, true)
        ) : [];

        TemplateRenderer::getInstance()->display('@grcmanager/dora/test_findings_tab.html.twig', [
            'key'        => $item instanceof DoraTlpt ? 'tlpt' : 'test',
            'item_id'    => (int) $item->getID(),
            'rows'       => $rows,
            'hidden'     => count($ids) - count($rows),
            'open'       => $item->findingsOpen(),
            'can_link'   => $canAdd && count($choices) > 1,
            'can_unlink' => $canAdd,
            'can_create' => $canAdd && (bool) Nonconformity::canCreate()
                && StandardRights::has(StandardRules::ISO27001),
            'choices'    => $choices,
            'severities' => Nonconformity::getSeverities(),
            'statuses'   => Nonconformity::getStatuses(),
            'csrf_token' => Session::getNewCSRFToken(),
        ]);
    }

    /**
     * Non-conformités lisibles parmi $ids, les plus graves et les plus urgentes d'abord.
     *
     * @param list<int> $ids
     * @return list<array{id: int, title: string, url: string, severity: string, status: string, open: bool,
     *     owner: string, due: string, overdue: bool}>
     */
    public static function rows(array $ids): array
    {
        $rows = [];
        foreach (self::readable($ids) as $row) {
            $due = RegisterRules::date($row['due_date'] ?? null);
            $open = !in_array((string) $row['status'], Nonconformity::CLOSED_STATUSES, true);
            $owner = (int) $row['users_id'];
            $rows[] = [
                'id'       => (int) $row['id'],
                'title'    => (string) $row['title'],
                'url'      => Nonconformity::getFormURLWithID((int) $row['id']),
                'severity' => (string) $row['severity'],
                'status'   => (string) $row['status'],
                'open'     => $open,
                'owner'    => $owner > 0 && User::canView() ? getUserName($owner) : '',
                'due'      => $due === null ? '' : (string) Html::convDate($due),
                'overdue'  => $open && $due !== null && $due < CalibrationPlan::today(),
            ];
        }
        $rank = array_flip(['critical', 'major', 'minor']);
        usort($rows, static fn (array $a, array $b): int => [!$a['open'], !$a['overdue'], $rank[$a['severity']] ?? 9]
            <=> [!$b['open'], !$b['overdue'], $rank[$b['severity']] ?? 9]);

        return $rows;
    }

    /**
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    private static function readable(array $ids): array
    {
        global $DB;

        if ($ids === [] || !Nonconformity::canView()) {
            return [];
        }
        $table = Nonconformity::getTable();

        return array_values(iterator_to_array($DB->request([
            'SELECT' => ['id', 'title', 'severity', 'status', 'due_date', 'users_id'],
            'FROM'   => $table,
            'WHERE'  => array_merge(["$table.id" => $ids], ItemStandard::perimeter(Nonconformity::class, $table)),
        ])));
    }

    /**
     * Constats ouverts et en retard parmi $ids, avec le seul droit de lire les non-conformités.
     *
     * @param list<int> $ids
     * @return array{open: int, overdue: int}
     */
    public static function counts(array $ids): array
    {
        $rows = self::rows(array_values(array_unique($ids)));

        return [
            'open'    => count(array_filter($rows, static fn (array $row): bool => $row['open'])),
            'overdue' => count(array_filter($rows, static fn (array $row): bool => $row['overdue'])),
        ];
    }

    /**
     * Crée la non-conformité d'un constat et la lie à la fiche.
     *
     * @param array<string, mixed> $input title, description, severity, due_date, users_id
     * @return int identifiant créé, 0 si refusé
     */
    public static function create(DoraTest|DoraTlpt $item, array $input): int
    {
        $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 255);
        if ($title === '' || !$item->canCreateNonconformity()) {
            return 0;
        }
        $severity = (string) ($input['severity'] ?? '');
        $id = (int) (new Nonconformity())->add([
            'title'                 => $title,
            'description'           => trim((string) ($input['description'] ?? '')),
            'entities_id'           => (int) $item->fields['entities_id'],
            'requirement_reference' => $item::CLAUSE,
            'severity'              => isset(Nonconformity::getSeverities()[$severity]) ? $severity : 'minor',
            'due_date'              => RegisterRules::date($input['due_date'] ?? null),
            'users_id'              => max(0, (int) ($input['users_id'] ?? 0)),
        ]);
        if ($id > 0) {
            ItemStandard::set(Nonconformity::class, $id, [StandardRules::ISO27001]);
            DoraTestLinks::add($item, Nonconformity::class, $id);
            self::log($item, sprintf(__('Finding added: nonconformity %d', 'grcmanager'), $id));
        }

        return $id;
    }

    /** Lie une non-conformité existante, si la personne peut la lire. */
    public static function link(DoraTest|DoraTlpt $item, int $nonconformityId): bool
    {
        if (!self::canAdd($item) || FormPreset::readableId(Nonconformity::class, $nonconformityId) === 0) {
            return false;
        }
        DoraTestLinks::add($item, Nonconformity::class, $nonconformityId);
        self::log($item, sprintf(__('Finding added: nonconformity %d', 'grcmanager'), $nonconformityId));

        return true;
    }

    /** Retire le lien ; la non-conformité elle-même ne change pas. */
    public static function unlink(DoraTest|DoraTlpt $item, int $nonconformityId): bool
    {
        if (!self::canAdd($item) || FormPreset::readableId(Nonconformity::class, $nonconformityId) === 0) {
            return false;
        }
        DoraTestLinks::remove($item, Nonconformity::class, $nonconformityId);
        self::log($item, sprintf(__('Finding unlinked: nonconformity %d', 'grcmanager'), $nonconformityId));

        return true;
    }

    private static function log(CommonDBTM $item, string $message): void
    {
        Log::history((int) $item->getID(), $item::class, [0, '', $message], 0, Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }

    /**
     * Envois de l'onglet (front/doratestfinding.form.php) : créer, lier ou retirer un constat. Droit et
     * entité de la fiche vérifiés ; jeton CSRF vérifié par GLPI.
     *
     * @param array<string, mixed> $post
     */
    public static function handleRequest(array $post): void
    {
        $class = self::ITEMTYPES[(string) ($post['parent'] ?? '')] ?? null;
        if ($class === null) {
            throw new \Glpi\Exception\Http\BadRequestHttpException();
        }
        $item = $class === DoraTlpt::class ? new DoraTlpt() : new DoraTest();
        $item->check((int) ($post['items_id'] ?? 0), UPDATE);
        $done = match (true) {
            isset($post['create_finding']) => self::create($item, $post) > 0,
            isset($post['link_finding'])   => self::link($item, (int) ($post['nonconformities_id'] ?? 0)),
            isset($post['unlink_finding']) => self::unlink($item, (int) $post['unlink_finding']),
            default                        => false,
        };
        Session::addMessageAfterRedirect(
            htmlescape($done
                ? __('Findings updated.', 'grcmanager')
                : __('Nothing changed: check the title, your rights and the status of the test.', 'grcmanager')),
            false,
            $done ? INFO : ERROR
        );
        Html::back();
    }
}
