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
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\ResponsibilityVersionTables as Tables;
use GlpiPlugin\Grcmanager\Services\Responsibility\MatrixVersionRules as Rules;
use GlpiPlugin\Grcmanager\Traits\ApprovedVersionTrait;
use Html;
use Session;

/**
 * Issue #1415 : versions de la matrice des responsabilités approuvées par la direction (clauses 5.3,
 * 7.5 et 9.3), sur le modèle des versions de la SoA (#112).
 *
 * - Une révision fige la matrice de l'entité active (activités et affectations, avec les noms) dans
 *   une ligne : auteur, date, motif, changements depuis la dernière version approuvée et date de la
 *   prochaine revue (un an par défaut). Elle est soumise aux approbateurs choisis ; l'auteur ne peut
 *   pas s'approuver lui-même. Un refus suffit à refuser la version, l'accord de tous l'approuve. Une
 *   nouvelle révision rend obsolète celle qui attendait encore.
 * - Les approbateurs (souvent sans droit sur le plugin) répondent depuis la page d'approbation,
 *   annoncée dans « Mon espace GRC ».
 * - La matrice montre son état : version approuvée, modifiée depuis, revue dépassée ou proche, et
 *   propose une revue quand des alertes d'organisation apparaissent. Rien n'est modifié
 *   automatiquement.
 */
class ResponsibilityVersion extends CommonDBTM
{
    use ApprovedVersionTrait;

    /** Clé de la page dans la rubrique « Organisation du SMSI » (page sans classe de menu propre). */
    public const MENU_KEY = 'responsibilityapproval';

    public static function getTable($classname = null)
    {
        return Tables::VERSIONS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n(
            'Approved version of the responsibility matrix',
            'Approved versions of the responsibility matrix',
            $nb,
            'grcmanager'
        );
    }

    public static function getIcon()
    {
        return 'ti ti-signature';
    }

    public static function canView(): bool
    {
        return (bool) ResponsibilityActivity::canView();
    }

    /** Lire les versions : droit de lire la matrice. Demander une approbation : droit de la modifier. */
    public static function canRequest(): bool
    {
        return (bool) Session::haveRight(ResponsibilityActivity::$rightname, UPDATE);
    }

    /**
     * Onglet replié de la rubrique « Organisation du SMSI » qui regroupe la matrice et son
     * approbation (barre de 7 onglets au plus).
     */
    public static function tabGroup(): string
    {
        return __('Responsibilities', 'grcmanager');
    }

    public static function getPageURL(bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/responsibilityapproval.php';
    }

    protected static function versionRules(): string
    {
        return Rules::class;
    }

    protected static function reviewMonths(): int
    {
        return Rules::DEFAULT_REVIEW_MONTHS;
    }

    protected static function missingReasonMessage(): string
    {
        return __('Give the reason for this revision of the matrix.', 'grcmanager');
    }

    protected static function snapshotError(array $snapshot): ?string
    {
        return Rules::fingerprint($snapshot) !== ''
            ? null
            : __('The matrix has no activity yet: there is nothing to approve.', 'grcmanager');
    }

    // ---------------------------------------------------------------------------------------------
    // Matrice actuelle et versions
    // ---------------------------------------------------------------------------------------------

    /**
     * Copie de la matrice des entités de la session : activités (ordre d'affichage) et affectations,
     * avec les noms des personnes et des groupes.
     *
     * @return array{activities: list<array<string, mixed>>}
     */
    public static function currentSnapshot(): array
    {
        $activities = ResponsibilityActivity::visibleActivities();
        $assignments = ResponsibilityActivity::assignmentsFor(
            array_map(static fn (array $a): int => (int) $a['id'], $activities)
        );
        $labels = ResponsibilityActivity::principalLabels(array_merge([], ...array_values($assignments)));
        $rows = [];
        foreach ($activities as $activity) {
            $id = (int) $activity['id'];
            $rows[] = [
                'id'          => $id,
                'label'       => ResponsibilityActivity::label($activity),
                'sensitive'   => !empty($activity['is_sensitive']),
                'assignments' => array_map(static fn (array $row): array => [
                    'itemtype' => $row['itemtype'],
                    'items_id' => $row['items_id'],
                    'name'     => $labels[$row['itemtype'] . ':' . $row['items_id']] ?? '',
                    'role'     => $row['role'],
                ], $assignments[$id] ?? []),
            ];
        }

        return ['activities' => $rows];
    }

    // ---------------------------------------------------------------------------------------------
    // État de la matrice (page de la matrice, page d'approbation, revue de direction)
    // ---------------------------------------------------------------------------------------------

