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
use Document;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\GrundschutzTables;
use GlpiPlugin\Grcmanager\Services\Grundschutz\GrundschutzProperties as Properties;
use GlpiPlugin\Grcmanager\Services\Grundschutz\GrundschutzRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\RequirementAssessmentRules as Assessment;
use Html;
use Log;
use Session;
use User;

/**
 * Issue #1873 : vérification des exigences d'IT-Grundschutz sur un objet cible (onglet « Vérification ») :
 * état, justification, preuve, responsable et échéance de chaque exigence applicable. Mêmes statuts que
 * l'évaluation du référentiel, qui n'est pas modifiée.
 *
 * Voir demande de lire l'objet, enregistrer demande de pouvoir le modifier.
 */
final class GrundschutzCheck extends CommonGLPI
{
    private const OBJECT_FK = GrundschutzObjectItem::RECORD_FK;
    private const REQUIREMENT_FK = 'plugin_grcmanager_customrequirements_id';

    /** Exigences par page : une page de cases à cocher reste sous la limite max_input_vars de PHP. */
    public const PAGE_SIZE = 50;

    /** Exigences par partie du rapport PDF. */
    private const PDF_PART_LINES = 150;

    /** Filtres de l'onglet, repris dans son adresse. */
    private const FILTERS = ['gs_module', 'gs_obligation', 'gs_state', 'gs_page'];

    public const ERROR_REQUIREMENT = 'requirement';
    public const ERROR_DATE = 'date';
    public const ERROR_USER = 'user';
    public const ERROR_DOCUMENT = 'document';

