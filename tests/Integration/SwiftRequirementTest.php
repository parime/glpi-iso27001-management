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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\Block\SwiftBlock;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Feature\SwiftFeature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Install\SwiftTables;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftCampaign;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use GlpiPlugin\Grcmanager\SwiftAttestation;
use GlpiPlugin\Grcmanager\SwiftRequirement;

/**
 * Issue #1886 : registre Swift CSCF par entité GLPI et suivi de l'attestation annuelle. Données fictives ;
 * assertions sur les codes, les clés et les compteurs, jamais sur des libellés traduits.
 */
final class SwiftRequirementTest extends NationalRegisterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Suivis de l'instance écartés (annulé avec la transaction).
        global $DB;
        $DB->delete(SwiftTables::ATTESTATIONS, ['id' => ['>', 0]]);
        SwiftAttestation::saveSettings(SwiftCampaign::DEFAULT_OPENING, SwiftCampaign::DEFAULT_CLOSING);
    }

    protected static function register(): string
    {
        return SwiftRequirement::class;
    }

    protected static function framework(): string
    {
        return FrameworkSelection::SWIFT_CSCF;
    }

    public function testNothingIsShownWhenSwiftIsNotEnabled(): void
    {
        SwiftRequirement::setCategory($this->head, 'A1');
        $id = $this->requirementId($this->head, '6.1');
        SwiftAttestation::save($this->head, ['users_id' => (int) $_SESSION['glpiID']], date('Y-m-d'));
        $this->limitTo($this->head);
        $this->assertTrue((new SwiftRequirement())->can($id, READ));
        $this->assertNotFalse(SwiftRequirement::getMenuContent());
        $this->assertCount(1, SwiftFeature::dashboardCards());
        $this->assertNotNull(SwiftRequirement::evidence('A.8.7'));
        $this->assertTrue(SwiftBlock::data()['swift_enabled']);
        $this->assertTrue(SwiftRequirement::canEditRegister($this->head));

        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::storedEnabled(), [self::framework()])));
        $this->assertFalse((new SwiftRequirement())->can($id, READ));
        $this->assertFalse(SwiftRequirement::canEditRegister($this->head));
        $this->assertSame(0, SwiftRequirement::saveStatuses([$id => 'verified']));
        $this->assertFalse(SwiftRequirement::getMenuContent());
        $this->assertSame([], SwiftFeature::dashboardCards());
        $this->assertNull(SwiftRequirement::evidence('A.8.7'));
        $this->assertFalse(SwiftBlock::data()['swift_enabled']);
        $this->assertSame([], SwiftAttestation::remindersOf((int) $_SESSION['glpiID'], date('Y-m-d')));
        $this->assertArrayNotHasKey(
            FrameworkSelection::FRAMEWORKS[self::framework()],
            FrameworkAssessment::assessAll([])
        );
    }

    public function testRegisterIsKeptWhenTheArchitectureChanges(): void
    {
        $this->assertSame(32, SwiftRequirement::setCategory($this->head, 'A1'));
        $id = $this->requirementId($this->head, '4.2');
        $this->assertTrue((new SwiftRequirement())->update(['id' => $id, 'implementation_status' => 'implemented']));
        $this->assertSame(0, SwiftRequirement::setCategory($this->head, 'B'));
        $this->assertCount(32, SwiftRequirement::registerRows($this->head));
        $this->assertSame(1, SwiftRequirement::dashboard($this->head)['summary']['done']);
        $this->assertSame(0, SwiftRequirement::setCategory($this->head, ''));
        $this->assertSame([], SwiftRequirement::registerRows($this->head));
        $this->assertFalse(SwiftRequirement::canEditRegister($this->head), 'Entité qui n\'est plus suivie.');
    }

    public function testOtherEntitiesCannotReadNorChangeARecord(): void
    {
        SwiftRequirement::setCategory($this->head, 'A2');
        $id = $this->requirementId($this->head, '1.1');
        // Sous-entité : elle lit le registre de sa parente, sans pouvoir le modifier.
        $this->limitTo($this->site, [0, $this->head]);
        $this->assertTrue((new SwiftRequirement())->can($id, READ));
        $this->assertFalse((new SwiftRequirement())->can($id, UPDATE));
        $this->assertFalse(SwiftRequirement::canEditRegister($this->head));
        $this->assertFalse(SwiftRequirement::dashboard($this->head)['can_edit']);

        $this->limitTo($this->other);
        $this->assertFalse((new SwiftRequirement())->can($id, READ));
        $this->assertFalse(SwiftRequirement::canEditRegister($this->head));
        $this->assertSame([], SwiftRequirement::availableRegisters());
        $this->assertSame(0, SwiftRequirement::saveStatuses([$id => 'verified']));
    }

    public function testInputIsValidated(): void
    {
        SwiftRequirement::setCategory($this->head, 'A3');
        $id = $this->requirementId($this->head, '2.7');
        $requirement = new SwiftRequirement();
        $this->assertFalse($requirement->update(['id' => $id, 'applicability' => 'no', 'justification' => '']));
        $this->assertTrue($requirement->update([
            'id' => $id, 'applicability' => 'no', 'justification' => 'Fictitious reason.', 'code' => '1.1',
            'level' => 'advisory',
        ]));
        $requirement->getFromDB($id);
        $this->assertSame(['2.7', 'advisory'], [$requirement->fields['code'], $requirement->fields['level']]);
        $levels = SwiftRequirement::dashboard($this->head)['levels'];
        $this->assertSame([25, 7], [$levels['mandatory']['total'], $levels['advisory']['total']]);
        $this->assertTrue($requirement->update(['id' => $id, 'level' => 'bogus']));
        $requirement->getFromDB($id);
        $this->assertSame('', $requirement->fields['level']);
        $this->assertFalse((new SwiftRequirement())->add(['entities_id' => $this->head, 'code' => '9.9']));
        $this->assertFalse(SwiftRequirement::canPurge());
    }

    public function testAttestationIsRemindedToItsOwnerUntilItIsSent(): void
    {
        $me = (int) $_SESSION['glpiID'];
        SwiftRequirement::setCategory($this->head, 'A4');
        $this->limitTo($this->head);
        $this->assertTrue(SwiftAttestation::save($this->head, ['users_id' => $me, 'attested_on' => ''], '2030-08-01'));
        $reminders = SwiftAttestation::remindersOf($me, '2030-08-01');
        $this->assertSame(['2030-12-31'], array_column($reminders, 'due'));
        $this->assertContains(
            'swift_attestation',
            array_column(MySpaceProvider::items($me, date('Y-m-d')), 'source')
        );
        $this->assertSame([], SwiftAttestation::remindersOf($me + 100000, '2030-08-01'));

        // Date future ou invalide : rien n'est changé.
        foreach (['2030-08-02', '2030-02-30', '<b>'] as $date) {
            $this->assertFalse(SwiftAttestation::save($this->head, ['attested_on' => $date], '2030-08-01'));
        }
        $this->assertSame($me, SwiftAttestation::forEntity($this->head, '2030-08-01')['users_id']);

        // Hors des entités de la session : pas de rappel.
        $this->limitTo($this->other);
        $this->assertSame([], SwiftAttestation::remindersOf($me, '2030-08-01'));
        $this->limitTo($this->head);

        $this->assertTrue(SwiftAttestation::save(
            $this->head,
            ['users_id' => $me, 'assessed_on' => '2030-07-20', 'attested_on' => '2030-08-01'],
            '2030-08-01'
        ));
        $this->assertSame([], SwiftAttestation::remindersOf($me, '2030-12-31'));
        $this->assertCount(1, SwiftAttestation::remindersOf($me, '2031-07-01'), 'Campagne suivante.');

        // Sans le droit de la rubrique : rien.
        $saved = $_SESSION['glpiactiveprofile'];
        $_SESSION['glpiactiveprofile'][SectionRights::REGULATION] = 0;
        try {
            $this->assertSame([], SwiftAttestation::remindersOf($me, '2031-07-01'));
        } finally {
            $_SESSION['glpiactiveprofile'] = $saved;
        }
    }

    public function testClassificationIsReservedUntilItIsChecked(): void
    {
        SwiftRequirement::setCategory($this->head, 'A1');
        $id = $this->requirementId($this->head, '2.7');
        $this->limitTo($this->head);
        $shown = SwiftAttestation::levelsCheck($this->head);
        $this->assertFalse($shown['checked']);
        $this->assertFalse(SwiftAttestation::confirmLevels($this->head, '', '2030-08-01'));
        $this->assertTrue(SwiftAttestation::save($this->head, ['attested_on' => '2030-07-15'], '2030-08-01'));
        $this->assertTrue(SwiftAttestation::confirmLevels($this->head, $shown['hash'], '2030-08-01'));
        $check = SwiftAttestation::levelsCheck($this->head);
        $this->assertTrue($check['checked']);
        $this->assertStringContainsString(getUserName((int) $_SESSION['glpiID']), $check['notice']);
        $this->assertNotSame($shown['notice'], $check['notice']);
        $this->assertSame('2030-07-15', SwiftAttestation::forEntity($this->head, '2030-08-01')['attested_on']);
        $this->assertSame([$check['notice']], array_values(array_unique(array_map(
            static fn (array $line): string => (string) end($line),
            array_slice(SwiftRequirement::csvRows($this->head), 1)
        ))));

        // Un état ne change pas le classement ; un caractère ou un type d'architecture, si.
        $this->assertTrue((new SwiftRequirement())->update(['id' => $id, 'implementation_status' => 'implemented']));
        $this->assertTrue(SwiftAttestation::levelsCheck($this->head)['checked']);
        $this->assertTrue((new SwiftRequirement())->update(['id' => $id, 'level' => 'advisory']));
        $this->assertSame($shown['notice'], SwiftAttestation::levelsCheck($this->head)['notice']);
        $this->assertFalse(SwiftAttestation::confirmLevels($this->head, $shown['hash'], '2030-08-01'), 'Page périmée.');
        $this->assertStringContainsString(htmlescape($shown['notice']), SwiftRequirement::reportHtml($this->head));
        $changed = SwiftAttestation::levelsCheck($this->head)['hash'];
        $this->assertTrue(SwiftAttestation::confirmLevels($this->head, $changed, '2030-08-02'));
        SwiftRequirement::setCategory($this->head, 'B');
        $this->assertFalse(SwiftAttestation::levelsCheck($this->head)['checked']);
    }

    public function testCampaignDatesCanBeChanged(): void
    {
        $this->assertTrue(SwiftAttestation::saveSettings('03-01', '04-30'));
        $this->assertSame(['opening' => '03-01', 'closing' => '04-30'], SwiftAttestation::settings());
        $this->assertFalse(SwiftAttestation::saveSettings('05-01', '04-30'));
        $this->assertFalse(SwiftAttestation::saveSettings(null, '04-30'));
        $this->assertSame('03-01', SwiftAttestation::settings()['opening']);
        $this->assertSame(['month' => 4, 'day' => 30], SwiftBlock::data()['swift_campaign']['closing']);
    }

    public function testExportsAndAssessment(): void
    {
        SwiftRequirement::setCategory($this->head, 'A1');
        $id = $this->requirementId($this->head, '1.1');
        $this->assertSame(1, SwiftRequirement::saveStatuses([$id => 'implemented'], [$id => 'not_started']));
        $this->limitTo($this->head);

        $csv = SwiftRequirement::csvRows($this->head);
        $this->assertCount(33, $csv);
        $this->assertSame(SwiftCatalogDefaults::codes(), array_column(array_slice($csv, 1), 0));
        foreach ($csv as $line) {
            $this->assertCount(count($csv[0]), $line);
        }
        $html = SwiftRequirement::reportHtml($this->head);
        $this->assertStringContainsString('2.11A', $html);
        $this->assertStringContainsString(SwiftCatalogDefaults::SOURCE_URL, $html);

        $assessment = FrameworkAssessment::assessAll([])[FrameworkSelection::FRAMEWORKS[self::framework()]];
        $this->assertSame(FrameworkAssessment::BASIS_OWN, $assessment['basis']);
        $this->assertSame(1, $assessment['done']);
        $this->assertSame(0, $assessment['compliant'], 'Mise en œuvre sans preuve : écart.');
    }

    public function testPagesAreRendered(): void
    {
        $canary = '<b>swift</b>';
        SwiftRequirement::setCategory($this->head, 'B');
        $id = $this->requirementId($this->head, '6.1');
        $this->assertTrue((new SwiftRequirement())->update([
            'id' => $id, 'applicability' => 'partial', 'justification' => $canary,
        ]));
        $this->limitTo($this->head);
        $twig = TemplateRenderer::getInstance();
        $page = [
            'registers' => SwiftRequirement::availableRegisters(), 'entity_id' => $this->head,
            'dashboard' => SwiftRequirement::dashboard($this->head), 'scopes' => SwiftRequirement::scopeLabels(),
            'statuses' => Control::getImplementationStatuses(), 'register_url' => '/r', 'form_url' => '/f',
            'export_url' => '/e', 'config_url' => '/c', 'can_configure' => true, 'assessment_url' => '/a',
            'csrf_token' => 'x',
        ] + SwiftRequirement::sources();
        $html = $twig->render('@grcmanager/swift_register.html.twig', $page);
        $this->assertSame(32, substr_count($html, 'name="statuses['));
        $this->assertStringContainsString('name="save_attestation"', $html);
        $this->assertStringContainsString('name="confirm_levels"', $html);
        $this->assertStringContainsString('data-levels-checked="0"', $html);
        $this->assertMatchesRegularExpression('/data-campaign-state="(open|missed)"/', $html);
        $this->assertStringNotContainsString($canary, $html);
        $this->assertStringContainsString(htmlescape($canary), $html);
        foreach ([['can_edit' => false] + $page['dashboard'], null] as $dashboard) {
            $readOnly = $twig->render('@grcmanager/swift_register.html.twig', ['dashboard' => $dashboard] + $page);
            $this->assertStringNotContainsString('<form', $readOnly, 'Lecture seule : aucun formulaire.');
        }

        ob_start();
        (new SwiftRequirement())->showForm($id);
        $form = (string) ob_get_clean();
        $this->assertMatchesRegularExpression('/name=["\']level["\']/', $form);
        $this->assertStringContainsString('data-levels-checked="0"', $form);
        $this->assertMatchesRegularExpression('/name=["\']applicability["\']/', $form);
        $this->assertStringNotContainsString($canary, $form);

        $this->assertStringContainsString('7.4A', $twig->render(
            '@grcmanager/referentiels_swift_card.html.twig',
            ['swift' => SwiftRequirement::referentialCard()]
        ));
        $config = SwiftBlock::data() + ['csrf_token' => 'x'];
        $html = $twig->render(SwiftBlock::template(), $config + ['can_edit_config' => true]);
        $this->assertStringContainsString('name="swift_architecture[' . $this->head . ']"', $html);
        $this->assertStringContainsString('name="update_swift_campaign"', $html);
        $this->assertStringNotContainsString(
            '<form',
            $twig->render(SwiftBlock::template(), $config + ['can_edit_config' => false])
        );
        $this->assertStringContainsString('6.1', $twig->render(
            SwiftFeature::controlEvidenceTemplate(),
            ['evidence' => SwiftFeature::controlEvidence('A.8.7')]
        ));
    }
}
