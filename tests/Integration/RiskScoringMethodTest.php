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

use Config;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\Block\RiskScoringMethodBlock;
use GlpiPlugin\Grcmanager\Feature\FeatureRegistry;
use GlpiPlugin\Grcmanager\Install\RiskScoringMethodTables;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskRatingRequest;
use GlpiPlugin\Grcmanager\RiskScoringLabels;
use GlpiPlugin\Grcmanager\RiskScoringMethod;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalSettings;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskScale;
use GlpiPlugin\Grcmanager\Services\Risk\ScoringMethodSettings;
use GlpiPlugin\Grcmanager\Services\Risk\ScoringProjection;
use Group;
use Group_User;

/**
 * Issue #1904 : cotation d'un risque par une méthode, sur une vraie instance : calcul sans effet sur
 * le risque, application avec ou sans modification, validation des cotations (#885), droits,
 * réglages, préremplissage et affichage. Indépendant de la langue.
 */
final class RiskScoringMethodTest extends GrcmanagerIntegrationTestCase
{
    private const VECTOR = 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H';
    private const DREAD = [
        'damage' => '3', 'reproducibility' => '3', 'exploitability' => '3', 'affected' => '3', 'discoverability' => '3',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Config::setConfigurationValues('plugin:grcmanager', [
            ScoringMethodSettings::METHODS_KEY  => implode(',', ScoringProjection::METHODS),
            ScoringMethodSettings::MAPPING_KEY  => '',
            RatingApprovalSettings::ENABLED_KEY => '0',
        ]);
        ScoringMethodSettings::reset();
        RatingApprovalSettings::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ScoringMethodSettings::reset();
        RatingApprovalSettings::reset();
    }

    /** Risque coté au niveau le plus faible des deux axes. */
    private function risk(): Risk
    {
        $risk = new Risk();
        $id = (int) $risk->add([
            'title'       => 'Application exposée (fictive) ' . random_int(1000, 9999),
            'category'    => 'technical',
            'probability' => RiskScale::probabilityKeys(RiskMatrixConfig::size())[0],
            'impact'      => RiskScale::impactKeys(RiskMatrixConfig::size())[0],
            'treatment'   => 'mitigate',
            'users_id'    => (int) $_SESSION['glpiID'],
        ]);
        $this->assertGreaterThan(0, $id);
        $risk->getFromDB($id);

        return $risk;
    }

    /** @return array{probability: string, impact: string} niveaux les plus forts */
    private static function highest(): array
    {
        $probabilities = RiskScale::probabilityKeys(RiskMatrixConfig::size());
        $impacts = RiskScale::impactKeys(RiskMatrixConfig::size());

        return ['probability' => (string) end($probabilities), 'impact' => (string) end($impacts)];
    }

    /** @return array{probability: string, impact: string} */
    private static function rating(Risk $risk): array
    {
        $risk->getFromDB($risk->getID());

        return ['probability' => (string) $risk->fields['probability'], 'impact' => (string) $risk->fields['impact']];
    }

    private function page(Risk $risk, string $method = ''): string
    {
        return TemplateRenderer::getInstance()->render(
            '@grcmanager/risk_scoring_method.html.twig',
            RiskScoringMethod::pageData($risk, $method)
        );
    }

    public function testACalculationNeverChangesTheRisk(): void
    {
        $risk = $this->risk();
        $before = self::rating($risk);
        $input = self::DREAD + ['justification' => ' Essai '];
        $this->assertSame('', RiskScoringMethod::calculate($risk, 'dread', $input));
        $this->assertSame($before, self::rating($risk));
        $row = RiskScoringMethod::assessments($risk->getID())[0];
        $this->assertSame('proposed', $row['status']);
        $this->assertSame('Essai', $row['justification']);
        $this->assertSame(
            self::highest(),
            ['probability' => $row['proposed_probability'], 'impact' => $row['proposed_impact']]
        );
        // Saisies refusées : rien d'enregistré.
        $this->assertSame('incomplete', RiskScoringMethod::calculate($risk, 'owasp', []));
        $this->assertSame('format', RiskScoringMethod::calculate($risk, 'cvss', ['vector' => 'x']));
        $this->assertSame('disabled', RiskScoringMethod::calculate($risk, 'inconnue', []));
        $this->assertCount(1, RiskScoringMethod::assessments($risk->getID()));
    }