    public static function getTypeName($nb = 0)
    {
        return __('Verification', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-list-check';
    }

    /**
     * Adresse de l'onglet, avec ses filtres.
     *
     * @param array<string, int|string> $params
     */
    public static function tabUrl(int $objectId, array $params = []): string
    {
        return GrundschutzObject::getFormURL() . '?' . http_build_query(
            ['id' => $objectId, 'forcetab' => self::class . '$1'] + array_filter($params)
        );
    }

    /**
     * @param list<int> $objectIds
     * @return array<int, array<int, array<string, mixed>>> objet => exigence => vérification
     */
    public static function rowsByObject(array $objectIds): array
    {
        global $DB;

        $rows = [];
        $query = ['FROM' => GrundschutzTables::CHECKS, 'WHERE' => [self::OBJECT_FK => $objectIds]];
        foreach ($objectIds === [] ? [] : $DB->request($query) as $row) {
            $rows[(int) $row[self::OBJECT_FK]][(int) $row[self::REQUIREMENT_FK]] = $row;
        }

        return $rows;
    }

    public static function forgetObject(int $objectId): void
    {
        global $DB;

        $DB->delete(GrundschutzTables::CHECKS, [self::OBJECT_FK => $objectId]);
    }

    /**
     * Enregistre la même saisie sur une ou plusieurs exigences de l'objet. Un champ absent de $input garde sa
     * valeur. Au premier refus, rien n'est enregistré.
     *
     * @param array<mixed> $requirementIds
     * @param array<string, mixed> $input status, comment, users_id, date_due, documents_id
     * @return array{saved: int, error: string}
     */
    public static function save(GrundschutzObject $object, array $requirementIds, array $input): array
    {
        global $DB;

        $objectId = (int) $object->getID();
        $wanted = array_map('intval', array_filter($requirementIds, 'is_numeric'));
        $applicable = array_intersect_key($object->applicable(), array_flip($wanted));
        if ($applicable === [] || !$object->can($objectId, UPDATE)) {
            return ['saved' => 0, 'error' => self::ERROR_REQUIREMENT];
        }
        $existing = self::rowsByObject([$objectId])[$objectId] ?? [];
        $changes = [];
        foreach (array_keys($applicable) as $id) {
            $current = $existing[$id] ?? [];
            $values = self::values($input, $current);
            if (is_string($values)) {
                return ['saved' => 0, 'error' => $values];
            }
            if ($values !== self::stored($current)) {
                $changes[$id] = $values;
            }
        }
        $now = (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
        $statuses = CustomRequirement::getStatuses();
        foreach ($changes as $id => $values) {
            $key = [self::OBJECT_FK => $objectId, self::REQUIREMENT_FK => $id];
            $DB->updateOrInsert(GrundschutzTables::CHECKS, $values + $key + [
                'date_creation' => $existing[$id]['date_creation'] ?? $now,
                'date_mod'      => $now,
            ], $key);
            $code = $applicable[$id]['code'] . ' : ';
            Log::history($objectId, GrundschutzObject::class, [
                0,
                $code . $statuses[self::stored($existing[$id] ?? [])['status']]['label'],
                $code . $statuses[$values['status']]['label'],
            ], self::class, Log::HISTORY_UPDATE_SUBITEM);
        }

        return ['saved' => count($changes), 'error' => ''];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{status: string, comment: string, users_id: int, date_due: string|null, documents_id: int}
     */
    private static function stored(array $row): array
    {
        return [
            'status'       => Assessment::status($row['status'] ?? ''),
            'comment'      => (string) ($row['comment'] ?? ''),
            'users_id'     => (int) ($row['users_id'] ?? 0),
            'date_due'     => ($row['date_due'] ?? '') === '' ? null : (string) $row['date_due'],
            'documents_id' => (int) ($row['documents_id'] ?? 0),
        ];
    }

    /**
     * Valeurs à enregistrer, ou code du refus. Un responsable ou une preuve que la personne ne peut pas lire
     * est gardé tel quel.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $current
     * @return array{status: string, comment: string, users_id: int, date_due: string|null, documents_id: int}|string
     */
    private static function values(array $input, array $current): array|string
    {
        $values = self::stored($current);
        if (array_key_exists('comment', $input)) {
            $values['comment'] = Assessment::comment($input['comment']);
        }
        $status = $input['status'] ?? $values['status'];
        $error = Assessment::check(['x'], 'x', $status, $values['comment']);
        if ($error !== null) {
            return $error;
        }
        $values['status'] = (string) $status;
        if (array_key_exists('date_due', $input)) {
            $date = Rules::date($input['date_due']);
            if ($date === null) {
                return self::ERROR_DATE;
            }
            $values['date_due'] = $date === '' ? null : $date;
        }
        $links = [
            'users_id'     => [User::class, self::ERROR_USER],
            'documents_id' => [Document::class, self::ERROR_DOCUMENT],
        ];
        foreach ($links as $field => [$itemtype, $refusal]) {
            if (array_key_exists($field, $input)) {
                $posted = max(0, (int) $input[$field]);
                $linked = FormPreset::linkToSave($itemtype, $posted, $values[$field]);
                if ($posted > 0 && $linked === 0) {
                    return $refusal;
                }
                $values[$field] = $linked;
            }
        }

        return $values;
    }

    /**
     * Traite l'envoi de l'onglet (droit et jeton déjà vérifiés par la page) : une exigence, ou les exigences
     * cochées, dont seuls les champs remplis changent. Retourne l'adresse où revenir.
     *
     * @param array<string, mixed> $post
     */
    public static function handle(GrundschutzObject $object, array $post): string
    {
        $fields = array_intersect_key(
            $post,
            array_flip(['status', 'comment', 'users_id', 'date_due', 'documents_id'])
        );
        $filters = self::filters($post);
        $isBulk = isset($post['save_checks']);
        if ($isBulk) {
            $fields = array_filter($fields, static fn (mixed $value): bool => !in_array($value, ['', '0', 0], true));
            $ids = is_array($post['requirements'] ?? null) ? $post['requirements'] : [];
            $error = match (true) {
                $ids === []    => __('Tick at least one requirement.', 'grcmanager'),
                $fields === [] => __('Fill in at least one field to apply.', 'grcmanager'),
                default        => '',
            };
        } else {
            $ids = [$post['gs_requirement'] ?? 0];
            $error = '';
        }
        $result = $error === '' ? self::save($object, $ids, $fields) : ['saved' => 0, 'error' => ''];
        if ($result['error'] !== '') {
            $error = self::errorLabel($result['error']);
        }
        if ($error !== '') {
            Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
            $filters += $isBulk ? [] : ['gs_requirement' => (int) $ids[0]];
        } else {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                _n('%d requirement updated.', '%d requirements updated.', $result['saved'], 'grcmanager'),
                $result['saved']
            )));
        }

        return self::tabUrl((int) $object->getID(), $filters);
    }

