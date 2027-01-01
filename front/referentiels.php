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

use GlpiPlugin\Grcmanager\Services\Control\AnssiHygieneCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\CisControlsCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\Services\Control\ControlCrosswalkDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\Iso27090CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\DoraCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso20000CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso22301CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso23894CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso27017CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso27018CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudConfig;
use GlpiPlugin\Grcmanager\Services\Control\Iso27701CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso42001CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\PciDssCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\AiActCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\HdsCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Etsi319401CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\MonServiceSecuriseCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\ScfCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Nis2ImplementingCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\Soc2CatalogDefaults;
use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\AccountHygiene;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\ImpactAnalysis;
use GlpiPlugin\Grcmanager\NetworkFlow;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\RiskCatalog;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\CrisisExercise;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\DataSubjectRequest;
use GlpiPlugin\Grcmanager\Dpia;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\NistCsfCatalogDefaults;

// Issue #1481 : page des référentiels de la rubrique « Réglementations », sous le droit de la
// rubrique (catalogues et correspondances, sans l'état de la SoA).
Session::checkRight(\GlpiPlugin\Grcmanager\SectionRights::REGULATION, READ);

// Issue #403 : seuls les référentiels actifs sont construits et affichés. Sans aucun, la page est
// retirée du menu (Referentials::getMenuContent()) et refusée par son adresse.
$enabled = FrameworkConfig::enabled();
if ($enabled === []) {
    throw new AccessDeniedHttpException();
}
$isEnabled = static fn (string $framework): bool => in_array($framework, $enabled, true);

\GlpiPlugin\Grcmanager\Menu::header(
    \GlpiPlugin\Grcmanager\Referentials::class,
    __('Reference frameworks', 'grcmanager')
);
// Encadré « À quoi sert cette page ? ».
// Rubrique du menu regroupant plusieurs écrans : barre d'onglets commune.
\GlpiPlugin\Grcmanager\Menu::showSection(\GlpiPlugin\Grcmanager\Referentials::class);
\GlpiPlugin\Grcmanager\PageHelp::show('referentiels');
// Issue #2057 : normes inactives, et où les activer.
\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/_available_standards.html.twig', [
    'available' => \GlpiPlugin\Grcmanager\AvailableStandards::data(),
]);

$titles = \GlpiPlugin\Grcmanager\Control::getControlTitles();
$themes = \GlpiPlugin\Grcmanager\Control::getThemes();

global $DB;
// Issue #536 : mesures de la SoA suivie par l'entité active.
$idsByCode = \GlpiPlugin\Grcmanager\EntityPerimeter::controlIdsByCode();

$annexA = [];
foreach (ControlCatalogDefaults::CONTROLS as $code => $theme) {
    $bareCode = substr($code, 2); // 'A.5.1' -> '5.1'
    $annexA[] = [
        'code'      => $code,
        'id'        => $idsByCode[$code] ?? null,
        'theme'     => $themes[$theme] ?? $theme,
        'title'     => $titles[$code] ?? $code,
        'crosswalk' => ControlCrosswalkDefaults::CROSSWALK[$bareCode]['nist_csf'] ?? [],
    ];
}

$nistCsf = [];
foreach (NistCsfCatalogDefaults::FUNCTIONS as $functionCode => $functionName) {
    $categories = [];
    foreach (NistCsfCatalogDefaults::CATEGORIES as $categoryCode => $category) {
        if ($category['function'] !== $functionCode) {
            continue;
        }
        $subcategories = [];
        foreach (NistCsfCatalogDefaults::SUBCATEGORIES as $subCode => $subcategory) {
            if ($subcategory['category'] === $categoryCode) {
                $subcategories[] = ['code' => $subCode, 'text' => $subcategory['text']];
            }
        }
        $categories[] = [
            'code'          => $categoryCode,
            'name'          => $category['name'],
            'subcategories' => $subcategories,
        ];
    }
    $nistCsf[] = ['code' => $functionCode, 'name' => $functionName, 'categories' => $categories];
}

