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

namespace GlpiPlugin\Grcmanager\Feature;

/**
 * Issue #1894 : aide de l'onglet « Classification DORA » d'un incident de sécurité. L'écran est un onglet
 * de l'incident : aucune entrée de menu.
 */
final class DoraClassificationFeature implements PageHelpProvider
{
    public static function pageHelp(): array
    {
        return [
            'doraclassification' => [
                'purpose'   => __(
                    'Helps a financial entity decide whether an ICT-related incident is "major" under DORA, and so '
                        . 'must be reported. Your answers are compared with the thresholds of the regulation, '
                        . 'criterion by criterion.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Answer what you know, save, read the proposal and its explanation, then record your decision and '
                        . 'its reasons. Start again when new facts come up: every version is kept. Then export the '
                        . 'report contents to fill in the tool of your authority.',
                    'grcmanager'
                ),
                'reference' => __(
                    'DORA (Regulation (EU) 2022/2554), articles 18 and 19; Delegated Regulations (EU) 2024/1772 and '
                        . '2025/301; Implementing Regulation (EU) 2025/302.',
                    'grcmanager'
                ),
            ],
        ];
    }
}