    private static function errorLabel(string $error): string
    {
        return match ($error) {
            Assessment::ERROR_JUSTIFICATION => __(
                'Give the justification before marking a requirement not applicable.',
                'grcmanager'
            ),
            self::ERROR_DATE                => __('The due date is not valid.', 'grcmanager'),
            self::ERROR_USER                => __('A linked item cannot be found.', 'grcmanager'),
            self::ERROR_DOCUMENT            => __('Choose a document you can open.', 'grcmanager'),
            default                         => __('Unknown requirement or status.', 'grcmanager'),
        };
    }

    /**
     * Filtres reçus (adresse de l'onglet ou formulaire), valeurs inconnues retirées.
     *
     * @param array<string, mixed> $source
     * @return array<string, int|string>
     */
    private static function filters(array $source): array
    {
        $filters = [];
        foreach (self::FILTERS as $name) {
            $value = $source[$name] ?? '';
            if (is_scalar($value) && (string) $value !== '') {
                $filters[$name] = $name === 'gs_page' ? max(1, (int) $value) : mb_substr((string) $value, 0, 255);
            }
        }
        if (!isset(GrundschutzObject::obligations()[$filters['gs_obligation'] ?? ''])) {
            unset($filters['gs_obligation']);
        }
        if (!in_array($filters['gs_state'] ?? '', Rules::STATES, true)) {
            unset($filters['gs_state']);
        }

        return $filters;
    }

    /** @return array<string, string> */
    private static function stateLabels(): array
    {
        return [
            Rules::STATE_TO_DO => __('To assess', 'grcmanager'),
            Rules::STATE_GAP   => __('Gaps', 'grcmanager'),
            Rules::STATE_LATE  => __('Overdue', 'grcmanager'),
            Rules::STATE_DONE  => __('Compliant or not applicable', 'grcmanager'),
        ];
    }

    /**
     * Données de l'onglet : synthèse, filtres, page d'exigences et, avec « gs_requirement », le formulaire
     * d'une exigence.
     *
     * @param array<string, mixed> $source paramètres de l'adresse
     * @return array<string, mixed>
     */
    public static function data(GrundschutzObject $object, array $source): array
    {
        $objectId = (int) $object->getID();
        $applicable = $object->applicable();
        $checks = self::rowsByObject([$objectId])[$objectId] ?? [];
        $today = date('Y-m-d');
        $filters = self::filters($source);
        $shown = array_filter(
            $applicable,
            static fn (array $row, int $id): bool => in_array($filters['gs_module'] ?? '', ['', $row['module']], true)
                && in_array($filters['gs_obligation'] ?? '', ['', $row['obligation']], true)
                && (!isset($filters['gs_state'])
                    || in_array($filters['gs_state'], Rules::states($checks[$id] ?? [], $today), true)),
            ARRAY_FILTER_USE_BOTH
        );
        $pages = max(1, (int) ceil(count($shown) / self::PAGE_SIZE));
        $page = min($pages, (int) ($filters['gs_page'] ?? 1));
        unset($filters['gs_page']);
        $lines = [];
        foreach (array_slice($shown, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE, true) as $id => $row) {
            $lines[] = self::line($row, $checks[$id] ?? [], $today)
                + ['edit_url' => self::tabUrl($objectId, $filters + ['gs_page' => $page, 'gs_requirement' => $id])];
        }
        $canEdit = $object->can($objectId, UPDATE);
        $selected = is_numeric($source['gs_requirement'] ?? null) ? (int) $source['gs_requirement'] : 0;
        $byObligation = [];
        foreach (GrundschutzObject::obligations() as $key => $label) {
            $rows = array_filter($applicable, static fn (array $row): bool => $row['obligation'] === $key);
            if ($rows !== []) {
                $summary = Rules::summary($rows, $checks, $today);
                $byObligation[] = $label + $summary + ['optional' => $key === Properties::MAY, 'all' => count($rows)];
            }
        }

        return [
            'object_id'     => $objectId,
            'form_url'      => GrundschutzObject::getFormURL(),
            'tab_id'        => self::class . '$1',
            'reset_url'     => self::tabUrl($objectId),
            'export_url'    => (string) preg_replace(
                '/\.form\.php$/',
                '.export.php',
                GrundschutzObject::getFormURL()
            ) . '?id=' . $objectId,
            'back_url'      => self::tabUrl($objectId, $filters + ['gs_page' => $page]),
            'can_edit'      => $canEdit,
            'summary'       => Rules::summary($applicable, $checks, $today),
            'by_obligation' => $byObligation,
            'filters'       => $filters,
            'modules'       => array_values(array_unique(array_filter(array_column($applicable, 'module')))),
            'obligations'   => array_map(
                static fn (array $info): string => $info['label'],
                array_intersect_key(
                    GrundschutzObject::obligations(),
                    array_flip(array_column($applicable, 'obligation'))
                )
            ),
            'states'        => self::stateLabels(),
            'statuses'      => array_map(
                static fn (array $info): string => $info['label'],
                array_intersect_key(CustomRequirement::getStatuses(), array_flip(Assessment::STATUSES))
            ),
            'lines'         => $lines,
            'found'         => count($shown),
            'page'          => $page,
            'pages'         => $pages,
            'previous_url'  => $page > 1 ? self::tabUrl($objectId, $filters + ['gs_page' => $page - 1]) : '',
            'next_url'      => $page < $pages ? self::tabUrl($objectId, $filters + ['gs_page' => $page + 1]) : '',
            'selected'      => isset($applicable[$selected])
                ? self::line($applicable[$selected], $checks[$selected] ?? [], $today) + self::detail($selected) : null,
            'can_document'  => (bool) Document::canView(),
            'entity'        => (int) $object->fields['entities_id'],
        ];
    }