$cisControls = [];
foreach (CisControlsCatalogDefaults::CONTROLS as $controlNumber => $controlName) {
    $safeguards = [];
    foreach (CisControlsCatalogDefaults::SAFEGUARDS as $safeguardCode => $safeguard) {
        if ($safeguard['control'] === $controlNumber) {
            $safeguards[] = ['code' => $safeguardCode, 'text' => $safeguard['text'], 'ig' => $safeguard['ig']];
        }
    }
    // Issue #143 : correspondance Annexe A indicative, reliée aux fiches de contrôle.
    $controls = [];
    foreach (CisControlsCatalogDefaults::ANNEX_A[$controlNumber] as $annexACode) {
        $controls[] = ['code' => $annexACode, 'id' => $idsByCode[$annexACode] ?? null];
    }
    $cisControls[] = [
        'number'     => $controlNumber,
        'name'       => $controlName,
        'safeguards' => $safeguards,
        'controls'   => $controls,
    ];
}

// Issue #110 : NIS2 dans la langue de l'utilisateur (versions officielles de la directive),
// correspondance Annexe A indicative reliée aux fiches de contrôle quand elles existent. Issue #582 :
// langue de chaque texte choisie par CatalogLanguage (langue de l'utilisateur si le catalogue l'a,
// sinon l'anglais, sinon le français), pour tous les catalogues de cette page.
$nis2 = [];
foreach (Nis2CatalogDefaults::ARTICLES as $article => $articleTitle) {
    $requirements = [];
    foreach (Nis2CatalogDefaults::REQUIREMENTS as $code => $requirement) {
        if ($requirement['article'] !== (string) $article) {
            continue;
        }
        $controls = [];
        foreach ($requirement['annex_a'] as $annexACode) {
            $controls[] = ['code' => $annexACode, 'id' => $idsByCode[$annexACode] ?? null];
        }
        $requirements[] = [
            'reference' => Nis2CatalogDefaults::reference($code),
            'text'      => CatalogLanguage::pick($requirement),
            'summary'   => $requirement['summary'],
            'controls'  => $controls,
        ];
    }
    $nis2[] = [
        'article'      => (string) $article,
        'title'        => CatalogLanguage::pick($articleTitle),
        'requirements' => $requirements,
    ];
}

// Issue #379 : DORA dans la langue de l'utilisateur (intitulés officiels FR/EN, exigences résumées
// par ce projet), correspondance Annexe A indicative.
$dora = [];
foreach (DoraCatalogDefaults::ARTICLES as $article => $articleTitle) {
    $requirements = [];
    foreach (DoraCatalogDefaults::REQUIREMENTS as $code => $requirement) {
        if ($requirement['article'] !== (string) $article) {
            continue;
        }
        $controls = [];
        foreach ($requirement['annex_a'] as $annexACode) {
            $controls[] = ['code' => $annexACode, 'id' => $idsByCode[$annexACode] ?? null];
        }
        $requirements[] = [
            'reference' => DoraCatalogDefaults::reference((string) $code),
            'text'      => CatalogLanguage::pick($requirement),
            'summary'   => $requirement['summary'],
            'controls'  => $controls,
        ];
    }
    $dora[] = [
        'article'      => (string) $article,
        'title'        => CatalogLanguage::pick($articleTitle),
        'requirements' => $requirements,
    ];
}

// Issue #111 : guide d'hygiène ANSSI : intitulés officiels en français, traduction anglaise
// indicative pour les autres langues ; mesures regroupées par thème.
$anssi = [];
foreach (AnssiHygieneCatalogDefaults::THEMES as $themeCode => $themeTitle) {
    $measures = [];
    foreach (AnssiHygieneCatalogDefaults::MEASURES as $number => $measure) {
        if ($measure['theme'] !== $themeCode) {
            continue;
        }
        $controls = [];
        foreach ($measure['annex_a'] as $annexACode) {
            $controls[] = ['code' => $annexACode, 'id' => $idsByCode[$annexACode] ?? null];
        }
        $measures[] = ['number' => $number, 'text' => CatalogLanguage::pick($measure), 'controls' => $controls];
    }
    $anssi[] = ['code' => $themeCode, 'title' => CatalogLanguage::pick($themeTitle), 'measures' => $measures];
}

// Issue #1810 : période des preuves ISO/IEC 20000-1 (en mois), limitée aux valeurs proposées.
$iso20000Period = \GlpiPlugin\Grcmanager\Services\Itsm\Iso20000EvidenceRules::period($_GET['iso20000_period'] ?? null);

