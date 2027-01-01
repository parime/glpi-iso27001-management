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

namespace GlpiPlugin\Grcmanager\Services\Notification;

use Dropdown;
use Entity;
use GlpiPlugin\Grcmanager\IsmsRoles;
use GlpiPlugin\Grcmanager\NotificationSupport;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardManagers;
use NotificationTarget;
use Override;

/**
 * Issue #2026 : base des notifications d'un dossier de vie privée (demande de droits, violation de
 * données), désactivées à l'installation.
 *
 * Destinataires proposés : groupe DPO, personne chargée du dossier, groupe chargé. validateSendTo()
 * n'accepte qu'un compte qui lit le registre dans l'entité de la fiche ; seule exception, la boîte du DPO,
 * au choix de l'administrateur, qui ne reçoit que le message court (GenericAddressMessage). Contenu
 * minimal : numéro, entité, échéance et lien, jamais l'identité d'une personne ni un texte libre, car un
 * courriel est lu et conservé hors de GLPI.
 */
abstract class PrivacyCaseNotificationTarget extends NotificationTarget
{
    use \GlpiPlugin\Grcmanager\Traits\CoreNotificationTargetFormTrait;
    use StandardManagerTargets;

    // Hors de la plage des cibles du cœur : sinon GLPI n'appelle jamais addSpecificTargets().
    public const TARGET_DPO_GROUP = IsmsRoles::TARGET_DPO_GROUP;
    /** Issue #2058 : boîte du DPO, message court seulement (jamais ajoutée d'elle-même). */
    public const TARGET_DPO_EMAIL = IsmsRoles::TARGET_DPO_EMAIL;
    public const TARGET_HANDLER = 2030;
    public const TARGET_HANDLER_GROUP = 2031;

    /** Destinataires des notifications créées à l'installation. */
    public const DEFAULT_TARGETS = [self::TARGET_DPO_GROUP, self::TARGET_HANDLER, self::TARGET_HANDLER_GROUP];

    /** Préfixe des balises. */
    abstract protected function prefix(): string;

    /**
     * Valeurs propres au dossier (sans identité ni texte libre), et leur libellé.
     *
     * @return array<string, array{0: string, 1: string}> balise => [libellé, valeur]
     */
    abstract protected function details(): array;

    #[Override]
    public function addAdditionalTargets($event = '')
    {
        $this->addTarget(self::TARGET_DPO_GROUP, __('DPO group (GRC Manager)', 'grcmanager'));
        $this->addTarget(self::TARGET_DPO_EMAIL, __('DPO generic address (GRC Manager)', 'grcmanager'));
        $this->addTarget(self::TARGET_HANDLER, __('Person handling the record', 'grcmanager'));
        $this->addTarget(self::TARGET_HANDLER_GROUP, __('Group handling the record', 'grcmanager'));
    }

    #[Override]
    public function addSpecificTargets($data, $options)
    {
        $target = (int) ($data['items_id'] ?? 0);
        if ($target === self::TARGET_HANDLER) {
            $usersId = (int) ($this->obj->fields['users_id'] ?? 0);
            if ($usersId > 0) {
                $this->addToRecipientsList(['users_id' => $usersId] + NotificationSupport::userInfo($usersId));
            }

            return;
        }
        // Issue #2058 : DPO de l'entité de la fiche, s'il diffère de celui de l'installation.
        $dpo = StandardManagers::contact(StandardRules::GDPR, (int) ($this->obj->fields['entities_id'] ?? 0));
        if ($target === self::TARGET_DPO_EMAIL) {
            $this->addGenericAddress($dpo['email']);

            return;
        }
        $groupsId = match ($target) {
            self::TARGET_DPO_GROUP     => $dpo['group_id'],
            self::TARGET_HANDLER_GROUP => (int) ($this->obj->fields['groups_id'] ?? 0),
            default                    => 0,
        };
        if ($groupsId > 0) {
            $this->addForGroup(0, $groupsId);
        }
    }

    #[Override]
    public function validateSendTo($event, array $infos, $notify_me = false, $emitter = null)
    {
        if ($this->isGenericAddress($infos)) {
            return $this->acceptGenericAddress((string) $event, $infos);
        }

        return NotificationSupport::canReceive(
            (int) ($infos['users_id'] ?? 0),
            (int) ($this->obj->fields['entities_id'] ?? 0),
            false,
            [ProcessingActivity::RIGHTNAME => READ]
        ) && parent::validateSendTo($event, $infos, $notify_me, $emitter);
    }

    #[Override]
    public function addDataForTemplate($event, $options = [])
    {
        $prefix = $this->prefix();
        $id = (int) ($this->obj->fields['id'] ?? 0);
        $values = [
            'action' => $this->getAllEvents()[$event] ?? '',
            'id'     => (string) $id,
            'entity' => (string) Dropdown::getDropdownName(
                Entity::getTable(),
                (int) ($this->obj->fields['entities_id'] ?? 0)
            ),
            'url'    => $this->formatURL(
                $options['additionnaloption']['usertype'] ?? self::GLPI_USER,
                ($this->obj !== null ? $this->obj::class : '') . '_' . $id
            ),
        ] + array_map(static fn (array $detail): string => $detail[1], $this->details());
        foreach ($values as $tag => $value) {
            $this->data["##$prefix.$tag##"] = $value;
        }

        $this->getTags();
        foreach ($this->tag_descriptions[NotificationTarget::TAG_LANGUAGE] as $tag => $description) {
            $this->data[$tag] ??= $description['label'];
        }
    }

    #[Override]
    public function getTags()
    {
        $tags = [
            'action' => _n('Event', 'Events', 1),
            'id'     => __('ID'),
            'entity' => Entity::getTypeName(1),
            'url'    => __('Open the record in GLPI', 'grcmanager'),
        ] + array_map(static fn (array $detail): string => $detail[0], $this->details());
        foreach ($tags as $tag => $label) {
            $this->addTagToList(['tag' => $this->prefix() . '.' . $tag, 'label' => $label, 'value' => true]);
        }
        asort($this->tag_descriptions);
    }
}