    /**
     * Une exigence et sa vérification, prêtes à afficher.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $check
     * @return array<string, mixed>
     */
    private static function line(array $row, array $check, string $today): array
    {
        $stored = self::stored($check);
        $document = new Document();
        $hasDocument = $stored['documents_id'] > 0 && $document->getFromDB($stored['documents_id']);
        $readable = $hasDocument && $document->can($stored['documents_id'], READ);

        return $stored + [
            'id'            => (int) $row['id'],
            'code'          => (string) $row['code'],
            'title'         => (string) $row['title'],
            'theme'         => (string) $row['theme'],
            'module'        => (string) $row['module'],
            'obligation'    => GrundschutzObject::obligations()[$row['obligation']] ?? null,
            'is_high'       => $row['security_level'] === Properties::HIGH,
            'status_badge'  => CustomRequirement::getStatuses()[$stored['status']],
            'owner'         => GrundschutzObject::ownerName($stored['users_id']),
            'owner_hidden'  => FormPreset::isHidden(User::class, $stored['users_id']),
            'due'           => $stored['date_due'] === null ? '' : (string) Html::convDate($stored['date_due']),
            'is_late'       => in_array(Rules::STATE_LATE, Rules::states($stored, $today), true),
            'has_document'  => $hasDocument,
            'document_name' => $readable ? (string) $document->fields['name'] : '',
            'document_url'  => $readable ? Document::getFormURLWithID($stored['documents_id']) : '',
        ];
    }

