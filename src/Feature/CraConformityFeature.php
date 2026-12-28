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
 * Issue #1895 : aide des onglets « Classe et procédure », « Documentation technique » et « Déclaration UE de
 * conformité » d'un produit du Cyber Resilience Act (CraConformity, CraTechnicalFile, CraDeclaration).
 */
final class CraConformityFeature implements PageHelpProvider
{
    public static function pageHelp(): array
    {
        return [
            'craconformity'    => [
                'purpose'   => __(
                    'Helps you decide the class of the product (default, important or critical), then shows '
                        . 'which conformity assessment procedures this class allows, and why.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Describe the core functionality, choose the matching category or "none", say why, save, then '
                        . 'choose the procedure. The plugin only advises: you decide, and each decision is kept '
                        . 'with its author and date.',
                    'grcmanager'
                ),
                'reference' => __(
                    'Regulation (EU) 2024/2847, articles 7, 8, 12, 27 and 32, Annexes III, IV and VIII; '
                        . 'Implementing Regulation (EU) 2025/2392',
                    'grcmanager'
                ),
            ],
            'cratechnicalfile' => [
                'purpose'   => __(
                    'Lists what the technical documentation of the product must contain, with the document that '
                        . 'covers each point.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Attach your files in the Documents tab, then choose the file and the status of each point. '
                        . 'Keep the documentation up to date, at least during the support period.',
                    'grcmanager'
                ),
                'reference' => __('Regulation (EU) 2024/2847, articles 13 and 31, Annex VII', 'grcmanager'),
            ],
            'cradeclaration'   => [
                'purpose'   => __(
                    'Prepares the EU declaration of conformity of the product as a PDF and keeps each approved '
                        . 'version with its fingerprint.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Fill in the manufacturer and the signatory, read the PDF, then approve it. Have it signed '
                        . 'outside GLPI and translate it if the country of sale requires it. Nothing is sent to an '
                        . 'authority.',
                    'grcmanager'
                ),
                'reference' => __('Regulation (EU) 2024/2847, articles 13, 28 and 30, Annex V', 'grcmanager'),
            ],
        ];
    }
}
