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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

/**
 * Encadré « À quoi sert cette page ? » : chaque texte correspond à une page qui l'affiche.
 */
final class PageHelpTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;

    /**
     * Aides d'un onglet sans page front/ propre : clé vers la classe qui l'affiche (issue #1679).
     */
    private const TAB_HELPS = [
        // Onglets, ou page d'enregistrement seule (#1894 à #1898).
        'doraclassification' => 'src/DoraClassification.php',
        'craconformity' => 'src/CraConformity.php',
        'cratechnicalfile' => 'src/CraTechnicalFile.php',
        'cradeclaration' => 'src/CraDeclaration.php',
        'recoveryneeds' => 'src/RecoveryResource.php',
        'crisisalert' => 'front/crisisalert.form.php',
        'legitimateinterest' => 'src/LegitimateInterest.php',
        'suppliersbom' => 'src/ProductSbom.php',
        // Aperçu de l'anonymisation RGPD, ouvert depuis le formulaire de l'onglet (#1824).
        'datasubjecterasure' => 'front/datasubjectexecution.form.php',
        // Une communication à réaliser n'a pas de liste, seulement sa page (#1866).
        'ismscommunicationoccurrence' => 'front/ismscommunicationoccurrence.form.php',
        // Versions et validations d'un modèle d'IA (#1892).
        'aimodelversion' => 'src/AiModelVersion.php',
        // Onglets de la fiche d'un système d'IA (#1889).
        'aisystemimpactfria' => 'src/AiSystemImpact.php',
        'aisystemimpactiso' => 'src/AiSystemImpact.php',
        // Obligations AI Act d'un système d'IA (#1890).
        'aisystemobligation' => 'src/AiSystemObligation.php',
        // Onglet « Disponibilité et capacité » de la fiche Application (#1900).
        'serviceassurance' => 'src/ServiceAssurance.php',
        // Onglet « Référence normalisée » d'un indicateur énergétique (#1902).
        'energynormalisation' => 'src/EnergyNormalisation.php',
        // Méthodes de cotation, ouvertes depuis la fiche du risque (#1904).
        'riskscoringmethod' => 'front/riskscoringmethod.form.php',
        // Annulation d'un import, ouverte depuis la liste des derniers imports (#2042).
        'importjournal' => 'front/importjournal.form.php',
    ];

    public function testEveryHelpTextIsShownByItsPage(): void
    {
        $root = dirname(__DIR__, 2) . '/';
        foreach (\GlpiPlugin\Grcmanager\PageHelp::texts() as $page => $text) {
            if (isset(self::TAB_HELPS[$page])) {
                $this->assertStringContainsString(
                    "PageHelp::show('" . $page . "')",
                    (string) file_get_contents($root . self::TAB_HELPS[$page]),
                    $page
                );
                $this->assertNotSame('', $text['purpose']);
                $this->assertNotSame('', $text['expected']);

                continue;
            }
            $this->assertFileExists($root . 'front/' . $page . '.php');
            $this->assertStringContainsString(
                "GlpiPlugin\\Grcmanager\\PageHelp::show('" . $page . "')",
                (string) file_get_contents($root . 'front/' . $page . '.php'),
                $page
            );
            $this->assertNotSame('', $text['purpose']);
            $this->assertNotSame('', $text['expected']);
        }
    }

    public function testBoxRendersWithTranslatedTitle(): void
    {
        ob_start();
        \GlpiPlugin\Grcmanager\PageHelp::show('risk');
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('What is this page for?', $html);
        $this->assertStringContainsString('grc-help-risk', $html);

        ob_start();
        \GlpiPlugin\Grcmanager\PageHelp::show('page-inconnue');
        $this->assertSame('', (string) ob_get_clean());
    }
}
