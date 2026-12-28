<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\PciTra;
use GlpiPlugin\Grcmanager\PeriodicReview;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Pci\PciTraRules as Rules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;

/**
 * Issue #1903 : analyses de risque ciblées de PCI DSS, sur des données fictives. Indépendant de la
 * langue : seuls les clés, les états et les valeurs enregistrées sont comparés.
 */
final class PciTraTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private array $savedFrameworks = [];

    /** @var array<string, mixed> */
    private array $savedProfile = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::setEnabled(FrameworkSelection::PCI_DSS, true);
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        FrameworkConfig::save($this->savedFrameworks);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        parent::tearDown();
    }

    /** @param array<string, mixed> $fields */
    private function analysis(array $fields = []): PciTra
    {
        $tra = new PciTra();
        $id = (int) $tra->add($fields + [
            'entities_id' => 0, 'name' => 'PHPUNIT-PCI-1', 'tra_type' => Rules::TYPE_FREQUENCY,
            'requirement' => '10.4.2.1', 'assets' => 'PHPUNIT-ASSETS', 'threats' => 'Intrus',
            'likelihood_factors' => 'Peu exposé', 'decision' => 'Chaque semaine', 'justification' => 'Suffisant',
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($tra->getFromDB($id));

        return $tra;
    }

    private function state(PciTra $tra): string
    {
        $this->assertTrue($tra->getFromDB($tra->getID()));

        return Rules::state($tra->fields, date('Y-m-d'));
    }

    public function testEverythingFollowsTheFramework(): void
    {
        $tra = $this->analysis();
        $id = (int) $tra->getID();
        $this->assertTrue(PciTra::canView());
        $this->assertIsArray(PciTra::getMenuContent());
        $this->assertArrayHasKey('pci_tra_not_current', ConsistencyCheck::availableRules());
        $this->assertTrue($tra->can($id, READ));

        $rules = array_map(static fn (): array => ['enabled' => '1'], ConsistencyCheck::availableRules());
        ConsistencyCheck::saveSettings(['pci_tra_not_current' => ['enabled' => '0']] + $rules);

        FrameworkConfig::setEnabled(FrameworkSelection::PCI_DSS, false);
        $this->assertFalse(PciTra::canView());
        $this->assertFalse(PciTra::canCreate());
        $this->assertFalse(PciTra::getMenuContent());
        $this->assertSame([], PciTra::analyses());
        $this->assertNull(PciTra::consistencyGaps(date('Y-m-d')));
        $this->assertFalse((new PciTra())->can($id, READ));
        $this->assertFalse((new PciTra())->can($id, UPDATE));
        $this->assertArrayNotHasKey('pci_tra_not_current', ConsistencyCheck::run());
        $this->assertNotContains('pci_tra_not_current', array_column(ConsistencyCheck::getConfigRows(), 'key'));

        // Réglage caché : conservé quand la configuration est enregistrée sans lui.
        unset($rules['pci_tra_not_current']);
        $this->assertFalse(ConsistencyCheck::saveSettings($rules));
        $this->assertFalse(ConsistencyCheck::getSettings()['pci_tra_not_current']['enabled']);
    }

    public function testInputIsChecked(): void
    {
        $refused = static fn (array $fields): bool => (new PciTra())->add($fields + [
            'entities_id' => 0, 'name' => 'PHPUNIT-PCI-0', 'requirement' => '11.6.1',
        ]) === false;
        $this->assertTrue($refused(['name' => ' ']));
        $this->assertTrue($refused(['requirement' => '8.3.6']), 'Hors de la liste.');
        $this->assertTrue($refused(['requirement' => '8', 'tra_type' => Rules::TYPE_CUSTOMIZED]));
        $this->assertTrue($refused(['plugin_grcmanager_risks_id' => 99999999]));
        $this->assertTrue($refused(['analysis_date' => date('Y-m-d', strtotime('+3 days'))]));
        $this->assertTrue($refused(['next_review_date' => date('Y-m-d', strtotime('+14 months'))]));

        $tra = $this->analysis();
        $today = date('Y-m-d');
        $this->assertSame($today, $tra->fields['analysis_date']);
        $this->assertSame(Rules::reviewLimit($today), $tra->fields['next_review_date']);

        // Une fiche de la liste ne devient pas une approche personnalisée.
        $this->assertTrue($tra->update(['id' => $tra->getID(), 'tra_type' => Rules::TYPE_CUSTOMIZED]));
        $this->assertTrue($tra->getFromDB($tra->getID()));
        $this->assertSame(Rules::TYPE_FREQUENCY, $tra->fields['tra_type']);
        $this->assertTrue($tra->update(['id' => $tra->getID(), 'tra_type' => Rules::TYPE_NOT_NEEDED]));
        $this->assertTrue($tra->getFromDB($tra->getID()));
        $this->assertSame(Rules::TYPE_NOT_NEEDED, $tra->fields['tra_type']);
    }

    public function testOnlyTheDesignatedApproverApprovesTheContentRead(): void
    {
        $me = (int) $_SESSION['glpiID'];
        $other = $this->createTestUser('Dora', 'Direction');
        // Approbation glissée dans une saisie : ignorée.
        $tra = $this->analysis([
            'tra_type' => Rules::TYPE_CUSTOMIZED, 'requirement' => '8.3.6', 'customized_control' => 'Clés',
            'users_id_approver' => $other, 'users_id_approval' => $me, 'date_approval' => '2026-01-01 00:00:00',
            'approval_hash' => 'x',
        ]);
        $this->assertNull($tra->fields['date_approval']);
        $this->assertSame(0, (int) $tra->fields['users_id_approval']);
        $this->assertSame('', $tra->fields['approval_hash']);
        $this->assertSame(Rules::STATE_TO_APPROVE, $this->state($tra));
        $this->assertFalse($tra->approve(Rules::contentHash($tra->fields)), 'Une autre personne est désignée.');

        $this->assertTrue($tra->update(['id' => $tra->getID(), 'users_id_approver' => $me]));
        $this->assertTrue($tra->getFromDB($tra->getID()));
        $this->assertContains('pci_tra_approval', array_column(MySpaceProvider::items($me, date('Y-m-d')), 'source'));
        $this->assertFalse($tra->approve('ancienne-empreinte'));
        $this->assertTrue($tra->approve(Rules::contentHash($tra->fields)));
        $this->assertSame(Rules::STATE_CURRENT, $this->state($tra));
        $this->assertSame($me, (int) $tra->fields['users_id_approval']);
        $this->assertFalse($tra->canApprove(), 'Déjà approuvée.');
        $this->assertNotContains(
            'pci_tra_approval',
            array_column(MySpaceProvider::items($me, date('Y-m-d')), 'source')
        );

        // Contenu modifié : signalé, l'approbation passée reste enregistrée.
        $this->assertTrue($tra->update(['id' => $tra->getID(), 'customized_control' => 'Autre mesure']));
        $this->assertSame(Rules::STATE_MODIFIED, $this->state($tra));
        $this->assertSame($me, (int) $tra->fields['users_id_approval']);
        $this->assertTrue($tra->canApprove());
    }

    public function testReviewReachesTheOwnerAndTheConsistencyChecks(): void
    {
        $me = (int) $_SESSION['glpiID'];
        $tra = $this->analysis([
            'users_id_owner' => $me, 'analysis_date' => date('Y-m-d', strtotime('-13 months')),
        ]);
        $this->assertSame(Rules::STATE_OVERDUE, $this->state($tra));
        $this->assertContains('pci_tra_review', array_column(MySpaceProvider::items($me, date('Y-m-d')), 'source'));
        $gaps = ConsistencyCheck::run()['pci_tra_not_current'];
        $this->assertTrue($gaps['evaluated']);
        $this->assertContains((int) $tra->getID(), array_map(intval(...), array_column($gaps['gaps'], 'id')));

        // Analyse refaite aujourd'hui : prochaine revue dans douze mois, plus d'écart.
        $this->assertTrue($tra->update([
            'id' => $tra->getID(), 'analysis_date' => date('Y-m-d'),
            'next_review_date' => $tra->fields['next_review_date'],
        ]));
        $this->assertSame(Rules::STATE_CURRENT, $this->state($tra));
        $gaps = PciTra::consistencyGaps(date('Y-m-d'));
        $this->assertNotNull($gaps);
        $this->assertNotContains((int) $tra->getID(), array_column($gaps['gaps'], 'id'));
    }

    public function testRiskTitleIsHiddenWithoutTheRightOnRisks(): void
    {
        $riskId = (int) (new Risk())->add(['title' => 'PHPUNIT-PCI-RISK', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $riskId);
        $tra = $this->analysis(['plugin_grcmanager_risks_id' => $riskId]);

        $render = function () use ($tra): array {
            ob_start();
            $this->assertTrue($tra->showForm($tra->getID()));

            return [
                'fiche'     => (string) ob_get_clean(),
                'pdf'       => PciTra::renderPdf([$tra->fields]),
                'recherche' => PciTra::getSpecificValueToDisplay('plugin_grcmanager_risks_id', [
                    'plugin_grcmanager_risks_id' => $tra->fields['plugin_grcmanager_risks_id'],
                ]),
            ];
        };
        foreach ($render() as $screen => $html) {
            $this->assertStringContainsString('PHPUNIT-PCI-RISK', $html, $screen);
        }

        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = 0;
        $this->assertTrue(PciTra::canView());
        $screens = $render();
        $this->assertStringContainsString('PHPUNIT-ASSETS', $screens['fiche']);
        $this->assertStringContainsString('PHPUNIT-ASSETS', $screens['pdf']);
        foreach ($screens as $screen => $html) {
            $this->assertStringNotContainsString('PHPUNIT-PCI-RISK', $html, $screen);
        }

        // Le reste de la fiche se modifie sans perdre le lien.
        $this->assertTrue($tra->update([
            'id' => $tra->getID(), 'decision' => 'Chaque mois', 'plugin_grcmanager_risks_id' => $riskId,
        ]));
        $this->assertTrue($tra->getFromDB($tra->getID()));
        $this->assertSame($riskId, (int) $tra->fields['plugin_grcmanager_risks_id']);
    }

    public function testScreensRender(): void
    {
        $me = (int) $_SESSION['glpiID'];
        $tra = $this->analysis(['users_id_approver' => $me]);
        $this->analysis([
            'name' => 'PHPUNIT-PCI-2', 'tra_type' => Rules::TYPE_CUSTOMIZED, 'requirement' => '8.3.6',
        ]);
        ob_start();
        PciTra::showOverview();
        $this->assertTrue($tra->showForm($tra->getID()));
        $this->assertTrue((new PciTra())->showForm(-1, [
            'tra_type' => Rules::TYPE_NOT_NEEDED, 'requirement' => '9.5.1.2.1',
        ]));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPUNIT-PCI-1', $html);
        $this->assertStringContainsString('PHPUNIT-PCI-2', $html);
        $this->assertStringContainsString('requirement=11.6.1', $html);
        $this->assertStringContainsString('name="approve"', $html);
        $this->assertStringContainsString('value="9.5.1.2.1 - ', $html, 'Nom proposé pour une nouvelle fiche.');

        $card = PciTra::referentialCard();
        $this->assertSame(9, $card['total']);

        // Revue périodique proposée avec le référentiel seulement.
        $this->assertSame('/plugins/grcmanager/front/pcitra.php', PeriodicReview::getScreenPath('pci_tra'));
        $reviews = static function (): string {
            ob_start();
            PeriodicReview::showList();

            return (string) ob_get_clean();
        };
        $this->assertStringContainsString('PCI DSS 12.3.1', $reviews());
        FrameworkConfig::setEnabled(FrameworkSelection::PCI_DSS, false);
        $this->assertStringNotContainsString('PCI DSS 12.3.1', $reviews());
    }
}
