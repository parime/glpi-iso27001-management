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

use Config;
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\Config\Block\ActiveStandardsBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDisposal;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Session;

/**
 * Issue #1531 : normes actives de l'installation (réglage global de l'onglet « Général » de la
 * configuration du plugin). Une norme inactive n'est plus proposée ; ses données sont gardées et
 * réapparaissent quand elle est réactivée.
 *
 * Tant que rien n'est enregistré, les normes actives sont celles d'avant le réglage : le SMSI, et le
 * RGPD si son registre est déjà utilisé. La mise à jour enregistre ce choix (ActiveStandardsTables).
 */
final class ActiveStandards
{
    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const CONFIG_KEY = 'active_standards';
    /**
     * Issue #1568 : '1' quand l'administrateur a confirmé son choix (assistant de démarrage ou
     * encadré « Normes actives »), '0' sur une installation neuve tant qu'il ne l'a pas fait.
     */
    public const CONFIRMED_KEY = 'active_standards_confirmed';

    /** Tables du RGPD : une ligne dans l'une d'elles, et le registre est « utilisé ». */
    private const GDPR_TABLES = [
        'glpi_plugin_grcmanager_processingactivities',
        'glpi_plugin_grcmanager_datasubjectrequests',
        'glpi_plugin_grcmanager_databreaches',
        'glpi_plugin_grcmanager_dpias',
    ];

    /** Droits de profil propres à chaque norme : masqués dans l'onglet des profils si elle est inactive. */
    /** @var list<string>|null */
    private static ?array $active = null;

    /**
     * Normes actives, dans l'ordre de StandardRules::KNOWN (au moins une).
     *
     * @return list<string>
     */
    public static function all(): array
    {
        if (self::$active === null) {
            $stored = self::stored();
            self::$active = StandardRules::effective(
                $stored,
                $stored === null ? StandardRules::defaults(self::gdprRegisterInUse()) : StandardRules::DEFAULT
            );
        }

        return self::$active;
    }

    /** La norme $standard (clé de StandardRules) est-elle active ? */
    public static function isActive(string $standard): bool
    {
        return in_array($standard, self::all(), true);
    }

    /**
     * Enregistre les normes cochées. Refusé (false, rien de changé) si aucune norme connue n'est
     * cochée : au moins une norme reste active.
     *
     * Issue #1568 : un enregistrement fait par l'administrateur ($confirm) marque le choix comme
     * confirmé (première étape de la liste de démarrage) ; pas celui des valeurs par défaut.
     */
    public static function save(mixed $submitted, bool $confirm = true): bool
    {
        $active = StandardRules::normalize(is_array($submitted) ? $submitted : []);
        if ($active === []) {
            return false;
        }
        $values = [self::CONFIG_KEY => StandardRules::encode($active)];
        if ($confirm) {
            $values[self::CONFIRMED_KEY] = '1';
        }
        Config::setConfigurationValues(self::CONFIG_CONTEXT, $values);
        self::reset();
        // Menu gardé en session : recalculé à la page suivante pour qui vient de changer le réglage.
        unset($_SESSION['glpimenu']);

        return true;
    }

    /**
     * Page d'une norme inactive : refusée avec un message clair (quelle norme, où l'activer) et,
     * pour qui peut modifier la configuration du plugin, un lien vers le réglage.
     *
     * @throws AccessDeniedHttpException
     */
    public static function checkActive(string $standard): void
    {
        if (self::isActive($standard)) {
            return;
        }
        $exception = new AccessDeniedHttpException();
        $exception->setMessageToDisplay(sprintf(
            __(
                'The standard "%s" is not active in GRC Manager. Its pages are not offered and its data is '
                    . 'kept. An administrator can activate it in the plugin configuration, General tab, '
                    . '"Active standards" box.',
                'grcmanager'
            ),
            self::label($standard)
        ));
        if (Session::haveRight(Installer::RIGHT_NAME, UPDATE)) {
            $exception->setLinkText(__('Active standards', 'grcmanager'));
            $exception->setLinkUrl(ConfigTabs::anchorUrl(ActiveStandardsBlock::ANCHOR));
        }

        throw $exception;
    }

