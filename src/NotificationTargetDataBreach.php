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
 * Issue #2026 : violation de données inscrite au registre, et délai de 72 h proche ou dépassé. Le titre
 * et la description ne sont jamais repris (voir PrivacyCaseNotificationTarget).
 */
class NotificationTargetDataBreach extends PrivacyCaseNotificationTarget
{
    // Redéclarées ici : le contrôle commun ne lit que les constantes de la classe elle-même.
    public const TARGET_DPO_GROUP = PrivacyCaseNotificationTarget::TARGET_DPO_GROUP;
    public const TARGET_HANDLER = PrivacyCaseNotificationTarget::TARGET_HANDLER;
    public const TARGET_HANDLER_GROUP = PrivacyCaseNotificationTarget::TARGET_HANDLER_GROUP;

    #[Override]
    public function getEvents()
    {
        return [
            DataBreach::NEW_EVENT      => __('New data breach recorded', 'grcmanager'),
            DataBreach::DEADLINE_EVENT => __('Data breach: 72 h deadline close or passed', 'grcmanager'),
        ];
    }

    #[Override]
    protected function prefix(): string
    {
        return 'databreach';
    }

    #[Override]
    protected function details(): array
    {
        $fields = $this->obj->fields ?? [];
        $state = DataBreach::stateOf($fields);

        return [
            'known'    => [
                __('Became known on', 'grcmanager'), (string) Html::convDateTime($fields['date_awareness'] ?? null),
            ],
            'deadline' => [__('Deadline', 'grcmanager'), (string) Html::convDateTime($state['deadline'])],
            'state'    => [__('State of the deadline', 'grcmanager'), $state['label']],
        ];
    }
}