// Issue #379 : modules du plugin cités par ISO 27701, 22301, 42001, PCI DSS et SOC 2, liés si l'utilisateur
// peut les ouvrir.
$moduleClasses = [
    'processing' => ProcessingActivity::class,
    'dpia'       => Dpia::class,
    // Issue #1889 : évaluations d'impact des systèmes d'IA (AI Act art. 27, ISO/IEC 42001 A.5).
    'aiimpact'   => \GlpiPlugin\Grcmanager\AiSystemImpact::class,
    'requests'   => DataSubjectRequest::class,
    'incidents'  => PluginGrcmanagerSecurityIncident::class,
    'suppliers'  => SupplierRisk::class,
    // Issue #1899 : communications de données à des tiers et aux autorités.
    'disclosures' => \GlpiPlugin\Grcmanager\DataDisclosure::class,
    'risks'      => Risk::class,
    'exercises'  => CrisisExercise::class,
    'audits'     => Audit::class,
    'reviews'    => ManagementReview::class,
    'riskcatalog' => RiskCatalog::class,
    'impactanalysis'   => ImpactAnalysis::class,
    'businessprocesses' => BusinessProcess::class,
    'nonconformities'  => Nonconformity::class,
    'networkflows'     => NetworkFlow::class,
    'accounthygiene'   => AccountHygiene::class,
    'vulnerabilities'  => ParkVulnerability::class,
    'accessreviews'    => AccessReview::class,
    'policies'         => Policy::class,
    'trainings'        => Training::class,
    // Issue #1825 : usages d'IA repérés sur le parc (AI Act art. 26, ISO/IEC 42001 A.4).
    'aitools'          => \GlpiPlugin\Grcmanager\AiToolUsage::class,
    // Issue #1892 : modèles et jeux de données des systèmes d'IA (ISO/IEC 42001 A.4, A.6 et A.7).
    'aimodels'         => \GlpiPlugin\Grcmanager\AiModel::class,
    'aidatasets'       => \GlpiPlugin\Grcmanager\AiDataset::class,
    // Issue #1891 : formation des utilisateurs des systèmes d'IA (AI Act art. 4, ISO/IEC 42001 A.4).
    'ailiteracy'       => \GlpiPlugin\Grcmanager\AiSystemLiteracy::class,
    // Issue #1878 : registre des systèmes d'IA et grille de leurs risques (ISO/IEC 23894).
    'aisystems'        => \GlpiPlugin\Grcmanager\AiSystem::class,
    'aisystemrisks'    => \GlpiPlugin\Grcmanager\AiSystemRisk::class,
];
/**
 * @param list<string> $keys
 * @return list<array{label: string, url: string}>
 */
$moduleLinks = static function (array $keys) use ($moduleClasses): array {
    $links = [];
    foreach ($keys as $key) {
        $class = $moduleClasses[$key];
        if ($class::canView()) {
            $links[] = ['label' => $class::getTypeName(Session::getPluralNumber()), 'url' => $class::getSearchURL()];
        }
    }

    return $links;
};

/**
 * Issue #379 : groupes d'une norme ISO dont seuls les numéros sont repris (27701, 22301, 42001) :
 * objet résumé par ce projet, correspondance Annexe A indicative, liens vers les modules.
 *
 * @param array<int|string, array{fr: string, en: string}> $groups
 * @param array<int|string, array{fr: string, en: string, annex_a: list<string>, modules: list<string>,
 *     points?: array<string, string>, flag?: string}> $items Issue #617 : `points`, point du texte par mesure
 *     de l'Annexe A ; issue #1813 : `flag`, repère affiché à côté du code
 * @return list<array{code: string, title: string, open: bool, rows: list<array<string, mixed>>}>
 */
