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

/**
 * Issue #1693 : textes de la rubrique des mesures. Avec ISO 27001 active, comme avant (Déclaration
 * d'applicabilité, Annexe A, clause 6.1.3) ; sinon, la rubrique parle des mesures de sécurité et ne
 * propose plus l'approbation de la SoA, page propre à ISO 27001. Règle commune : IsmsWording::pick().
 *
 * Dans un gabarit Twig : call('GlpiPlugin\\Grcmanager\\ControlWording::listHeader').
 */
final class ControlWording
{
    /** Nom de la rubrique dans le menu GRC et dans la liste de démarrage. */
    public static function sectionTitle(): string
    {
        return IsmsWording::pick(
            __('Security controls (SoA)', 'grcmanager'),
            __('Security controls', 'grcmanager')
        );
    }

    /** Description de la rubrique (page d'accueil de la rubrique). */
    public static function sectionDescription(): string
    {
        return IsmsWording::pick(
            __(
                'The security measures of Annex A and the Statement of Applicability: which measures apply, what '
                    . 'blocks them and whether they work.',
                'grcmanager'
            ),
            __('The security controls: which controls apply, what blocks them and whether they work.', 'grcmanager')
        );
    }

    /** Encadré en tête de la liste des mesures. */
    public static function listHeader(): string
    {
        return IsmsWording::pick(
            __(
                'Statement of Applicability (SoA) - ISO/IEC 27001:2022 clause 6.1.3, Annex A (93 controls).',
                'grcmanager'
            ),
            __(
                'Security controls (93 controls): applicability, justification and implementation status of each '
                    . 'control.',
                'grcmanager'
            )
        );
    }

    /**
     * L'approbation de la SoA par la direction est-elle proposée ? Elle est propre à ISO 27001 : sans
     * cette norme, sa page est refusée, et le bouton et les rappels qui y mènent sont masqués.
     */
    public static function soaApprovalOffered(): bool
    {
        return ActiveStandards::isActive(SoaVersion::activeStandard());
    }

    /**
     * Aide de la page des mesures (PageHelp, clé « control »).
     *
     * @return array{purpose: string, expected: string, reference: string}
     */
    public static function help(): array
    {
        return [
            'purpose'   => IsmsWording::pick(
                __(
                    'The Statement of Applicability (SoA): the 93 Annex A controls, each declared applicable or '
                        . 'not, with its justification and implementation status.',
                    'grcmanager'
                ),
                __(
                    'The security controls: the 93 controls of the catalogue, each declared applicable or not, '
                        . 'with its justification and implementation status.',
                    'grcmanager'
                )
            ),
            'expected'  => IsmsWording::pick(
                __(
                    'For each control, state whether it applies, why, and how far its implementation has '
                        . 'progressed. Then have the SoA approved.',
                    'grcmanager'
                ),
                __(
                    'For each control, state whether it applies, why, and how far its implementation has '
                        . 'progressed.',
                    'grcmanager'
                )
            ),
            'reference' => IsmsWording::pick(
                __('ISO 27001, 6.1.3 d)', 'grcmanager'),
                __('Clause 6.1 of the ISO management system standards', 'grcmanager')
            ),
        ];
    }
}
