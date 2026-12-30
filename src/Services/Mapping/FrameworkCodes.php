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

namespace GlpiPlugin\Grcmanager\Services\Mapping;

use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\Services\C5\C5CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Care\CareCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\AiActCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\AnssiHygieneCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\CisControlsCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\DoraCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Etsi319401CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\HdsCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso20000CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso22301CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso23894CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso27017CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso27018CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso27090CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso27701CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso42001CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\MonServiceSecuriseCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Nis2ImplementingCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\NistCsfCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\PciDssCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\ScfCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Soc2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Cra\CraCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\CyberEssentials\CeCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Ens\EnsCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Iec62443\Iec62443CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Ii901\Ii901Catalog;
use GlpiPlugin\Grcmanager\Services\Incident\Iso27035Catalog;
use GlpiPlugin\Grcmanager\Services\Red\RedCatalog;
use GlpiPlugin\Grcmanager\Services\Rgs\RgsCatalog;
use GlpiPlugin\Grcmanager\Services\Risk\Iso27036Catalog;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Tisax\TisaxCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\UsFederal\CmmcCatalog;

/**
 * Issue #1448 : exigences connues d'un référentiel, pour vérifier les codes d'une table de
 * correspondance et afficher leur intitulé. Référentiels intégrés : leur catalogue embarqué ;
 * référentiels personnalisés : leurs exigences non retirées (CustomFrameworkCatalog). Les normes de
 * système de management (ISO 9001, ISO 14001...) et les registres propres (ReCyF, ACN, DL 125/2025,
 * MITRE ATLAS) n'ont pas de liste ici : leurs codes sont acceptés tels qu'écrits, signalés « non
 * vérifiés ».
 */
final class FrameworkCodes
{
    /** Préfixe des normes de système de management (clés de StandardRules) parmi les référentiels. */
    public const STANDARD_PREFIX = 'standard_';

    /**
     * Catalogue embarqué de chaque référentiel intégré : classe et constante des exigences.
     */
    private const CATALOGS = [
        FrameworkSelection::ISO27001     => [ControlCatalogDefaults::class, 'CONTROLS'],
        FrameworkSelection::NIS2         => [Nis2CatalogDefaults::class, 'REQUIREMENTS'],
        FrameworkSelection::ANSSI        => [AnssiHygieneCatalogDefaults::class, 'MEASURES'],
        FrameworkSelection::NIST_CSF     => [NistCsfCatalogDefaults::class, 'SUBCATEGORIES'],
        FrameworkSelection::CIS_CONTROLS => [CisControlsCatalogDefaults::class, 'SAFEGUARDS'],
        FrameworkSelection::ISO27090     => [Iso27090CatalogDefaults::class, 'TOPICS'],
        FrameworkSelection::DORA         => [DoraCatalogDefaults::class, 'REQUIREMENTS'],
        FrameworkSelection::ISO27701     => [Iso27701CatalogDefaults::class, 'OBJECTIVES'],
        FrameworkSelection::ISO22301     => [Iso22301CatalogDefaults::class, 'REQUIREMENTS'],
        FrameworkSelection::ISO42001     => [Iso42001CatalogDefaults::class, 'OBJECTIVES'],
        FrameworkSelection::PCI_DSS      => [PciDssCatalogDefaults::class, 'REQUIREMENTS'],
        FrameworkSelection::SOC2         => [Soc2CatalogDefaults::class, 'CRITERIA'],
        FrameworkSelection::AI_ACT       => [AiActCatalogDefaults::class, 'ARTICLES'],
        FrameworkSelection::HDS          => [HdsCatalogDefaults::class, 'REQUIREMENTS'],
        // Issue #1883 : prérequis et objectifs du programme CaRE.
        FrameworkSelection::CARE         => [CareCatalogDefaults::class, 'OBJECTIVES'],
        FrameworkSelection::ETSI_319401  => [Etsi319401CatalogDefaults::class, 'REQUIREMENTS'],
        FrameworkSelection::SCF          => [ScfCatalogDefaults::class, 'DOMAINS'],
        FrameworkSelection::NIS2_2690    => [Nis2ImplementingCatalogDefaults::class, 'REQUIREMENTS'],
        FrameworkSelection::ISO27017     => [Iso27017CatalogDefaults::class, 'OBJECTIVES'],
        FrameworkSelection::ISO27018     => [Iso27018CatalogDefaults::class, 'OBJECTIVES'],
        // Issue #1870 : questions du VDA ISA (données dans resources/tisax-isa.json).
        FrameworkSelection::TISAX        => [TisaxCatalogDefaults::class, 'questions'],
        // Issue #1877 : points ISO/IEC 27035 (données dans resources/iso27035.json).
        FrameworkSelection::ISO27035     => [Iso27035Catalog::class, 'requirements'],
        // Issue #1809 : exigences de l'Annexe I du Cyber Resilience Act.
        FrameworkSelection::CRA          => [CraCatalogDefaults::class, 'REQUIREMENTS'],
        // Issue #1879 : exigences des normes EN 18031 (resources/en18031.json).
        FrameworkSelection::EN18031      => [RedCatalog::class, 'requirements'],
        // Issue #1810 : catalogue lu par une méthode (données dans resources/iso20000-1.json).
        FrameworkSelection::ISO20000     => [Iso20000CatalogDefaults::class, 'requirements'],
        // Issue #1871 : deux volets de l'IEC 62443 (données dans resources/iec-62443.json).
        FrameworkSelection::IEC62443     => [Iec62443CatalogDefaults::class, 'requirements'],
        // Issue #1872 : critères BSI C5 (données dans resources/bsi-c5-2026.json).
        FrameworkSelection::BSI_C5       => [C5CatalogDefaults::class, 'criteria'],
        // Issue #1874 : mesures de l'Annexe II de l'ENS (données dans resources/ens-rd311-2022.json).
        FrameworkSelection::ENS_ES       => [EnsCatalogDefaults::class, 'measures'],
        // Issue #1882 : articles et règles de l'II 901 (données dans resources/ii901.json).
        FrameworkSelection::II901        => [Ii901Catalog::class, 'rules'],
        // Issue #1882 : sections du RGS 2.0 (données dans resources/rgs.json).
        FrameworkSelection::RGS          => [RgsCatalog::class, 'rules'],
        // Issue #1876 : points ISO/IEC 27036-2 (données dans resources/iso27036.json).
        FrameworkSelection::ISO27036     => [Iso27036Catalog::class, 'requirements'],
        // Issue #1878 : articles d'ISO/IEC 23894.
        FrameworkSelection::ISO23894     => [Iso23894CatalogDefaults::class, 'OBJECTIVES'],
        // Issue #1884 : repères de ce plugin, le texte du NCSC ne numérote pas ses exigences.
        FrameworkSelection::CYBER_ESSENTIALS => [CeCatalogDefaults::class, 'REQUIREMENTS'],
        // Issue #1886 : identifiants du CSCF de Swift, libellés du projet.
        FrameworkSelection::SWIFT_CSCF   => [SwiftCatalogDefaults::class, 'REQUIREMENTS'],
        // Issue #1885 : exigences du niveau 2 du CMMC (numéros seulement).
        FrameworkSelection::CMMC         => [CmmcCatalog::class, 'REQUIREMENTS'],
    ];