$isoGroups = static function (
    array $groups,
    array $items,
    string $groupField,
    bool $showGroupCode,
    ?string $openGroup = null
) use (
    $idsByCode,
    $moduleLinks
): array {
    $result = [];
    foreach ($groups as $group => $groupTitle) {
        $rows = [];
        foreach ($items as $code => $item) {
            if ((string) $item[$groupField] !== (string) $group) {
                continue;
            }
            $controls = [];
            foreach ($item['annex_a'] as $annexACode) {
                $controls[] = [
                    'code'  => $annexACode,
                    'id'    => $idsByCode[$annexACode] ?? null,
                    // Issue #617 : point du texte qui justifie la correspondance, s'il est connu.
                    'point' => (string) ($item['points'][$annexACode] ?? ''),
                ];
            }
            $rows[] = [
                'code'     => (string) $code,
                'text'     => CatalogLanguage::pick($item),
                'controls' => $controls,
                'modules'  => $moduleLinks($item['modules']),
                'flag'     => (string) ($item['flag'] ?? ''),
            ];
        }
        $result[] = [
            'code'  => $showGroupCode ? (string) $group : '',
            'title' => CatalogLanguage::pick($groupTitle),
            'open'  => $openGroup !== null && (string) $group === $openGroup,
            'rows'  => $rows,
        ];
    }

    return $result;
};

// Issue #379 : AI Act, intitulé officiel, obligation résumée par ce projet et date d'application
// (article 113 consolidé), dans la langue de l'utilisateur.
$aiActItems = [];
foreach (AiActCatalogDefaults::ARTICLES as $number => $article) {
    $applies = sprintf(__('Applies from %s.', 'grcmanager'), Html::convDate($article['applies']));
    // Intitulé et obligation dans la même langue que le reste de la carte (CatalogLanguage).
    $language = CatalogLanguage::resolve($article);
    $aiActItems[sprintf(__('Art. %s', 'grcmanager'), (string) $number)] = [
        'role'    => $article['role'],
        $language => CatalogLanguage::pick($article, 'title_', $language) . ($language === 'fr' ? ' : ' : ': ')
            . CatalogLanguage::pick($article, '', $language) . ' ' . $applies,
        'annex_a' => $article['annex_a'],
        'modules' => $article['modules'],
    ];
}

// Issue #379 : référentiel HDS v2.0, numéro officiel au format « EXI 05 », exigence résumée.
$hdsItems = [];
foreach (HdsCatalogDefaults::REQUIREMENTS as $code => $requirement) {
    $hdsItems[HdsCatalogDefaults::label($code)] = $requirement;
}

// Issue #1813 : SecNumCloud, sections du prestataire ou points de contrôle du client (perspective de la
// configuration) ; le client voit aussi les lettres du texte qui fondent chaque point, et les exigences
// de protection vis-à-vis du droit extra-européen sont repérées.
$secNumCloudPerspective = SecNumCloudConfig::perspective();
$secNumCloudItems = [];
foreach (SecNumCloudCatalogDefaults::entries($secNumCloudPerspective) as $code => $entry) {
    $language = CatalogLanguage::resolve($entry);
    $text = CatalogLanguage::pick($entry, '', $language);
    if (($entry['basis'] ?? []) !== []) {
        $text .= ' ' . sprintf(__('Basis: %s.', 'grcmanager'), implode(', ', $entry['basis']));
    }
    $secNumCloudItems[$code] = [
        'chapter' => $entry['chapter'],
        $language => $text,
        'annex_a' => $entry['annex_a'],
        'modules' => $entry['modules'],
        'flag'    => !empty($entry['extra_eu']) ? __('Non-European laws', 'grcmanager') : '',
    ];
}

// Issue #878 : MonServiceSécurisé, un thème par ligne, objet résumé suivi des identifiants de ses mesures.
$mssItems = [];
foreach (MonServiceSecuriseCatalogDefaults::THEMES as $code => $theme) {
    $language = CatalogLanguage::resolve($theme);
    $mssItems[$code] = [
        'category' => $theme['category'],
        $language  => CatalogLanguage::pick($theme, '', $language) . ' '
            . sprintf(__('Measures: %s', 'grcmanager'), implode(', ', $theme['measures'])),
        'annex_a'  => $theme['annex_a'],
        'modules'  => $theme['modules'],
    ];
}

// Issue #617 : règlement d'exécution (UE) 2024/2690, un point de l'annexe par ligne : intitulé officiel,
// résumé de ce projet et articles NIS2 correspondants ; chaque mesure de l'Annexe A porte le point qui la
// justifie (infobulle).
$nis2IrItems = [];
foreach (Nis2ImplementingCatalogDefaults::requirements() as $code => $requirement) {
    $language = CatalogLanguage::resolve($requirement);
    $nis2IrItems[$code] = [
        'theme'   => $requirement['theme'],
        $language => CatalogLanguage::pick($requirement, 'title_', $language) . ($language === 'fr' ? ' : ' : ': ')
            . CatalogLanguage::pick($requirement, '', $language) . ' '
            . sprintf(__('NIS2: %s.', 'grcmanager'), implode(', ', array_map(
                static fn (string $nis2): string => Nis2CatalogDefaults::reference($nis2),
                $requirement['nis2']
            ))),
        'annex_a' => $requirement['annex_a'],
        'points'  => $requirement['points'],
        'modules' => $requirement['modules'],
    ];
}

