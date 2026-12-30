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

use Config;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Config\FrameworkFamilies;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Glpi\Exception\Http\AccessDeniedHttpException;

/**
 * Issue #403 : référentiels de conformité actifs, réglés dans la configuration du plugin (contexte
 * plugin:grcmanager, clé frameworks_disabled : liste JSON des référentiels désactivés, voir
 * FrameworkSelection). Réglage absent : tout reste actif, comme avant ; aucune migration n'est donc
 * nécessaire, et la désinstallation le retire avec le reste du contexte.
 *
 * NOTE : dépend de la classe Config de GLPI, hors du périmètre de phpstan.neon.dist (même raison que
 * RiskMatrixConfig) ; la logique est testée dans FrameworkSelection.
 */
final class FrameworkConfig
{
    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const CONFIG_KEY = 'frameworks_disabled';
    /** Issue #379 : référentiels connus au dernier enregistrement (un optionnel ajouté depuis reste désactivé). */
    public const KNOWN_KEY = 'frameworks_known';

    /**
     * Issue #1564 : référentiels propres à une norme (clé de StandardRules). Norme inactive : le
     * référentiel n'est plus proposé à l'activation dans l'onglet Référentiels et garde son état.
     * Issue #1567 : HDS, dont la certification s'appuie sur ISO 27001, suit la même règle.
     */
    private const STANDARD_OF = [
        FrameworkSelection::ISO27001 => StandardRules::ISO27001,
        FrameworkSelection::HDS      => StandardRules::ISO27001,
        // Issue #1689 : ISO 27017 et 27018 complètent la déclaration d'applicabilité ISO 27001.
        FrameworkSelection::ISO27017 => StandardRules::ISO27001,
        FrameworkSelection::ISO27018 => StandardRules::ISO27001,
        // Issue #1813 : SecNumCloud reprend la structure de l'Annexe A ; état déduit de celle-ci.
        FrameworkSelection::SECNUMCLOUD => StandardRules::ISO27001,
    ];

    /** @var list<string>|null lu une fois par requête, oublié à l'enregistrement */
    private static ?array $disabled = null;

