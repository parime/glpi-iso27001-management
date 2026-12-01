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

namespace GlpiPlugin\Grcmanager;

use Html;
use Notification;
use NotificationTarget;
use Override;

/**
 * GLPI notification target for Risk (Sprint 2 review-date reminders, see
 * src/Services/Risk/ReviewReminderService.php and its Cron entry point
 * Risk::cronReviewreminder()). Class name/file location are dictated by GLPI core
 * (NotificationTarget::getInstanceClass()): for a plugin item "Risk", GLPI expects
 * a global class "NotificationTargetRisk" in "inc/notificationtargetrisk.class.php"
 * (isPluginItemType()'s regex splits "Grcmanager"/"Risk", Toolbox's plugin filename resolution
 * lowercases the remainder), confirmed by reading GLPI 11 core (src/NotificationTarget.php,
 * src/autoload/misc-functions.php), no prior art for this in the sibling plugins of this author.
 */
class NotificationTargetRisk extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;

    // Issue #1196 : hors de la plage des cibles du cœur, sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_TREATMENT_OWNERS = 1893;
    public const TARGET_RISK_MANAGERS = 1894;

    #[Override]
    public function getEvents()
    {
        return [
            Risk::REVIEW_DUE_EVENT => __('Risk review due', 'grcmanager'),
            RiskTargetAlert::EVENT => __('Plan completed, target not reached', 'grcmanager'),
        ];
    }

    /**
     * Default recipient: the risk's own owner (`users_id`), same generic "item owner" resolution
     * GLPI core uses for any CommonDBTM with a `users_id` field (NotificationTarget::addItemOwner(),
     * confirmed by reading src/NotificationTarget.php), no plugin-specific target logic needed.
     */
    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(Notification::ITEM_USER, __('Risk owner', 'grcmanager'));
        if ($event === '' || $event === RiskTargetAlert::EVENT) {
            $this->addTarget(self::TARGET_TREATMENT_OWNERS, __('Treatment action owners', 'grcmanager'));
            $this->addTarget(
                self::TARGET_RISK_MANAGERS,
                sprintf(
                    __('Profile "%s" in the entity of the risk', 'grcmanager'),
                    RiskProfiles::definitions()['risk_manager']['name']
                )
            );
        }
    }

    /**
     * Issue #1196 : responsables des actions du plan de traitement, et personnes du profil
     * « GRC - Gestionnaire des risques » (créé depuis la configuration, onglet Risques ; aucun
     * destinataire tant qu'il n'existe pas). Chacun est ensuite filtré par validateSendTo().
     */
    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $riskId = (int) ($this->obj->fields['id'] ?? 0);
        switch ((int) ($data['items_id'] ?? 0)) {
            case self::TARGET_TREATMENT_OWNERS:
                $owners = [];
                foreach (RiskTreatmentAction::getActionsForRisk($riskId) as $action) {
                    $owners[(int) ($action['users_id'] ?? 0)] = true;
                }
                foreach (array_keys($owners) as $usersId) {
                    if ($usersId > 0) {
                        $this->addToRecipientsList(['users_id' => $usersId] + NotificationSupport::userInfo($usersId));
                    }
                }
                break;

            case self::TARGET_RISK_MANAGERS:
                $profileId = RiskProfiles::existingId('risk_manager');
                if ($profileId > 0) {
                    $this->addForProfile($profileId);
                }
                break;
        }
    }

    /**
     * Issue #1196 : le courriel du plan terminé sans atteindre la cible ne part qu'à un compte GLPI
     * qui peut lire ce risque (droit des registres sensibles sur un profil valable dans son entité),
     * quelle que soit la cible choisie.
     */
    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        if ($event === RiskTargetAlert::EVENT) {
            $fields = $this->obj->fields ?? [];
            if (
                !NotificationSupport::canReceive(
                    (int) ($infos['users_id'] ?? 0),
                    (int) ($fields['entities_id'] ?? 0),
                    (bool) ($fields['is_recursive'] ?? false),
                    [Risk::RIGHTNAME => READ]
                )
            ) {
                return false;
            }
        }

        return parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        $events = $this->getAllEvents();
        /** @var Risk $risk */
        $risk   = $this->obj;

        $categories = Risk::getCategories();
        $levels     = Risk::getRiskLevels();

        $this->data['##risk.action##']     = $events[$event] ?? '';
        $this->data['##risk.title##']      = $risk->fields['title'] ?? '';
        $this->data['##risk.category##']   = $categories[$risk->fields['category'] ?? ''] ?? '';
        $this->data['##risk.risklevel##']  = $levels[$risk->fields['risk_level'] ?? ''] ?? '';
        $this->data['##risk.reviewdate##'] = Html::convDate($risk->fields['review_date'] ?? null);
        // Issue #1196 : efficacité du traitement, même règle que la fiche (RiskEffectiveness::forRisk()).
        $effectiveness = RiskEffectiveness::forRisk($risk->fields);
        $style = RiskEffectiveness::stateStyle($effectiveness['state']);
        $this->data['##risk.effectiveness##']     = $style['label'];
        $this->data['##risk.effectivenesshelp##'] = $style['help'];
        $this->data['##risk.targetlevel##']       = $levels[$risk->fields['target_level'] ?? ''] ?? '';
        $this->data['##risk.residuallevel##']     = $levels[$risk->fields['residual_level'] ?? ''] ?? '';
        $this->data['##risk.actionsdone##']       = sprintf('%d/%d', $effectiveness['done'], $effectiveness['total']);
        $this->data['##risk.url##']        = $this->formatURL(
            $options['additionnaloption']['usertype'] ?? self::GLPI_USER,
            Risk::class . '_' . $risk->getID()
        );
        // Registre sensible : e-mail sans détail par défaut (SensitiveNotification).
        if (\GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification::isMinimal()) {
            $this->data = \GlpiPlugin\Grcmanager\Services\Notification\SensitiveNotification::reduce($this->data, [
                '##risk.title##' => sprintf(__('Risk no. %d', 'grcmanager'), (int) ($risk->fields['id'] ?? 0)),
            ], ['##risk.category##', '##risk.risklevel##', '##risk.targetlevel##', '##risk.residuallevel##']);
        }

        $this->getTags();
        foreach ($this->tag_descriptions[NotificationTarget::TAG_LANGUAGE] as $tag => $values) {
            if (!isset($this->data[$tag])) {
                $this->data[$tag] = $values['label'];
            }
        }
    }

    #[Override]
    public function getTags()
    {
        $tags = [
            'risk.action'     => _n('Event', 'Events', 1),
            'risk.title'      => __('Title', 'grcmanager'),
            'risk.category'   => __('Category', 'grcmanager'),
            'risk.risklevel'  => __('Risk level', 'grcmanager'),
            'risk.reviewdate' => __('Review date', 'grcmanager'),
            'risk.effectiveness'     => __('Effectiveness of the treatment', 'grcmanager'),
            'risk.effectivenesshelp' => __('Description'),
            'risk.targetlevel'       => __('Target risk level', 'grcmanager'),
            'risk.residuallevel'     => __('Residual risk level', 'grcmanager'),
            'risk.actionsdone'       => __('Actions completed', 'grcmanager'),
            'risk.url'        => __('URL'),
        ];

        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $tag, 'label' => $label, 'value' => true]);
        }

        asort($this->tag_descriptions);
    }
}
