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

namespace GlpiPlugin\Grcmanager\Navigation\Section;

use GlpiPlugin\Grcmanager\AcnRequirement;
use GlpiPlugin\Grcmanager\CmmcRegister;
use GlpiPlugin\Grcmanager\Dl125Requirement;
use GlpiPlugin\Grcmanager\Feature\AiSystemFeature;
use GlpiPlugin\Grcmanager\Feature\CraProductFeature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\GrundschutzObject;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\Nist80053Register;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\PciTra;
use GlpiPlugin\Grcmanager\RecyfRequirement;
use GlpiPlugin\Grcmanager\Referentials;
use GlpiPlugin\Grcmanager\SectionRights;

/**
 * Issue #1038 : les référentiels autres que l'ISO 27001 (correspondances, évaluation, référentiels
 * importés) et les registres des déclinaisons nationales de NIS2 (ReCyF, ACN, DL 125/2025), seulement si leur
 * référentiel est activé : ils n'étaient plus joignables que depuis l'évaluation (#1046).
 * Issue #1047 : la création et l'import des référentiels personnalisés sont des réglages, dans la
 * configuration du plugin (CustomFrameworkImportBlock) ; leur évaluation reste ici.
 */
final class RegulationSection extends AbstractSection
{
    /**
     * Registres sans entrée de menu propre : clés de menu de leur page front/. Absents du menu tant que
     * leur référentiel est désactivé (canView() de RecyfRequirement, AcnRequirement et Dl125Requirement
     * le vérifie).
     */
    public const RECYF = 'recyfregister';
    public const ACN = 'acnregister';
    /** Issue #1255 : registre NIS2 Portugal (DL n.º 125/2025). */
    public const DL125 = 'dl125register';

    public static function parent(): string
    {
        return Referentials::class;
    }

    public static function after(): string
    {
        return Nonconformity::class;
    }

    /** Issue #1481 : droit de la rubrique, que la page des référentiels vérifie. */
    public static function right(): string
    {
        return SectionRights::REGULATION;
    }

    public static function title(): string
    {
        return __('Regulations', 'grcmanager');
    }

    public static function hub(): bool
    {
        return true;
    }

    public static function description(): string
    {
        return __(
            'The laws and standards that apply besides ISO 27001 (NIS2 and its national versions, DORA, other '
                . 'frameworks) and how far you comply with them.',
            'grcmanager'
        );
    }

    /** Veille réglementaire (#1869), analyses de risque ciblées de PCI DSS (#1903), attestation Swift (#1886). */
    public static function todoSources(): array
    {
        return [
            'regulatory_qualification', 'regulatory_action', 'pci_tra_review', 'pci_tra_approval', 'swift_attestation',
        ];
    }

    public static function pages(): array
    {
        // Issue #1448 : registres nationaux de NIS2 repliés sous un onglet (barre de 7 onglets au plus,
        // avec la page des correspondances entre référentiels). Issue #1884 : les autres registres d'un pays
        // sont sous l'onglet « Guides nationaux », nom de leur famille dans la configuration.
        $nis2 = __('NIS2 by country', 'grcmanager');

        return [
            // Issue #1869 : évaluation, correspondances et homologations sous un même onglet (barre de 7 onglets
            // au plus, page principale comprise).
            FrameworkAssessment::class => [
                'tab_group'      => FrameworkAssessment::tabGroup(),
                'tab_group_icon' => FrameworkAssessment::getIcon(),
            ],
            self::RECYF => [
                'title'          => RecyfRequirement::getTypeName(2),
                'page'           => '/plugins/grcmanager/front/recyfrequirement.php',
                'icon'           => 'ti ti-flag',
                'rights_of'      => RecyfRequirement::class,
                'tab_group'      => $nis2,
                'tab_group_icon' => 'ti ti-flag',
            ],
            self::ACN => [
                'title'          => AcnRequirement::getTypeName(2),
                'page'           => '/plugins/grcmanager/front/acnrequirement.php',
                'icon'           => 'ti ti-flag',
                'rights_of'      => AcnRequirement::class,
                'tab_group'      => $nis2,
                'tab_group_icon' => 'ti ti-flag',
            ],
            self::DL125 => [
                'title'          => Dl125Requirement::getTypeName(2),
                'page'           => '/plugins/grcmanager/front/dl125requirement.php',
                'icon'           => 'ti ti-flag',
                'rights_of'      => Dl125Requirement::class,
                'tab_group'      => $nis2,
                'tab_group_icon' => 'ti ti-flag',
            ],
        ];
    }

    /** Issue #1949 : la barre d'onglets tient sur une ligne à 1280 px de large. */
    public static function tabLabels(): array
    {
        return [
            Referentials::class                         => _x('tab', 'Frameworks', 'grcmanager'),
            CraProductFeature::industryGroup()['label'] => _x('tab', 'Industries', 'grcmanager'),
            AiSystemFeature::aiGroup()['label']         => _x('tab', 'Artificial intelligence', 'grcmanager'),
            PciTra::class                               => _x('tab', 'PCI DSS analyses', 'grcmanager'),
            // Noms propres, identiques dans toutes les langues.
            Nist80053Register::class                    => 'NIST 800-53',
            CmmcRegister::class                         => 'CMMC',
            GrundschutzObject::class                    => 'IT-Grundschutz',
        ];
    }
}
