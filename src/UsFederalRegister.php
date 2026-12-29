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
use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkAssessmentRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Itsm\Iso20000EvidenceRules;
use GlpiPlugin\Grcmanager\Services\Standard\RequirementAssessmentRules as Rules;
use Html;
use Session;

/**
 * Issue #1885 : registre d'un référentiel américain (Nist80053Register, CmmcRegister), évalué par entité
 * dans la table commune des normes (StandardAssessment, issue #1880) : statut, justification, preuve. Une
 * entité suit l'évaluation de son entité parente tant qu'elle n'a pas créé la sienne.
 *
 * Affichage famille par famille : jamais plus d'une famille par page ni par formulaire (deux champs par
 * mesure, 46 mesures au plus dans la ligne de base HIGH), loin de max_input_vars.
 *
 * Droits, vérifiés côté serveur : référentiel activé et droit de la rubrique « Réglementations », lecture
 * pour voir, mise à jour pour évaluer, et accès à l'entité qui tient l'évaluation. Aucune conformité
 * n'est déduite : une personne conclut.
 */
abstract class UsFederalRegister extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::REGULATION;

    /** Référentiel (FrameworkSelection), aussi la clé de ses évaluations. */
    abstract public static function framework(): string;

    /**
     * Mesures à évaluer, dans l'ordre, par numéro officiel.
     *
     * @return array<string, array<string, mixed>> family, title, text, annex_a, csf, points
     */
    abstract public static function items(): array;

    /** Page du registre sans « .php », depuis le dossier front/ du plugin. */
    abstract protected static function page(): string;

    /**
     * Ce qui est propre au référentiel : synthèse, avertissements, sources.
     *
     * @param array<string, array<string, mixed>> $stored évaluation affichée, par numéro
     * @return array<string, mixed>
     */
    abstract protected static function specific(array $stored): array;

    /**
     * Statuts proposés pour une mesure.
     *
     * @return array<string, string>
     */
    public static function statuses(string $code): array
    {
        return CraAssessment::statusLabels();
    }

    public static function getMenuName()
    {
        return static::getTypeName(Session::getPluralNumber());
    }

    public static function isFrameworkEnabled(): bool
    {
        return FrameworkConfig::isEnabled(static::framework());
    }

    public static function canView(): bool
    {
        return static::isFrameworkEnabled() && SectionRights::can(self::RIGHTNAME);
    }

    public static function canUpdate(): bool
    {
        return static::isFrameworkEnabled() && SectionRights::can(self::RIGHTNAME, UPDATE);
    }

    /** Refuse la page sans le référentiel ou sans le droit demandé. */
    public static function check(int $right): void
    {
        FrameworkConfig::checkEnabled(static::framework());
        Session::checkRight(self::RIGHTNAME, $right);
    }

    private static function url(string $suffix, bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/' . static::page() . $suffix;
    }

    public static function getSearchURL($full = true)
    {
        return self::url('.php', (bool) $full);
    }

    public static function getFormURL($full = true)
    {
        return self::url('.form.php', (bool) $full);
    }

    /** @return string */
    public static function getIcon()
    {
        return 'ti ti-building-bank';
    }

    /** @return array<string, mixed>|false */
    public static function getMenuContent()
    {
        return !static::isFrameworkEnabled() || !static::canView() ? false : [
            'title' => static::getMenuName(),
            'page'  => static::getSearchURL(false),
            'icon'  => static::getIcon(),
        ];
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map('strval', array_keys(static::items()));
    }

    /**
     * Évaluation que suit l'entité active, par numéro.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function stored(): array
    {
        return StandardAssessment::rows(static::framework(), self::followed());
    }

    private static function followed(): int
    {
        return StandardAssessment::followedEntity(static::framework(), EntityPerimeter::activeEntity());
    }

    /**
     * Données de la page : synthèse, familles, mesures de la famille ouverte et, avec $selected, le
     * formulaire d'évaluation de cette mesure.
     *
     * @return array<string, mixed>
     */
    public static function data(mixed $family = null, mixed $selected = null): array
    {
        $items = static::items();
        $stored = self::stored();
        $followed = self::followed();
        $active = EntityPerimeter::activeEntity();
        $canEdit = static::canUpdate() && StandardAssessment::canReachEntity($followed);
        $selected = $canEdit && is_string($selected) && isset($items[$selected]) ? $selected : null;
        $byFamily = [];
        foreach ($items as $code => $item) {
            $byFamily[$item['family']][] = (string) $code;
        }
        $open = $selected !== null ? $items[$selected]['family'] : $family;
        if (!is_string($open) || !isset($byFamily[$open])) {
            $open = (string) array_key_first($byFamily);
        }
        $names = CmmcTitles::families();
        $families = [];
        foreach ($byFamily as $key => $codes) {
            $families[] = [
                'key'     => $key,
                'name'    => $names[$key] ?? strtoupper($key),
                'url'     => static::getSearchURL() . '?family=' . $key,
                'summary' => Rules::summary($codes, $stored),
            ];
        }
        $lines = [];
        foreach ($byFamily[$open] ?? [] as $code) {
            $lines[] = self::line($code, $items[$code], $stored[$code] ?? []);
        }
        $summary = Rules::summary(static::codes(), $stored);

        return static::specific($stored) + [
            'families'     => $families,
            'open'         => $open,
            'open_name'    => $names[$open] ?? '',
            'lines'        => $lines,
            'selected'     => $selected === null
                ? null : self::line($selected, $items[$selected], $stored[$selected] ?? []),
            'summary'      => $summary,
            'level'        => Iso20000EvidenceRules::level($summary['rate']),
            'statuses'     => static::statuses(''),
            'classes'      => CraAssessment::statusClasses(),
            'page_url'     => static::getSearchURL(),
            'action'       => static::getFormURL(),
            'export_url'   => self::url('.export.php'),
            'config_url'   => UsFederalFrameworks::configUrl(),
            'can_edit'     => $canEdit,
            'entities_id'  => $followed,
            'entity'       => EntityPerimeter::isMultiEntity()
                ? Dropdown::getDropdownName('glpi_entities', $active) : '',
            'followed'     => Dropdown::getDropdownName('glpi_entities', $followed),
            'is_own'       => $followed === $active,
            'can_create'   => $followed !== $active && $items !== [] && static::canUpdate()
                && StandardAssessment::canReachEntity($active),
            'show_isms'    => FrameworkConfig::isEnabled(FrameworkSelection::ISO27001),
            'show_csf'     => FrameworkConfig::isEnabled(FrameworkSelection::NIST_CSF),
        ];
    }

    /**
     * Mesure prête à afficher ; une preuve que la session ne peut pas lire est signalée sans son nom.
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $stored
     * @return array<string, mixed>
     */
    private static function line(string $code, array $item, array $stored): array
    {
        $documentId = (int) ($stored['documents_id'] ?? 0);
        $document = new Document();
        $hasDocument = $documentId > 0 && $document->getFromDB($documentId);
        $readable = $hasDocument && (bool) $document->can($documentId, READ);
        $userId = (int) ($stored['users_id'] ?? 0);

        return $item + [
            'code'          => $code,
            'anchor'        => self::anchor($code),
            'status'        => Rules::status($stored['status'] ?? ''),
            'choices'       => static::statuses($code),
            'comment'       => (string) ($stored['comment'] ?? ''),
            'documents_id'  => $hasDocument ? $documentId : 0,
            'has_document'  => $hasDocument,
            'can_document'  => (bool) Document::canView() && (!$hasDocument || $readable),
            'document_name' => $readable ? (string) $document->fields['name'] : '',
            'document_url'  => $readable ? Document::getFormURLWithID($documentId) : '',
            'date'          => isset($stored['date_mod']) ? (string) Html::convDate((string) $stored['date_mod']) : '',
            'user'          => $userId > 0 ? (string) getUserName($userId) : '',
        ];
    }

    private static function anchor(string $code): string
    {
        return 'grc-us-' . trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $code), '-');
    }

    /**
     * Traite un formulaire du registre (droits, référentiel et jeton déjà vérifiés par la page) :
     * évaluation d'une mesure, statuts d'une famille, ou création de l'évaluation propre de l'entité
     * active. Retourne l'adresse où revenir.
     *
     * @param array<string, mixed> $post
     */
    public static function handle(array $post): string
    {
        $active = EntityPerimeter::activeEntity();
        $followed = self::followed();
        if (isset($post['create_own'])) {
            if (!StandardAssessment::canReachEntity($active)) {
                return self::refuse('entity');
            }
            // Avec les mesures déjà évaluées hors de la ligne de base du moment : rien n'est perdu.
            $codes = array_values(array_unique(array_merge(
                static::codes(),
                array_map('strval', array_keys(self::stored()))
            )));
            if ($codes !== [] && StandardAssessment::createOwn(static::framework(), $active, $codes)) {
                Session::addMessageAfterRedirect(htmlescape(__('Assessment of the entity created.', 'grcmanager')));
            }

            return static::getSearchURL();
        }
        // L'entité affichée est renvoyée par le formulaire : changer d'entité entre-temps n'écrit pas ailleurs.
        if (
            !is_numeric($post['entities_id'] ?? null) || (int) $post['entities_id'] !== $followed
            || !StandardAssessment::canReachEntity($followed)
        ) {
            return self::refuse('entity');
        }

        return isset($post['save_family']) ? self::saveFamily($post, $followed) : self::saveOne($post, $followed);
    }

    /** @param array<string, mixed> $post */
    private static function saveOne(array $post, int $entityId): string
    {
        $code = is_string($post['code'] ?? null) ? $post['code'] : '';
        $error = self::save($entityId, $code, $post['status'] ?? null, $post);
        if ($error !== null) {
            return self::refuse($error, $code);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Assessment saved.', 'grcmanager')));

        return static::getSearchURL() . '?family=' . static::items()[$code]['family'] . '#' . self::anchor($code);
    }

    /** @param array<string, mixed> $input */
    private static function save(int $entityId, string $code, mixed $status, array $input): ?string
    {
        if (!is_string($status) || !isset(static::statuses($code)[$status])) {
            return Rules::ERROR_STATUS;
        }

        return StandardAssessment::save(
            static::framework(),
            $entityId,
            static::codes(),
            ['code' => $code, 'status' => $status] + $input
        );
    }

    /**
     * Statuts choisis dans le tableau d'une famille. Seules les lignes changées à l'écran sont écrites
     * (champ « before ») : la saisie d'une autre personne n'est pas effacée. Notes et preuves restent.
     *
     * @param array<string, mixed> $post
     */
    private static function saveFamily(array $post, int $entityId): string
    {
        $family = is_string($post['family'] ?? null) ? $post['family'] : '';
        $statuses = is_array($post['status'] ?? null) ? $post['status'] : [];
        $before = is_array($post['before'] ?? null) ? $post['before'] : [];
        $stored = self::stored();
        $saved = 0;
        $refused = [];
        foreach (static::items() as $code => $item) {
            $code = (string) $code;
            $status = $statuses[$code] ?? null;
            if ($item['family'] !== $family || $status === null || $status === ($before[$code] ?? '')) {
                continue;
            }
            $error = self::save($entityId, $code, $status, ['comment' => $stored[$code]['comment'] ?? '']);
            if ($error === null) {
                $saved++;
            } else {
                $refused[] = $code;
            }
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            _n('%d status saved.', '%d statuses saved.', $saved, 'grcmanager'),
            $saved
        )));
        if ($refused !== []) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __(
                    'Not saved: %s. "Not applicable" needs a justification: click Assess on the row to write it.',
                    'grcmanager'
                ),
                implode(', ', $refused)
            )), false, ERROR);
        }

        return static::getSearchURL() . '?family=' . rawurlencode($family) . '#grc-us-requirements';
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

        return static::getSearchURL()
            . (in_array($code, static::codes(), true) ? '?code=' . rawurlencode($code) : '');
    }

    /**
     * Mesures de l'évaluation par référentiel (FrameworkAssessment), null sans droit, sans le
     * référentiel, ou tant qu'il n'y a rien à évaluer.
     *
     * @return list<array<string, mixed>>|null
     */
    public static function assessmentMeasures(): ?array
    {
        $items = static::canView() ? static::items() : [];
        if ($items === []) {
            return null;
        }
        $stored = self::stored();
        $measures = [];
        foreach ($items as $code => $item) {
            $code = (string) $code;
            $status = Rules::status($stored[$code]['status'] ?? '');
            $measures[] = [
                'code'                  => $code,
                'id'                    => 0,
                'title'                 => $item['title'],
                'url'                   => static::getSearchURL() . '?code=' . rawurlencode($code),
                'status_label'          => static::statuses($code)[$status] ?? static::statuses('')[$status],
                'applicable'            => $status !== Rules::NOT_APPLICABLE,
                'implementation_status' => match ($status) {
                    Rules::COMPLIANT => 'implemented',
                    Rules::PARTIAL   => 'in_progress',
                    default          => 'not_started',
                },
                'evidence'              => (int) ($stored[$code]['documents_id'] ?? 0) > 0
                    ? FrameworkAssessmentRules::EVIDENCE_PROVEN : FrameworkAssessmentRules::EVIDENCE_NONE,
            ];
        }

        return $measures;
    }

    /**
     * Carte du tableau de bord : taux de l'évaluation que suit l'entité active.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function rateCard(array $params = []): array
    {
        $visible = static::canView();

        return [
            'number' => $visible ? Rules::summary(static::codes(), self::stored())['rate'] ?? 0 : 0,
            'url'    => $visible ? static::getSearchURL() : '',
            'label'  => $params['label'] ?? static::getMenuName(),
            'icon'   => static::getIcon(),
        ];
    }

    /**
     * Déclaration exportée, en-tête compris : ce qui s'applique, son état et sa justification.
     *
     * @return list<list<string>>
     */
    public static function csvRows(): array
    {
        $names = CmmcTitles::families();
        $stored = self::stored();
        $rows = [[
            __('Number', 'grcmanager'), __('Family', 'grcmanager'), __('In short', 'grcmanager'),
            __('Status', 'grcmanager'), __('Justification or notes', 'grcmanager'), __('Evidence', 'grcmanager'),
            __('Last assessment', 'grcmanager'),
        ]];
        foreach (static::items() as $code => $item) {
            $line = self::line((string) $code, $item, $stored[$code] ?? []);
            $rows[] = [
                (string) $code, $names[$item['family']] ?? '', (string) $item['title'],
                $line['choices'][$line['status']] ?? static::statuses('')[$line['status']],
                $line['comment'], $line['document_name'], $line['date'],
            ];
        }

        return $rows;
    }
}
