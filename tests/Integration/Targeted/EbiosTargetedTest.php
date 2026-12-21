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

namespace GlpiPlugin\Grcmanager\Tests\Integration\Targeted;

use GlpiPlugin\Grcmanager\EbiosElement;
use GlpiPlugin\Grcmanager\EbiosFearedEvent;
use GlpiPlugin\Grcmanager\EbiosOperationalScenario;
use GlpiPlugin\Grcmanager\EbiosRiskSource;
use GlpiPlugin\Grcmanager\EbiosStakeholder;
use GlpiPlugin\Grcmanager\EbiosStrategicScenario;
use GlpiPlugin\Grcmanager\EbiosStudy;
use GlpiPlugin\Grcmanager\EbiosValue;
use GlpiPlugin\Grcmanager\Tests\Integration\GrcmanagerIntegrationTestCase;
use Supplier;

/**
 * Issue #1692 : éléments EBIOS RM (sources de risque, parties prenantes, scénarios stratégiques et
 * opérationnels). Ils n'ont pas de formulaire propre : ils s'affichent dans les ateliers de leur
 * étude. Pour chacun : un élément valide, l'atelier qui l'affiche, puis une règle métier (étude
 * modifiable, nom, lien dans la même étude, fournisseur lisible, échelles). Données fictives, aucun
 * libellé comparé.
 */
final class EbiosTargetedTest extends GrcmanagerIntegrationTestCase
{
    use TargetedHelpers;

    private const FK = EbiosElement::STUDY_FK;

    private function study(string $name): EbiosStudy
    {
        $study = new EbiosStudy();
        $this->create($study, ['name' => $name, 'scope' => 'PHPUnit 1692 perimetre']);

        return $study;
    }

