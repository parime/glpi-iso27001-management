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

use GlpiPlugin\Grcmanager\Services\Notification\PrivacyCaseNotificationTarget;
use Html;
use Override;

/**
 * Issue #2026 : nouvelle demande de droits, et échéance de réponse proche ou dépassée. Le demandeur n'est
 * jamais nommé, ni le titre de la demande repris (voir PrivacyCaseNotificationTarget).
 */
class NotificationTargetDataSubjectRequest extends PrivacyCaseNotificationTarget
{
    // Redéclarées ici : le contrôle commun ne lit que les constantes de la classe elle-même.
    public const TARGET_DPO_GROUP = PrivacyCaseNotificationTarget::TARGET_DPO_GROUP;
    public const TARGET_HANDLER = PrivacyCaseNotificationTarget::TARGET_HANDLER;
    public const TARGET_HANDLER_GROUP = PrivacyCaseNotificationTarget::TARGET_HANDLER_GROUP;

    #[Override]
    public function getEvents()
    {
        return [
            DataSubjectRequest::NEW_EVENT      => __('New data subject request', 'grcmanager'),
            DataSubjectRequest::DEADLINE_EVENT => __('Data subject request: deadline close or passed', 'grcmanager'),
        ];
    }

    #[Override]
    protected function prefix(): string
    {
        return 'datasubjectrequest';
    }

    #[Override]
    protected function details(): array
    {
        $fields = $this->obj->fields ?? [];

        return [
            'type'     => [
                __('Right exercised', 'grcmanager'),
                DataSubjectRequest::getTypes()[(string) ($fields['request_type'] ?? '')] ?? '',
            ],
            'received' => [
                __('Date of receipt', 'grcmanager'), (string) Html::convDate($fields['date_received'] ?? null),
            ],
            'deadline' => [__('Deadline', 'grcmanager'), (string) Html::convDate($fields['date_due'] ?? null)],
            'state'    => [__('State of the deadline', 'grcmanager'), DataSubjectRequest::stateOf($fields)['label']],
        ];
    }
}