    /**
     * Page dont l'objet $itemtype est propre à une norme (StandardScopedTrait) : refusée avec le
     * même message si cette norme est inactive. Sans effet pour un objet commun.
     *
     * Issue #1529 : refusée aussi, avec un message qui nomme la norme, si la session n'a pas accès à
     * la norme active (StandardRights).
     */
    public static function checkFor(string $itemtype): void
    {
        if (!method_exists($itemtype, 'activeStandard')) {
            return;
        }
        $standard = (string) $itemtype::activeStandard();
        self::checkActive($standard);
        if (StandardRights::has($standard)) {
            return;
        }
        $exception = new AccessDeniedHttpException();
        $exception->setMessageToDisplay(sprintf(
            __(
                'Your profile has no access to the standard "%s". An administrator can grant it in the '
                    . 'GRC Manager tab of the profiles.',
                'grcmanager'
            ),
            self::label($standard)
        ));

        throw $exception;
    }

    /**
     * Mise à jour : enregistre les normes d'avant le réglage si rien n'est encore choisi ; un choix
     * déjà fait n'est jamais modifié.
     */
    public static function storeDefaultsIfMissing(): void
    {
        if (self::stored() !== null) {
            return;
        }
        self::reset();
        self::save(self::all(), false);
    }

    /**
     * Issue #1568 : repère de confirmation posé une seule fois. Une mise à jour (le plugin était
     * déjà installé) compte comme confirmée : ses normes sont celles qu'elle utilisait déjà. Une
     * installation neuve attend le choix de l'administrateur dans l'assistant de démarrage.
     */
    public static function storeConfirmationIfMissing(bool $isUpdate): void
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIRMED_KEY]);
        if (($values[self::CONFIRMED_KEY] ?? '') !== '') {
            return;
        }
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIRMED_KEY => $isUpdate ? '1' : '0']);
    }

    /** Issue #1568 : l'administrateur a-t-il confirmé les normes à gérer ? */
    public static function isConfirmed(): bool
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIRMED_KEY]);

        return (string) ($values[self::CONFIRMED_KEY] ?? '') === '1';
    }

    /** Le registre RGPD (traitements, demandes, violations, AIPD) contient-il au moins une fiche ? */
    public static function gdprRegisterInUse(): bool
    {
        global $DB;

        foreach (self::GDPR_TABLES as $table) {
            if ($DB->tableExists($table) && countElementsInTable($table) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lignes de la matrice des droits des profils, sans celles des normes inactives (clé « field »).
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function filterRightsRows(array $rows): array
    {
        $hidden = [];
        // Issue #1529 : le droit de chaque norme (StandardRights), dont celui du RGPD.
        foreach (StandardRules::KNOWN as $standard) {
            if (!self::isActive($standard)) {
                $hidden[] = StandardRights::rightOf($standard);
            }
        }
        // Issue #1907 : effacement des données à échéance, sans objet quand le RGPD est inactif.
        if (!self::isActive(StandardRules::GDPR)) {
            $hidden[] = RetentionDisposal::RIGHT;
        }
        // Issue #1507 : le droit d'une rubrique propre à une norme inactive (Qualité, ISO 9001).
        foreach (SectionRights::names() as $right) {
            $standards = SectionRights::standards($right);
            if ($standards !== [] && array_intersect($standards, self::all()) === []) {
                $hidden[] = $right;
            }
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => !in_array((string) ($row['field'] ?? ''), $hidden, true)
        ));
    }

    /**
     * Normes connues pour le formulaire : clé, libellé, description, icône et état.
     *
     * @return list<array{key: string, label: string, description: string, icon: string, active: bool}>
     */
    public static function describe(): array
    {
        $texts = self::texts();
        $rows = [];
        foreach (StandardRules::KNOWN as $key) {
            $rows[] = [
                'key'         => $key,
                'label'       => $texts[$key][0],
                'description' => $texts[$key][1],
                'icon'        => $texts[$key][2],
                'active'      => self::isActive($key),
            ];
        }

        return $rows;
    }

    /**
     * Libellé du droit commun du plugin (onglet des profils, profils prêts à l'emploi). Issue #1600 :
     * chaque rubrique ayant son droit, il ne porte plus que les réglages du plugin et quelques écrans
     * sans rubrique propre ; son nom le dit, quelle que soit la norme active.
     */
    public static function commonRightLabel(): string
    {
        return __('GRC plugin administration (settings)', 'grcmanager');
    }

    /** Libellé d'une norme connue ('' sinon). */
    public static function label(string $standard): string
    {
        return self::texts()[$standard][0] ?? '';
    }

    /** Vide le cache (après un enregistrement, et dans les tests). */
    public static function reset(): void
    {
        self::$active = null;
    }

    /** Valeur enregistrée, ou null si le réglage n'a jamais été fait. */
    private static function stored(): ?string
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_KEY]);
        $value = $values[self::CONFIG_KEY] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Libellé, description et icône de chaque norme.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    private static function texts(): array
    {
        return [
            StandardRules::ISO27001 => [
                __('ISO/IEC 27001: information security (ISMS)', 'grcmanager'),
                __('Risks, controls, Annex A and statement of applicability, security incidents.', 'grcmanager'),
                'ti-shield-lock',
            ],
            StandardRules::ISO9001 => [
                __('ISO 9001: quality', 'grcmanager'),
                __(
                    'Quality management system: customer satisfaction, supplier evaluation, design projects, '
                        . 'calibration of measuring equipment and nonconforming outputs.',
                    'grcmanager'
                ),
                'ti-rosette',
            ],
            StandardRules::ISO14001 => [
                __('ISO 14001: environment', 'grcmanager'),
                // Issue #1506 : aspects et impacts, situations d'urgence, indicateurs environnementaux.
                __(
                    'Environmental management system: environmental aspects and impacts, emergency preparedness '
                        . 'and environmental performance indicators.',
                    'grcmanager'
                ),
                'ti-leaf',
            ],
            // Issue #1812 : usages énergétiques significatifs, indicateurs et plans d'action énergie.
            StandardRules::ISO50001 => [
                __('ISO 50001: energy', 'grcmanager'),
                __(
                    'Energy management system: significant energy uses, energy performance indicators with their '
                        . 'baseline and target, and energy action plans.',
                    'grcmanager'
                ),
                'ti-bolt',
            ],
            StandardRules::ISO45001 => [
                __('ISO 45001: occupational health and safety', 'grcmanager'),
                __(
                    'Occupational health and safety management system: occupational risks and work incidents.',
                    'grcmanager'
                ),
                'ti-helmet',
            ],
            // Issue #1880 : exigences évaluées par entité et registre des obligations.
            StandardRules::ISO37301 => [
                __('ISO 37301: compliance', 'grcmanager'),
                __(
                    'Compliance management system: requirements assessed with their evidence, compliance '
                        . 'obligations with their owner, risk and control, reporting channel.',
                    'grcmanager'
                ),
                'ti-checklist',
            ],
            // Issue #1881 : exigences évaluées par entité, risques types et questionnaire d'intégrité.
            StandardRules::ISO37001 => [
                __('ISO 37001: anti-corruption', 'grcmanager'),
                __(
                    'Anti-bribery management system: requirements assessed with their evidence, typical '
                        . 'corruption risks, integrity questionnaire for third parties.',
                    'grcmanager'
                ),
                'ti-cash-off',
            ],
            StandardRules::TAPA => [
                __('TAPA: supply chain security', 'grcmanager'),
                __(
                    'Security of goods in storage and transport: level, certificate and deadlines of each site, in '
                        . 'its physical security assessment.',
                    'grcmanager'
                ),
                'ti-truck',
            ],
            StandardRules::GDPR => [
                __('GDPR: personal data protection', 'grcmanager'),
                __(
                    'Record of processing activities, data subject requests, data breaches and impact assessments.',
                    'grcmanager'
                ),
                'ti-lock-square',
            ],
            StandardRules::SAPIN2 => [
                __('Sapin II law: anti-corruption measures (France)', 'grcmanager'),
                __(
                    'The eight measures of article 17 of the French law of 9 December 2016, with their '
                        . 'evidence. It is up to you to decide whether the law applies.',
                    'grcmanager'
                ),
                'ti-gavel',
            ],
        ];
    }
}
