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
use Group;
use GlpiPlugin\Grcmanager\Services\Risk\RiskAppetiteRules;
use Session;

/**
 * Issue #378 : appétence et tolérance au risque, par catégorie du registre des risques.
 *
 * Une ligne par catégorie (personnes, processus, physique, tiers, technique) : niveau accepté sans
 * action (appétence), niveau au-delà duquel le risque n'est plus supportable (tolérance), énoncé
 * validé par la direction, et qui l'a validé quand (la personne qui enregistre). Comme le registre
 * des risques, ces réglages sont globaux et relèvent du droit des registres sensibles.
 *
 * Rien n'est imposé tant qu'une catégorie n'a pas d'appétence : les risques existants ne changent
 * pas. Un risque au-dessus de l'appétence demande une décision ; l'accepter devient une
 * acceptation formelle, justifiée et signée (Risk::applyAppetite()).
 */
class RiskAppetite extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::RISK;

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $cache = null;

    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const DIRECTION_GROUP_KEY = 'direction_groups_id';

    public static function getDirectionGroupId(): int
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::DIRECTION_GROUP_KEY]);

        return (int) ($values[self::DIRECTION_GROUP_KEY] ?? 0);
    }

    public static function setDirectionGroupId(int $groupsId): bool
    {
        $groupsId = $groupsId > 0 && (new Group())->getFromDB($groupsId) ? $groupsId : 0;
        if ($groupsId === self::getDirectionGroupId()) {
            return false;
        }
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::DIRECTION_GROUP_KEY => $groupsId]);
        AuditLog::record('config_change', self::class, 0, 0, 'success', ['direction_groups_id' => $groupsId]);

        return true;
    }

    /**
     * Membre (direct) du groupe Direction défini pour signer les acceptations au-delà de la tolérance.
     */
    public static function isDirection(int $usersId): bool
    {
        $groupsId = self::getDirectionGroupId();

        return $groupsId > 0 && $usersId > 0
            && countElementsInTable('glpi_groups_users', ['groups_id' => $groupsId, 'users_id' => $usersId]) > 0;
    }

    public static function getTable(): string
    {
        return 'glpi_plugin_grcmanager_riskappetites';
    }

    public static function getTypeName($nb = 0)
    {
        return __('Risk appetite and tolerance', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-gauge';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/riskappetite.php';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canUpdate(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    /**
     * Libellés des positions d'un risque.
     *
     * @return array<string, string>
     */
    public static function getPositions(): array
    {
        return [
            RiskAppetiteRules::WITHIN          => __('Within appetite', 'grcmanager'),
            RiskAppetiteRules::ABOVE_APPETITE  => __('Above appetite', 'grcmanager'),
            RiskAppetiteRules::ABOVE_TOLERANCE => __('Above tolerance', 'grcmanager'),
            RiskAppetiteRules::UNDEFINED       => __('No appetite defined', 'grcmanager'),
        ];
    }

    /**
     * Badge d'un niveau de risque pour les gabarits (_badge.html.twig), mêmes couleurs que
     * RiskAssessmentTrait::riskLevelBadge().
     *
     * @return array{class: string, icon: ?string, label: string}
     */
    public static function levelBadgeData(string $level): array
    {
        $classes = [
            'low' => 'bg-green-lt', 'medium' => 'bg-yellow-lt', 'high' => 'bg-orange-lt', 'critical' => 'bg-red-lt',
        ];

        return [
            'class' => $classes[$level] ?? 'bg-secondary-lt',
            'icon'  => in_array($level, ['high', 'critical'], true) ? 'ti-alert-triangle' : null,
            'label' => Risk::getRiskLevels()[$level] ?? $level,
        ];
    }

    /**
     * Réglages enregistrés, par catégorie.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        global $DB;

        if (self::$cache === null) {
            self::$cache = [];
            if ($DB->tableExists(self::getTable())) {
                foreach ($DB->request(['FROM' => self::getTable()]) as $row) {
                    self::$cache[(string) $row['category']] = $row;
                }
            }
        }

        return self::$cache;
    }

    public static function clearCache(): void
    {
        self::$cache = null;
    }

    /**
     * Position d'un niveau de risque dans sa catégorie.
     */
    public static function positionFor(string $category, ?string $level): string
    {
        $row = self::all()[$category] ?? null;
        if ($row === null) {
            return RiskAppetiteRules::UNDEFINED;
        }

        return RiskAppetiteRules::position(
            $level,
            (string) $row['appetite_level'],
            (string) ($row['tolerance_level'] ?? '')
        );
    }

    /**
     * Issue #1181 : position d'un niveau de risque pour un risque de la famille $category rangé dans
     * la sous-catégorie $nodeId (0 : la famille seule), avec l'appétence héritée.
     */
    public static function positionForCategory(string $category, int $nodeId, ?string $level): string
    {
        $effective = RiskCategory::effective($category, $nodeId);
        if (!$effective['defined']) {
            return RiskAppetiteRules::UNDEFINED;
        }

        return RiskAppetiteRules::position($level, $effective['appetite'], $effective['tolerance']);
    }

    /**
     * Issue #1181 : position d'un risque (ligne du registre).
     *
     * @param array<string, mixed> $fields
     */
    public static function positionForRisk(array $fields): string
    {
        return self::positionForCategory(
            (string) ($fields['category'] ?? ''),
            (int) ($fields['plugin_grcmanager_riskcategories_id'] ?? 0),
            Risk::appetiteLevel($fields)
        );
    }

    /**
     * Issue #1181 : badge d'une position (registre, page d'appétence).
     *
     * @return array{class: string, icon: string, label: string}
     */
    public static function positionBadgeData(string $position): array
    {
        $styles = [
            RiskAppetiteRules::WITHIN          => ['bg-green-subtle text-green-emphasis', 'ti-circle-check'],
            RiskAppetiteRules::ABOVE_APPETITE  => ['bg-orange-subtle text-orange-emphasis', 'ti-alert-triangle'],
            RiskAppetiteRules::ABOVE_TOLERANCE => ['bg-red-subtle text-red-emphasis', 'ti-alert-octagon'],
        ];
        [$class, $icon] = $styles[$position] ?? ['bg-secondary-subtle text-secondary-emphasis', 'ti-help-circle'];

        return [
            'class' => $class,
            'icon'  => $icon,
            'label' => self::getPositions()[$position] ?? self::getPositions()[RiskAppetiteRules::UNDEFINED],
        ];
    }

    /**
     * Issue #1181 : recalcule la position enregistrée de chaque risque (toutes entités), après un
     * changement d'appétence ou de taxonomie. Seule la colonne calculée change : ni statut, ni
     * traitement, ni historique.
     */
    public static function refreshPositions(bool $notify = true): int
    {
        global $DB;

        if (!$DB->tableExists(Risk::getTable()) || !$DB->fieldExists(Risk::getTable(), 'appetite_position')) {
            return 0;
        }
        self::clearCache();
        RiskCategory::clearCache();
        $changed = 0;
        foreach (
            $DB->request([
                // Toutes les colonnes : à l'installation, les colonnes ajoutées par d'autres
                // fonctionnalités (risque résiduel...) peuvent ne pas encore exister.
                'FROM'   => Risk::getTable(),
            ]) as $row
        ) {
            $position = self::positionForRisk($row);
            if ($position !== (string) $row['appetite_position']) {
                $DB->update(Risk::getTable(), ['appetite_position' => $position], ['id' => (int) $row['id']]);
                $changed++;
                // Issue #1906 : pas à l'installation, où les positions sont calculées pour la première fois.
                if ($notify) {
                    ChannelNotification::riskPositionSaved((int) $row['id'], (string) $row['appetite_position']);
                }
            }
        }

        return $changed;
    }

    /**
     * Issue #1181 : enregistre l'appétence des sous-catégories (identifiant => [appetite_level,
     * tolerance_level, statement]). Vide : la sous-catégorie hérite de son parent. Mêmes règles que
     * pour une famille : couple cohérent, approbateur et date enregistrés à chaque changement.
     *
     * @param array<int|string, mixed> $input
     * @return list<int> sous-catégories refusées
     */
    public static function saveSubcategories(array $input): array
    {
        if (!self::canUpdate()) {
            return [];
        }
        $nodes = RiskCategory::nodes();
        $rejected = [];
        $changes = [];
        foreach ($input as $id => $posted) {
            $id = (int) $id;
            if (!is_array($posted) || !RiskCategory::isSubcategory($id)) {
                continue;
            }
            $appetite = (string) ($posted['appetite_level'] ?? '');
            $tolerance = $appetite === '' ? '' : (string) ($posted['tolerance_level'] ?? '');
            $statement = $appetite === '' ? '' : trim((string) ($posted['statement'] ?? ''));
            if ($appetite !== '' && !RiskAppetiteRules::isValidPair($appetite, $tolerance)) {
                $rejected[] = $id;
                continue;
            }
            $before = $nodes[$id];
            if (
                (string) $before['appetite_level'] === $appetite
                && (string) $before['tolerance_level'] === $tolerance
                && (string) ($before['statement'] ?? '') === $statement
            ) {
                continue;
            }
            $user = (int) Session::getLoginUserID();
            (new RiskCategory())->update([
                'id'                    => $id,
                '_appetite'             => true,
                'appetite_level'        => $appetite,
                'tolerance_level'       => $tolerance,
                'statement'             => $statement,
                'users_id_approval'     => $appetite === '' ? 0 : $user,
                'is_direction_approval' => (int) ($appetite !== '' && self::isDirection($user)),
                'date_approval'         => $appetite === '' ? null : (Session::getCurrentTime() ?? date('Y-m-d H:i:s')),
            ]);
            $changes[$id] = $appetite === '' ? null : ['appetite' => $appetite, 'tolerance' => $tolerance];
        }
        RiskCategory::clearCache();
        if ($changes !== []) {
            AuditLog::record('config_change', self::class, 0, 0, 'success', [
                'risk_appetite_subcategories' => $changes,
            ]);
        }

        return $rejected;
    }

    /**
     * Enregistre les réglages postés (une entrée par catégorie). Une catégorie laissée sans
     * appétence est supprimée ; un couple incohérent (tolérance sous l'appétence) est refusé. La
     * personne qui enregistre un changement en devient l'approbateur, à la date du jour.
     *
     * @param array<string, mixed> $input catégorie => [appetite_level, tolerance_level, statement]
     * @return list<string> catégories refusées
     */
    public static function save(array $input): array
    {
        global $DB;

        if (!self::canUpdate()) {
            return [];
        }
        $current = self::all();
        $rejected = [];
        $changes = [];
        foreach (array_keys(Risk::getCategories()) as $category) {
            $posted = $input[$category] ?? null;
            if (!is_array($posted)) {
                continue;
            }
            $appetite = (string) ($posted['appetite_level'] ?? '');
            $tolerance = (string) ($posted['tolerance_level'] ?? '');
            $statement = trim((string) ($posted['statement'] ?? ''));
            if ($appetite === '') {
                if (isset($current[$category])) {
                    $DB->delete(self::getTable(), ['category' => $category]);
                    $changes[$category] = null;
                }
                continue;
            }
            if (!RiskAppetiteRules::isValidPair($appetite, $tolerance)) {
                $rejected[] = $category;
                continue;
            }
            $before = $current[$category] ?? null;
            if (
                $before !== null
                && (string) $before['appetite_level'] === $appetite
                && (string) $before['tolerance_level'] === $tolerance
                && (string) $before['statement'] === $statement
            ) {
                continue;
            }
            $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
            $DB->updateOrInsert(self::getTable(), [
                'category'          => $category,
                'appetite_level'    => $appetite,
                'tolerance_level'   => $tolerance,
                'statement'         => $statement,
                'users_id_approval' => (int) Session::getLoginUserID(),
                'is_direction_approval' => (int) self::isDirection((int) Session::getLoginUserID()),
                'date_approval'     => $now,
                'date_mod'          => $now,
            ], ['category' => $category]);
            $changes[$category] = ['appetite' => $appetite, 'tolerance' => $tolerance];
        }
        self::clearCache();
        if ($changes !== []) {
            AuditLog::record('config_change', self::class, 0, 0, 'success', ['risk_appetite' => $changes]);
        }

        return $rejected;
    }

    /**
     * Risques ouverts au-dessus de l'appétence de leur catégorie, les plus graves d'abord. Le
     * registre est global : l'appelant a le droit des registres sensibles.
     *
     * @return list<array<string, mixed>>
     */
    public static function risksAboveAppetite(): array
    {
        global $DB;

        // Issue #1181 : l'appétence peut venir d'une sous-catégorie sans que sa famille en ait une.
        if (self::all() === [] && !self::anySubcategoryAppetite()) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Risk::getTable(),
                // Issue #536 : risques des entités de la session.
                'WHERE' => array_merge(
                    ['status' => ['<>', 'closed']],
                    EntityPerimeter::criteria(Risk::getTable())
                ),
                'ORDER' => ['computed_score DESC', 'title'],
            ]) as $row
        ) {
            $position = self::positionForRisk($row);
            if (!RiskAppetiteRules::isAboveAppetite($position)) {
                continue;
            }
            $rows[] = $row + [
                'position'       => $position,
                'needs_decision' => RiskAppetiteRules::needsDecision(
                    $position,
                    (string) $row['treatment'],
                    (string) $row['status']
                ),
            ];
        }
        usort($rows, static fn (array $a, array $b): int
            => ($b['position'] === RiskAppetiteRules::ABOVE_TOLERANCE)
                <=> ($a['position'] === RiskAppetiteRules::ABOVE_TOLERANCE));

        return $rows;
    }

    /** Issue #1181 : une sous-catégorie au moins a-t-elle sa propre appétence ? */
    private static function anySubcategoryAppetite(): bool
    {
        foreach (RiskCategory::nodes() as $row) {
            if ((string) $row['appetite_level'] !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Issue #1181 : lignes de la page d'appétence, en arbre : chaque famille suivie de ses
     * sous-catégories, avec leur réglage propre, l'appétence effective (héritée sinon) et le nombre de
     * risques ouverts par position (entités de la session).
     *
     * @return list<array<string, mixed>>
     */
    public static function treeRows(): array
    {
        global $DB;

        $counts = [];
        foreach (
            $DB->request([
                'SELECT' => ['category', 'plugin_grcmanager_riskcategories_id', 'risk_level', 'residual_level'],
                'FROM'   => Risk::getTable(),
                'WHERE'  => array_merge(['status' => ['<>', 'closed']], EntityPerimeter::criteria(Risk::getTable())),
            ]) as $risk
        ) {
            $category = (string) $risk['category'];
            $nodeId = (int) $risk['plugin_grcmanager_riskcategories_id'];
            if (!RiskCategory::isSubcategory($nodeId) || RiskCategory::familyOf($nodeId) !== $category) {
                $nodeId = 0;
            }
            $key = $category . '|' . $nodeId;
            $position = self::positionForRisk($risk);
            $counts[$key][$position] = ($counts[$key][$position] ?? 0) + 1;
            $counts[$key]['total'] = ($counts[$key]['total'] ?? 0) + 1;
        }
        $settings = self::all();
        $nodes = RiskCategory::nodes();
        $custom = RiskCategory::families();
        $rows = [];
        foreach (Risk::getCategories() as $family => $label) {
            $rows[] = self::treeRow($family, 0, $label, 0, $settings[$family] ?? null, $counts[$family . '|0'] ?? [])
                + ['custom_family' => isset($custom[$family])];
            foreach (RiskCategory::familyTree($family) as $id => $depth) {
                $rows[] = self::treeRow(
                    $family,
                    $id,
                    (string) $nodes[$id]['name'],
                    $depth,
                    $nodes[$id],
                    $counts[$family . '|' . $id] ?? []
                ) + ['custom_family' => false];
            }
        }

        return $rows;
    }

    /**
     * @param array<string, mixed>|null $own réglage propre (ligne d'appétence ou de catégorie)
     * @param array<string, int> $counts
     * @return array<string, mixed>
     */
    private static function treeRow(
        string $family,
        int $nodeId,
        string $label,
        int $depth,
        ?array $own,
        array $counts
    ): array {
        $effective = RiskCategory::effective($family, $nodeId);
        $ownAppetite = (string) ($own['appetite_level'] ?? '');
        $approver = (int) ($own['users_id_approval'] ?? 0);

        return [
            'family'              => $family,
            'id'                  => $nodeId,
            'label'               => $label,
            'code'                => $nodeId > 0 ? (string) ($own['code'] ?? '') : '',
            'depth'               => $depth,
            'appetite'            => $ownAppetite,
            'tolerance'           => $ownAppetite === '' ? '' : (string) ($own['tolerance_level'] ?? ''),
            'statement'           => $ownAppetite === '' ? '' : (string) ($own['statement'] ?? ''),
            'inherited_from'      => $ownAppetite === '' ? RiskCategory::sourceLabel($effective, $family) : '',
            'effective_appetite'  => $effective['appetite'],
            'effective_tolerance' => $effective['tolerance'] !== '' ? $effective['tolerance'] : $effective['appetite'],
            'approver'            => $ownAppetite !== '' && $approver > 0 ? getUserName($approver) : '',
            'by_direction'        => $ownAppetite !== '' && (int) ($own['is_direction_approval'] ?? 0) === 1,
            'approved'            => $ownAppetite === '' ? '' : (string) ($own['date_approval'] ?? ''),
            'count_total'         => (int) ($counts['total'] ?? 0),
            'count_within'        => (int) ($counts[RiskAppetiteRules::WITHIN] ?? 0),
            'count_above'         => (int) ($counts[RiskAppetiteRules::ABOVE_APPETITE] ?? 0),
            'count_tolerance'     => (int) ($counts[RiskAppetiteRules::ABOVE_TOLERANCE] ?? 0),
        ];
    }

    /**
     * Nombre de risques ouverts au-dessus de l'appétence (ou de la tolérance seulement).
     */
    public static function countAbove(bool $toleranceOnly): int
    {
        return count(self::risksAbove($toleranceOnly));
    }

    /**
     * Issue #1198 : risques ouverts au-dessus de l'appétence, ou au-delà de la tolérance seulement :
     * ceux que comptent countAbove() et les chiffres du tableau de bord, et que montre la page.
     *
     * @return list<array<string, mixed>>
     */
    public static function risksAbove(bool $toleranceOnly): array
    {
        return array_values(array_filter(
            self::risksAboveAppetite(),
            static fn (array $row): bool => !$toleranceOnly || $row['position'] === RiskAppetiteRules::ABOVE_TOLERANCE
        ));
    }

    /** Issue #1198 : ancre de la liste des risques au-dessus de l'appétence sur la page. */
    public const ABOVE_LIST_ANCHOR = 'grc-risks-above-appetite';

    /** Issue #1198 : valeur du paramètre `position` qui réduit la liste à la tolérance dépassée. */
    public const TOLERANCE_FILTER = RiskAppetiteRules::ABOVE_TOLERANCE;

    /**
     * Issue #1198 : adresse de la liste de la page qui montre exactement les risques comptés par
     * countAbove($toleranceOnly).
     */
    public static function aboveListUrl(bool $toleranceOnly): string
    {
        return self::getSearchURL()
            . ($toleranceOnly ? '?' . http_build_query(['position' => self::TOLERANCE_FILTER]) : '')
            . '#' . self::ABOVE_LIST_ANCHOR;
    }
}