    /**
     * État de la matrice de l'entité active : dernière version approuvée, changements depuis,
     * version en attente, échéance de revue, alertes d'organisation et revue proposée.
     *
     * @param array<string, mixed>|null $matrix ResponsibilityActivity::matrix() déjà calculée
     * @return array<string, mixed>
     */
    public static function status(?string $today = null, ?array $matrix = null): array
    {
        $status = self::versionStatus(self::currentSnapshot(), $today ?? date('Y-m-d'));
        $matrix ??= ResponsibilityActivity::matrix();
        $organisation = Rules::organisationAlertCount($matrix['alerts']);
        $hasActivities = $matrix['counts']['activities'] > 0;

        return $status + [
            'organisation_alerts' => $organisation,
            'counts'              => $matrix['counts'],
            'has_activities'      => $hasActivities,
            'proposed'            => $hasActivities
                && Rules::reviewProposed($status['state'], $status['review_state'], $organisation),
        ];
    }

    /**
     * Changements à afficher, une ligne par activité ou affectation ajoutée ou retirée.
     *
     * @param array<string, mixed> $changes
     * @return list<array{added: bool, activity: string, name: string, itemtype: string, role: string}>
     */
    public static function changeRows(array $changes): array
    {
        $roles = ResponsibilityActivity::getRoles();
        $rows = [];
        foreach (['activities_added' => true, 'activities_removed' => false] as $key => $added) {
            foreach ((array) ($changes[$key] ?? []) as $label) {
                $rows[] = [
                    'added' => $added, 'activity' => (string) $label, 'name' => '', 'itemtype' => '', 'role' => '',
                ];
            }
        }
        foreach (['added' => true, 'removed' => false] as $key => $added) {
            foreach ((array) ($changes[$key] ?? []) as $row) {
                $row = (array) $row;
                $rows[] = [
                    'added'    => $added,
                    'activity' => (string) ($row['activity'] ?? ''),
                    'name'     => (string) ($row['name'] ?? ''),
                    'itemtype' => (string) ($row['itemtype'] ?? ''),
                    'role'     => $roles[(string) ($row['role'] ?? '')] ?? (string) ($row['role'] ?? ''),
                ];
            }
        }

        return $rows;
    }

    /**
     * Synthèse pour le dossier de la revue de direction (9.3) : null sans droit sur la matrice.
     *
     * @return array<string, mixed>|null
     */
    public static function managementReviewSummary(): ?array
    {
        if (!ResponsibilityActivity::canView()) {
            return null;
        }
        $status = self::status();
        $ack = ResponsibilityAcknowledgement::tracking();

        return [
            'state'               => $status['state'],
            'approved'            => $status['approved'],
            'change_count'        => $status['change_count'],
            'next_review'         => $status['next_review'],
            'review_state'        => $status['review_state'],
            'activities'          => $status['counts']['activities'],
            'high'                => $status['counts']['high'],
            'medium'              => $status['counts']['medium'],
            'organisation_alerts' => $status['organisation_alerts'],
            'ack_rate'            => $ack['rate'],
            'ack_level'           => $ack['level'],
            'ack_pending'         => $ack['pending'],
        ];
    }

    /**
     * PDF d'une version figée (activités, affectations, approbateurs, empreinte), rendu à partir de
     * sa copie : il ne change pas quand la matrice évolue.
     *
     * @param array<string, mixed> $row
     */
    public static function renderPdf(array $row): string
    {
        $roles = ResponsibilityActivity::getRoles();
        $activities = [];
        foreach ((array) (self::decode($row, 'snapshot')['activities'] ?? []) as $activity) {
            $byRole = [];
            foreach ((array) ($activity['assignments'] ?? []) as $assignment) {
                $byRole[(string) ($assignment['role'] ?? '')][] = (string) ($assignment['name'] ?? '');
            }
            $activities[] = [
                'label'     => (string) ($activity['label'] ?? ''),
                'sensitive' => !empty($activity['sensitive']),
                'by_role'   => $byRole,
            ];
        }
        $version = self::pdfVersion($row);

        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/responsibility_version.html.twig', [
            'report_title'       => sprintf(
                IsmsWording::matrixVersion(),
                (int) $row['version']
            ),
            'generated_at_label' => sprintf(
                __('Frozen on %s', 'grcmanager'),
                Html::convDateTime((string) $row['date_creation'])
            ),
            'perimeter'          => Dropdown::getDropdownName(Entity::getTable(), (int) $row['entities_id']),
            'version'            => $version,
            'roles'              => $roles,
            'activities'         => $activities,
            'approvers'          => $version['approvers'],
            'changes'            => $version['changes'],
        ]);
    }
}