    /** Clé d'une norme de système de management parmi les référentiels. */
    public static function standardKey(string $standard): string
    {
        return self::STANDARD_PREFIX . $standard;
    }

    /**
     * Codes des exigences du référentiel, dans l'ordre du catalogue ; null si le plugin n'en connaît
     * pas la liste (codes non vérifiés).
     *
     * @return list<string>|null
     */
    public static function codes(string $key): ?array
    {
        $titles = self::titles($key);

        return $titles === null ? null : array_map('strval', array_keys($titles));
    }

    /**
     * Issue #1448 (lot 3) : identifiant OSCAL de chaque exigence d'un référentiel personnalisé
     * importé d'un catalogue OSCAL (« ac-2.1 » pour la mesure de code « AC-02(01) » du NIST SP 800-53), pour lire une
     * table de correspondance OSCAL, qui cite les mesures par leur identifiant. Vide pour les autres
     * référentiels : leurs codes sont cherchés tels qu'écrits, sans tenir compte de la casse.
     *
     * @return array<string, string> identifiant OSCAL en minuscules => code de l'exigence
     */
    public static function oscalIds(string $key): array
    {
        $id = CustomFrameworkCatalog::idFromKey($key);
        if ($id === null) {
            return [];
        }
        $aliases = [];
        foreach (CustomFramework::profileRequirements($id) as $requirement) {
            if ($requirement['oscal_id'] !== '') {
                $aliases[mb_strtolower($requirement['oscal_id'])] = $requirement['code'];
            }
        }

        return $aliases;
    }

    /**
     * Intitulé de chaque exigence, dans la langue de la session quand le catalogue la porte
     * (sinon anglais, puis français) ; '' quand le catalogue n'a que le code.
     *
     * @return array<string, string>|null code => intitulé ; null si la liste n'est pas connue
     */
    public static function titles(string $key): ?array
    {
        if (CustomFrameworkCatalog::isCustomKey($key)) {
            $framework = CustomFrameworkCatalog::all()[$key] ?? null;
            if ($framework === null) {
                return null;
            }
            $titles = [];
            foreach ($framework['requirements'] as $code => $requirement) {
                $titles[(string) $code] = $requirement['title'];
            }

            return $titles;
        }
        if ($key === FrameworkSelection::MSS) {
            return self::mssMeasures();
        }
        if ($key === FrameworkSelection::SECNUMCLOUD) {
            // Issue #1813 : codes des deux perspectives (prestataire et client).
            return array_map(
                static fn (array $entry): string => self::title($entry),
                SecNumCloudCatalogDefaults::allEntries()
            );
        }
        if (!isset(self::CATALOGS[$key])) {
            return null;
        }
        [$class, $constant] = self::CATALOGS[$key];
        $titles = [];
        $entries = defined($class . '::' . $constant)
            ? constant($class . '::' . $constant)
            : call_user_func([$class, $constant]);
        foreach ((array) $entries as $code => $entry) {
            $titles[(string) $code] = is_array($entry) ? self::title($entry) : '';
        }

        return $titles;
    }

    /**
     * Mesures de MonServiceSécurisé : les codes sont les mesures de chaque thème, l'intitulé celui
     * du thème.
     *
     * @return array<string, string>
     */
    private static function mssMeasures(): array
    {
        $titles = [];
        foreach (MonServiceSecuriseCatalogDefaults::THEMES as $theme) {
            $label = self::title($theme);
            foreach ($theme['measures'] as $measure) {
                $titles[(string) $measure] = $label;
            }
        }

        return $titles;
    }

    /**
     * @param array<string, mixed> $entry
     */
    private static function title(array $entry): string
    {
        foreach (['title_', ''] as $prefix) {
            $value = CatalogLanguage::pick($entry, $prefix);
            if ($value !== '') {
                return $value;
            }
        }

        return is_string($entry['text'] ?? null) ? $entry['text'] : '';
    }
}
