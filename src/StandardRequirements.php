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
use GlpiPlugin\Grcmanager\Services\Itsm\Iso20000EvidenceRules;
use GlpiPlugin\Grcmanager\Services\Standard\RequirementAssessmentRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\RequirementCatalog;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Html;
use Session;

/**
 * Issue #1880 : page des exigences d'une norme suivie, évaluées par entité (statut, justification,
 * preuve), avec l'écran du plugin qui aide à répondre à chacune et des correspondances indicatives.
 * Une norme de plus étend cette classe : sa clé, son droit de rubrique, son catalogue et ses résumés.
 *
 * Droits, vérifiés côté serveur : norme active et accessible (StandardRights), plus le droit de la
 * rubrique (constante RIGHTNAME) ; lecture pour voir, mise à jour pour évaluer, et accès à l'entité
 * qui tient l'évaluation.
 */
abstract class StandardRequirements extends CommonGLPI
{
    public const RIGHTNAME = '';

    /** Clé de la norme (StandardRules), lue aussi par ActiveStandards::checkFor(). */
    abstract public static function activeStandard(): string;

    /** @return class-string<RequirementCatalog> */
    abstract public static function catalog(): string;

    /**
     * Résumé de chaque exigence, rédigé par le projet (jamais le texte de la norme).
     *
     * @return array<string, string>
     */
    abstract public static function titles(): array;

    /** Page des exigences, depuis la racine de GLPI. */
    abstract protected static function pagePath(): string;

    /** Page qui reçoit les formulaires, depuis la racine de GLPI. */
    abstract protected static function formPath(): string;

    public static function getIcon()
    {
        return 'ti ti-list-check';
    }

    public static function canView(): bool
    {
        return StandardRights::has(static::activeStandard()) && SectionRights::can(static::RIGHTNAME);
    }

    public static function canUpdate(): bool
    {
        return StandardRights::has(static::activeStandard()) && SectionRights::can(static::RIGHTNAME, UPDATE);
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . static::pagePath();
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . static::formPath();
    }

    /** @return array<string, mixed>|false */
    public static function getMenuContent()
    {
        return Menu::withSubPages(static::class, !static::canView() ? false : [
            'title' => static::getMenuName(),
            'page'  => static::getSearchURL(false),
            'icon'  => static::getIcon(),
        ]);
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map('strval', array_keys(static::catalog()::requirements()));
    }

    /**
     * Titres des articles de premier niveau, communs aux normes de systèmes de management.
     *
     * @return array<int, string>
     */
    public static function clauseTitles(): array
    {
        return Iso50001Requirements::clauseTitles();
    }

    /**
     * Données de la page ; avec $selected, le formulaire d'évaluation de cette exigence.
     *
     * @return array<string, mixed>
     */
    public static function data(mixed $selected = null): array
    {
        $standard = static::activeStandard();
        $active = EntityPerimeter::activeEntity();
        $followed = StandardAssessment::followedEntity($standard, $active);
        $stored = StandardAssessment::rows($standard, $followed);
        $requirements = static::catalog()::requirements();
        $canEdit = static::canUpdate() && StandardAssessment::canReachEntity($followed);
        $clauses = [];
        $titles = static::clauseTitles();
        foreach (Rules::grouped(static::codes()) as $clause => $codes) {
            $rows = [];
            foreach ($codes as $code) {
                $rows[] = self::row($code, $requirements[$code], $stored[$code] ?? []);
            }
            $clauses[] = ['code' => $clause, 'title' => $titles[$clause] ?? '', 'rows' => $rows];
        }
        $summary = Rules::summary(static::codes(), $stored);

        return [
            'edition'      => static::catalog()::edition(),
            'source_url'   => static::catalog()::sourceUrl(),
            'clauses'      => $clauses,
            'summary'      => $summary,
            'level'        => Iso20000EvidenceRules::level($summary['rate']),
            'statuses'     => CraAssessment::statusLabels(),
            'classes'      => CraAssessment::statusClasses(),
            'selected'     => $canEdit && is_string($selected) && isset($requirements[$selected])
                ? self::row($selected, $requirements[$selected], $stored[$selected] ?? []) : null,
            'page_url'     => static::getSearchURL(),
            'action'       => static::getFormURL(),
            'can_edit'     => $canEdit,
            'entities_id'  => $followed,
            'entity'       => EntityPerimeter::isMultiEntity()
                ? Dropdown::getDropdownName('glpi_entities', $active) : '',
            'followed'     => Dropdown::getDropdownName('glpi_entities', $followed),
            'is_own'       => $followed === $active,
            'can_create'   => $followed !== $active && static::canUpdate()
                && StandardAssessment::canReachEntity($active),
            'show_isms'    => StandardRights::has(StandardRules::ISO27001),
            'show_gdpr'    => StandardRights::has(StandardRules::GDPR),
            'channel_url'  => WhistleblowChannel::isEnabled() ? WhistleblowChannel::publicURL() : '',
        ];
    }