    /**
     * @return list<string>
     */
    public static function disabled(): array
    {
        if (self::$disabled === null) {
            $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_KEY, self::KNOWN_KEY]);
            $keys = self::keys();
            $disabled = FrameworkSelection::decode(
                isset($values[self::CONFIG_KEY]) ? (string) $values[self::CONFIG_KEY] : null,
                $keys
            );
            $known = FrameworkSelection::decode(
                isset($values[self::KNOWN_KEY]) ? (string) $values[self::KNOWN_KEY] : null,
                $keys
            );
            // Un référentiel optionnel jamais présenté à l'enregistrement reste désactivé. Issue #537 :
            // un référentiel personnalisé aussi, tant que personne ne l'a activé.
            $optionals = array_merge(FrameworkSelection::OPTIONAL, array_keys(CustomFrameworkCatalog::labels()));
            foreach ($optionals as $optional) {
                if (!in_array($optional, $known, true) && !in_array($optional, $disabled, true)) {
                    $disabled[] = $optional;
                }
            }
            self::$disabled = $disabled;
        }

        return self::$disabled;
    }

    /**
     * Référentiels actifs : une déclinaison nationale (ReCyF, ACN, DL 125/2025) ne l'est que si NIS2 l'est
     * (issue #1053, regroupements déclarés dans src/Config/Block, voir FrameworkFamilies).
     *
     * @return list<string>
     */
    public static function enabled(): array
    {
        return FrameworkSelection::effective(self::storedEnabled(), FrameworkFamilies::parents());
    }

    /**
     * Issue #1053 : référentiels cochés tels qu'enregistrés, déclinaisons comprises même quand leur
     * parent est désactivé (formulaire de configuration, enregistrement d'un seul référentiel).
     *
     * @return list<string>
     */
    public static function storedEnabled(): array
    {
        return FrameworkSelection::enabled(self::disabled(), self::keys());
    }

    /**
     * Issue #537 : référentiels activables, intégrés puis personnalisés, avec leur nom.
     *
     * @return array<string, string>
     */
    public static function frameworks(): array
    {
        return FrameworkSelection::FRAMEWORKS + CustomFrameworkCatalog::labels();
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::frameworks());
    }

    /**
     * Issue #537 : active ou désactive un seul référentiel, sans toucher aux autres.
     */
    public static function setEnabled(string $framework, bool $enabled): void
    {
        $current = self::storedEnabled();
        $current = $enabled
            ? array_values(array_unique(array_merge($current, [$framework])))
            : array_values(array_diff($current, [$framework]));
        self::save($current);
    }

    /** Relit le réglage et les référentiels personnalisés à la prochaine demande. */
    public static function reset(): void
    {
        self::$disabled = null;
        CustomFrameworkCatalog::reset();
    }

    public static function isEnabled(string $framework): bool
    {
        if (in_array($framework, self::disabled(), true)) {
            return false;
        }
        // Issue #1053 : une déclinaison suit son parent (NIS2).
        $parent = FrameworkFamilies::parents()[$framework] ?? null;

        return $parent === null || self::isEnabled($parent);
    }

    /**
     * Écran propre à un référentiel désactivé, demandé par son adresse : refusé comme sans droit.
     */
    public static function checkEnabled(string $framework): void
    {
        if (!self::isEnabled($framework)) {
            throw new AccessDeniedHttpException();
        }
    }

    /**
     * Ce que masque la désactivation de chaque référentiel (écran de configuration).
     *
     * @return array<string, string>
     */
    public static function helpTexts(): array
    {
        return [
            FrameworkSelection::ISO27001     => __(
                'Annex A table, ISMS requirements (clauses 4 to 10) and ISO 27001 scores. The list of security '
                    . 'controls stays: the other frameworks rely on it.',
                'grcmanager'
            ),
            FrameworkSelection::NIS2         => __(
                'NIS2 requirements, their references on the controls and NIS2 scores. The notification deadlines '
                    . 'of security incidents stay: they are a legal obligation.',
                'grcmanager'
            ),
            FrameworkSelection::ANSSI        => __(
                'Measures of the IT hygiene guide, their references on the controls and ANSSI score.',
                'grcmanager'
            ),
            FrameworkSelection::NIST_CSF     => __(
                'CSF 2.0 catalog, its equivalences on the controls and NIST score.',
                'grcmanager'
            ),
            FrameworkSelection::CIS_CONTROLS => __(
                'CIS Controls v8 catalog, its indicative references on the controls and CIS score.',
                'grcmanager'
            ),
            FrameworkSelection::ISO27090     => __(
                'AI security catalog and its references in the catalog of typical risks.',
                'grcmanager'
            ),
            FrameworkSelection::DORA         => __(
                'Financial sector (Regulation (EU) 2022/2554): DORA requirements, their references on the '
                    . 'controls and DORA score. Disabled by default.',
                'grcmanager'
            ),
            FrameworkSelection::ISO27701     => __(
                'Privacy (PIMS): ISO/IEC 27701 objectives, their references on the controls and links to the '
                    . 'GDPR modules. Disabled by default.',
                'grcmanager'
            ),
            FrameworkSelection::ISO22301     => __(
                'Business continuity (BCMS): ISO 22301 requirements, their references on the controls and links '
                    . 'to crisis exercises, risks and reviews. Disabled by default.',
                'grcmanager'
            ),
            FrameworkSelection::ISO42001     => __(
                'AI management (AIMS): ISO/IEC 42001 control groups, their references on the controls and links '
                    . 'to the AI risks, impact assessments and suppliers. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1878 : méthode d'appréciation des risques IA, grille par système.
            FrameworkSelection::ISO23894     => __(
                'AI risk management: opens the AI systems register and, for each system, a grid that links the risks '
                    . 'of the register to what can cause them and what they can affect. Disabled by default.',
                'grcmanager'
            ),
            FrameworkSelection::PCI_DSS      => __(
                'Payment cards: the twelve PCI DSS requirements, their references on the controls and links to '
                    . 'network flows, vulnerabilities and access reviews. Disabled by default.',
                'grcmanager'
            ),
            FrameworkSelection::SOC2         => __(
                'SOC 2 report: Trust Services Criteria, their references on the controls and links to the '
                    . 'modules that produce the evidence. Disabled by default.',
                'grcmanager'
            ),
            FrameworkSelection::AI_ACT       => __(
                'European AI Act (Regulation (EU) 2024/1689, consolidated in 2026): obligations by role with their '
                    . 'application date, references on the controls. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1809 : Cyber Resilience Act, évalué produit par produit.
            FrameworkSelection::CRA          => __(
                'Cyber Resilience Act (Regulation (EU) 2024/2847), for manufacturers of products with digital '
                    . 'elements: the Annex I requirements assessed product by product, with their evidence, SBOM and '
                    . 'VEX, and the deadlines. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1879 : équipements radio, évalués sur les produits du registre CRA.
            FrameworkSelection::EN18031      => __(
                'Connected radio equipment (Wi-Fi, Bluetooth, mobile network...), for its makers: essential '
                    . 'requirements of the RED directive and EN 18031 standards, assessed product by product in the '
                    . 'register of CRA products. Requires the Cyber Resilience Act. Disabled by default.',
                'grcmanager'
            ),
            FrameworkSelection::HDS          => __(
                'French health data hosting certification (HDS v2.0): requirements on the ISMS, the customer '
                    . 'contract and data sovereignty, references on the controls. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1883 : registre propre, par entité GLPI, sans passer par l'Annexe A.
            FrameworkSelection::CARE         => __(
                'French cybersecurity programme for hospitals and clinics (CaRE): a register of the prerequisites '
                    . 'and objectives, for the GLPI entities whose domains are chosen below. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1870 : registre propre, par entité GLPI, sans passer par l'Annexe A.
            FrameworkSelection::TISAX        => __(
                'Automotive industry (VDA ISA questionnaire of the TISAX assessments): a register with one record per '
                    . 'question, for the GLPI entities and modules chosen below. Disabled by default.',
                'grcmanager'
            ),
            // Issue #703 : registre propre, par entité GLPI, sans passer par l'Annexe A.
            FrameworkSelection::ACN_IT       => __(
                'Italian NIS2 basic security measures (ACN determination 379907/2025): a register with one record per '
                    . 'requirement, per GLPI entity set as important or essential below. Disabled by default.',
                'grcmanager'
            ),
            // Issue #878 : catalogues facultatifs reliés à l'Annexe A.
            FrameworkSelection::MSS          => __(
                'MonServiceSécurisé (ANSSI): the 135 measures of the security accreditation service, grouped by '
                    . 'theme, their references on the controls and MonServiceSécurisé score. Disabled by default.',
                'grcmanager'
            ),
            FrameworkSelection::ETSI_319401  => __(
                'Trust service providers (ETSI EN 319 401): general policy requirements, their references on the '
                    . 'controls and ETSI score. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1053 : déclinaison France de NIS2, avec son registre par entité.
            FrameworkSelection::RECYF        => __(
                'French NIS2 framework of ANSSI (ReCyF): a register with one record per measure, per GLPI entity set '
                    . 'as important or essential below; NIS2 is then assessed on these measures. Requires NIS2.',
                'grcmanager'
            ),
            // Issue #1255 : déclinaison Portugal de NIS2, avec son registre par entité.
            FrameworkSelection::DL125_PT     => __(
                'Portuguese NIS2 law (Decree-Law 125/2025 and CNCS Regulation 756/2026): a register with one record '
                    . 'per requirement, per GLPI entity classified below. Requires NIS2.',
                'grcmanager'
            ),
            // Issue #1874 : registre propre, par entité GLPI, sans passer par l'Annexe A.
            FrameworkSelection::ENS_ES       => __(
                'Spanish public sector and its suppliers (Esquema Nacional de Seguridad, Royal Decree 311/2022): a '
                    . 'register with one record per Annex II measure, for the GLPI entities whose security '
                    . 'dimensions are rated below. Disabled by default.',
                'grcmanager'
            ),
            // Issue #617 : règlement d'exécution de NIS2, fournisseurs de services numériques.
            FrameworkSelection::NIS2_2690    => __(
                'Digital service providers under NIS2 (cloud, data centres, managed services, DNS, trust '
                    . 'services...): the points of Implementing Regulation (EU) 2024/2690, their references on the '
                    . 'controls, its score and the significant incident criteria on security incidents. Disabled by '
                    . 'default.',
                'grcmanager'
            ),
            // Issue #880 : catalogue de menaces sur l'IA, relié aux risques (pas de score).
            FrameworkSelection::MITRE_ATLAS  => __(
                'MITRE ATLAS threats against AI systems: tactics, techniques and mitigations published by MITRE, '
                    . 'browsable in the catalog of typical risks and linkable to risks, with indicative Annex A '
                    . 'controls. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1689 : compléments cloud d'ISO 27001.
            FrameworkSelection::ISO27017     => __(
                'Cloud services: the cloud-specific ISO/IEC 27017 controls, their references on the controls and '
                    . 'their state deduced from Annex A. Requires ISO 27001. Disabled by default.',
                'grcmanager'
            ),
            FrameworkSelection::ISO27018     => __(
                'Personal data in the public cloud: the ISO/IEC 27018 privacy principles for processors, their '
                    . 'references on the controls and their state deduced from Annex A. Requires ISO 27001. '
                    . 'Disabled by default.',
                'grcmanager'
            ),
            // Issue #1877 : registre propre, par entité, et indicateurs lus dans le module des incidents.
            FrameworkSelection::ISO27035     => __(
                'Management of security incidents: one register per GLPI entity chosen below, from getting ready to '
                    . 'drawing lessons, with figures read from the security incidents. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1810 : services IT, preuves tirées des objets ITIL de GLPI.
            FrameworkSelection::ISO20000     => __(
                'IT service management (SMS): ISO/IEC 20000-1 requirements by process, evidence computed from the '
                    . 'GLPI tickets, problems, changes, service levels, catalogue and assets, and links to the '
                    . 'audits, reviews and nonconformities. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1871 : registre propre, par entité GLPI, sans passer par l'Annexe A.
            FrameworkSelection::IEC62443     => __(
                'Industrial systems (workshops, energy, water): a register with one record per requirement of the '
                    . 'site programme and of the systems, for the GLPI entities chosen below. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1813 : SecNumCloud, prestataire ou client.
            FrameworkSelection::SECNUMCLOUD  => __(
                'Cloud services qualified by ANSSI: either all the SecNumCloud requirements (cloud provider) or the '
                    . 'points to check at a qualified provider (customer), with the protection against non-European '
                    . 'laws. Requires ISO 27001. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1872 : registre propre, par entité GLPI, sans passer par l'Annexe A.
            FrameworkSelection::BSI_C5       => __(
                'Cloud services on the German market (BSI criteria catalogue): a register with one record per '
                    . 'criterion, for the GLPI entities that provide or use cloud services, chosen below. '
                    . 'Disabled by default.',
                'grcmanager'
            ),
            // Issue #1884 : registre propre, par entité GLPI, sans passer par l'Annexe A.
            FrameworkSelection::CYBER_ESSENTIALS => __(
                'Basic technical protections asked for by some public contracts in the United Kingdom (NCSC): a '
                    . 'register with one record per requirement, for the GLPI entities chosen below. Disabled by '
                    . 'default.',
                'grcmanager'
            ),
            // Issue #1882 : registre propre, par dossier d'homologation, sans passer par l'Annexe A.
            FrameworkSelection::II901        => __(
                'French instruction no. 901 on sensitive and Restricted (Diffusion Restreinte) systems: a register '
                    . 'of the rules for each accredited system. Never enter Restricted information in a GLPI '
                    . 'instance that is not itself accredited for it. Disabled by default.',
                'grcmanager'
            ),
            FrameworkSelection::RGS          => __(
                'French general security framework for the online services of public authorities: a register of its '
                    . 'requirements for each accredited system. Its legal basis was repealed at the end of 2026: '
                    . 'check which rules apply to you. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1876 : registre propre, par entité, et étapes suivies sur la fiche des fournisseurs.
            FrameworkSelection::ISO27036     => __(
                'Security of supplier relationships: one register per GLPI entity chosen below, and the steps of the '
                    . 'relationship followed on each supplier, next to what GRC already records. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1885 : référentiels américains, évalués par entité sans passer par l'Annexe A.
            FrameworkSelection::NIST_80053   => __(
                'US federal agencies and their suppliers: the controls of the LOW, MODERATE or HIGH baseline, assessed '
                    . 'entity by entity. You import the official catalog file of the NIST below. Disabled by default.',
                'grcmanager'
            ),
            FrameworkSelection::CMMC         => __(
                'Contractors and subcontractors of the US Department of Defense: the CMMC level 1 or 2 requirements, '
                    . 'assessed entity by entity, with the level 2 score. GRC certifies nothing. Disabled by default.',
                'grcmanager'
            ),
            // Issue #1886 : registre propre, par entité GLPI, sans passer par l'Annexe A.
            FrameworkSelection::SWIFT_CSCF   => __(
                'Banks and companies connected to Swift: a register with one record per requirement for the GLPI '
                    . 'entities chosen below, and the reminder of the yearly attestation. Disabled by default.',
                'grcmanager'
            ),
            FrameworkSelection::SCF          => __(
                'Secure Controls Framework: the 34 SCF domains, their references on the controls and SCF score. '
                    . 'Disabled by default.',
                'grcmanager'
            ),
        ] + array_map(
            static fn (string $label): string => __(
                'Custom framework imported from a file: its requirements, their references on the controls and its '
                    . 'score. Disabled until you enable it.',
                'grcmanager'
            ),
            CustomFrameworkCatalog::labels()
        );
    }

    /**
     * Issue #1564 : référentiels dont la norme est inactive, avec cette norme (clé de StandardRules).
     *
     * @return array<string, string>
     */
    public static function lockedByStandard(): array
    {
        $locked = [];
        foreach (self::STANDARD_OF as $framework => $standard) {
            if (!ActiveStandards::isActive($standard)) {
                $locked[$framework] = $standard;
            }
        }

        return $locked;
    }

    /**
     * Enregistre les référentiels cochés dans l'onglet Référentiels. Issue #1564 : un référentiel
     * dont la norme est inactive garde son état enregistré, quoi que contienne le formulaire.
     *
     * @param array<mixed> $submitted
     */
    public static function saveSubmitted(array $submitted): void
    {
        $locked = array_keys(self::lockedByStandard());
        $keys = array_filter(
            $submitted,
            static fn (mixed $key): bool => is_string($key) && !in_array($key, $locked, true)
        );
        self::save(array_values(array_unique(array_merge(
            $keys,
            array_intersect($locked, self::storedEnabled())
        ))));
    }

    /**
     * Enregistre les référentiels cochés (valeurs inconnues ignorées).
     *
     * @param array<mixed> $enabled
     */
    public static function save(array $enabled): void
    {
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [
            self::CONFIG_KEY => FrameworkSelection::encode($enabled, self::keys()),
            self::KNOWN_KEY  => (string) json_encode(self::keys()),
        ]);
        self::$disabled = null;
    }
}