    public function testApplyingTheProposalUpdatesTheRiskAndKeepsTheHistory(): void
    {
        $risk = $this->risk();
        RiskScoringMethod::calculate($risk, 'dread', self::DREAD);
        $id = (int) RiskScoringMethod::assessments($risk->getID())[0]['id'];
        $high = self::highest();
        $logs = countElementsInTable('glpi_logs', ['itemtype' => Risk::class, 'items_id' => $risk->getID()]);

        $this->assertSame('invalid', RiskScoringMethod::apply($risk, $id, 'x', $high['impact'], ''));
        $this->assertSame(
            'changed',
            RiskScoringMethod::apply($risk, $id + 1, $high['probability'], $high['impact'], '')
        );
        $this->assertSame('applied', RiskScoringMethod::apply($risk, $id, $high['probability'], $high['impact'], ''));
        $this->assertSame($high, self::rating($risk));
        $this->assertSame(
            RiskMatrixConfig::scoring()->level($high['probability'], $high['impact']),
            $risk->fields['risk_level']
        );
        $this->assertGreaterThan(
            $logs,
            countElementsInTable('glpi_logs', ['itemtype' => Risk::class, 'items_id' => $risk->getID()])
        );
        // Déjà appliqué : une seule décision par calcul.
        $this->assertSame('changed', RiskScoringMethod::apply($risk, $id, $high['probability'], $high['impact'], ''));
        $row = RiskScoringMethod::assessments($risk->getID())[0];
        $this->assertSame(['applied', $high['impact']], [$row['status'], $row['retained_impact']]);
        $this->assertStringContainsString('data-grc-scoring-row', $this->page($risk));

        $this->assertTrue($risk->delete(['id' => $risk->getID()], true));
        $this->assertSame(0, countElementsInTable(RiskScoringMethodTables::ASSESSMENTS, ['id' => $id]));
    }

    public function testAChangedProposalNeedsAReason(): void
    {
        $risk = $this->risk();
        $before = self::rating($risk);
        RiskScoringMethod::calculate($risk, 'dread', self::DREAD);
        $id = (int) RiskScoringMethod::assessments($risk->getID())[0]['id'];
        $impact = RiskScale::impactKeys(RiskMatrixConfig::size())[1];
        $probability = self::highest()['probability'];

        $this->assertSame('reason', RiskScoringMethod::apply($risk, $id, $probability, $impact, '  '));
        $this->assertSame($before, self::rating($risk));
        $this->assertSame('applied', RiskScoringMethod::apply($risk, $id, $probability, $impact, 'Réseau isolé'));
        $this->assertSame(['probability' => $probability, 'impact' => $impact], self::rating($risk));
        $this->assertSame('Réseau isolé', RiskScoringMethod::assessments($risk->getID())[0]['reason']);
        $this->assertNotSame(
            RiskScoringMethod::outcomeMessage('reason'),
            RiskScoringMethod::outcomeMessage('applied')
        );
    }

    public function testACvssVectorAloneSaysNothingAboutTheLikelihood(): void
    {
        $risk = $this->risk();
        $this->assertSame('', RiskScoringMethod::calculate($risk, 'cvss', ['vector' => self::VECTOR]));
        $row = RiskScoringMethod::assessments($risk->getID())[0];
        $this->assertSame('', $row['proposed_probability']);
        $this->assertSame(self::highest()['impact'], $row['proposed_impact']);
        // La page garde alors la probabilité actuelle du risque ; un choix différent n'exige pas de motif.
        $data = RiskScoringMethod::pageData($risk, '');
        $this->assertSame($risk->fields['probability'], $data['proposal']['probability'] ?? null);
        $this->assertSame('applied', RiskScoringMethod::apply(
            $risk,
            (int) $row['id'],
            self::highest()['probability'],
            self::highest()['impact'],
            ''
        ));
    }

    public function testTheRatingValidationIsRespected(): void
    {
        $groupId = (int) (new Group())->add([
            'name' => 'Comite phpunit 1904 ' . random_int(1000, 9999), 'entities_id' => 0,
        ]);
        (new Group_User())->add(['groups_id' => $groupId, 'users_id' => $this->createTestUser('Vera', 'Valideuse')]);
        Config::setConfigurationValues('plugin:grcmanager', [
            RatingApprovalSettings::ENABLED_KEY => '1',
            RatingApprovalSettings::GROUPS_KEY  => (string) json_encode([$groupId]),
        ]);
        RatingApprovalSettings::reset();
        $risk = $this->risk();
        $before = self::rating($risk);
        $high = self::highest();
        foreach (['requested', 'pending'] as $expected) {
            RiskScoringMethod::calculate($risk, 'dread', self::DREAD);
            $id = (int) RiskScoringMethod::assessments($risk->getID())[0]['id'];
            $this->assertSame(
                $expected,
                RiskScoringMethod::apply($risk, $id, $high['probability'], $high['impact'], '')
            );
            $this->assertSame($before, self::rating($risk), 'cotation inchangée avant validation');
        }
        $this->assertIsArray(RiskRatingRequest::pendingForRisk($risk->getID()));
    }

    public function testWithoutTheRightNothingIsWritten(): void
    {
        $risk = $this->risk();
        RiskScoringMethod::calculate($risk, 'dread', self::DREAD);
        $id = (int) RiskScoringMethod::assessments($risk->getID())[0]['id'];
        $right = $_SESSION['glpiactiveprofile'][Risk::$rightname];
        $_SESSION['glpiactiveprofile'][Risk::$rightname] = READ;
        try {
            $high = self::highest();
            $this->assertSame('denied', RiskScoringMethod::calculate($risk, 'dread', self::DREAD));
            $this->assertSame(
                'denied',
                RiskScoringMethod::apply($risk, $id, $high['probability'], $high['impact'], '')
            );
            $html = $this->page($risk);
            $this->assertStringContainsString('id="grc-risk-scoring-proposal"', $html);
            $this->assertStringNotContainsString('name="apply"', $html);
            $this->assertStringNotContainsString('name="calculate"', $html);
        } finally {
            $_SESSION['glpiactiveprofile'][Risk::$rightname] = $right;
        }
        $this->assertCount(1, RiskScoringMethod::assessments($risk->getID()));
    }