    /**
     * Exigence prête à afficher. Un écran que la session ne peut pas ouvrir est seulement dit
     * « restreint », sans le nommer ni rien en compter (alertes internes, risques).
     *
     * @param array{module: string, isms: list<string>, annex_a: list<string>, gdpr: list<string>} $requirement
     * @param array<string, mixed> $stored
     * @return array<string, mixed>
     */
    private static function row(string $code, array $requirement, array $stored): array
    {
        $documentId = (int) ($stored['documents_id'] ?? 0);
        $document = new Document();
        $hasDocument = $documentId > 0 && $document->getFromDB($documentId);
        $readable = $hasDocument && (bool) $document->can($documentId, READ);
        $module = $requirement['module'] === '' ? null : __NAMESPACE__ . '\\' . $requirement['module'];
        $open = $module !== null && class_exists($module) && (bool) $module::canView();
        $userId = (int) ($stored['users_id'] ?? 0);

        return $requirement + [
            'code'          => $code,
            'title'         => static::titles()[$code] ?? '',
            'status'        => Rules::status($stored['status'] ?? ''),
            'comment'       => (string) ($stored['comment'] ?? ''),
            'documents_id'  => $hasDocument ? $documentId : 0,
            'has_document'  => $hasDocument,
            'can_document'  => (bool) Document::canView() && (!$hasDocument || $readable),
            'document_name' => $readable ? (string) $document->fields['name'] : '',
            'document_url'  => $readable ? Document::getFormURLWithID($documentId) : '',
            'date'          => isset($stored['date_mod']) ? (string) Html::convDate((string) $stored['date_mod']) : '',
            'user'          => $userId > 0 ? (string) getUserName($userId) : '',
            'screen_name'   => $open ? (string) $module::getTypeName(Session::getPluralNumber()) : '',
            'screen_url'    => $open ? (string) $module::getSearchURL() : '',
            'is_restricted' => $module !== null && !$open,
            'is_reporting'  => $requirement['module'] === 'WhistleblowReport',
        ];
    }

    /**
     * Traite un formulaire de la page (droits, norme et jeton déjà vérifiés par la page) : évaluation
     * d'une exigence, ou création de l'évaluation propre de l'entité active. Retourne l'adresse où
     * revenir.
     *
     * @param array<string, mixed> $post
     */
    public static function handle(array $post): string
    {
        $standard = static::activeStandard();
        $active = EntityPerimeter::activeEntity();
        if (isset($post['create_own'])) {
            if (!StandardAssessment::canReachEntity($active)) {
                return self::refuse('entity');
            }
            if (StandardAssessment::createOwn($standard, $active, static::codes())) {
                Session::addMessageAfterRedirect(htmlescape(__('Assessment of the entity created.', 'grcmanager')));
            }

            return static::getSearchURL();
        }
        // L'entité affichée est renvoyée par le formulaire : changer d'entité entre-temps n'écrit pas ailleurs.
        $followed = StandardAssessment::followedEntity($standard, $active);
        if (
            !is_numeric($post['entities_id'] ?? null) || (int) $post['entities_id'] !== $followed
            || !StandardAssessment::canReachEntity($followed)
        ) {
            return self::refuse('entity');
        }
        $error = StandardAssessment::save($standard, $followed, static::codes(), $post);
        $code = is_string($post['code'] ?? null) ? $post['code'] : '';
        if ($error !== null) {
            return self::refuse($error, $code);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Assessment saved.', 'grcmanager')));

        return static::getSearchURL() . '#grc-requirement-' . str_replace('.', '-', $code);
    }

    private static function refuse(string $error, string $code = ''): string
    {
        $message = match ($error) {
            Rules::ERROR_JUSTIFICATION         => __(
                'Give the justification before marking a requirement not applicable.',
                'grcmanager'
            ),
            StandardAssessment::ERROR_DOCUMENT => __('Choose a document you can open.', 'grcmanager'),
            'entity'                           => __(
                'The assessment of this entity cannot be changed from here: check the active entity.',
                'grcmanager'
            ),
            default                            => __('Unknown requirement or status.', 'grcmanager'),
        };
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
        $known = in_array($code, static::codes(), true);

        return static::getSearchURL() . ($known ? '?code=' . rawurlencode($code) : '');
    }

    /**
     * Carte du tableau de bord : taux de conformité de l'évaluation que suit l'entité active.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function rateCard(array $params = []): array
    {
        $visible = static::canView();
        $rate = null;
        if ($visible) {
            $standard = static::activeStandard();
            $entityId = StandardAssessment::followedEntity($standard, EntityPerimeter::activeEntity());
            $rate = Rules::summary(static::codes(), StandardAssessment::rows($standard, $entityId))['rate'];
        }

        return [
            'number' => $rate ?? 0,
            'url'    => $visible ? static::getSearchURL() : '',
            'label'  => $params['label'] ?? static::getMenuName(),
            'icon'   => static::getIcon(),
        ];
    }
}
