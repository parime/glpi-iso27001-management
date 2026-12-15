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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\CertificationReadiness;
use GlpiPlugin\Grcmanager\GapStockReport;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\ManagementReviewAction;
use GlpiPlugin\Grcmanager\ManagementReviewDossier;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\Pptx\ManagementReviewDeck;
use GlpiPlugin\Grcmanager\Services\Audit\ProgrammeReport;
use GlpiPlugin\Grcmanager\Services\Review\ManagementReviewDossierRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardReportFilter;
use GlpiPlugin\Grcmanager\StandardRights;

/**
 * Issue #1505 (lot 3) : revue de direction et rapports par norme.
 * - une revue rattachée à ISO 9001 ne reprend dans son dossier (PDF, diaporama, onglet) ni les
 *   objets du SMSI ni les sections propres au SMSI ; une revue sans rattachement est inchangée ;
 * - stock d'écarts, préparation et programme d'audit restreints à la norme choisie ;
 * - une norme non accessible ou inactive est refusée, et ne retient jamais rien.
 * Aucune assertion ne porte sur un texte traduit.
 */
final class ItemStandardReportsTest extends GrcmanagerIntegrationTestCase
{
    private const PREFIX = 'PHPU-1505L3 ';

    /** @var array<string, mixed> */
    private array $profileBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profileBackup = $_SESSION['glpiactiveprofile'];
        ActiveStandards::reset();
        ItemStandard::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        $this->sessionWith([StandardRights::ISO27001, StandardRights::ISO9001]);
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->profileBackup;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
    }

    /**
     * Droits complets du plugin, avec les seules normes $standardRights.
     *
     * @param list<string> $standardRights
     */
    private function sessionWith(array $standardRights): void
    {
        $rights = $this->profileBackup;
        foreach ([...StandardRights::names(), Installer::GDPR_RIGHT] as $right) {
            unset($rights[$right]);
        }
        $_SESSION['glpiactiveprofile'] = array_fill_keys($standardRights, READ) + $rights;
        ItemStandard::reset();
    }

    /**
     * @param class-string<\CommonDBTM> $itemtype
     * @param array<string, mixed> $fields
     * @param list<string> $standards
     */
    private function item(string $itemtype, array $fields, array $standards): int
    {
        $item = getItemForItemtype($itemtype);
        $this->assertInstanceOf(\CommonDBTM::class, $item);
        $id = (int) $item->add($fields + ['entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        ItemStandard::set($itemtype, $id, $standards);

        return $id;
    }

    /**
     * Objectifs, audits terminés et non-conformités du SMSI, d'ISO 9001 et sans rattachement.
     *
     * @return array<string, array<string, int>>
     */
    private function registers(): array
    {
        $done = date('Y-m-d', strtotime('-10 days'));
        $data = [];
        foreach (
            [
                'isms'    => [StandardRules::ISO27001],
                'quality' => [StandardRules::ISO9001],
                'free'    => [],
            ] as $key => $standards
        ) {
            $data[$key] = [
                'objective'     => $this->item(
                    Objective::class,
                    ['title' => self::PREFIX . 'objectif ' . $key],
                    $standards
                ),
                'audit'         => $this->item(Audit::class, [
                    'title'       => self::PREFIX . 'audit ' . $key,
                    'status'      => 'completed',
                    'actual_date' => $done,
                ], $standards),
                'nonconformity' => $this->item(Nonconformity::class, [
                    'title'  => self::PREFIX . 'constat ' . $key,
                    'status' => 'open',
                ], $standards),
            ];
        }

        return $data;
    }

    /** @param list<string> $standards */
    private function review(string $title, array $standards, string $date): ManagementReview
    {
        $id = $this->item(ManagementReview::class, [
            'title'       => self::PREFIX . $title,
            'review_date' => $date,
            'status'      => 'planned',
        ], $standards);
        $review = new ManagementReview();
        $this->assertTrue($review->getFromDB($id));

        return $review;
    }

    /**
     * @param array<string, mixed> $data résultat de ManagementReviewDossier::collect()
     * @return array<string, array<string, mixed>|null> clé => données (null si non incluse)
     */
    private static function sections(array $data): array
    {
        $sections = [];
        foreach ($data['sections'] as $section) {
            $sections[$section['key']] = $section['included'] ? $section['data'] : null;
        }

        return $sections;
    }

    /** @return list<string> titres du test parmi $titles, triés */
    private static function ours(array $titles): array
    {
        $titles = array_values(array_filter(
            array_map('strval', $titles),
            static fn (string $title): bool => str_starts_with($title, self::PREFIX)
        ));
        sort($titles);

        return $titles;
    }

    public function testWithinStandardsOnlyNarrowsTheStandardsOfTheSession(): void
    {
        $both = [StandardRules::ISO27001, StandardRules::ISO9001];
        $this->assertSame($both, StandardRights::granted());
        $this->assertSame(
            [StandardRules::ISO9001],
            StandardRights::withinStandards([StandardRules::ISO9001], static fn (): array => StandardRights::granted())
        );
        // Liste vide : rien ne change ; norme inconnue : rien n'est retenu.
        $this->assertSame($both, StandardRights::withinStandards([], static fn (): array => StandardRights::granted()));
        $this->assertSame(
            [],
            StandardRights::withinStandards(['unknown'], static fn (): array => StandardRights::granted())
        );
        // Imbriqué : l'intersection, jamais un élargissement.
        $this->assertSame([], StandardRights::withinStandards(
            [StandardRules::ISO9001],
            static fn (): array => StandardRights::withinStandards(
                [StandardRules::ISO27001],
                static fn (): array => StandardRights::granted()
            )
        ));
        // Norme inactive ou non accessible : jamais ajoutée.
        $this->assertSame([], StandardRights::withinStandards(
            [StandardRules::ISO14001],
            static fn (): array => StandardRights::granted()
        ));
        $this->sessionWith([StandardRights::ISO9001]);
        $this->assertSame([], StandardRights::withinStandards(
            [StandardRules::ISO27001],
            static fn (): array => StandardRights::granted()
        ));
        // L'état est rétabli, même après une exception.
        try {
            StandardRights::withinStandards([StandardRules::ISO27001], static function (): void {
                throw new \RuntimeException('stop');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame([StandardRules::ISO9001], StandardRights::granted());
    }

    public function testDossierOfAQualityReviewLeavesOutTheIsmsItemsAndSections(): void
    {
        $data = $this->registers();
        $previousQuality = $this->review(
            'revue precedente qualite',
            [StandardRules::ISO9001],
            date('Y-m-d', strtotime('-60 days'))
        );
        $previousIsms = $this->review(
            'revue precedente smsi',
            [StandardRules::ISO27001],
            date('Y-m-d', strtotime('-50 days'))
        );
        foreach (['qualite' => $previousQuality, 'smsi' => $previousIsms] as $key => $previous) {
            $this->assertGreaterThan(0, (int) (new ManagementReviewAction())->add([
                'plugin_grcmanager_managementreviews_id' => $previous->getID(),
                'description'                            => self::PREFIX . 'action ' . $key,
            ]));
        }
        $review = $this->review('revue qualite', [StandardRules::ISO9001], date('Y-m-d'));
        $start = date('Y-m-d', strtotime('-1 year'));
        $end = date('Y-m-d');

        $dossier = ManagementReviewDossier::collect($review, $start, $end);
        $sections = self::sections($dossier);
        foreach (ManagementReviewDossierRules::ISMS_SECTIONS as $key) {
            $this->assertArrayNotHasKey($key, $sections, $key);
        }
        $this->assertNotEmpty($dossier['standards']);
        $this->assertSame(
            [self::PREFIX . 'objectif free', self::PREFIX . 'objectif quality'],
            self::ours(array_column($sections['objectives']['objectives'], 'title'))
        );
        $this->assertSame(
            [self::PREFIX . 'audit free', self::PREFIX . 'audit quality'],
            self::ours(array_column($sections['audits']['completed'], 'title'))
        );
        $this->assertSame(
            [self::PREFIX . 'action qualite'],
            self::ours(array_column($sections['previous_actions']['actions'], 'description'))
        );
        // Les parties archivées ne comprennent aucune partie du SMSI.
        $parts = ManagementReviewDossierRules::includedParts($dossier['sections']);
        $this->assertSame([], array_intersect($parts, ['risks', 'soa', 'measurement.kri', 'improvement']));

        // L'onglet n'annonce pas les sections du SMSI ; le diaporama se construit.
        ob_start();
        $this->assertTrue(ManagementReviewDossier::displayTabContentForItem($review));
        $tab = (string) ob_get_clean();
        $this->assertStringContainsString('grc-dossier-standards', $tab);
        $this->assertStringNotContainsString(ManagementReviewDossierRules::SECTIONS['soa'][1], $tab);
        $this->assertNotNull(ManagementReviewDeck::build($review, $start, $end));

        // Le formulaire de la revue ne propose que les objectifs de ses normes et ceux sans rattachement.
        ob_start();
        $review->showForm((int) $review->getID());
        $form = (string) ob_get_clean();
        $this->assertStringContainsString(self::PREFIX . 'objectif quality', $form);
        $this->assertStringNotContainsString(self::PREFIX . 'objectif isms', $form);

        // Les objectifs du SMSI déjà liés à la revue sont gardés à l'enregistrement.
        global $DB;
        $DB->insert('glpi_plugin_grcmanager_managementreviews_objectives', [
            'plugin_grcmanager_managementreviews_id' => $review->getID(),
            'plugin_grcmanager_objectives_id'        => $data['isms']['objective'],
        ]);
        $this->assertTrue($review->update([
            'id'                => $review->getID(),
            'linked_objectives' => [$data['quality']['objective']],
        ]));
        $linked = ManagementReview::getLinkedObjectiveIds((int) $review->getID());
        sort($linked);
        $expected = [$data['isms']['objective'], $data['quality']['objective']];
        sort($expected);
        $this->assertSame($expected, $linked);
    }

    public function testDossierOfAReviewWithoutStandardIsUnchanged(): void
    {
        $this->registers();
        $review = $this->review('revue sans norme', [], date('Y-m-d'));
        $dossier = ManagementReviewDossier::collect($review, date('Y-m-d', strtotime('-1 year')), date('Y-m-d'));
        $sections = self::sections($dossier);

        $this->assertSame(array_keys(ManagementReviewDossierRules::SECTIONS), array_keys($sections));
        $this->assertSame([], $dossier['standards']);
        $this->assertSame(
            [self::PREFIX . 'objectif free', self::PREFIX . 'objectif isms', self::PREFIX . 'objectif quality'],
            self::ours(array_column($sections['objectives']['objectives'], 'title'))
        );
        $this->assertSame(
            [self::PREFIX . 'audit free', self::PREFIX . 'audit isms', self::PREFIX . 'audit quality'],
            self::ours(array_column($sections['audits']['completed'], 'title'))
        );
        // Une revue rattachée au SMSI garde les sections du SMSI.
        $isms = $this->review('revue smsi', [StandardRules::ISO27001], date('Y-m-d'));
        $ismsDossier = ManagementReviewDossier::collect($isms, date('Y-m-d', strtotime('-1 year')), date('Y-m-d'));
        $this->assertSame(array_keys(ManagementReviewDossierRules::SECTIONS), array_keys(self::sections($ismsDossier)));
    }

    public function testGapStockIsFilteredByTheChosenStandard(): void
    {
        $data = $this->registers();
        $ids = static fn (array $filters): array => array_values(array_intersect(
            array_column(GapStockReport::rows($filters), 'id'),
            array_column($data, 'nonconformity')
        ));

        $quality = GapStockReport::filters([StandardReportFilter::PARAM => StandardRules::ISO9001]);
        $this->assertSame(StandardRules::ISO9001, $quality['standard']);
        $found = $ids($quality);
        sort($found);
        $this->assertSame([$data['quality']['nonconformity'], $data['free']['nonconformity']], $found);

        $all = $ids(GapStockReport::filters([]));
        $this->assertCount(3, $all);

        $report = GapStockReport::report($quality);
        $this->assertNotSame('', $report['standard_label']);
        $this->assertSame('', GapStockReport::report(GapStockReport::filters([]))['standard_label']);
        $csv = GapStockReport::csvRows($quality);
        $titles = array_column(array_slice($csv, 1), 2);
        $this->assertContains(self::PREFIX . 'constat quality', $titles);
        $this->assertNotContains(self::PREFIX . 'constat isms', $titles);

        ob_start();
        GapStockReport::showPage($quality);
        $page = (string) ob_get_clean();
        $this->assertStringContainsString('grc-standard-choice', $page);
        $this->assertStringContainsString('standard=' . StandardRules::ISO9001, $page);
        $this->assertStringContainsString(self::PREFIX . 'constat quality', $page);
        $this->assertStringNotContainsString(self::PREFIX . 'constat isms', $page);
        $this->assertStringContainsString(self::PREFIX . 'constat free', GapStockReport::renderPdf($quality));
    }

    public function testReadinessAndAuditProgrammeFollowTheChosenStandard(): void
    {
        $this->registers();
        $full = CertificationReadiness::report();
        $this->assertTrue($full['iso27001']);
        $this->assertContains('soa', array_column($full['steps'], 'key'));
        $this->assertSame('', $full['standard']);

        $quality = CertificationReadiness::report(null, StandardRules::ISO9001);
        $this->assertFalse($quality['iso27001']);
        $this->assertNotContains('soa', array_column($quality['steps'], 'key'));
        $this->assertSame([StandardRules::ISO9001], array_column($quality['standards'], 'key'));
        $this->assertSame(StandardRules::ISO9001, $quality['standard']);
        $this->assertNotSame(
            CertificationReadiness::getStepTexts()['scope']['title'],
            CertificationReadiness::getStepTexts(false)['scope']['title']
        );
        $this->assertStringContainsString('<table', CertificationReadiness::renderPdf($quality));

        $audits = ProgrammeReport::data(StandardRules::ISO9001);
        $this->assertSame(
            [self::PREFIX . 'audit free', self::PREFIX . 'audit quality'],
            self::ours(array_column($audits['audits'], 'title'))
        );
        $this->assertNotSame('', $audits['standard_label']);
        $this->assertSame(
            [self::PREFIX . 'constat free', self::PREFIX . 'constat quality'],
            self::ours(array_column($audits['findings'], 'title'))
        );
        $this->assertCount(3, self::ours(array_column(ProgrammeReport::data()['audits'], 'title')));
    }

    public function testPageHelpHidesTheIsmsReferenceWithoutAccessToTheIsms(): void
    {
        $help = static function (): string {
            ob_start();
            PageHelp::show('managementreview');

            return (string) ob_get_clean();
        };
        $this->assertStringContainsString('27001', $help());
        $this->sessionWith([StandardRights::ISO9001]);
        $quality = $help();
        $this->assertStringContainsString('grc-help-managementreview', $quality);
        $this->assertStringNotContainsString('27001', $quality);
    }

    public function testAStandardThatIsNotAccessibleIsRefused(): void
    {
        $this->registers();
        $this->assertSame(
            [StandardRules::ISO27001, StandardRules::ISO9001],
            array_keys(StandardReportFilter::choices())
        );
        $this->assertCount(2, StandardReportFilter::view('')['choices']);

        $this->sessionWith([StandardRights::ISO9001]);
        $this->assertSame('', StandardReportFilter::parse(''));
        $this->assertSame(StandardRules::ISO9001, StandardReportFilter::parse(StandardRules::ISO9001));
        $this->assertNull(StandardReportFilter::parse(StandardRules::ISO27001));
        $this->assertNull(StandardReportFilter::parse(StandardRules::ISO14001));
        $this->assertNull(StandardReportFilter::parse(['x']));
        // Une seule norme accessible : aucun choix proposé.
        $this->assertSame([], StandardReportFilter::view('')['choices']);
        $refused = GapStockReport::filters([StandardReportFilter::PARAM => StandardRules::ISO27001]);
        $this->assertSame('', $refused['standard']);
        $this->assertSame(StandardRules::ISO9001, StandardReportFilter::fromRequest([
            StandardReportFilter::PARAM => StandardRules::ISO9001,
        ]));

        $this->expectException(AccessDeniedHttpException::class);
        StandardReportFilter::fromRequest([StandardReportFilter::PARAM => StandardRules::ISO27001]);
    }
}
