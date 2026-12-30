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

namespace GlpiPlugin\Grcmanager\Services\Control;

/**
 * Issue #403 : référentiels de conformité activables un par un. Logique pure (aucune dépendance à
 * GLPI) : la lecture et l'écriture du réglage sont dans FrameworkConfig.
 *
 * Le réglage enregistre les référentiels DÉSACTIVÉS, pas les actifs : une installation existante
 * (réglage absent) garde tout actif, et un référentiel ajouté plus tard est actif par défaut.
 * Désactiver ne supprime rien : seuls l'affichage et les calculs l'ignorent.
 */
final class FrameworkSelection
{
    public const ISO27001 = 'iso27001';
    public const NIS2 = 'nis2';
    public const ANSSI = 'anssi';
    public const NIST_CSF = 'nist_csf';
    public const CIS_CONTROLS = 'cis_controls';
    public const ISO27090 = 'iso27090';
    public const DORA = 'dora';
    public const ISO27701 = 'iso27701';
    public const ISO22301 = 'iso22301';
    public const ISO42001 = 'iso42001';
    public const PCI_DSS = 'pci_dss';
    public const SOC2 = 'soc2';
    public const AI_ACT = 'ai_act';
    public const HDS = 'hds';
    /** Issue #878 : MonServiceSécurisé (ANSSI), ETSI EN 319 401 et Secure Controls Framework. */
    public const MSS = 'mss';
    public const ETSI_319401 = 'etsi_319401';
    public const SCF = 'scf';
    /** Issue #1870 : questionnaire VDA ISA des évaluations TISAX (filière automobile), registre par entité. */
    public const TISAX = 'tisax';
    /** Issue #703 : misure di sicurezza di base NIS2 italiennes (déterminazione ACN). */
    public const ACN_IT = 'acn_it';
    /**
     * Issue #1053 : ReCyF (ANSSI), déclinaison France de NIS2. Avant, son registre suivait NIS2 sans
     * réglage propre ; il est désormais coché sous NIS2 (et dans le bloc ANSSI).
     */
    public const RECYF = 'recyf';
    /**
     * Issue #1255 : Decreto-Lei n.º 125/2025 et Regulamento n.º 756/2026 (CNCS), déclinaison Portugal
     * de NIS2, avec son registre par entité.
     */
    public const DL125_PT = 'dl125_pt';
    /**
     * Issue #1874 : Esquema Nacional de Seguridad (Espagne, Real Decreto 311/2022), registre par entité.
     * Texte national propre, indépendant de NIS2.
     */
    public const ENS_ES = 'ens_es';
    /**
     * Issue #617 : règlement d'exécution (UE) 2024/2690 de la Commission, exigences techniques et
     * méthodologiques de NIS2 pour les fournisseurs de services numériques (nuage, centres de données,
     * services gérés, DNS, services de confiance...).
     */
    public const NIS2_2690 = 'nis2_2690';
    /**
     * Issue #880 : catalogue MITRE ATLAS (menaces sur les systèmes d'IA), consultable dans le catalogue
     * de risques et rattachable aux risques ; pas de score.
     */
    public const MITRE_ATLAS = 'mitre_atlas';
    /**
     * Issue #1689 : ISO/IEC 27017 (sécurité des services cloud) et ISO/IEC 27018 (données personnelles
     * dans le cloud public), en complément d'ISO 27001.
     */
    public const ISO27017 = 'iso27017';
    public const ISO27018 = 'iso27018';
    /** Issue #1878 : ISO/IEC 23894, gestion des risques liés à l'IA, avec une grille par système (AiSystemRisk). */
    public const ISO23894 = 'iso23894';
    /**
     * Issue #1876 : ISO/IEC 27036 (relations avec les fournisseurs), registre par entité et étapes suivies
     * pour chaque fournisseur.
     */
    public const ISO27036 = 'iso27036';
    /**
     * Issue #1809 : Cyber Resilience Act (règlement (UE) 2024/2847), exigences de l'Annexe I évaluées
     * par produit (CraProduct).
     */
    public const CRA = 'cra';

    /**
     * Issue #1810 : ISO/IEC 20000-1 (système de management des services IT), avec les preuves tirées
     * des objets ITIL de GLPI.
     */
    public const ISO20000 = 'iso20000';

    /** Issue #1872 : BSI C5:2026, critères de sécurité du cloud (Allemagne), registre par entité. */
    public const BSI_C5 = 'bsi_c5';