    /**
     * Toutes les exigences de l'objet pour un export, dans l'ordre du catalogue, avec les mots de l'onglet : un
     * responsable ou une preuve que la personne ne peut pas lire n'est pas nommé.
     *
     * @return array{object: GrundschutzObject, framework: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    private static function exportData(int $objectId): array
    {
        $object = new GrundschutzObject();
        $framework = $object->can($objectId, READ)
            ? GrundschutzObject::frameworks()[(int) $object->fields[GrundschutzObject::FRAMEWORK_FK]] : [];
        $checks = self::rowsByObject([$objectId])[$objectId] ?? [];
        $today = date('Y-m-d');
        $lines = [];
        foreach ($framework === [] ? [] : $object->applicable() as $id => $row) {
            $line = self::line($row, $checks[$id] ?? [], $today);
            $lines[] = $line + ['evidence' => $line['has_document'] && $line['document_url'] === ''
                ? __('Attached, not open to your profile', 'grcmanager') : $line['document_name']];
        }

        return ['object' => $object, 'framework' => $framework, 'lines' => $lines];
    }

    /**
     * Export CSV de la vérification : une ligne par exigence, évaluée ou non, avec le catalogue, sa source et
     * sa licence.
     *
     * @return list<list<string>>
     */
    public static function csvRows(int $objectId): array
    {
        ['object' => $object, 'framework' => $framework, 'lines' => $lines] = self::exportData($objectId);
        $rows = [[
            GrundschutzObject::getTypeName(1),
            __('Requirement', 'grcmanager'),
            __('Title', 'grcmanager'),
            __('Module', 'grcmanager'),
            __('Obligation', 'grcmanager'),
            __('Security level', 'grcmanager'),
            __('Status', 'grcmanager'),
            __('Justification or notes', 'grcmanager'),
            __('Owner', 'grcmanager'),
            __('Due date', 'grcmanager'),
            __('Evidence', 'grcmanager'),
            __('Catalog', 'grcmanager'),
            __('Source', 'grcmanager'),
            __('Licence and copyright', 'grcmanager'),
        ]];
        $levels = GrundschutzObject::securityLevels();
        foreach ($lines as $line) {
            $rows[] = [
                (string) $object->fields['name'],
                $line['code'],
                $line['title'],
                $line['module'],
                $line['obligation']['label'] ?? '',
                $levels[$line['is_high'] ? Properties::HIGH : Properties::NORMAL],
                $line['status_badge']['label'],
                $line['comment'],
                $line['owner'],
                (string) $line['date_due'],
                $line['evidence'],
                trim($framework['name'] . ' ' . $framework['version']),
                $framework['source'],
                $framework['copyright'],
            ];
        }

        return $rows;
    }

    /**
     * Rapport PDF de la vérification, en parties d'au plus PDF_PART_LINES exigences : un catalogue en compte
     * plusieurs centaines.
     *
     * @return non-empty-list<string>
     */
    public static function reportHtml(int $objectId): array
    {
        ['object' => $object, 'framework' => $framework, 'lines' => $lines] = self::exportData($objectId);
        $checks = self::rowsByObject([$objectId])[$objectId] ?? [];
        $context = [
            'report_title'       => sprintf(
                __('IT-Grundschutz verification: %s', 'grcmanager'),
                (string) $object->fields['name']
            ),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'entity'             => Dropdown::getDropdownName(Entity::getTable(), (int) $object->fields['entities_id']),
            'framework'          => $framework,
            'level'              => GrundschutzObject::securityLevels()[$object->fields['security_level']] ?? '',
            'categories'         => Properties::decode($object->fields['categories']),
            'owner'              => GrundschutzObject::ownerName((int) $object->fields['users_id']),
            'summary'            => Rules::summary($object->applicable(), $checks, date('Y-m-d')),
        ];
        $chunks = array_chunk($lines, self::PDF_PART_LINES) ?: [[]];
        $parts = [];
        foreach ($chunks as $index => $chunk) {
            $parts[] = TemplateRenderer::getInstance()->render(
                '@grcmanager/pdf/grundschutz_checks.html.twig',
                $context + [
                    'lines' => $chunk, 'is_first' => $index === 0, 'is_last' => $index === count($chunks) - 1,
                ]
            );
        }

        return $parts;
    }

    /** @return array{description: string, categories: list<string>} texte de l'exigence, dans la langue du catalogue */
    private static function detail(int $requirementId): array
    {
        $requirement = new CustomRequirement();
        $requirement->getFromDB($requirementId);

        return [
            'description' => (string) ($requirement->fields['description'] ?? ''),
            'categories'  => Properties::decode($requirement->fields['target_categories'] ?? ''),
        ];
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0): string
    {
        if (!$item instanceof GrundschutzObject || $item->isNewItem() || !GrundschutzObject::canView()) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(), count($item->gaps()), $item::class, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : droits revérifiés.
        if (!$item instanceof GrundschutzObject || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        TemplateRenderer::getInstance()->display(
            '@grcmanager/tabs/grundschutz_checks.html.twig',
            self::data($item, $_GET)
        );

        return true;
    }
}
