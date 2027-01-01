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

use CommonGLPI;
use GlpiPlugin\Grcmanager\NotificationSupport;
use GlpiPlugin\Grcmanager\StandardManagers;

/**
 * Issue #2058 : destinataires « responsable de la norme (groupe) » et « adresse générique de la norme ».
 * Proposés, jamais ajoutés d'eux-mêmes à une notification.
 *
 * La classe appelle addStandardManagerTargets() dans addAdditionalTargets(), addStandardManagerRecipients()
 * dans addSpecificTargets(), et commence validateSendTo() par isGenericAddress() : une adresse générique n'a
 * pas de compte, les contrôles de droits de la classe ne s'appliquent pas à elle, son message court si
 * (GenericAddressMessage).
 *
 * Une notification confidentielle n'utilise que addGenericAddress(), pour le DPO.
 *
 * @phpstan-require-extends \NotificationTarget
 */
trait StandardManagerTargets
{
    /** Cibles propres au plugin, hors de la plage du cœur. */
    public const TARGET_STANDARD_GROUP = StandardManagers::TARGET_GROUP;
    public const TARGET_STANDARD_EMAIL = StandardManagers::TARGET_EMAIL;

    protected function addStandardManagerTargets(): void
    {
        $this->addTarget(StandardManagers::TARGET_GROUP, __('Manager of the standard (group)', 'grcmanager'));
        $this->addTarget(
            StandardManagers::TARGET_EMAIL,
            __('Generic address of the standard (short message with a link)', 'grcmanager')
        );
    }

    /**
     * @param array<string, mixed> $data ligne de glpi_notificationtargets
     */
    protected function addStandardManagerRecipients(array $data): void
    {
        if (!$this->obj instanceof CommonGLPI) {
            return;
        }
        switch ((int) ($data['items_id'] ?? 0)) {
            case StandardManagers::TARGET_GROUP:
                foreach (StandardManagers::groupRecipients($this->obj) as $usersId) {
                    $this->addToRecipientsList(['users_id' => $usersId] + NotificationSupport::userInfo($usersId));
                }
                break;

            case StandardManagers::TARGET_EMAIL:
                foreach (StandardManagers::emailRecipients($this->obj) as $email) {
                    $this->addGenericAddress($email);
                }
                break;
        }
    }

    protected function addGenericAddress(string $email): void
    {
        global $CFG_GLPI;

        if ($email === '' || !$this->isMailMode()) {
            return;
        }
        $this->addToRecipientsList([
            'email'    => $email,
            'language' => (string) ($CFG_GLPI['language'] ?? 'en_GB'),
            // Repère du destinataire : GLPI ne connaît pas ce type, il n'écrit donc aucun lien pour lui.
            'usertype' => StandardManagers::GENERIC_USERTYPE,
        ]);
    }

    /**
     * @param array<string, mixed> $infos destinataire
     */
    protected function isGenericAddress(array $infos): bool
    {
        return ($infos['additionnaloption']['usertype'] ?? null) === StandardManagers::GENERIC_USERTYPE;
    }

    /**
     * Accepte l'adresse générique et prépare son message court.
     *
     * @param array<string, mixed> $infos destinataire
     */
    protected function acceptGenericAddress(string $event, array $infos): bool
    {
        $email = (string) ($infos['email'] ?? '');
        if ($email === '' || !$this->obj instanceof CommonGLPI) {
            return false;
        }
        GenericAddressMessage::prepare(
            $this,
            $this->obj,
            $event,
            $email,
            (string) ($infos['language'] ?? ''),
            max(1, (int) ($this->options['count'] ?? 1))
        );

        return true;
    }
}