    private function workshop(EbiosStudy $study, int $workshop): string
    {
        ob_start();
        try {
            $this->assertTrue(EbiosStudy::displayTabContentForItem($study, $workshop));
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    public function testRiskSourceNeedsAnEditableStudyAndANameAndShowsInWorkshopTwo(): void
    {
        $study = $this->study('PHPUnit 1692 etude sources');
        $this->assertSavedFormRenders($study);
        $fk = [self::FK => (int) $study->getID()];

        $this->assertFalse(
            (new EbiosRiskSource())->add(['name' => 'PHPUnit 1692 sans etude', self::FK => 0]),
            'An element needs an existing study'
        );
        $this->assertRefused(
            static fn () => (new EbiosRiskSource())->add($fk + ['name' => '   ']),
            'Risk source without a name'
        );

        $source = new EbiosRiskSource();
        $id = $this->create($source, $fk + [
            'name' => 'PHPUnit 1692 source', 'objective' => 'Rancon', 'motivation' => 9, 'resources' => 0,
            'activity' => 2, 'is_retained' => 'oui', 'entities_id' => 999999,
        ]);
        $this->assertSame(4, (int) $source->fields['motivation'], 'Scale capped at 4');
        $this->assertSame(1, (int) $source->fields['resources'], 'Scale raised to 1');
        $this->assertSame(1, (int) $source->fields['is_retained']);
        $this->assertTrue($source->update(['id' => $id, self::FK => 999999, 'objective' => 'Espionnage']));
        $this->assertTrue($source->getFromDB($id));
        $this->assertSame((int) $study->getID(), (int) $source->fields[self::FK], 'The study never changes');

        $this->assertStringContainsString('PHPUnit 1692 source', $this->workshop($study, 2));
    }

    public function testStakeholderNeedsAReadableSupplierAndShowsInWorkshopThree(): void
    {
        $study = $this->study('PHPUnit 1692 etude parties prenantes');
        $fk = [self::FK => (int) $study->getID()];

        $supplier = new Supplier();
        $supplierId = $this->create($supplier, ['name' => 'PHPUnit 1692 prestataire', 'entities_id' => 0]);
        $stakeholder = new EbiosStakeholder();
        $this->create($stakeholder, $fk + [
            'suppliers_id' => $supplierId, 'category' => 'phpunit-unknown', 'dependence' => 7,
        ]);
        $this->assertSame('PHPUnit 1692 prestataire', $stakeholder->fields['name'], 'Supplier name used');
        $this->assertSame('other', $stakeholder->fields['category']);
        $this->assertSame(4, (int) $stakeholder->fields['dependence']);

        // Un fournisseur hors des entités de la session n'est pas lisible.
        $hidden = new Supplier();
        $hiddenId = $this->create($hidden, [
            'name' => 'PHPUnit 1692 prestataire cache', 'entities_id' => $this->entityOutsideSession(),
        ]);
        $this->assertFalse(
            (new EbiosStakeholder())->add($fk + ['name' => 'PHPUnit 1692 cache', 'suppliers_id' => $hiddenId]),
            'Stakeholder on a supplier outside the session entities'
        );

        $this->assertStringContainsString('PHPUnit 1692 prestataire', $this->workshop($study, 3));
    }

    public function testScenariosLinkElementsOfTheSameStudyAndShowInWorkshopsThreeToFive(): void
    {
        $study = $this->study('PHPUnit 1692 etude scenarios');
        $other = $this->study('PHPUnit 1692 autre etude');
        $fk = [self::FK => (int) $study->getID()];

        $valueId = $this->create(new EbiosValue(), $fk + ['name' => 'PHPUnit 1692 valeur']);
        $eventId = $this->create(new EbiosFearedEvent(), $fk + [
            'name' => 'PHPUnit 1692 evenement', 'severity' => 3, 'plugin_grcmanager_ebiosvalues_id' => $valueId,
        ]);
        $sourceId = $this->create(new EbiosRiskSource(), $fk + ['name' => 'PHPUnit 1692 source scenario']);
        $foreignSource = $this->create(new EbiosRiskSource(), [self::FK => (int) $other->getID()] + [
            'name' => 'PHPUnit 1692 source etrangere',
        ]);
        $links = [
            EbiosRiskSource::getForeignKeyField()  => $sourceId,
            EbiosFearedEvent::getForeignKeyField() => $eventId,
        ];

        $this->assertRefused(
            static fn () => (new EbiosStrategicScenario())->add($fk + $links + [
                'name' => 'PHPUnit 1692 scenario croise', EbiosRiskSource::getForeignKeyField() => $foreignSource,
            ]),
            'Strategic scenario on a risk source of another study'
        );
        $strategic = new EbiosStrategicScenario();
        $strategicId = $this->create($strategic, $fk + $links + ['name' => 'PHPUnit 1692 scenario strategique']);
        $this->assertSame(0, (int) $strategic->fields[EbiosStakeholder::getForeignKeyField()], 'Direct attack');

        $operational = new EbiosOperationalScenario();
        $this->assertRefused(
            static fn () => (new EbiosOperationalScenario())->add($fk + ['name' => 'PHPUnit 1692 orphelin']),
            'Operational scenario without a strategic scenario'
        );
        $this->create($operational, $fk + [
            'name' => 'PHPUnit 1692 scenario operationnel', 'likelihood' => 12, 'treatment' => 'phpunit-unknown',
            EbiosStrategicScenario::getForeignKeyField() => $strategicId,
        ]);
        $this->assertSame(4, (int) $operational->fields['likelihood']);
        $this->assertNotSame('phpunit-unknown', (string) ($operational->fields['treatment'] ?? ''));

        $this->assertStringContainsString('PHPUnit 1692 scenario strategique', $this->workshop($study, 3));
        $this->assertStringContainsString('PHPUnit 1692 scenario operationnel', $this->workshop($study, 4));
        $this->assertStringContainsString('PHPUnit 1692 scenario operationnel', $this->workshop($study, 5));
        $this->assertStringNotContainsString('PHPUnit 1692 source etrangere', $this->workshop($study, 2));
    }
}
