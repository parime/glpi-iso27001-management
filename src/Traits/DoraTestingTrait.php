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

namespace GlpiPlugin\Grcmanager\Traits;

use Dropdown;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\DoraTestFindings;
use GlpiPlugin\Grcmanager\DoraTestLinks;
use GlpiPlugin\Grcmanager\FormPreset;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Dora\ResilienceTestRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Log;
use Supplier;

/**
 * Issue #1893 : socle commun d'un test du programme DORA (DoraTest) et d'un TLPT (DoraTlpt) : fermés tant
 * que leur module n'est pas activé (moduleEnabled()), fonctions testées, choix du fournisseur, constats
 * suivis par des non-conformités (DoraTestFindings).
 */
trait DoraTestingTrait
{
    use QualityRegisterTrait;

    /** Le module de la classe est-il activé (référentiel DORA, et entité désignée pour un TLPT) ? */
    public static function moduleEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::DORA);
    }

    /** Les constats d'un test DORA relèvent du SMSI. */
    public static function activeStandard(): string
    {
        return StandardRules::ISO27001;
    }

    public static function canView(): bool
    {
        return static::moduleEnabled() && (bool) parent::canView();
    }

    public static function canCreate(): bool
    {
        return static::moduleEnabled() && (bool) parent::canCreate();
    }

    public static function canUpdate(): bool
    {
        return static::moduleEnabled() && (bool) parent::canUpdate();
    }

    public static function canDelete(): bool
    {
        return static::moduleEnabled() && (bool) parent::canDelete();
    }

    public static function canPurge(): bool
    {
        return static::moduleEnabled() && (bool) parent::canPurge();
    }

    protected static function fixedFields(): array
    {
        return ['users_id'];
    }

    /** Fonctions envoyées par la fiche (« _functions_sent » : la liste vide est un choix) ; après l'enregistrement. */
    private function saveFunctions(): void
    {
        if (
            isset($this->input['_functions_sent'])
            && DoraTestLinks::saveFunctions($this, $this->input['_functions'] ?? [])
        ) {
            Log::history(
                (int) $this->getID(),
                static::class,
                [0, '', __('Tested functions updated', 'grcmanager')],
                0,
                Log::HISTORY_LOG_SIMPLE_MESSAGE
            );
        }
    }

    public function cleanDBonPurge()
    {
        DoraTestLinks::forget($this);
    }

    /** Une non-conformité par constat : un test peut en avoir plusieurs. */
    public function canCreateNonconformity(): bool
    {
        return DoraTestFindings::canAdd($this) && (bool) Nonconformity::canCreate();
    }

    public function createNonconformity(): int
    {
        return DoraTestFindings::create($this, []);
    }

    /** @return array<string, string> */
    public static function testerLabels(): array
    {
        return [
            ResilienceTestRules::INTERNAL => __('Internal testers', 'grcmanager'),
            ResilienceTestRules::EXTERNAL => __('External testers', 'grcmanager'),
        ];
    }

    /**
     * Variables communes des deux fiches : fonctions testées, testeurs, fournisseurs.
     *
     * @param array<string, mixed> $options fonction reprise de l'adresse (processes_id) à la création
     * @return array<string, mixed>
     */
    private function commonFormData(array $options): array
    {
        $ids = $this->isNewItem()
            ? array_filter([FormPreset::readableId(BusinessProcess::class, (int) ($options['processes_id'] ?? 0))])
            : DoraTestLinks::ids($this, BusinessProcess::class);
        $functions = DoraTestLinks::functions(array_values($ids));

        return [
            'item'             => $this,
            'params'           => $options,
            'can_functions'    => (bool) BusinessProcess::canView(),
            'function_choices' => DoraTestLinks::functionChoices(),
            'function_values'  => array_keys($functions),
            'functions'        => $this->isNewItem() ? [] : $functions,
            'functions_hidden' => count($ids) - count($functions),
            'testers'          => self::testerLabels(),
            'can_suppliers'    => (bool) Supplier::canView(),
        ];
    }

    /** @return array<string, string> */
    private static function withEmpty(array $choices): array
    {
        return ['' => Dropdown::EMPTY_VALUE] + $choices;
    }
}