    /**
     * Issue #1871 : IEC 62443 (systèmes industriels), programme de l'exploitant (2-1) et exigences
     * système (3-3), registre par entité (Iec62443Requirement).
     */
    public const IEC62443 = 'iec62443';

    /**
     * Issue #1813 : SecNumCloud (ANSSI), qualification des prestataires de services cloud, vu du
     * prestataire ou du client (SecNumCloudConfig).
     */
    public const SECNUMCLOUD = 'secnumcloud';
    /**
     * Issue #1883 : programme CaRE (ministère de la Santé et Agence du numérique en santé), registre des
     * prérequis et objectifs par entité. Indépendant de HDS et de NIS2.
     */
    public const CARE = 'care';

    /**
     * Issue #1882 : instruction interministérielle n° 901 (systèmes sensibles et Diffusion Restreinte),
     * registre propre par système homologué.
     */
    public const II901 = 'ii901';

    /** Issue #1882 : référentiel général de sécurité (RGS 2.0), registre propre par système homologué. */
    public const RGS = 'rgs';

    /**
     * Issue #1877 : ISO/IEC 27035 (gestion des incidents de sécurité), registre par entité et indicateurs
     * lus dans le module des incidents.
     */
    public const ISO27035 = 'iso27035';

    /**
     * Issue #1879 : équipements radio (directive RED, EN 18031), évalués par produit du registre du CRA
     * (RedAssessment) ; actif seulement avec le CRA.
     */
    public const EN18031 = 'en18031';

    /** Issue #1884 : Cyber Essentials (NCSC, Royaume-Uni), registre par entité. */
    public const CYBER_ESSENTIALS = 'cyber_essentials';

    /**
     * Issue #1885 : référentiels américains. SP 800-53 rév. 5 : catalogue OSCAL importé par
     * l'administrateur (Nist80053Register) ; CMMC niveaux 1 et 2 (CmmcRegister).
     */
    public const NIST_80053 = 'nist_80053';
    public const CMMC = 'cmmc';

    /** Issue #1886 : Customer Security Controls Framework de Swift, registre par entité. */
    public const SWIFT_CSCF = 'swift_cscf';

    /**
     * Issue #379 : référentiels sectoriels, désactivés tant que personne ne les a activés (une
     * installation existante ne les voit pas apparaître d'office).
     */
    public const OPTIONAL = [
        self::DORA, self::ISO27701, self::ISO22301, self::ISO42001, self::PCI_DSS, self::SOC2, self::AI_ACT,
        self::HDS, self::TISAX, self::ACN_IT, self::MSS, self::ETSI_319401, self::SCF, self::RECYF, self::DL125_PT,
        self::ISO27035,
        self::NIS2_2690, self::MITRE_ATLAS, self::ISO27017, self::ISO27018, self::CRA, self::ISO20000,
        self::BSI_C5, self::IEC62443, self::SECNUMCLOUD, self::ENS_ES, self::CARE, self::II901, self::RGS,
        self::ISO27036,
        self::EN18031, self::ISO23894, self::CYBER_ESSENTIALS, self::NIST_80053, self::CMMC,
        self::SWIFT_CSCF,
    ];

