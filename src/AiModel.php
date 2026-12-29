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

use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\AiModelBase;
use GlpiPlugin\Grcmanager\Install\AiResourceTables as Tables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiResourceRules as Rules;
use GlpiPlugin\Grcmanager\Traits\AiResourceRegisterTrait;
use Log;
use Software;
use Supplier;
use User;

/**
 * Issue #1892 : modèle utilisé par un ou plusieurs systèmes d'IA (origine, licence, fournisseur et logiciel
 * de GLPI). Ses versions, leur mise en production, leurs vérifications et leurs validations sont dans
 * l'onglet AiModelVersion. Un modèle dont une version a été vérifiée ou validée ne se supprime plus.
 */
class AiModel extends AiModelBase
{
    use AiResourceRegisterTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    public static function getTable($classname = null)
    {
        return Tables::MODELS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('AI model', 'AI models', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-brain';
    }

    public function post_updateItem($history = true)
    {
        parent::post_updateItem($history);
        $this->noteChangedLinks((bool) $history);
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(AiModelVersion::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    /** @return array<string, string> */
    public static function providerLabels(): array
    {
        return [
            Rules::PROVIDER_SUPPLIER => __('Bought or subscribed from a supplier', 'grcmanager'),
            Rules::PROVIDER_INTERNAL => __('Developed or trained by the organisation', 'grcmanager'),
            Rules::PROVIDER_OPEN     => __('Published by a third party (open weights or open source)', 'grcmanager'),
        ];
    }

    private static function linkFields(): array
    {
        return ['suppliers_id' => Supplier::class, 'softwares_id' => Software::class, 'users_id_owner' => User::class];
    }

    private static function linkLabels(): array
    {
        return ['suppliers_id' => Supplier::getTypeName(1), 'softwares_id' => Software::getTypeName(1)];
    }

    private static function choicesByField(): array
    {
        return ['provider_type' => self::providerLabels()];
    }

    private function cleanInput(array $input): array
    {
        if (array_key_exists('provider_type', $input)) {
            $input['provider_type'] = Rules::choice(
                $input['provider_type'],
                Rules::PROVIDERS,
                Rules::PROVIDER_SUPPLIER
            );
        }
        if (array_key_exists('license', $input)) {
            $input['license'] = Rules::text($input['license'], 255);
        }

        return $input;
    }

    /** Une validation prononcée se garde : le modèle se retire du service, il ne se supprime pas. */
    public function pre_deleteItem()
    {
        if (AiModelVersion::hasRecords((int) $this->getID())) {
            return self::refuse(__(
                'This model has recorded verifications or validations: they are kept. Give its versions an end of use '
                    . 'date instead of deleting it.',
                'grcmanager'
            ));
        }

        return parent::pre_deleteItem();
    }

    public function cleanDBonPurge()
    {
        AiSystemResource::forgetResource(self::class, (int) $this->getID());
        AiModelVersion::forgetModel((int) $this->getID());
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        TemplateRenderer::getInstance()->display('@grcmanager/ai_model_form.html.twig', [
            'item'         => $this,
            'params'       => $options,
            'providers'    => self::providerLabels(),
            'shown'        => $this->shownLinks(),
            'versions'     => $this->isNewItem() ? [] : AiModelVersion::describeAll([(int) $this->getID()]),
            'versions_url' => $this->isNewItem() ? '' : AiModelVersion::tabURL((int) $this->getID()),
        ]);
        $this->showUsedBy();

        return true;
    }

    public function rawSearchOptions()
    {
        return [
            ...self::commonColumns(),
            self::column(6, 'provider_type', __('Origin', 'grcmanager'), 'specific'),
            self::column(7, 'license', __('Licence or terms of use', 'grcmanager'), 'string'),
            self::column(8, 'description', __('Description'), 'text'),
        ];
    }

    /** En-tête du registre : versions en production, et celles qui n'ont pas de validation favorable. */
    public static function showOverview(): void
    {
        $models = self::rowsOf();
        $versions = AiModelVersion::describeAll(array_keys($models));
        $toValidate = [];
        $production = 0;
        foreach ($versions as $version) {
            $production += $version['in_production'] ? 1 : 0;
            if (!$version['retired'] && !$version['validated']) {
                $toValidate[] = [
                    'label'  => sprintf(
                        __('%1$s, version %2$s', 'grcmanager'),
                        (string) $models[$version['model_id']]['name'],
                        $version['name']
                    ),
                    'url'    => AiModelVersion::tabURL($version['model_id']),
                    'badges' => array_merge(
                        [$version['state']],
                        $version['in_production'] ? [AiModelVersion::productionBadge()] : []
                    ),
                ];
            }
        }
        TemplateRenderer::getInstance()->display('@grcmanager/ai_resource_overview.html.twig', [
            'id'         => 'grc-ai-model-overview',
            'title'      => __('Versions to validate', 'grcmanager'),
            'icon'       => self::getIcon(),
            'counts'     => [
                sprintf(__('Models: %d', 'grcmanager'), count($models)),
                sprintf(__('Versions in production: %d', 'grcmanager'), $production),
            ],
            'rows'       => $toValidate,
            'empty'      => __('No version is waiting for a validation.', 'grcmanager'),
            'can_create' => self::canCreate(),
            'add_url'    => self::getFormURL(),
            'add_label'  => __('Add a model', 'grcmanager'),
        ]);
    }
}