// Issue #537 : référentiels personnalisés actifs, mêmes cartes que les catalogues intégrés (thème du
// fichier en groupe, intitulé, correspondance Annexe A).
$customFrameworks = [];
foreach (CustomFrameworkCatalog::all() as $customKey => $customFramework) {
    if (!$isEnabled($customKey)) {
        continue;
    }
    $customGroups = [];
    $customItems = [];
    foreach ($customFramework['requirements'] as $requirement) {
        $theme = $requirement['theme'] !== '' ? $requirement['theme'] : __('Without theme', 'grcmanager');
        $customGroups[$theme] = ['fr' => $theme, 'en' => $theme];
        $customItems[$requirement['code']] = [
            'theme'   => $theme,
            'fr'      => $requirement['title'],
            'en'      => $requirement['title'],
            'annex_a' => $requirement['annex_a'],
            'modules' => [],
        ];
    }
    $customFrameworks[] = [
        'card_id' => $customKey,
        'title'   => $customFramework['label'],
        'groups'  => $isoGroups($customGroups, $customItems, 'theme', false, (string) array_key_first($customGroups)),
        'url'     => \GlpiPlugin\Grcmanager\CustomFramework::getFormURL() . '?id=' . $customFramework['id'],
    ];
}

// ISO/IEC 27090:2026 (sécurité des systèmes d'IA) : numéros de section et objet résumé par ce
// projet (texte de la norme protégé), correspondance Annexe A indicative.
$iso27090 = [];
foreach (Iso27090CatalogDefaults::CHAPTERS as $chapter => $chapterTitle) {
    $topics = [];
    foreach (Iso27090CatalogDefaults::TOPICS as $code => $topic) {
        if ($topic['chapter'] !== (string) $chapter) {
            continue;
        }
        $controls = [];
        foreach ($topic['annex_a'] as $annexACode) {
            $controls[] = ['code' => $annexACode, 'id' => $idsByCode[$annexACode] ?? null];
        }
        $topics[] = ['code' => (string) $code, 'text' => CatalogLanguage::pick($topic), 'controls' => $controls];
    }
    $iso27090[] = [
        'chapter' => (string) $chapter,
        'title'   => CatalogLanguage::pick($chapterTitle),
        'topics'  => $topics,
    ];
}

\Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/referentiels.html.twig', [
    // Issue #403 : un référentiel désactivé arrive vide, sa carte n'est pas affichée.
    'iso27090'        => $isEnabled(FrameworkSelection::ISO27090) ? $iso27090 : [],
    'iso27090_source' => Iso27090CatalogDefaults::SOURCE_URL,
    'annex_a'      => $isEnabled(FrameworkSelection::ISO27001) ? $annexA : [],
    'show_nist_crosswalk' => $isEnabled(FrameworkSelection::NIST_CSF),
    'nist_csf'     => $isEnabled(FrameworkSelection::NIST_CSF) ? $nistCsf : [],
    'cis_controls' => $isEnabled(FrameworkSelection::CIS_CONTROLS) ? $cisControls : [],
    'nis2'         => $isEnabled(FrameworkSelection::NIS2) ? $nis2 : [],
    'nis2_source'  => Nis2CatalogDefaults::SOURCE_URL,
    'dora'         => $isEnabled(FrameworkSelection::DORA) ? $dora : [],
    // Issue #1893 : preuves calculées des articles 24 à 27, selon les droits de la personne.
    'dora_testing' => $isEnabled(FrameworkSelection::DORA)
        ? \GlpiPlugin\Grcmanager\DoraTestingOverview::regulationEvidence() : null,
    'dora_source'  => DoraCatalogDefaults::SOURCE_URL,
    'iso27701'        => $isEnabled(FrameworkSelection::ISO27701) ? $isoGroups(
        Iso27701CatalogDefaults::TABLES,
        Iso27701CatalogDefaults::OBJECTIVES,
        'table',
        true
    ) : [],
    'iso27701_source' => Iso27701CatalogDefaults::SOURCE_URL,
    // Issue #1689 : compléments cloud d'ISO 27001.
    'iso27017'        => $isEnabled(FrameworkSelection::ISO27017) ? $isoGroups(
        Iso27017CatalogDefaults::GROUPS,
        Iso27017CatalogDefaults::OBJECTIVES,
        'group',
        true
    ) : [],
    'iso27017_source' => Iso27017CatalogDefaults::SOURCE_URL,
    'iso27018'        => $isEnabled(FrameworkSelection::ISO27018) ? $isoGroups(
        Iso27018CatalogDefaults::GROUPS,
        Iso27018CatalogDefaults::OBJECTIVES,
        'group',
        false
    ) : [],
    'iso27018_source' => Iso27018CatalogDefaults::SOURCE_URL,
    'iso22301'        => $isEnabled(FrameworkSelection::ISO22301) ? $isoGroups(
        Iso22301CatalogDefaults::CLAUSES,
        Iso22301CatalogDefaults::REQUIREMENTS,
        'clause',
        true,
        '8'
    ) : [],
    'iso22301_source' => Iso22301CatalogDefaults::SOURCE_URL,
    // Issue #1810 : ISO/IEC 20000-1, articles regroupés par processus, et preuves tirées de GLPI.
    'iso20000'        => $isEnabled(FrameworkSelection::ISO20000) ? $isoGroups(
        Iso20000CatalogDefaults::GROUPS,
        Iso20000CatalogDefaults::requirements(),
        'group',
        true,
        '8.6'
    ) : [],
    // Issue #1877 : ISO/IEC 27035, points par phase et registre de l'entité.
    'iso27035'          => $isEnabled(FrameworkSelection::ISO27035)
        ? \GlpiPlugin\Grcmanager\Iso27035Requirement::referentialCard() : null,
    'iso20000_source'   => Iso20000CatalogDefaults::SOURCE_URL,
    'iso20000_evidence' => $isEnabled(FrameworkSelection::ISO20000)
        ? \GlpiPlugin\Grcmanager\Services\Itsm\Iso20000GlpiEvidence::compute($iso20000Period) : [],
    'iso20000_period'   => $iso20000Period,
    // Issue #1876 : ISO/IEC 27036, points par thème et registre de l'entité.
    'iso27036'          => $isEnabled(FrameworkSelection::ISO27036)
        ? \GlpiPlugin\Grcmanager\Iso27036Register::referentialCard() : null,
    'iso20000_periods'  => \GlpiPlugin\Grcmanager\Services\Itsm\Iso20000EvidenceRules::PERIODS,
    // Issue #1900 : disponibilité et capacité des services ; null sans le droit de lire les applications.
    'service_assurance' => \GlpiPlugin\Grcmanager\ServiceAssurance::canView()
        ? \GlpiPlugin\Grcmanager\ServiceAssuranceReport::overview() : null,
    'appliances_url'    => Appliance::getSearchURL(),
    'iso42001'        => $isEnabled(FrameworkSelection::ISO42001) ? $isoGroups(
        Iso42001CatalogDefaults::THEMES,
        Iso42001CatalogDefaults::OBJECTIVES,
        'theme',
        false
    ) : [],
    'iso42001_source' => Iso42001CatalogDefaults::SOURCE_URL,
    // Issue #1878 : ISO/IEC 23894, démarche de gestion des risques liés à l'IA.
    'iso23894'        => $isEnabled(FrameworkSelection::ISO23894) ? $isoGroups(
        Iso23894CatalogDefaults::THEMES,
        Iso23894CatalogDefaults::OBJECTIVES,
        'theme',
        false,
        'process'
    ) : [],
    'iso23894_source' => Iso23894CatalogDefaults::SOURCE_URL,
    'pci_dss'         => $isEnabled(FrameworkSelection::PCI_DSS) ? $isoGroups(
        PciDssCatalogDefaults::GOALS,
        PciDssCatalogDefaults::REQUIREMENTS,
        'goal',
        false
    ) : [],
    'pci_dss_source'  => PciDssCatalogDefaults::SOURCE_URL,
    // Issue #1903 : couverture des analyses de risque ciblées (exigence 12.3.1).
    'pci_tra'         => \GlpiPlugin\Grcmanager\PciTra::canView()
        ? \GlpiPlugin\Grcmanager\PciTra::referentialCard() : null,
    'soc2'            => $isEnabled(FrameworkSelection::SOC2) ? $isoGroups(
        Soc2CatalogDefaults::CATEGORIES,
        Soc2CatalogDefaults::CRITERIA,
        'category',
        false,
        'common'
    ) : [],
    'soc2_source'     => Soc2CatalogDefaults::SOURCE_URL,
    'ai_act'          => $isEnabled(FrameworkSelection::AI_ACT) ? $isoGroups(
        AiActCatalogDefaults::ROLES,
        $aiActItems,
        'role',
        false,
        'all'
    ) : [],
    'ai_act_source'   => AiActCatalogDefaults::SOURCE_URL,
    'hds'             => $isEnabled(FrameworkSelection::HDS) ? $isoGroups(
        HdsCatalogDefaults::CHAPTERS,
        $hdsItems,
        'chapter',
        false,
        'smsi'
    ) : [],
    'hds_source'      => HdsCatalogDefaults::SOURCE_URL,
    'secnumcloud'     => $isEnabled(FrameworkSelection::SECNUMCLOUD) ? $isoGroups(
        SecNumCloudCatalogDefaults::chapters($secNumCloudPerspective),
        $secNumCloudItems,
        'chapter',
        $secNumCloudPerspective === SecNumCloudCatalogDefaults::PERSPECTIVE_PROVIDER,
        $secNumCloudPerspective === SecNumCloudCatalogDefaults::PERSPECTIVE_PROVIDER ? '19' : 'qualification'
    ) : [],
    'secnumcloud_source'   => SecNumCloudCatalogDefaults::SOURCE_URL,
    'secnumcloud_customer' => $secNumCloudPerspective === SecNumCloudCatalogDefaults::PERSPECTIVE_CUSTOMER,
    'secnumcloud_config_url' => \GlpiPlugin\Grcmanager\Config\ConfigTabs::anchorUrl('grc-secnumcloud-config'),
    // Issue #878 : catalogues facultatifs MonServiceSécurisé, ETSI EN 319 401 et SCF.
    'mss'             => $isEnabled(FrameworkSelection::MSS) ? $isoGroups(
        MonServiceSecuriseCatalogDefaults::CATEGORIES,
        $mssItems,
        'category',
        false,
        'gouvernance'
    ) : [],
    'mss_source'      => MonServiceSecuriseCatalogDefaults::SOURCE_URL,
    'mss_count'       => MonServiceSecuriseCatalogDefaults::measureCount(),
    'etsi_319401'     => $isEnabled(FrameworkSelection::ETSI_319401) ? $isoGroups(
        Etsi319401CatalogDefaults::CLAUSES,
        Etsi319401CatalogDefaults::REQUIREMENTS,
        'clause',
        true,
        '5'
    ) : [],
    'etsi_319401_source' => Etsi319401CatalogDefaults::SOURCE_URL,
    'scf'             => $isEnabled(FrameworkSelection::SCF) ? $isoGroups(
        ScfCatalogDefaults::GROUPS,
        ScfCatalogDefaults::DOMAINS,
        'group',
        false,
        'domains'
    ) : [],
    'scf_source'      => ScfCatalogDefaults::SOURCE_URL,
    'scf_license'     => ScfCatalogDefaults::LICENSE_URL,
    // Issue #617 : règlement d'exécution (UE) 2024/2690, source EUR-Lex et date de la version reprise.
    'nis2_2690'       => $isEnabled(FrameworkSelection::NIS2_2690) ? $isoGroups(
        Nis2ImplementingCatalogDefaults::THEMES,
        $nis2IrItems,
        'theme',
        true,
        '1'
    ) : [],
    'nis2_2690_source'  => Nis2ImplementingCatalogDefaults::SOURCE_URL,
    'nis2_2690_version' => Html::convDate(Nis2ImplementingCatalogDefaults::VERSION_DATE),
    'nis2_2690_count'   => count(Nis2ImplementingCatalogDefaults::REQUIREMENTS),
    // Issue #703 : NIS2 Italia - ACN, catalogue des mesures et lien vers le registre de l'entité.
    'acn'             => $isEnabled(FrameworkSelection::ACN_IT)
        ? \GlpiPlugin\Grcmanager\AcnRequirement::referentialCard() : null,
    // Issue #599 : ReCyF (NIS2 France), catalogue des mesures et lien vers le registre de l'entité.
    // Issue #1053 : déclinaison France de NIS2, cochée sous NIS2.
    'recyf'           => $isEnabled(FrameworkSelection::RECYF)
        ? \GlpiPlugin\Grcmanager\RecyfRequirement::referentialCard() : null,
    // Issue #1255 : NIS2 Portugal (DL n.º 125/2025), déclinaison Portugal de NIS2, et son registre.
    'dl125'           => $isEnabled(FrameworkSelection::DL125_PT)
        ? \GlpiPlugin\Grcmanager\Dl125Requirement::referentialCard() : null,
    // Issue #1871 : exigences IEC 62443 et registre par entité.
    'iec62443'        => $isEnabled(FrameworkSelection::IEC62443)
        ? \GlpiPlugin\Grcmanager\Iec62443Requirement::referentialCard() : null,
    // Issue #1872 : critères BSI C5 et registre par entité.
    'c5'              => $isEnabled(FrameworkSelection::BSI_C5)
        ? \GlpiPlugin\Grcmanager\C5Requirement::referentialCard() : null,
    // Issue #1874 : mesures ENS (Espagne) et registre par entité.
    'ens'             => $isEnabled(FrameworkSelection::ENS_ES)
        ? \GlpiPlugin\Grcmanager\EnsRequirement::referentialCard() : null,
    // Issue #1883 : programme CaRE, objectifs par domaine et registre par entité.
    'care'            => $isEnabled(FrameworkSelection::CARE)
        ? \GlpiPlugin\Grcmanager\CareObjective::referentialCard() : null,
    // Issue #1870 : questions du VDA ISA (TISAX) et registre par entité.
    'tisax'           => $isEnabled(FrameworkSelection::TISAX)
        ? \GlpiPlugin\Grcmanager\TisaxRequirement::referentialCard() : null,
    // Issue #1884 : exigences Cyber Essentials et registre par entité.
    'ce'              => $isEnabled(FrameworkSelection::CYBER_ESSENTIALS)
        ? \GlpiPlugin\Grcmanager\CeRequirement::referentialCard() : null,
    // Issue #1886 : mesures Swift CSCF et registre par entité.
    'swift'           => $isEnabled(FrameworkSelection::SWIFT_CSCF)
        ? \GlpiPlugin\Grcmanager\SwiftRequirement::referentialCard() : null,
    // Issue #1809 : Cyber Resilience Act, échéances, exigences de l'Annexe I et registre des produits.
    'cra'             => $isEnabled(FrameworkSelection::CRA)
        ? \GlpiPlugin\Grcmanager\CraProduct::referentialCard() : null,
    // Issue #1882 : règles de l'II 901 et registre par système homologué.
    'ii901'           => $isEnabled(FrameworkSelection::II901)
        ? \GlpiPlugin\Grcmanager\Ii901Requirement::referentialCard() : null,
    // Issue #1882 : corps du RGS 2.0 et registre par système homologué.
    'rgs'             => $isEnabled(FrameworkSelection::RGS)
        ? \GlpiPlugin\Grcmanager\RgsRequirement::referentialCard() : null,
    // Issue #1879 : équipements radio (RED, EN 18031), évalués sur les produits du registre CRA.
    'red'             => $isEnabled(FrameworkSelection::EN18031)
        ? \GlpiPlugin\Grcmanager\RedAssessment::referentialCard() : null,
    'custom_frameworks'    => $customFrameworks,
    'custom_frameworks_url' => \GlpiPlugin\Grcmanager\Config\Block\CustomFrameworkImportBlock::url(),
    'can_import_framework' => Session::haveRight(\GlpiPlugin\Grcmanager\CustomFramework::RIGHTNAME, CREATE),
    'anssi'        => $isEnabled(FrameworkSelection::ANSSI) ? $anssi : [],
    'anssi_source' => AnssiHygieneCatalogDefaults::SOURCE_URL,
    'anssi_lang'   => CatalogLanguage::resolve(['fr' => 'fr', 'en' => 'en']),
]);

Html::footer();