    /**
     * Référentiels activables, dans l'ordre d'affichage, avec leur nom (nom propre, non traduit).
     *
     * @var array<string, string>
     */
    public const FRAMEWORKS = [
        self::ISO27001     => 'ISO/IEC 27001:2022',
        self::NIS2         => 'NIS2',
        self::ANSSI        => 'ANSSI',
        self::NIST_CSF     => 'NIST CSF 2.0',
        self::CIS_CONTROLS => 'CIS Controls v8',
        self::ISO27090     => 'ISO/IEC 27090:2026',
        self::DORA         => 'DORA',
        self::ISO27701     => 'ISO/IEC 27701:2025',
        self::ISO22301     => 'ISO 22301:2019',
        self::ISO27035     => 'ISO/IEC 27035:2023',
        self::ISO42001     => 'ISO/IEC 42001:2023',
        self::PCI_DSS      => 'PCI DSS v4.0.1',
        self::SOC2         => 'SOC 2 (TSC 2017)',
        self::AI_ACT       => 'AI Act (UE 2024/1689)',
        self::HDS          => 'HDS v2.0',
        self::CARE         => 'CaRE (santé)',
        self::TISAX        => 'TISAX (VDA ISA 2027.1)',
        self::ACN_IT       => 'NIS2 Italia – ACN',
        self::MSS          => 'MonServiceSécurisé (ANSSI)',
        self::ETSI_319401  => 'ETSI EN 319 401 V3.2.1',
        self::SCF          => 'Secure Controls Framework (SCF)',
        self::RECYF        => 'ReCyF (NIS2 France)',
        self::DL125_PT     => 'NIS2 Portugal – DL 125/2025',
        self::ENS_ES       => 'ENS (RD 311/2022)',
        self::NIS2_2690    => 'NIS2 – règlement d’exécution (UE) 2024/2690',
        self::MITRE_ATLAS  => 'MITRE ATLAS',
        self::ISO27017     => 'ISO/IEC 27017:2026',
        self::ISO27018     => 'ISO/IEC 27018:2025',
        self::CRA          => 'Cyber Resilience Act (UE 2024/2847)',
        self::ISO20000     => 'ISO/IEC 20000-1:2018',
        self::BSI_C5       => 'BSI C5:2026',
        self::IEC62443     => 'IEC 62443 (2-1:2024, 3-3:2013)',
        self::SECNUMCLOUD  => 'SecNumCloud v3.2 (ANSSI)',
        self::II901        => 'II 901 (Diffusion Restreinte)',
        self::RGS          => 'RGS 2.0 (ANSSI)',
        self::ISO27036     => 'ISO/IEC 27036-2:2022',
        self::EN18031      => 'EN 18031:2024 (RED)',
        self::ISO23894     => 'ISO/IEC 23894:2023',
        self::CYBER_ESSENTIALS => 'Cyber Essentials v3.3 (NCSC)',
        self::NIST_80053   => 'NIST SP 800-53 Rev. 5',
        self::CMMC         => 'CMMC (32 CFR 170)',
        self::SWIFT_CSCF   => 'Swift CSCF v2026',
    ];

    /**
     * Référentiels désactivés lus depuis la valeur enregistrée (liste JSON). Une valeur absente,
     * illisible ou inconnue ne désactive rien.
     *
     * Issue #537 : $keys, référentiels connus (intégrés et personnalisés) ; par défaut les intégrés.
     *
     * @param list<string>|null $keys
     * @return list<string>
     */
    public static function decode(?string $stored, ?array $keys = null): array
    {
        if ($stored === null || $stored === '') {
            return [];
        }
        $decoded = json_decode($stored, true);
        if (!is_array($decoded)) {
            return [];
        }

        return self::known($decoded, $keys);
    }

    /**
     * Valeur à enregistrer pour les référentiels cochés : ceux qui ne le sont pas (liste JSON).
     *
     * @param array<mixed> $enabled
     * @param list<string>|null $keys
     */
    public static function encode(array $enabled, ?array $keys = null): string
    {
        $enabled = self::known($enabled, $keys);

        return (string) json_encode(array_values(array_diff(self::keys($keys), $enabled)));
    }

    /**
     * Référentiels actifs, dans l'ordre d'affichage.
     *
     * @param list<string> $disabled
     * @param list<string>|null $keys
     * @return list<string>
     */
    public static function enabled(array $disabled, ?array $keys = null): array
    {
        return array_values(array_diff(self::keys($keys), $disabled));
    }

    /**
     * Issue #1053 : référentiels réellement actifs. Une déclinaison (ReCyF, ACN) n'est active que si
     * son référentiel parent (NIS2) l'est aussi ; son propre réglage est gardé tel quel, et revient
     * quand le parent est réactivé.
     *
     * @param list<string> $enabled réglage enregistré
     * @param array<string, string> $parents déclinaison => parent
     * @return list<string>
     */
    public static function effective(array $enabled, array $parents): array
    {
        return array_values(array_filter(
            $enabled,
            static fn (string $key): bool => !isset($parents[$key]) || in_array($parents[$key], $enabled, true)
        ));
    }

    /**
     * @param list<string>|null $keys
     * @return list<string>
     */
    private static function keys(?array $keys): array
    {
        return $keys ?? array_keys(self::FRAMEWORKS);
    }

    /**
     * Valeurs connues seulement, sans doublon, dans l'ordre d'affichage.
     *
     * @param array<mixed> $values
     * @param list<string>|null $keys
     * @return list<string>
     */
    private static function known(array $values, ?array $keys = null): array
    {
        $values = array_map('strval', array_filter($values, 'is_scalar'));

        return array_values(array_intersect(self::keys($keys), $values));
    }
}
