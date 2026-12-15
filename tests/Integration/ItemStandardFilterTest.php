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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\ItemStandardSearch;
use GlpiPlugin\Grcmanager\ItemStandardTab;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Dashboard\DashboardCardService;
use GlpiPlugin\Grcmanager\Services\Dashboard\StandardDashboardFilter;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use MassiveAction;

/**
 * Issue #1505 (lot 2) : filtre « Norme » choisi par l'utilisateur, sur les objets communs :
 * option de recherche « Normes », filtre du tableau de bord et action massive « Rattacher à une
 * norme ». Le filtre ne fait que restreindre le périmètre de la session ; une norme inactive ou non
 * accessible ne retient rien. Aucune assertion ne porte sur un texte traduit.
 */
final class ItemStandardFilterTest extends GrcmanagerIntegrationTestCase
{
    private const PREFIX = 'PHPU-1505L2 ';

    /** @var array<string, mixed> */
    private array $profileBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profileBackup = $_SESSION['glpiactiveprofile'];
        ActiveStandards::reset();
        ItemStandard::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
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
     * Obligation rattachée aux normes $standards.
     *
     * @param list<string> $standards
     */
    private function obligation(string $title, array $standards): int
    {
        $id = (int) (new ComplianceObligation())->add([
            'title'             => self::PREFIX . $title,
            'type'              => 'legal',
            'compliance_status' => 'non_compliant',
            'entities_id'       => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        ItemStandard::set(ComplianceObligation::class, $id, $standards);

        return $id;
    }

    /**
     * Quatre obligations : SMSI, qualité, les deux, aucune norme.
     *
     * @return array{isms: int, quality: int, both: int, free: int}
     */
    private function register(): array
    {
        return [
            'isms'    => $this->obligation('smsi', [StandardRules::ISO27001]),
            'quality' => $this->obligation('qualite', [StandardRules::ISO9001]),
            'both'    => $this->obligation('les deux', [StandardRules::ISO27001, StandardRules::ISO9001]),
            'free'    => $this->obligation('sans norme', []),
        ];
    }

    /**
     * Obligations du test trouvées par la recherche de GLPI avec l'option « Normes ».
     *
     * @param array<string, int> $register
     * @return list<string> clés de $register trouvées, triées
     */
    private function searched(array $register, string $searchtype, string $value, bool $nott = false): array
    {
        $search = \Search::getDatas(ComplianceObligation::class, [
            'criteria' => [
                ['field' => 1, 'searchtype' => 'contains', 'value' => self::PREFIX],
                [
                    'link'       => $nott ? 'AND NOT' : 'AND',
                    'field'      => ItemStandardSearch::SEARCH_OPTION,
                    'searchtype' => $searchtype,
                    'value'      => $value,
                ],
            ],
        ], [1, ItemStandardSearch::SEARCH_OPTION]);
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $search['data']['rows']);
        $found = array_keys(array_filter($register, static fn (int $id): bool => in_array($id, $ids, true)));
        sort($found);

        return $found;
    }

    /** Nombre d'obligations comptées par la carte « par type » avec le filtre $value. */
    private function cardCount(string $value): int
    {
        $card = DashboardCardService::obligationsByType([
            'apply_filters' => [StandardDashboardFilter::getId() => $value],
        ]);

        return (int) array_sum(array_column($card['data'], 'number'));
    }

    public function testTheSearchOptionIsOfferedOnCommonObjectsOnly(): void
    {
        foreach (ItemStandard::ITEMTYPES as $itemtype) {
            $options = \Search::getOptions($itemtype);
            $this->assertArrayHasKey(ItemStandardSearch::SEARCH_OPTION, $options, $itemtype);
            $this->assertSame(ItemStandard::TABLE, $options[ItemStandardSearch::SEARCH_OPTION]['table']);
        }
        $this->assertArrayNotHasKey(ItemStandardSearch::SEARCH_OPTION, \Search::getOptions(Risk::class));
        $this->assertSame([], ItemStandardSearch::optionsFor(Risk::class));
        $this->assertNull(
            ItemStandardSearch::addWhere(Risk::class, ItemStandardSearch::SEARCH_OPTION, 'x', 'equals', false)
        );
        $this->assertNull(ItemStandardSearch::addWhere(ComplianceObligation::class, 1, 'x', 'equals', false));
    }

    public function testTheSearchFiltersOnAStandardAndShowsItsColumn(): void
    {
        $register = $this->register();
        $this->sessionWith([StandardRights::ISO27001, StandardRights::ISO9001]);

        $this->assertSame(['both', 'quality'], $this->searched($register, 'equals', StandardRules::ISO9001));
        $this->assertSame(['free'], $this->searched($register, 'equals', ItemStandardSearch::NONE));
        $this->assertSame(['free', 'isms'], $this->searched($register, 'notequals', StandardRules::ISO9001));
        $this->assertSame(['free', 'isms'], $this->searched($register, 'equals', StandardRules::ISO9001, true));
        $this->assertSame(['both', 'quality'], $this->searched($register, 'contains', '9001'));
        $this->assertSame(['free', 'isms'], $this->searched($register, 'notcontains', '9001'));
        $this->assertSame(['both', 'quality'], $this->searched($register, 'notequals', StandardRules::ISO9001, true));
        $this->assertSame(['both', 'quality'], $this->searched($register, 'notcontains', '9001', true));
        $this->assertSame([], $this->searched($register, 'contains', 'no-such-standard'));
        $this->assertCount(4, $this->searched($register, 'contains', ''));
        // Norme inactive : rien, même si un objet y était rattaché.
        ItemStandard::set(ComplianceObligation::class, $register['free'], [StandardRules::TAPA]);
        $this->assertSame([], $this->searched($register, 'equals', StandardRules::TAPA));
        ItemStandard::set(ComplianceObligation::class, $register['free'], []);

        // Colonne (et exports) : libellé des normes rattachées.
        $search = \Search::getDatas(ComplianceObligation::class, [
            'criteria' => [['field' => 1, 'searchtype' => 'contains', 'value' => self::PREFIX . 'les deux']],
        ], [1, ItemStandardSearch::SEARCH_OPTION]);
        $this->assertSame(1, (int) $search['data']['totalcount']);
        $column = ComplianceObligation::class . '_' . ItemStandardSearch::SEARCH_OPTION;
        $cell = (string) $search['data']['rows'][0][$column]['displayname'];
        $this->assertStringContainsString(htmlescape(ActiveStandards::label(StandardRules::ISO27001)), $cell);
        $this->assertStringContainsString(htmlescape(ActiveStandards::label(StandardRules::ISO9001)), $cell);
        $this->assertSame(
            'custom',
            ItemStandardSearch::getSpecificValueToDisplay('standard', ['standard' => 'custom'])
        );

        $select = (string) ItemStandardSearch::getSpecificValueToSelect(
            'standard',
            'criteria[0][value]',
            StandardRules::ISO9001
        );
        $this->assertMatchesRegularExpression('/value=["\']' . StandardRules::ISO9001 . '["\']/', $select);
        $this->assertMatchesRegularExpression('/value=["\']' . ItemStandardSearch::NONE . '["\']/', $select);
    }

    public function testTheSearchNeverOffersMoreThanTheSession(): void
    {
        $register = $this->register();

        // Profil qualité seul : la norme du SMSI n'est pas proposée et ne retient rien.
        $this->sessionWith([StandardRights::ISO9001]);
        $this->assertSame(
            [StandardRules::ISO9001, ItemStandardSearch::NONE],
            array_keys(ItemStandardSearch::choices())
        );
        $this->assertSame([], $this->searched($register, 'equals', StandardRules::ISO27001));
        $this->assertSame(['both', 'quality'], $this->searched($register, 'equals', StandardRules::ISO9001));
        // La fiche du SMSI seul reste hors de la liste, même avec « n'est pas ».
        $this->assertSame(['free'], $this->searched($register, 'notequals', StandardRules::ISO9001));

        $this->sessionWith([]);
        $this->assertSame([], ItemStandardSearch::choices());
    }

    public function testTheDashboardFilterRestrictsTheCommonCards(): void
    {
        $this->sessionWith([StandardRights::ISO27001, StandardRights::ISO9001]);
        $values = ['', StandardRules::ISO9001, StandardRules::ISO27001, ItemStandardSearch::NONE];
        $before = array_combine($values, array_map($this->cardCount(...), $values));
        $this->register();

        // Une norme : ses objets et ceux sans rattachement ; « Sans rattachement » : ces derniers.
        $this->assertSame($before[''] + 4, $this->cardCount(''));
        $this->assertSame($before[StandardRules::ISO9001] + 3, $this->cardCount(StandardRules::ISO9001));
        $this->assertSame($before[StandardRules::ISO27001] + 3, $this->cardCount(StandardRules::ISO27001));
        $this->assertSame($before[ItemStandardSearch::NONE] + 1, $this->cardCount(ItemStandardSearch::NONE));
        $this->assertSame(0, $this->cardCount(StandardRules::TAPA));

        // Profil qualité seul : choisir le SMSI ne montre rien.
        $this->sessionWith([StandardRights::ISO9001]);
        $this->assertSame(0, $this->cardCount(StandardRules::ISO27001));

        // Les autres cartes des objets communs acceptent le filtre.
        $this->sessionWith([StandardRights::ISO27001, StandardRights::ISO9001]);
        $params = ['apply_filters' => [StandardDashboardFilter::getId() => StandardRules::TAPA]];
        foreach (StandardDashboardFilter::PROVIDERS as $provider => $itemtype) {
            $card = DashboardCardService::$provider($params);
            $total = isset($card['number'])
                ? (int) $card['number'] : (int) array_sum(array_column($card['data'], 'number'));
            $this->assertSame(0, $total, $provider);
        }
    }

    public function testTheDashboardFilterIsDeclaredOnTheCommonCards(): void
    {
        $this->sessionWith([StandardRights::ISO27001, StandardRights::ISO9001]);
        $cards = plugin_grcmanager_dashboard_cards([]);
        $filtered = [];
        foreach ($cards as $card) {
            if (in_array(StandardDashboardFilter::getId(), (array) ($card['filters'] ?? []), true)) {
                $filtered[] = substr((string) $card['provider'], strrpos((string) $card['provider'], ':') + 1);
            }
        }
        foreach (['obligationsByType', 'auditsByStatus', 'objectivesByStatus', 'policiesByStatus'] as $provider) {
            $this->assertContains($provider, $filtered);
        }
        $this->assertNotContains('openRisksCount', $filtered);
        $this->assertContains(StandardDashboardFilter::class, \Glpi\Dashboard\Filter::getRegisteredFilterClasses());

        $table = ComplianceObligation::getTable();
        $this->assertTrue(StandardDashboardFilter::canBeApplied($table));
        $this->assertFalse(StandardDashboardFilter::canBeApplied(Risk::getTable()));
        $this->assertSame([], StandardDashboardFilter::getCriteria($table, ''));
        $this->assertArrayHasKey('WHERE', StandardDashboardFilter::getCriteria($table, StandardRules::ISO9001));
        $this->assertSame([], StandardDashboardFilter::getSearchCriteria(Risk::getTable(), StandardRules::ISO9001));
        $this->assertSame(
            ItemStandardSearch::NONE,
            StandardDashboardFilter::getSearchCriteria($table, ItemStandardSearch::NONE)[0]['value']
        );
        $criteria = StandardDashboardFilter::getSearchCriteria($table, StandardRules::ISO9001);
        $this->assertCount(2, $criteria[0]['criteria']);
        $this->assertNotSame('', StandardDashboardFilter::getName());

        $html = StandardDashboardFilter::getHtml(StandardRules::ISO9001);
        $this->assertStringContainsString('data-filter-id="' . StandardDashboardFilter::getId() . '"', $html);
        $this->assertMatchesRegularExpression('/value=["\']' . StandardRules::ISO9001 . '["\']/', $html);
        $this->assertDoesNotMatchRegularExpression('/value=["\']' . StandardRules::TAPA . '["\']/', $html);
    }

    /**
     * Action massive simulée : norme et opération choisies, résultat de chaque objet.
     */
    private function massive(string $standard, string $operation): MassiveAction
    {
        return new class ($standard, $operation) extends MassiveAction {
            /** @var array<int, int> */
            public array $log = [];

            /** @var list<string> */
            public array $messages = [];

            public function __construct(private string $standard, private string $operation)
            {
            }

            public function getAction()
            {
                return ItemStandardTab::MASSIVE_ACTION;
            }

            public function getInput()
            {
                return ['standard' => $this->standard, 'operation' => $this->operation];
            }

            public function itemDone($itemtype, $id, $result)
            {
                $this->log[(int) $id] = $result;
            }

            public function addMessage($message)
            {
                $this->messages[] = (string) $message;
            }
        };
    }

    public function testTheMassiveActionLinksAndUnlinksAStandard(): void
    {
        $this->sessionWith([StandardRights::ISO27001, StandardRights::ISO9001]);
        $isms = $this->obligation('action smsi', [StandardRules::ISO27001]);
        $free = $this->obligation('action libre', []);

        $key = ItemStandardTab::class . MassiveAction::CLASS_ACTION_SEPARATOR . ItemStandardTab::MASSIVE_ACTION;
        $this->assertArrayHasKey($key, (new ComplianceObligation())->getSpecificMassiveActions());
        $this->assertArrayHasKey($key, (new Audit())->getSpecificMassiveActions());
        $this->assertSame([], ItemStandardTab::massiveActions(Risk::class));

        $add = $this->massive(StandardRules::ISO9001, ItemStandardTab::OPERATION_ADD);
        ItemStandardTab::processMassiveActionsForOneItemtype($add, new ComplianceObligation(), [$isms, $free]);
        $this->assertSame([$isms => MassiveAction::ACTION_OK, $free => MassiveAction::ACTION_OK], $add->log);
        $this->assertSame(
            [StandardRules::ISO27001, StandardRules::ISO9001],
            ItemStandard::of(ComplianceObligation::class, $isms)
        );
        $this->assertSame([StandardRules::ISO9001], ItemStandard::of(ComplianceObligation::class, $free));

        $remove = $this->massive(StandardRules::ISO27001, ItemStandardTab::OPERATION_REMOVE);
        ItemStandardTab::processMassiveActionsForOneItemtype($remove, new ComplianceObligation(), [$isms, $free]);
        $this->assertSame([$isms => MassiveAction::ACTION_OK, $free => MassiveAction::ACTION_OK], $remove->log);
        $this->assertSame([StandardRules::ISO9001], ItemStandard::of(ComplianceObligation::class, $isms));

        // Retirer la dernière norme est refusé : l'objet deviendrait visible de tous.
        $last = $this->massive(StandardRules::ISO9001, ItemStandardTab::OPERATION_REMOVE);
        ItemStandardTab::processMassiveActionsForOneItemtype($last, new ComplianceObligation(), [$free]);
        $this->assertSame([$free => MassiveAction::ACTION_KO], $last->log);
        $this->assertCount(1, $last->messages);
        $this->assertSame([StandardRules::ISO9001], ItemStandard::of(ComplianceObligation::class, $free));

        ob_start();
        $this->assertTrue(ItemStandardTab::showMassiveActionsSubForm($add));
        $form = (string) ob_get_clean();
        $this->assertStringContainsString('name="standard"', $form);
        $this->assertMatchesRegularExpression('/value=["\']' . StandardRules::ISO9001 . '["\']/', $form);
        $this->assertStringContainsString('name="massiveaction"', $form);
    }

    public function testTheMassiveActionIsRefusedOutsideTheSession(): void
    {
        $isms = $this->obligation('refus smsi', [StandardRules::ISO27001]);
        $free = $this->obligation('refus libre', []);

        // Profil qualité seul : norme du SMSI non accessible, fiche du SMSI invisible.
        $this->sessionWith([StandardRights::ISO9001]);
        $other = $this->massive(StandardRules::ISO27001, ItemStandardTab::OPERATION_ADD);
        ItemStandardTab::processMassiveActionsForOneItemtype($other, new ComplianceObligation(), [$free]);
        $this->assertSame([$free => MassiveAction::ACTION_NORIGHT], $other->log);
        $hidden = $this->massive(StandardRules::ISO9001, ItemStandardTab::OPERATION_ADD);
        ItemStandardTab::processMassiveActionsForOneItemtype($hidden, new ComplianceObligation(), [$isms, 999999999]);
        $this->assertSame(
            [$isms => MassiveAction::ACTION_NORIGHT, 999999999 => MassiveAction::ACTION_NORIGHT],
            $hidden->log
        );
        $this->assertCount(1, $hidden->messages);
        $this->assertSame([StandardRules::ISO27001], ItemStandard::of(ComplianceObligation::class, $isms));
        $this->assertSame([], ItemStandard::of(ComplianceObligation::class, $free));

        // Opération inconnue : refusée.
        $unknown = $this->massive(StandardRules::ISO9001, 'replace');
        ItemStandardTab::processMassiveActionsForOneItemtype($unknown, new ComplianceObligation(), [$free]);
        $this->assertSame([$free => MassiveAction::ACTION_NORIGHT], $unknown->log);

        // Lecture seule de la rubrique : l'action n'est ni proposée ni appliquée.
        $_SESSION['glpiactiveprofile'][ComplianceObligation::RIGHTNAME] = READ;
        $this->assertSame([], ItemStandardTab::massiveActions(ComplianceObligation::class));
        $readOnly = $this->massive(StandardRules::ISO9001, ItemStandardTab::OPERATION_ADD);
        ItemStandardTab::processMassiveActionsForOneItemtype($readOnly, new ComplianceObligation(), [$free]);
        $this->assertSame([$free => MassiveAction::ACTION_NORIGHT], $readOnly->log);
        $this->assertSame([], ItemStandard::of(ComplianceObligation::class, $free));

        // Aucune norme : rien n'est proposé.
        $this->sessionWith([]);
        $this->assertSame([], ItemStandardTab::massiveActions(ComplianceObligation::class));
    }
}