    public function testTheVectorOfAKnownVulnerabilityIsReused(): void
    {
        global $DB;

        $vectors = ['CVE-2026-91904' => self::VECTOR, 'CVE-2026-91905' => 'AV:N/AC:L/Au:N/C:P/I:P/A:P'];
        foreach ($vectors as $cve => $vector) {
            $DB->insert('glpi_plugin_grcmanager_cveenrichments', [
                'cve_id' => $cve, 'cvss_score' => 9.8, 'cvss_vector' => $vector, 'fetch_status' => 'ok',
            ]);
        }
        $this->assertSame(self::VECTOR, RiskScoringMethod::vectorOfCve('CVE-2026-91904'));
        $this->assertSame('', RiskScoringMethod::vectorOfCve('CVE-2026-91905'), 'version 2.0 non prise en charge');
        $this->assertSame('', RiskScoringMethod::vectorOfCve("CVE-2026-91904\n"));
        $risk = $this->risk();
        $data = RiskScoringMethod::pageData($risk, 'cvss', 'cve-2026-91904');
        $this->assertSame(self::VECTOR, $data['values']['vector'] ?? null);
        $this->assertTrue(RiskScoringMethod::pageData($risk, 'cvss', 'CVE-2026-91906')['cve_unknown']);

        $input = ['vector' => self::VECTOR, 'cve' => 'CVE-2026-91904'];
        RiskScoringMethod::calculate($risk, 'cvss', $input);
        $this->assertSame('CVE-2026-91904', RiskScoringMethod::assessments($risk->getID())[0]['source']);
        // Vecteur modifié : la CVE n'est plus sa source.
        RiskScoringMethod::calculate($risk, 'cvss', ['vector' => self::VECTOR . '/E:P'] + $input);
        $this->assertSame('', RiskScoringMethod::assessments($risk->getID())[0]['source']);
    }

    public function testEveryGridAndTheRiskFormAreDisplayed(): void
    {
        $risk = $this->risk();
        foreach (array_keys(RiskScoringLabels::methods()) as $method) {
            $html = $this->page($risk, $method);
            $this->assertStringContainsString('data-grc-scoring-limits', $html);
            $this->assertStringContainsString('name="calculate"', $html);
            foreach (RiskScoringLabels::grid($method) as $group) {
                foreach (array_keys($group['factors']) as $factor) {
                    $this->assertStringContainsString('name="' . $factor . '"', $html);
                }
            }
        }
        $error = RiskScoringMethod::pageData($risk, 'dread', '', 'Erreur fictive', ['damage' => '2', 'x' => ['y']]);
        $this->assertSame(['damage' => '2'], $error['values'], 'réponses gardées après un refus');
        $this->assertIsArray(RiskScoringMethod::formData($risk, false)['scoring_method']);

        ScoringMethodSettings::save([], []);
        $this->assertNull(RiskScoringMethod::formData($risk, false)['scoring_method'], 'fiche inchangée sans méthode');
        $this->assertStringNotContainsString('name="calculate"', $this->page($risk));
        $this->assertArrayHasKey('riskscoringmethod', FeatureRegistry::pageHelp());
    }

    public function testTheMappingIsAdjustableAndInvalidValuesFallBack(): void
    {
        $levels = RiskScale::impactLevels(RiskMatrixConfig::size());
        $risk = $this->risk();
        $result = ['likelihood' => 2.0, 'impact' => 1.2, 'threat' => ''];
        $first = RiskScale::impactKeys(RiskMatrixConfig::size())[0];
        $this->assertSame($first, RiskScoringMethod::project('dread', $result)['impact']);
        $values = array_map(static fn (int $step): float => 1 + $step / 100, range(1, $levels - 1));
        ScoringMethodSettings::save(['dread'], ['dread_impact' => ['levels' => $levels, 'values' => $values]]);
        $this->assertSame(['dread'], ScoringMethodSettings::methods());
        $this->assertSame(self::highest()['impact'], RiskScoringMethod::project('dread', $result)['impact']);
        $this->assertSame(self::rating($risk)['impact'], $first, 'aucun risque existant ne change');
        $scales = RiskScoringMethodBlock::data()['risk_scoring_method']['scales'];
        $this->assertCount($levels - 1, $scales['dread_impact']['thresholds']);

        Config::setConfigurationValues('plugin:grcmanager', [
            ScoringMethodSettings::MAPPING_KEY => '{"dread_impact":"x"}',
        ]);
        ScoringMethodSettings::reset();
        $this->assertSame(
            ScoringProjection::defaults('dread_impact', $levels),
            ScoringMethodSettings::mapping('dread_impact', $levels)
        );
    }
}
