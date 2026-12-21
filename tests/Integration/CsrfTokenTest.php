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

use Computer;
use GlpiPlugin\Grcmanager\AssetClassification;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\Compat\GlpiVersion;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskRatingRequest;
use GlpiPlugin\Grcmanager\RiskResidualSuggestion;

/**
 * Issue #1668 : jeton CSRF des formulaires du plugin. GLPI 11 vérifie toujours le jeton (il doit
 * être non vide) ; GLPI 12 n'en utilise plus et Session::getNewCSRFToken() y est déprécié : l'aide
 * ne doit alors déclencher aucun avertissement de dépréciation.
 */
final class CsrfTokenTest extends GrcmanagerIntegrationTestCase
{
    public function testTokenMatchesTheGlpiVersionWithoutDeprecation(): void
    {
        $deprecations = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$deprecations): bool {
            $deprecations[] = $errstr;

            return true;
        }, E_USER_DEPRECATED | E_DEPRECATED);
        try {
            $token = Csrf::token();
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);
        if (GlpiVersion::isAtLeast12()) {
            $this->assertSame('', $token);
        } else {
            // GLPI 11 : jeton réel (64 caractères hexadécimaux), celui que le cœur vérifie.
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        }
    }

    /**
     * Les écrans qui préparent un jeton par l'aide s'affichent toujours (onglets d'un risque,
     * encadré de la SoA d'une entité fille) et transmettent le jeton attendu par la version.
     */
    public function testScreensUsingTheHelperStillRender(): void
    {
        $saved = [
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
        ];
        try {
            $risk = new Risk();
            $this->assertTrue($risk->getFromDB((int) $risk->add([
                'title' => 'PHPU-1668-RISQUE-FICTIF', 'entities_id' => 0,
            ])));
            foreach ([RiskRatingRequest::class, RiskResidualSuggestion::class] as $tab) {
                ob_start();
                $shown = $tab::displayTabContentForItem($risk);
                $html = (string) ob_get_clean();
                $this->assertTrue($shown, $tab);
                $this->assertNotSame('', $html, $tab);
            }

            $child = $this->createTestEntity(0, 'PhpUnitDemo CSRF ' . random_int(1000, 9999));
            EntityPerimeter::reset();
            $_SESSION['glpiactive_entity'] = $child;
            $_SESSION['glpiactiveentities'] = [$child];
            $_SESSION['glpiactiveentities_string'] = (string) $child;
            $banner = EntityPerimeter::soaBanner();
            $this->assertNotNull($banner);
            $this->assertTrue($banner['can_create']);
            if (GlpiVersion::isAtLeast12()) {
                $this->assertSame('', $banner['csrf_token']);
            } else {
                $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $banner['csrf_token']);
            }
        } finally {
            foreach ($saved as $key => $value) {
                $_SESSION[$key] = $value;
            }
            EntityPerimeter::reset();
        }
    }

    /**
     * Issue #1674 : les gabarits obtiennent leur jeton par Csrf::token() et non par la fonction Twig
     * csrf_token() de GLPI. Onglets réels (classification d'un ordinateur, équipe d'audit) : aucun
     * avertissement de dépréciation sous GLPI 12, un vrai jeton dans chaque formulaire sous GLPI 11.
     */
    public function testTemplatesRenderTheTokenWithoutDeprecation(): void
    {
        $computer = new Computer();
        $this->assertTrue($computer->getFromDB((int) $computer->add([
            'name' => 'PHPU-1674-PC-FICTIF', 'entities_id' => 0,
        ])));
        $audit = new Audit();
        $this->assertTrue($audit->getFromDB((int) $audit->add([
            'title' => 'PHPU-1674-AUDIT-FICTIF', 'entities_id' => 0,
        ])));

        foreach ([[AssetClassification::class, $computer], [AuditTeam::class, $audit]] as [$tab, $item]) {
            // Seules comptent les dépréciations du jeton (« Csrf protection is now handled without
            // tokens. » sous GLPI 12) : la première compilation des gabarits du cœur en émet d'autres
            // (Twig), sans rapport avec le plugin.
            $deprecations = [];
            set_error_handler(static function (int $errno, string $errstr) use (&$deprecations): bool {
                if (stripos($errstr, 'csrf') !== false) {
                    $deprecations[] = $errstr;
                }

                return true;
            }, E_USER_DEPRECATED | E_DEPRECATED);
            ob_start();
            try {
                $tab::displayTabContentForItem($item);
            } finally {
                $html = (string) ob_get_clean();
                restore_error_handler();
            }

            $this->assertSame([], $deprecations, $tab);
            preg_match_all('/name="_glpi_csrf_token" value="([^"]*)"/', $html, $tokens);
            $this->assertNotSame([], $tokens[1], $tab);
            foreach ($tokens[1] as $token) {
                if (GlpiVersion::isAtLeast12()) {
                    $this->assertSame('', $token, $tab);
                } else {
                    $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token, $tab);
                }
            }
        }
    }
}
